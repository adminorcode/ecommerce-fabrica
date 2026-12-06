<?php

declare(strict_types=1);

namespace Petshop\Core\Personalization\Application;

use Petshop\Core\Personalization\Domain\Personalization;
use Petshop\Core\Personalization\Domain\DesignDocument;
use Petshop\Core\Personalization\Domain\ProductionSpecification;
use Petshop\Core\Personalization\Infrastructure\ImageProcessor;
use Petshop\Core\Personalization\Infrastructure\PersonalizationRepository;
use Petshop\Core\Personalization\Infrastructure\PrivateStorage;
use Petshop\Core\Personalization\Infrastructure\ProductSettings;
use Petshop\Core\Personalization\Infrastructure\RetentionPolicy;
use Petshop\Core\Personalization\Infrastructure\SessionIdentity;
use Petshop\Core\Personalization\Infrastructure\UploadVault;

defined('ABSPATH') || exit;

/**
 * Turns a confirmed canvas into a draft with preview, production PNG and JSON.
 */
final class CreateDraft
{
    private const MAX_OBJECTS = 40;
    private const MAX_DESIGN_BYTES = 65536;
    private const MAX_TEXT_LENGTH = 120;
    private const MAX_SUMMARY_LENGTH = 300;

    /**
     * @param array{
     *   product_id: int,
     *   variation_id?: int,
     *   design: array<string, mixed>,
     *   preview_png: string,
     *   production_png: string,
     *   uploads?: array<string, string>,
     *   upload_token?: string
     * } $input
     */
    public static function handle(array $input): Personalization
    {
        $productId = (int) ($input['product_id'] ?? 0);
        $product = wc_get_product($productId);
        if (!$product instanceof \WC_Product || !$product->is_type('simple') || $product->get_status() !== 'publish' || !$product->is_purchasable() || !$product->is_in_stock()) {
            throw new \RuntimeException(__('Produto indisponível para personalização.', 'petshop-core'));
        }

        $settings = ProductSettings::forProduct($productId);
        $specification = $settings->specification();
        if (!$settings->isUsable() || !$specification instanceof ProductionSpecification) {
            throw new \RuntimeException(__('Personalização não está habilitada para este produto.', 'petshop-core'));
        }

        PrivateStorage::ensureReady();

        $design = self::sanitizeDesign(is_array($input['design'] ?? null) ? $input['design'] : [], $settings);
        $designJson = wp_json_encode($design, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($designJson) || strlen($designJson) > RetentionPolicy::maxDesignBytes()) {
            throw new \RuntimeException(__('Arte muito complexa para ser salva.', 'petshop-core'));
        }

        $snapshotJson = wp_json_encode($settings->toSnapshot(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($snapshotJson)) {
            throw new \RuntimeException(__('Falha ao congelar a configuração do produto.', 'petshop-core'));
        }

        $preview = ImageProcessor::sanitizePng(ImageProcessor::decodePngDataUrl((string) ($input['preview_png'] ?? '')));
        $production = ImageProcessor::sanitizePng(
            ImageProcessor::decodePngDataUrl((string) ($input['production_png'] ?? '')),
            $specification->productionWidthPx(),
            $specification->productionHeightPx()
        );

        $uploads = [];
        $tokens = ($design['schema'] ?? 1) === 2 ? ($input['uploads'] ?? []) : [];
        if (($design['schema'] ?? 1) === 1 && !empty($input['upload_token'])) {
            $tokens[''] = (string) $input['upload_token'];
        }
        $requiredAssets = [];
        foreach ($design['objects'] as $object) {
            if (($object['type'] ?? '') === 'image' && ($design['schema'] ?? 1) === 2) {
                $requiredAssets[(string) $object['assetId']] = true;
            }
        }
        if (($design['schema'] ?? 1) === 2 && (array_diff_key($requiredAssets, $tokens) !== [] || array_diff_key($tokens, $requiredAssets) !== [])) {
            throw new \RuntimeException(__('Referências de imagem incompletas.', 'petshop-core'));
        }
        $totalBytes = 0;
        foreach ($tokens as $assetId => $token) {
            $upload = UploadVault::peek((string) $token, $productId);
            if ($upload === null || !$settings->allowImage) {
                throw new \RuntimeException(__('A imagem enviada expirou ou não pertence a esta sessão.', 'petshop-core'));
            }
            $totalBytes += $upload['bytes'];
            if ($totalBytes > RetentionPolicy::maxAssetsBytes()) {
                throw new \RuntimeException(__('As imagens excedem o limite técnico da arte.', 'petshop-core'));
            }
            // Verify the actual private file before creating any persistent draft.
            $binary = PrivateStorage::readBinary($upload['relative_path']);
            if (!hash_equals($upload['hash'], hash('sha256', $binary))) {
                throw new \RuntimeException(__('Imagem privada inconsistente.', 'petshop-core'));
            }
            $uploads[(string) $assetId] = $upload;
        }

        $userId = get_current_user_id();
        $personalization = PersonalizationRepository::createDraft([
            'product_id' => $productId,
            'variation_id' => (int) ($input['variation_id'] ?? 0),
            'user_id' => $userId > 0 ? $userId : null,
            'cart_hash' => SessionIdentity::hash(),
            'design_json' => $designJson,
            'config_snapshot' => $snapshotJson,
            'text_summary' => self::summarize($design, $uploads !== []),
            'expires_at' => RetentionPolicy::draftExpiresAt(),
        ]);

        try {
            self::storeArtifacts($personalization, $preview, $production, $uploads, $specification->dpi);
        } catch (\Throwable $error) {
            PersonalizationRepository::purge($personalization);
            throw $error;
        }

        return $personalization;
    }

    /**
     * @param array{binary: string, width: int, height: int, hash: string, bytes: int} $preview
     * @param array{binary: string, width: int, height: int, hash: string, bytes: int} $production
     * @param array<string, array{relative_path: string, mime: string, extension: string, width: int, height: int, hash: string, bytes: int}> $uploads
     */
    private static function storeArtifacts(
        Personalization $personalization,
        array $preview,
        array $production,
        array $uploads,
        int $dpi
    ): void {
        $previewPath = PrivateStorage::writeBinary(
            PrivateStorage::opaqueRelativePath($personalization->publicId, PersonalizationRepository::FILE_PREVIEW, 'png'),
            $preview['binary']
        );
        PersonalizationRepository::putFile($personalization->id ?? 0, PersonalizationRepository::FILE_PREVIEW, [
            'relative_path' => $previewPath,
            'mime_type' => 'image/png',
            'extension' => 'png',
            'byte_size' => $preview['bytes'],
            'width_px' => $preview['width'],
            'height_px' => $preview['height'],
            'dpi_target' => null,
            'content_hash' => $preview['hash'],
        ]);

        $productionPath = PrivateStorage::writeBinary(
            PrivateStorage::opaqueRelativePath($personalization->publicId, PersonalizationRepository::FILE_PRODUCTION, 'png'),
            $production['binary']
        );
        PersonalizationRepository::putFile($personalization->id ?? 0, PersonalizationRepository::FILE_PRODUCTION, [
            'relative_path' => $productionPath,
            'mime_type' => 'image/png',
            'extension' => 'png',
            'byte_size' => $production['bytes'],
            'width_px' => $production['width'],
            'height_px' => $production['height'],
            'dpi_target' => $dpi,
            'content_hash' => $production['hash'],
        ]);

        foreach ($uploads as $assetId => $upload) {
            $binary = PrivateStorage::readBinary($upload['relative_path']);
            $originalPath = PrivateStorage::writeBinary(
                PrivateStorage::opaqueRelativePath($personalization->publicId, PersonalizationRepository::FILE_ORIGINAL, $upload['extension']),
                $binary
            );
            PersonalizationRepository::putFile($personalization->id ?? 0, PersonalizationRepository::FILE_ORIGINAL, [
                'relative_path' => $originalPath,
                'mime_type' => $upload['mime'], 'extension' => $upload['extension'],
                'byte_size' => $upload['bytes'], 'width_px' => $upload['width'],
                'height_px' => $upload['height'], 'dpi_target' => null,
                'content_hash' => $upload['hash'],
            ], (string) $assetId);
        }
    }

    /**
     * Rebuilds the canvas description from scratch; nothing sent by the browser
     * is trusted beyond bounded numbers and allow-listed fonts and colors.
     *
     * @param array<string, mixed> $design
     * @return array{schema: int, objects: list<array<string, mixed>>}
     */
    public static function sanitizeDesign(array $design, ProductSettings $settings): array
    {
        if (($design['schema'] ?? 1) === 2) {
            return DesignDocument::validate($design, $settings->allowText, $settings->allowImage);
        }
        $rawObjects = isset($design['objects']) && is_array($design['objects']) ? $design['objects'] : [];
        $objects = [];
        $textBoxes = 0;
        $images = 0;

        foreach ($rawObjects as $rawObject) {
            if (!is_array($rawObject) || count($objects) >= self::MAX_OBJECTS) {
                continue;
            }

            $type = sanitize_key((string) ($rawObject['type'] ?? ''));
            if ($type === 'text' && $settings->allowText) {
                if ($textBoxes >= $settings->maxTextBoxes) {
                    continue;
                }
                $text = sanitize_text_field((string) ($rawObject['text'] ?? ''));
                if ($text === '') {
                    continue;
                }
                $font = sanitize_text_field((string) ($rawObject['font'] ?? ''));
                $color = sanitize_hex_color((string) ($rawObject['color'] ?? ''));
                $objects[] = [
                    'type' => 'text',
                    'text' => mb_substr($text, 0, self::MAX_TEXT_LENGTH),
                    'font' => $settings->isFontAllowed($font) ? $font : ($settings->fonts[0] ?? 'Arial'),
                    'color' => is_string($color) && $settings->isColorAllowed($color) ? $color : ($settings->colors[0] ?? '#111111'),
                    'left' => self::ratio($rawObject['left'] ?? 0.5),
                    'top' => self::ratio($rawObject['top'] ?? 0.5),
                    'fontSize' => self::ratio($rawObject['fontSize'] ?? 0.1),
                    'angle' => self::angle($rawObject['angle'] ?? 0),
                    'align' => in_array(($rawObject['align'] ?? ''), ['left', 'center', 'right'], true)
                        ? (string) $rawObject['align']
                        : 'center',
                ];
                $textBoxes++;
                continue;
            }

            if ($type === 'image' && $settings->allowImage && $images < 1) {
                $objects[] = [
                    'type' => 'image',
                    'left' => self::ratio($rawObject['left'] ?? 0.5),
                    'top' => self::ratio($rawObject['top'] ?? 0.5),
                    'scaleX' => self::scale($rawObject['scaleX'] ?? 1),
                    'scaleY' => self::scale($rawObject['scaleY'] ?? 1),
                    'angle' => self::angle($rawObject['angle'] ?? 0),
                ];
                $images++;
            }
        }

        if ($objects === []) {
            throw new \RuntimeException(__('Adicione texto ou imagem antes de confirmar a arte.', 'petshop-core'));
        }

        return ['schema' => 1, 'objects' => $objects];
    }

    /**
     * @param array{schema: int, objects: list<array<string, mixed>>} $design
     */
    private static function summarize(array $design, bool $hasUpload): string
    {
        $texts = [];
        foreach ($design['objects'] as $object) {
            if (($object['type'] ?? '') === 'text' && isset($object['text'])) {
                $texts[] = (string) $object['text'];
            }
        }

        $parts = [];
        if ($texts !== []) {
            $parts[] = sprintf(__('Texto: %s', 'petshop-core'), implode(' / ', $texts));
        }
        if ($hasUpload) {
            $parts[] = __('Imagem enviada pelo cliente', 'petshop-core');
        }
        if ($parts === []) {
            $parts[] = __('Arte personalizada', 'petshop-core');
        }

        return mb_substr(implode(' • ', $parts), 0, self::MAX_SUMMARY_LENGTH);
    }

    private static function ratio(mixed $value): float
    {
        $number = is_numeric($value) ? (float) $value : 0.5;

        return round(max(-1.0, min(2.0, $number)), 5);
    }

    private static function scale(mixed $value): float
    {
        $number = is_numeric($value) ? (float) $value : 1.0;

        return round(max(0.01, min(20.0, $number)), 5);
    }

    private static function angle(mixed $value): float
    {
        $number = is_numeric($value) ? (float) $value : 0.0;

        return round(fmod($number, 360.0), 3);
    }
}
