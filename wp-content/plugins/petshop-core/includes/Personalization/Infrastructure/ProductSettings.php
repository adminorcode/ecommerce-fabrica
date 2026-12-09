<?php

declare(strict_types=1);

namespace Petshop\Core\Personalization\Infrastructure;

use Petshop\Core\Personalization\Domain\PreviewPhotoSet;
use Petshop\Core\Personalization\Domain\ProductionSpecification;

defined('ABSPATH') || exit;

/**
 * Reads the administrable personalization configuration stored as product meta.
 */
final class ProductSettings
{
    public const META_ENABLED = '_petshop_personalization_enabled';
    public const META_INSTRUCTION = '_petshop_personalization_instruction';
    public const META_MOCKUP_ID = '_petshop_personalization_mockup_id';
    public const META_MASK_ID = '_petshop_personalization_mask_id';
    public const META_WIDTH_MM = '_petshop_personalization_width_mm';
    public const META_HEIGHT_MM = '_petshop_personalization_height_mm';
    public const META_DPI = '_petshop_personalization_dpi';
    public const META_BLEED_MM = '_petshop_personalization_bleed_mm';
    public const META_SAFE_MARGIN_MM = '_petshop_personalization_safe_margin_mm';
    public const META_ALLOW_TEXT = '_petshop_personalization_allow_text';
    public const META_ALLOW_IMAGE = '_petshop_personalization_allow_image';
    public const META_MAX_TEXT_BOXES = '_petshop_personalization_max_text_boxes';
    public const META_FONTS = '_petshop_personalization_fonts';
    public const META_COLORS = '_petshop_personalization_colors';
    public const META_OBSERVATION_HINT = '_petshop_personalization_observation_hint';
    public const META_PREVIEW_PHOTOS = '_petshop_personalization_preview_photos';

    public const DEFAULT_FONTS = 'Arial, Georgia, Verdana, Courier New';
    public const DEFAULT_COLORS = '#111111, #ffffff, #17676a, #e2703a';
    public const DEFAULT_DPI = 150;
    public const MAX_TEXT_BOXES = 5;

    /**
     * @param list<string> $fonts
     * @param list<string> $colors
     * @param list<array{photoId: int, cutoutId: int, points: list<array{0: float, 1: float}>}> $previewPhotos
     */
    private function __construct(
        public readonly int $productId,
        public readonly bool $enabled,
        public readonly string $instruction,
        public readonly int $mockupId,
        public readonly int $maskId,
        public readonly float $widthMm,
        public readonly float $heightMm,
        public readonly int $dpi,
        public readonly float $bleedMm,
        public readonly float $safeMarginMm,
        public readonly bool $allowText,
        public readonly bool $allowImage,
        public readonly int $maxTextBoxes,
        public readonly array $fonts,
        public readonly array $colors,
        public readonly string $observationHint,
        public readonly array $previewPhotos = [],
    ) {
    }

    public static function forProduct(int $productId): self
    {
        $fonts = self::listFromCsv((string) get_post_meta($productId, self::META_FONTS, true), self::DEFAULT_FONTS);
        $colors = self::colorsFromCsv((string) get_post_meta($productId, self::META_COLORS, true));

        return new self(
            $productId,
            get_post_meta($productId, self::META_ENABLED, true) === 'yes',
            (string) get_post_meta($productId, self::META_INSTRUCTION, true),
            (int) get_post_meta($productId, self::META_MOCKUP_ID, true),
            (int) get_post_meta($productId, self::META_MASK_ID, true),
            (float) get_post_meta($productId, self::META_WIDTH_MM, true),
            (float) get_post_meta($productId, self::META_HEIGHT_MM, true),
            self::normalizeDpi((int) get_post_meta($productId, self::META_DPI, true)),
            self::normalizeOffset((float) get_post_meta($productId, self::META_BLEED_MM, true)),
            self::normalizeOffset((float) get_post_meta($productId, self::META_SAFE_MARGIN_MM, true)),
            get_post_meta($productId, self::META_ALLOW_TEXT, true) !== 'no',
            get_post_meta($productId, self::META_ALLOW_IMAGE, true) === 'yes',
            self::normalizeTextBoxes((int) get_post_meta($productId, self::META_MAX_TEXT_BOXES, true)),
            $fonts,
            $colors,
            (string) get_post_meta($productId, self::META_OBSERVATION_HINT, true),
            PreviewPhotoSet::sanitize(get_post_meta($productId, self::META_PREVIEW_PHOTOS, true)),
        );
    }

