<?php

declare(strict_types=1);

defined('ABSPATH') || exit;
if (!defined('WP_CLI') || !WP_CLI) {
    throw new RuntimeException('Execute com WP-CLI.');
}

use Petshop\Core\Personalization\Infrastructure\ProductSettings;

// Procedural flat mockups, not product photography. Only untouched, managed
// sample media may be replaced. Never touch a merchant-edited image or mask.
$attachment = static function (string $key, string $name, string $binary): int {
    $ids = get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'fields' => 'ids', 'posts_per_page' => 1, 'meta_key' => '_petshop_012_editor_visual', 'meta_value' => $key]);
    if ($ids !== []) {
        return (int) $ids[0];
    }
    $upload = wp_upload_bits($key . '.png', null, $binary);
    if (!empty($upload['error'])) {
        throw new RuntimeException((string) $upload['error']);
    }
    $id = wp_insert_attachment(['post_mime_type' => 'image/png', 'post_title' => $name, 'post_status' => 'inherit'], $upload['file']);
    if (is_wp_error($id)) {
        throw new RuntimeException('Falha ao cadastrar mídia de amostra.');
    }
    require_once ABSPATH . 'wp-admin/includes/image.php';
    wp_update_attachment_metadata($id, wp_generate_attachment_metadata($id, $upload['file']));
    update_post_meta($id, '_wp_attachment_image_alt', $name);
    update_post_meta($id, '_petshop_012_editor_visual', $key);
    return $id;
};
$png = static function (GdImage $image): string {
    ob_start(); imagepng($image); $binary = (string) ob_get_clean(); imagedestroy($image); return $binary;
};
$results = [];
// Launch covers bandana and sticker only: the lace and tag samples stay out of the editor.
foreach (['PLAN012-LACO', 'PLAN012-READY'] as $sku) {
    $id = wc_get_product_id_by_sku($sku);
    if ($id > 0 && get_post_meta($id, ProductSettings::META_ENABLED, true) === 'yes') {
        update_post_meta($id, ProductSettings::META_ENABLED, 'no');
        $results[$sku] = 'personalization-disabled';
    }
}
$ensurePacks = require __DIR__ . '/lib/012-packs.php';
foreach (['BANDANA' => [23, 103, 106], 'ADESIVO' => [70, 70, 70]] as $kind => $rgb) {
    $id = wc_get_product_id_by_sku('PLAN012-' . $kind);
    if ($id <= 0) { continue; }
    $ensurePacks($id, ['10' => '50.00', '20' => '80.00'], true);
    $settings = ProductSettings::forProduct($id);
    $oldKey = '012-' . strtolower($kind) . '-mockup';
    $current = (string) get_post_meta($settings->mockupId, '_petshop_012_fixture', true);
    if ($current !== $oldKey) { $results[$kind] = 'preserved'; continue; }
    $old = imagecreatetruecolor(600, 600);
    imagefill($old, 0, 0, imagecolorallocate($old, ...$rgb));
    imagestring($old, 5, 180, 290, $oldKey, imagecolorallocate($old, 255, 255, 255));
    $oldPath = get_attached_file($settings->mockupId);
    if (!is_string($oldPath) || !is_file($oldPath) || hash_file('sha256', $oldPath) !== hash('sha256', $png($old))) {
        $results[$kind] = 'merchant-media-preserved'; continue;
    }
    $image = imagecreatetruecolor(720, 720);
    imagefill($image, 0, 0, imagecolorallocate($image, 250, 250, 248));
    imageantialias($image, true);
    $area = 720 * .76 * $settings->widthMm / ($settings->widthMm + 2 * $settings->bleedMm);
    $start = (int) round((720 - $area) / 2); $end = 720 - $start;
    $shadow = imagecolorallocate($image, 217, 222, 220); $white = imagecolorallocate($image, 252, 252, 250); $seam = imagecolorallocate($image, 201, 209, 207);
    $mask = imagecreatetruecolor(720, 720); imagealphablending($mask, false); imagesavealpha($mask, true);
    imagefill($mask, 0, 0, imagecolorallocatealpha($mask, 0, 0, 0, 127)); $opaque = imagecolorallocatealpha($mask, 255, 255, 255, 0);
    if ($kind === 'BANDANA') {
        imagefilledpolygon($image, [$start + 4, $start + 6, $end + 4, $start + 6, 364, $end + 6], $shadow);
        imagefilledpolygon($image, [$start, $start, $end, $start, 360, $end], $white);
        imagepolygon($image, [$start + 12, $start + 10, $end - 12, $start + 10, 360, $end - 16], $seam);
        imagefilledpolygon($mask, [0, 0, 719, 0, 360, 719], $opaque);
    } else {
        imagefilledellipse($image, 364, 366, (int) $area, (int) $area, $shadow);
        imagefilledellipse($image, 360, 360, (int) $area, (int) $area, $white);
        imageellipse($image, 360, 360, (int) $area, (int) $area, $seam);
        imagefilledellipse($mask, 360, 360, 720, 720, $opaque);
    }
    $mockup = $attachment('012-' . strtolower($kind) . '-flat-v2', $kind === 'BANDANA' ? 'Mockup plano de bandana branca triangular' : 'Mockup plano de adesivo branco circular', $png($image));
    $maskId = $attachment('012-' . strtolower($kind) . '-mask-v2', $kind === 'BANDANA' ? 'Máscara triangular da bandana' : 'Máscara circular do adesivo', $png($mask));
    update_post_meta($id, ProductSettings::META_MOCKUP_ID, $mockup);
    if ($settings->maskId <= 0) { update_post_meta($id, ProductSettings::META_MASK_ID, $maskId); }
    $product = wc_get_product($id);
    if ($product->get_image_id() === $settings->mockupId) { $product->set_image_id($mockup); }
    if ($product->get_weight() === '') { $product->set_weight('0.1'); }
    if ($product->get_length() === '') { $product->set_length('30'); }
    if ($product->get_width() === '') { $product->set_width('30'); }
    if ($product->get_height() === '') { $product->set_height('1'); }
    $product->save(); $results[$kind] = 'flat-mockup-provisioned';
}
WP_CLI::log(wp_json_encode($results));
