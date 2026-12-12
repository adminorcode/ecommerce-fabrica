<?php

defined('ABSPATH') || exit;
if (!defined('WP_CLI') || !WP_CLI) { throw new RuntimeException('Execute com WP-CLI.'); }

// Plan 046 server contract: Blocksy lightbox forced on, WooCommerce PhotoSwipe declared, theme script present.
$failures = [];

if (get_theme_mod('has_product_single_lightbox', 'no') !== 'yes') {
    $failures[] = 'O theme mod has_product_single_lightbox deve valer "yes" pelo filtro do tema.';
}
$saved = get_theme_mods()['has_product_single_lightbox'] ?? null;
set_theme_mod('has_product_single_lightbox', 'no');
if (get_theme_mod('has_product_single_lightbox', 'no') !== 'yes') {
    $failures[] = 'O valor salvo no Personalizar não pode desligar o lightbox.';
}
$saved === null ? remove_theme_mod('has_product_single_lightbox') : set_theme_mod('has_product_single_lightbox', $saved);

if (!current_theme_supports('wc-product-gallery-lightbox')) {
    $failures[] = 'O tema deve declarar wc-product-gallery-lightbox.';
}

$script = get_stylesheet_directory() . '/assets/js/product-lightbox.js';
if (!is_readable($script)) {
    $failures[] = 'Script assets/js/product-lightbox.js ausente no tema.';
}

$css = (string) file_get_contents(get_stylesheet_directory() . '/style.css');
if (!str_contains($css, '.woocommerce-product-gallery__trigger')) {
    $failures[] = 'style.css deve posicionar o gatilho do lightbox.';
}

if ($failures !== []) {
    WP_CLI::error("Gate 046 falhou:\n- " . implode("\n- ", $failures));
}

WP_CLI::success('Gate 046: lightbox ligado, PhotoSwipe declarado e script do tema presente.');