    /** Offered to buyers only as a variable product with at least one sellable pack. */
    public static function isEnabledFor(int $productId): bool
    {
        $product = wc_get_product($productId);

        return $product instanceof \WC_Product
            && self::forProduct($productId)->isUsable()
            && \Petshop\Core\Personalization\WooCommerce\PackCatalog::isPackProduct($product);
    }

    /** Initial guidance provisioned into META_OBSERVATION_HINT; the product field is the editable source. */
    public static function defaultObservationHint(): string
    {
        return __('Informe os tamanhos e quantas peças de cada um. Exemplo: 5 P e 5 M.', 'petshop-core');
    }

    public function observationHint(): string
    {
        return trim($this->observationHint) !== '' ? $this->observationHint : self::defaultObservationHint();
    }

    /**
     * A product is only offered to buyers when the physical specification is valid.
     */
    public function isUsable(): bool
    {
        return $this->enabled && $this->specification() instanceof ProductionSpecification;
    }

    public function specification(): ?ProductionSpecification
    {
        try {
            return new ProductionSpecification(
                $this->widthMm,
                $this->heightMm,
                $this->dpi,
                $this->bleedMm,
                $this->safeMarginMm
            );
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    public function specificationError(): ?string
    {
        try {
            new ProductionSpecification(
                $this->widthMm,
                $this->heightMm,
                $this->dpi,
                $this->bleedMm,
                $this->safeMarginMm
            );
        } catch (\InvalidArgumentException $error) {
            return $error->getMessage();
        }

        return null;
    }

    public function mockupUrl(): string
    {
        if ($this->mockupId > 0) {
            $url = wp_get_attachment_image_url($this->mockupId, 'large');
            if (is_string($url) && $url !== '') {
                return $url;
            }
        }

        $product = wc_get_product($this->productId);
        if ($product instanceof \WC_Product) {
            $imageId = (int) $product->get_image_id();
            if ($imageId > 0) {
                $url = wp_get_attachment_image_url($imageId, 'large');
                if (is_string($url) && $url !== '') {
                    return $url;
                }
            }
        }

        return '';
    }

    public function maskUrl(): string
    {
        if ($this->maskId <= 0) {
            return '';
        }

        $url = wp_get_attachment_image_url($this->maskId, 'large');

        return is_string($url) ? $url : '';
    }

    public function mockupAlt(): string
    {
        $id = $this->mockupId;
        if ($id <= 0) {
            return '';
        }

        return (string) get_post_meta($id, '_wp_attachment_image_alt', true);
    }

    /**
     * Immutable configuration frozen into every draft.
     *
     * @return array<string, mixed>
     */
    public function toSnapshot(): array
    {
        $specification = $this->specification();

        return [
            'schema' => 1,
            'product_id' => $this->productId,
            'instruction' => $this->instruction,
            'mockup_id' => $this->mockupId,
            'mask_id' => $this->maskId,
            'specification' => $specification instanceof ProductionSpecification ? $specification->toArray() : [],
            'allow_text' => $this->allowText,
            'allow_image' => $this->allowImage,
            'max_text_boxes' => $this->maxTextBoxes,
            'fonts' => $this->fonts,
            'colors' => $this->colors,
            'frozen_at' => gmdate('c'),
        ];
    }

    /**
     * Payload consumed by the browser editor.
     *
     * @return array<string, mixed>
     */
    public function toEditorPayload(): array
    {
        $specification = $this->specification();

        return [
            'productId' => $this->productId,
            'instruction' => $this->instruction,
            'mockupUrl' => $this->mockupUrl(),
            'mockupAlt' => $this->mockupAlt(),
            'maskUrl' => $this->maskUrl(),
            'allowText' => $this->allowText,
            'allowImage' => $this->allowImage,
            'maxDesignBytes' => RetentionPolicy::maxDesignBytes(),
            'maxUploadBytes' => RetentionPolicy::maxUploadBytes(),
            'maxAssetsBytes' => RetentionPolicy::maxAssetsBytes(),
            'maxMegapixels' => RetentionPolicy::maxMegapixels(),
            'draftTtl' => RetentionPolicy::draftDays() * DAY_IN_SECONDS,
            'fonts' => EditorFonts::names(),
            'colors' => $this->colors,
            'widthMm' => $this->widthMm,
            'heightMm' => $this->heightMm,
            'dpi' => $this->dpi,
            'bleedMm' => $this->bleedMm,
            'safeMarginMm' => $this->safeMarginMm,
            'widthPx' => $specification instanceof ProductionSpecification ? $specification->widthPx() : 0,
            'heightPx' => $specification instanceof ProductionSpecification ? $specification->heightPx() : 0,
            'productionWidthPx' => $specification instanceof ProductionSpecification ? $specification->productionWidthPx() : 0,
            'productionHeightPx' => $specification instanceof ProductionSpecification ? $specification->productionHeightPx() : 0,
            'bleedInsetX' => $specification instanceof ProductionSpecification ? $specification->bleedInsetX() : 0,
            'bleedInsetY' => $specification instanceof ProductionSpecification ? $specification->bleedInsetY() : 0,
            'photos' => $this->previewPhotosPayload(),
        ];
    }

    /**
     * Valid preview photos in panel order, ready for the review carousel.
     *
     * @return list<array{url: string, cutoutUrl: string, alt: string, width: int, height: int, points: list<array{0: float, 1: float}>}>
     */
    public function previewPhotosPayload(): array
    {
        $photos = [];
        foreach ($this->previewPhotos as $item) {
            if (PreviewPhotoSet::issues($item, [self::class, 'describeAttachment']) !== []) {
                continue;
            }
            $photo = wp_get_attachment_image_src($item['photoId'], 'large');
            $cutout = wp_get_attachment_image_src($item['cutoutId'], 'large');
            if (!is_array($photo) || !is_array($cutout)) {
                continue;
            }
            $alt = trim((string) get_post_meta($item['photoId'], '_wp_attachment_image_alt', true));
            $photos[] = [
                'url' => (string) $photo[0],
                'cutoutUrl' => (string) $cutout[0],
                'alt' => $alt !== '' ? $alt : sprintf(
                    /* translators: %d: photo position in the review carousel. */
                    __('Prévia da personalização na foto %d', 'petshop-core'),
                    count($photos) + 1
                ),
                'width' => (int) $photo[1],
                'height' => (int) $photo[2],
                'points' => $item['points'],
            ];
        }

        return $photos;
    }

    /**
     * Admin messages naming each incomplete item, e.g. "Foto 2: marque os 3 pontos da peça".
     *
     * @return list<string>
     */
    public function previewPhotoMessages(): array
    {
        $messages = [];
        foreach ($this->previewPhotos as $index => $item) {
            foreach (PreviewPhotoSet::issues($item, [self::class, 'describeAttachment']) as $issue) {
                $messages[] = sprintf(
                    /* translators: 1: photo number, 2: problem description. */
                    __('Foto %1$d: %2$s', 'petshop-core'),
                    $index + 1,
                    self::previewIssueLabel($issue)
                );
            }
        }

        return $messages;
    }

    public static function previewIssueLabel(string $issue): string
    {
        return match ($issue) {
            PreviewPhotoSet::ISSUE_MISSING_PHOTO => __('selecione a foto.', 'petshop-core'),
            PreviewPhotoSet::ISSUE_MISSING_CUTOUT => __('selecione o recorte da peça.', 'petshop-core'),
            PreviewPhotoSet::ISSUE_CUTOUT_NOT_TRANSPARENT_PNG => __('o recorte da peça precisa ser PNG com fundo transparente.', 'petshop-core'),
            PreviewPhotoSet::ISSUE_SIZE_MISMATCH => __('o recorte da peça precisa ter o mesmo tamanho da foto.', 'petshop-core'),
            PreviewPhotoSet::ISSUE_MISSING_POINTS => __('marque os 3 pontos da peça.', 'petshop-core'),
            PreviewPhotoSet::ISSUE_COLLINEAR_POINTS => __('os 3 pontos estão alinhados; marque as pontas da peça.', 'petshop-core'),
            default => $issue,
        };
    }

    /**
     * Facts of an image attachment used to validate preview photos; null when it does not exist.
     *
     * @return array{mime: string, width: int, height: int, hasAlpha: bool}|null
     */
    public static function describeAttachment(int $attachmentId): ?array
    {
        if ($attachmentId <= 0 || get_post_type($attachmentId) !== 'attachment') {
            return null;
        }
        $file = get_attached_file($attachmentId);
        if (!is_string($file) || !is_file($file)) {
            return null;
        }
        $meta = wp_get_attachment_metadata($attachmentId);
        $mime = (string) get_post_mime_type($attachmentId);
        $hasAlpha = false;
        if ($mime === 'image/png') {
            $head = file_get_contents($file, false, null, 0, 65536);
            $hasAlpha = is_string($head) && PreviewPhotoSet::pngHasAlpha($head);
        }

        return [
            'mime' => $mime,
            'width' => is_array($meta) ? (int) ($meta['width'] ?? 0) : 0,
            'height' => is_array($meta) ? (int) ($meta['height'] ?? 0) : 0,
            'hasAlpha' => $hasAlpha,
        ];
    }

    public function isFontAllowed(string $font): bool
    {
        return in_array($font, $this->fonts, true);
    }

    public function isColorAllowed(string $color): bool
    {
        return in_array(strtolower($color), array_map('strtolower', $this->colors), true);
    }

    public static function normalizeOffset(float $value): float
    {
        if (!is_finite($value) || $value < 0) {
            return 0.0;
        }

        return round($value, 2);
    }

    public static function normalizeDpi(int $dpi): int
    {
        if ($dpi < 72 || $dpi > 600) {
            return self::DEFAULT_DPI;
        }

        return $dpi;
    }

    public static function normalizeTextBoxes(int $value): int
    {
        return max(1, min(self::MAX_TEXT_BOXES, $value > 0 ? $value : 1));
    }

    /**
     * @return list<string>
     */
    public static function listFromCsv(string $csv, string $fallback = ''): array
    {
        $source = trim($csv) !== '' ? $csv : $fallback;
        $items = [];
        foreach (explode(',', $source) as $item) {
            $clean = sanitize_text_field(trim($item));
            if ($clean !== '' && !in_array($clean, $items, true)) {
                $items[] = $clean;
            }
        }

        return $items;
    }

    /**
     * @return list<string>
     */
    public static function colorsFromCsv(string $csv): array
    {
        $source = trim($csv) !== '' ? $csv : self::DEFAULT_COLORS;
        $colors = [];
        foreach (explode(',', $source) as $item) {
            $color = sanitize_hex_color(trim($item));
            if (is_string($color) && $color !== '' && !in_array($color, $colors, true)) {
                $colors[] = $color;
            }
        }

        return $colors === [] ? ['#111111'] : $colors;
    }
}
