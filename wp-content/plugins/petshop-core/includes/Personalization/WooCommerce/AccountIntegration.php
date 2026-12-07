<?php

declare(strict_types=1);

namespace Petshop\Core\Personalization\WooCommerce;

use Petshop\Core\Personalization\Application\SnapshotOrderItem;
use Petshop\Core\Personalization\Domain\Personalization;
use Petshop\Core\Personalization\Http\DownloadController;
use Petshop\Core\Personalization\Infrastructure\PersonalizationRepository;

defined('ABSPATH') || exit;

/**
 * Buyer-facing preview and functional status on order details and e-mails.
 *
 * Only the preview is exposed: original and production files stay internal.
 */
final class AccountIntegration
{
    public static function bootstrap(): void
    {
        add_action('woocommerce_order_item_meta_end', [self::class, 'renderOrderItemDetails'], 10, 4);
        add_action('woocommerce_after_order_itemmeta', [self::class, 'renderAdminObservation'], 10, 3);
    }

    public static function renderOrderItemDetails(mixed $itemId, mixed $item, mixed $order, bool $plainText = false): void
    {
        if (!$item instanceof \WC_Order_Item_Product || !$order instanceof \WC_Order) {
            return;
        }

        $publicId = (string) $item->get_meta(SnapshotOrderItem::META_PUBLIC_ID, true);
        if (!PersonalizationRepository::isPublicId($publicId)) {
            return;
        }

        $personalization = PersonalizationRepository::findByPublicId($publicId);
        if (!$personalization instanceof Personalization) {
            return;
        }

        $summary = $personalization->textSummary;
        $statusLabel = $personalization->status->label();
        $observation = (string) $item->get_meta(SnapshotOrderItem::META_OBSERVATION, true);

        if ($plainText) {
            echo "\n" . esc_html(sprintf(
                /* translators: 1: art summary, 2: production status */
                __('Personalização: %1$s — situação: %2$s', 'petshop-core'),
                $summary,
                $statusLabel
            )) . "\n";
            if ($observation !== '') {
                /* translators: %s: buyer observation with sizes */
                echo esc_html(sprintf(__('Tamanhos e observações: %s', 'petshop-core'), $observation)) . "\n";
            }

            return;
        }

        $isEmail = did_action('woocommerce_email_header') > 0;
        $receivedKey = isset($_GET['key']) && is_string($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : '';
        $isImmediateConfirmation = function_exists('is_order_received_page') && is_order_received_page()
            && $receivedKey !== '' && hash_equals((string) $order->get_order_key(), $receivedKey);
        $previewUrl = DownloadController::previewUrl(
            $personalization->publicId,
            $isEmail || $isImmediateConfirmation ? (string) $order->get_order_key() : ''
        );

        echo '<div class="petshop-personalization-order-item">';
        echo '<img src="' . esc_url($previewUrl) . '" alt="' . esc_attr__('Prévia da personalização', 'petshop-core')
            . '" width="120" style="max-width:120px;height:auto;display:block;margin:8px 0">';
        echo '<p style="margin:0"><strong>' . esc_html__('Personalização:', 'petshop-core') . '</strong> ' . esc_html($summary) . '</p>';
        echo '<p style="margin:0"><strong>' . esc_html__('Situação da produção:', 'petshop-core') . '</strong> ' . esc_html($statusLabel) . '</p>';
        if ($observation !== '') {
            echo '<p style="margin:0"><strong>' . esc_html__('Tamanhos e observações:', 'petshop-core') . '</strong> ' . nl2br(esc_html($observation)) . '</p>';
        }
        echo '</div>';
    }

    public static function renderAdminObservation(mixed $itemId, mixed $item, mixed $product): void
    {
        if (!$item instanceof \WC_Order_Item_Product) {
            return;
        }
        $observation = (string) $item->get_meta(SnapshotOrderItem::META_OBSERVATION, true);
        if ($observation === '') {
            return;
        }
        echo '<p class="petshop-personalization-observation"><strong>' . esc_html__('Tamanhos e observações:', 'petshop-core') . '</strong><br>'
            . nl2br(esc_html($observation)) . '</p>';
    }
}
