<?php

declare(strict_types=1);

namespace Petshop\Core\Personalization\WooCommerce;

defined('ABSPATH') || exit;

/**
 * Personalized products are sold by pack: each WooCommerce variation is one
 * "units × price" offer (attribute Pacote). Prices, stock and SKU stay native.
 */
final class PackCatalog
{
    public const ATTRIBUTE = 'pa_pacote';

    public static function isPackProduct(\WC_Product $product): bool
    {
        return $product instanceof \WC_Product_Variable && $product->get_status() === 'publish' && self::packs($product) !== [];
    }

    /**
     * Purchasable, in-stock variations in menu order.
     *
     * @return list<array{id: int, label: string, price: float, min: int, max: int}>
     */
    public static function packs(\WC_Product_Variable $product): array
    {
        $packs = [];
        foreach ($product->get_children() as $childId) {
            $variation = wc_get_product($childId);
            if (!$variation instanceof \WC_Product_Variation || !self::isOffered($variation)) {
                continue;
            }
            $max = $variation->get_max_purchase_quantity();
            $packs[] = [
                'id' => $variation->get_id(),
                'label' => self::label($variation),
                'price' => (float) wc_get_price_to_display($variation),
                'min' => max(1, (int) $variation->get_min_purchase_quantity()),
                'max' => $variation->is_sold_individually() ? 1 : ($max > 0 ? (int) $max : 0),
            ];
        }

        return $packs;
    }

    /** Returns the variation only when it belongs to the product and can be sold now. */
    public static function resolve(int $productId, int $variationId): ?\WC_Product_Variation
    {
        $variation = $variationId > 0 ? wc_get_product($variationId) : null;
        if (!$variation instanceof \WC_Product_Variation || $variation->get_parent_id() !== $productId || !self::isOffered($variation)) {
            return null;
        }

        return $variation;
    }

    public static function label(\WC_Product_Variation $variation): string
    {
        $label = wc_get_formatted_variation($variation, true, false, false);

        return $label !== '' ? wp_strip_all_tags($label) : $variation->get_name();
    }

    private static function isOffered(\WC_Product_Variation $variation): bool
    {
        return $variation->get_status() === 'publish' && $variation->is_purchasable() && $variation->is_in_stock();
    }
}
