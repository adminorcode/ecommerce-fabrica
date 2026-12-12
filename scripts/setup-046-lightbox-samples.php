<?php

defined('ABSPATH') || exit;
if (!defined('WP_CLI') || !WP_CLI) { throw new RuntimeException('Execute com WP-CLI.'); }

// Plan 046: picks the products the browser gate opens. Prints JSON only.
$fullUrl = static fn (int $id): string => (string) wp_get_attachment_image_url($id, 'full');
$gallery = $single = $variable = $placeholder = null;

foreach (wc_get_products(['status' => 'publish', 'limit' => -1, 'orderby' => 'ID', 'order' => 'ASC']) as $product) {
    $images = array_values(array_filter(array_merge([(int) $product->get_image_id()], array_map('intval', $product->get_gallery_image_ids()))));
    $entry = ['id' => $product->get_id(), 'url' => get_permalink($product->get_id()), 'images' => array_map($fullUrl, $images)];

    if ($gallery === null && count($images) >= 2) {
        $gallery = $entry;
    }
    if ($single === null && count($images) === 1 && $product->is_type('simple')) {
        $single = $entry;
    }
    if ($placeholder === null && $images === []) {
        $placeholder = $entry;
    }
    if ($variable === null && $product->is_type('variable')) {
        foreach ($product->get_children() as $childId) {
            $variation = wc_get_product($childId);
            if (!$variation instanceof WC_Product_Variation || !$variation->is_in_stock()) {
                continue;
            }
            $imageId = (int) $variation->get_image_id();
            if ($imageId > 0 && $imageId !== (int) $product->get_image_id()) {
                $entry['attributes'] = $variation->get_variation_attributes();
                $entry['variationImage'] = $fullUrl($imageId);
                $variable = $entry;
                break;
            }
        }
    }
}

foreach (['gallery' => $gallery, 'single' => $single, 'variable' => $variable, 'placeholder' => $placeholder] as $key => $value) {
    if ($value === null) {
        WP_CLI::error("Nenhum produto publicado serve de amostra '{$key}' para o gate 046.");
    }
}

echo wp_json_encode(compact('gallery', 'single', 'variable', 'placeholder'), JSON_UNESCAPED_SLASHES);
