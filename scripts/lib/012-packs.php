<?php

declare(strict_types=1);

defined('ABSPATH') || exit;

use Petshop\Core\Personalization\Infrastructure\ProductSettings;
use Petshop\Core\Personalization\WooCommerce\PackCatalog;

/**
 * Provisions the Plan 012 pack model: global attribute "Pacote" (pa_pacote) and one
 * variation per pack ("10 unidades", "20 unidades"…) on a personalizable product.
 *
 * Usage: $ensurePacks = require __DIR__ . '/lib/012-packs.php';
 *        $ids = $ensurePacks($productId, ['10' => '50.00', '20' => '80.00'], true);
 *
 * With $preserve = true, a product that already sells packs is left untouched; its
 * current pack variations are returned. Returns [units => variation id].
 *
 * @return Closure(int, array<string, string>, bool): array<string, int>
 */
return static function (int $productId, array $prices, bool $preserve = true): array {
    $taxonomy = PackCatalog::ATTRIBUTE;
    $unitsOf = static function (WC_Product_Variation $variation) use ($taxonomy): string {
        return (string) (int) $variation->get_attribute($taxonomy);
    };

    $product = wc_get_product($productId);
    if (!$product instanceof WC_Product) {
        throw new RuntimeException('Produto inexistente para pacotes: ' . $productId);
    }
    add_post_meta($productId, ProductSettings::META_OBSERVATION_HINT, ProductSettings::defaultObservationHint(), true);

    if ($preserve && $product instanceof WC_Product_Variable && PackCatalog::packs($product) !== []) {
        $ids = [];
        foreach ($product->get_children() as $childId) {
            $variation = wc_get_product($childId);
            if ($variation instanceof WC_Product_Variation) {
                $ids[$unitsOf($variation)] = $variation->get_id();
            }
        }

        return $ids;
    }

    $attributeId = wc_attribute_taxonomy_id_by_name($taxonomy);
    if ($attributeId === 0) {
        $created = wc_create_attribute(['name' => 'Pacote', 'slug' => 'pacote', 'type' => 'select', 'order_by' => 'menu_order', 'has_archives' => false]);
        if (is_wp_error($created)) {
            throw new RuntimeException('Falha ao criar o atributo Pacote: ' . $created->get_error_message());
        }
        $attributeId = (int) $created;
    }
    if (!taxonomy_exists($taxonomy)) {
        register_taxonomy($taxonomy, ['product', 'product_variation'], ['hierarchical' => false, 'show_ui' => false, 'query_var' => true, 'rewrite' => false]);
    }

    $slugs = [];
    foreach (array_keys($prices) as $units) {
        $slug = $units . '-unidades';
        $term = get_term_by('slug', $slug, $taxonomy);
        if (!$term instanceof WP_Term) {
            $inserted = wp_insert_term($units . ' unidades', $taxonomy, ['slug' => $slug]);
            if (is_wp_error($inserted)) {
                throw new RuntimeException('Falha ao criar o pacote ' . $units . ': ' . $inserted->get_error_message());
            }
            $term = get_term((int) $inserted['term_id'], $taxonomy);
        }
        $slugs[(string) $units] = $term;
    }

    if (!$product instanceof WC_Product_Variable) {
        wp_set_object_terms($productId, 'variable', 'product_type');
        wc_delete_product_transients($productId);
        $product = new WC_Product_Variable($productId);
    }
    $termIds = array_map(static fn (WP_Term $term): int => (int) $term->term_id, array_values($slugs));
    $attribute = new WC_Product_Attribute();
    $attribute->set_id($attributeId);
    $attribute->set_name($taxonomy);
    $attribute->set_options($termIds);
    $attribute->set_visible(true);
    $attribute->set_variation(true);
    $attributes = $product->get_attributes();
    $attributes[$taxonomy] = $attribute;
    $product->set_attributes($attributes);
    $product->save();
    wp_set_object_terms($productId, $termIds, $taxonomy);

    $existing = [];
    foreach ($product->get_children() as $childId) {
        $variation = wc_get_product($childId);
        if ($variation instanceof WC_Product_Variation) {
            $existing[$unitsOf($variation)] = $variation;
        }
    }

    $ids = [];
    foreach ($prices as $units => $price) {
        $units = (string) $units;
        $variation = $existing[$units] ?? new WC_Product_Variation();
        $variation->set_parent_id($productId);
        $variation->set_attributes([$taxonomy => $slugs[$units]->slug]);
        $variation->set_regular_price($price);
        $variation->set_status('publish');
        $variation->set_manage_stock(false);
        $variation->set_stock_status('instock');
        if ($variation->get_sku('edit') === '' && $product->get_sku('edit') !== '') {
            try {
                $variation->set_sku($product->get_sku('edit') . '-' . $units . 'UN');
            } catch (WC_Data_Exception $exception) {
                // A colliding SKU is left empty; the merchant can fill it in the variation.
            }
        }
        $ids[$units] = (int) $variation->save();
    }

    WC_Product_Variable::sync($productId);
    wc_delete_product_transients($productId);

    return $ids;
};
