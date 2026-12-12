<?php

declare(strict_types=1);

namespace Petshop\Core\Personalization\Http;

use Petshop\Core\Personalization\Application\CreateDraft;
use Petshop\Core\Personalization\Infrastructure\RetentionPolicy;

defined('ABSPATH') || exit;

/**
 * Confirms the canvas and returns the public id used by the add-to-cart form.
 */
final class DraftController
{
    public const ACTION = 'petshop_personalization_draft';

    private const MAX_JSON_DEPTH = 8;

    public static function bootstrap(): void
    {
        add_action('wp_ajax_' . self::ACTION, [self::class, 'handle']);
        add_action('wp_ajax_nopriv_' . self::ACTION, [self::class, 'handle']);
    }

    public static function handle(): void
    {
        check_ajax_referer(UploadController::NONCE, 'nonce');

        $rawDesign = isset($_POST['design']) && is_string($_POST['design']) ? wp_unslash($_POST['design']) : '';
        if ($rawDesign === '' || strlen($rawDesign) > RetentionPolicy::maxDesignBytes()) {
            wp_send_json_error(['message' => __('Arte inválida ou muito grande.', 'petshop-core')], 400);
        }

        $maxPngChars = (int) (RetentionPolicy::maxUploadBytes() * 2 * 1.4);
        $preview = isset($_POST['preview']) && is_string($_POST['preview']) ? wp_unslash($_POST['preview']) : '';
        $production = isset($_POST['production']) && is_string($_POST['production']) ? wp_unslash($_POST['production']) : '';
        if (strlen($preview) > $maxPngChars || strlen($production) > $maxPngChars) {
            wp_send_json_error(['message' => __('A prévia enviada é grande demais.', 'petshop-core')], 400);
        }

        $design = json_decode($rawDesign, true, self::MAX_JSON_DEPTH);
        if (!is_array($design)) {
            wp_send_json_error(['message' => __('Não foi possível interpretar a arte enviada.', 'petshop-core')], 400);
        }
        if (($design['schema'] ?? null) !== 2) {
            wp_send_json_error(['message' => __('Versão de arte não suportada. Recarregue o editor.', 'petshop-core')], 400);
        }

        $uploads = isset($_POST['uploads']) && is_string($_POST['uploads']) ? json_decode(wp_unslash($_POST['uploads']), true) : [];
        if (!is_array($uploads)) {
            wp_send_json_error(['message' => __('Referências de imagem inválidas.', 'petshop-core')], 400);
        }
        foreach ($uploads as $assetId => $token) {
            if (!\Petshop\Core\Personalization\Domain\DesignDocument::validId($assetId) || !is_string($token) || !\Petshop\Core\Personalization\Infrastructure\PersonalizationRepository::isPublicId($token)) {
                wp_send_json_error(['message' => __('Referências de imagem inválidas.', 'petshop-core')], 400);
            }
        }
        $requestId = isset($_POST['request_id']) && is_string($_POST['request_id']) ? $_POST['request_id'] : '';
        $requestKey = '';
        if (($design['schema'] ?? 1) === 2) {
            if (!\Petshop\Core\Personalization\Infrastructure\PersonalizationRepository::isPublicId($requestId)) {
                wp_send_json_error(['message' => __('Identificação de confirmação inválida.', 'petshop-core')], 400);
            }
            $requestKey = 'petshop_pz_finalize_' . hash('sha256', (\Petshop\Core\Personalization\Infrastructure\SessionIdentity::hash() ?? '') . ':' . get_current_user_id() . ':' . absint($_POST['product_id'] ?? 0) . ':' . $requestId);
            $cached = get_transient($requestKey);
            if (is_array($cached)) {
                if (!hash_equals((string) ($cached['design_hash'] ?? ''), hash('sha256', $rawDesign))) {
                    wp_send_json_error(['message' => __('A arte mudou. Revise novamente.', 'petshop-core')], 409);
                }
                wp_send_json_success($cached['result']);
            }
            if (!add_option($requestKey, time(), '', false)) {
                if ((int) get_option($requestKey) < time() - 120) {
                    delete_option($requestKey);
                }
                wp_send_json_error(['message' => __('Confirmação em andamento. Tente novamente.', 'petshop-core')], 409);
            }
        }
        try {
            $personalization = CreateDraft::handle([
                'product_id' => isset($_POST['product_id']) ? absint($_POST['product_id']) : 0,
                'variation_id' => isset($_POST['variation_id']) ? absint($_POST['variation_id']) : 0,
                'design' => $design,
                'preview_png' => $preview,
                'production_png' => $production,
                'uploads' => $uploads,
                'upload_token' => isset($_POST['upload_token']) && is_string($_POST['upload_token'])
                    ? sanitize_text_field(wp_unslash($_POST['upload_token']))
                    : '',
            ]);
        } catch (\Throwable $error) {
            if ($requestKey !== '') {
                delete_option($requestKey);
            }
            error_log('Petshop personalization draft recusado: ' . $error->getMessage());
            wp_send_json_error([
                'message' => __('Não foi possível confirmar a personalização. Revise a arte e tente novamente.', 'petshop-core'),
            ], 400);

            return;
        }

        $result = [
            'publicId' => $personalization->publicId,
            'summary' => $personalization->textSummary,
            'previewUrl' => DownloadController::previewUrl($personalization->publicId),
        ];
        if ($requestKey !== '') {
            set_transient($requestKey, ['design_hash' => hash('sha256', $rawDesign), 'result' => $result], HOUR_IN_SECONDS);
            delete_option($requestKey);
        }
        wp_send_json_success($result);
    }
}
