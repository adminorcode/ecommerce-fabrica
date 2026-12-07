<?php

declare(strict_types=1);

namespace Petshop\Core\Personalization\Http;

use Petshop\Core\Personalization\Application\AttachToCart;
use Petshop\Core\Personalization\Domain\Personalization;
use Petshop\Core\Personalization\Infrastructure\PersonalizationRepository;
use Petshop\Core\Personalization\Infrastructure\SessionIdentity;
use Petshop\Core\Personalization\WooCommerce\EditorSurface;
use Petshop\Core\Personalization\WooCommerce\CartIntegration;
use Petshop\Core\Personalization\WooCommerce\PackCatalog;

defined('ABSPATH') || exit;

/** Explicit, nonce-protected purchase action for the dedicated editor. */
final class EditorCartController
{
    public const ACTION = 'petshop_personalization_cart';

    public static function bootstrap(): void
    {
        add_action('wp_ajax_' . self::ACTION, [self::class, 'handle']);
        add_action('wp_ajax_nopriv_' . self::ACTION, [self::class, 'handle']);
    }

    public static function handle(): void
    {
        check_ajax_referer(UploadController::NONCE, 'nonce');
        if (!WC()->cart instanceof \WC_Cart) {
            wc_load_cart();
        }
        $publicId = isset($_POST['public_id']) && is_string($_POST['public_id']) ? sanitize_text_field(wp_unslash($_POST['public_id'])) : '';
        $art = PersonalizationRepository::findByPublicId($publicId);
        $rawQuantity = $_POST['quantity'] ?? '';
        if (!$art instanceof Personalization || !AttachToCart::isOwnedByCurrentVisitor($art) || !AttachToCart::isUsableInCart($art) || !is_scalar($rawQuantity) || !ctype_digit((string) $rawQuantity) || (int) $rawQuantity < 1) {
            wp_send_json_error(['message' => __('Arte ou quantidade inválida. Revise a personalização.', 'petshop-core')], 400);
        }
        $pack = PackCatalog::resolve($art->productId, isset($_POST['variation_id']) ? absint($_POST['variation_id']) : 0);
        if (!$pack instanceof \WC_Product_Variation) {
            wp_send_json_error(['message' => __('Escolha um pacote disponível.', 'petshop-core')], 400);
        }
        $observation = CartIntegration::sanitizeObservation($_POST[CartIntegration::OBSERVATION_FIELD] ?? null);
        if ($observation === null) {
            wp_send_json_error(['message' => CartIntegration::observationError()], 400);
        }
        $lock = 'petshop_pz_cart_' . hash('sha256', (SessionIdentity::hash() ?? '') . $publicId);
        if (!add_option($lock, time(), '', false)) {
            if ((int) get_option($lock) < time() - 120) {
                delete_option($lock);
            }
            wp_send_json_error(['message' => __('A inclusão está em andamento. Tente novamente.', 'petshop-core')], 409);
        }
        $error = '';
        try {
            $exists = false;
            foreach (WC()->cart->get_cart() as $item) {
                if (($item[CartIntegration::CART_KEY]['public_id'] ?? '') === $publicId) {
                    $exists = true;
                    break;
                }
            }
            if (!$exists) {
                $_REQUEST[EditorSurface::FIELD_NAME] = $publicId;
                $_REQUEST[CartIntegration::OBSERVATION_FIELD] = wp_slash($observation);
                $key = WC()->cart->add_to_cart($art->productId, (int) $rawQuantity, $pack->get_id(), $pack->get_variation_attributes());
                if (!$key || empty(WC()->cart->cart_contents[$key][CartIntegration::CART_KEY])) {
                    if ($key) {
                        WC()->cart->remove_cart_item($key);
                    }
                    throw new \RuntimeException('Cart binding failed.');
                }
                WC()->cart->calculate_totals();
                WC()->cart->set_session();
                WC()->session->save_data();
            }
        } catch (\Throwable) {
            $error = __('Não foi possível adicionar ao carrinho. Confira a quantidade e a disponibilidade do produto.', 'petshop-core');
        }
        delete_option($lock);
        if ($error !== '') {
            wp_send_json_error(['message' => $error], 400);
        }
        wp_send_json_success(['cartUrl' => wc_get_cart_url()]);
    }
}
