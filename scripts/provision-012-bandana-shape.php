<?php

declare(strict_types=1);

defined('ABSPATH') || exit;
if (!defined('WP_CLI') || !WP_CLI) { throw new RuntimeException('Execute com WP-CLI.'); }

use Petshop\Core\Personalization\Infrastructure\ProductSettings;

// M confirmed by the merchant. Keep old attachments and order snapshots intact.
// Only upgrade the exact managed sample, never arbitrary bandana products.
$productId = wc_get_product_id_by_sku('PLAN012-BANDANA');
if ($productId <= 0) { WP_CLI::log('Bandana de amostra ausente; nenhuma alteração.'); return; }
(require __DIR__ . '/lib/012-packs.php')($productId, ['10' => '50.00', '20' => '80.00'], true);
$settings = ProductSettings::forProduct($productId);
$visualKey = (string) get_post_meta($settings->mockupId, '_petshop_012_editor_visual', true);
$maskKey = (string) get_post_meta($settings->maskId, '_petshop_012_editor_visual', true);
$newMockupKey = '012-bandana-m-flat-v3'; $newMaskKey = '012-bandana-m-mask-v3';
if ($visualKey === $newMockupKey && $maskKey === $newMaskKey) { WP_CLI::log('Bandana M já provisionada; edições posteriores preservadas.'); return; }
$oldDimensions = $settings->widthMm === 280.0 && $settings->heightMm === 280.0;
$newDimensions = $settings->widthMm === 274.7 && $settings->heightMm === 137.4;
if ((!$oldDimensions && !$newDimensions) || $settings->dpi !== 150) { WP_CLI::log('Medidas editadas pelo lojista; preservadas.'); return; }
$png = static function (GdImage $image): string { ob_start(); imagepng($image); $binary = (string) ob_get_clean(); imagedestroy($image); return $binary; };
$transparent = static function (int $width, int $height): GdImage {
    $image = imagecreatetruecolor($width, $height); imagealphablending($image, false); imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127)); return $image;
};
$matches = static function (int $id, string $binary): bool {
    $path = get_attached_file($id);
    return is_string($path) && is_file($path) && hash_file('sha256', $path) === hash('sha256', $binary);
};
if ($visualKey === '012-bandana-flat-v2' && $maskKey === '012-bandana-mask-v2') {
    // Rebuild the original managed v2 bytes; a media edit must prevent upgrade.
    $old = imagecreatetruecolor(720, 720); imagefill($old, 0, 0, imagecolorallocate($old, 250, 250, 248)); imageantialias($old, true);
    $area = 720 * .76 * $settings->widthMm / ($settings->widthMm + 2 * $settings->bleedMm);
    $start = (int) round((720 - $area) / 2); $end = 720 - $start;
    imagefilledpolygon($old, [$start + 4, $start + 6, $end + 4, $start + 6, 364, $end + 6], imagecolorallocate($old, 217, 222, 220));
    imagefilledpolygon($old, [$start, $start, $end, $start, 360, $end], imagecolorallocate($old, 252, 252, 250));
    imagepolygon($old, [$start + 12, $start + 10, $end - 12, $start + 10, 360, $end - 16], imagecolorallocate($old, 201, 209, 207));
    $oldMask = $transparent(720, 720); imagefilledpolygon($oldMask, [0, 0, 719, 0, 360, 719], imagecolorallocatealpha($oldMask, 255, 255, 255, 0));
    if (!$matches($settings->mockupId, $png($old)) || !$matches($settings->maskId, $png($oldMask))) { WP_CLI::log('Mídia editada pelo lojista; preservada.'); return; }
} elseif (get_post_meta($settings->mockupId, '_petshop_012_fixture', true) === '012-bandana-mockup' && $settings->maskId === 0) {
    $old = imagecreatetruecolor(600, 600); imagefill($old, 0, 0, imagecolorallocate($old, 23, 103, 106));
    imagestring($old, 5, 180, 290, '012-bandana-mockup', imagecolorallocate($old, 255, 255, 255));
    if (!$matches($settings->mockupId, $png($old))) { WP_CLI::log('Mídia técnica editada pelo lojista; preservada.'); return; }
} else { WP_CLI::log('Mockup ou máscara próprios do lojista; preservados.'); return; }

$widthMm = 274.7; $heightMm = 137.4; $bleed = $settings->bleedMm;
$render = require __DIR__ . '/lib/012-bandana-artwork.php'; $artwork = $render($widthMm, $heightMm, $bleed);
$attachment = static function (string $key, string $title, string $binary): int {
    $ids = get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'fields' => 'ids', 'posts_per_page' => 1, 'meta_key' => '_petshop_012_editor_visual', 'meta_value' => $key]);
    if ($ids !== []) {
        $path = get_attached_file((int) $ids[0]);
        if (!is_string($path) || !is_file($path) || hash_file('sha256', $path) !== hash('sha256', $binary)) { throw new RuntimeException('Mídia M existente foi editada; atualização cancelada.'); }
        return (int) $ids[0];
    }
    $upload = wp_upload_bits($key . '.png', null, $binary);
    if (!empty($upload['error'])) { throw new RuntimeException((string) $upload['error']); }
    $id = wp_insert_attachment(['post_mime_type' => 'image/png', 'post_title' => $title, 'post_status' => 'inherit'], $upload['file']);
    if (is_wp_error($id) || $id <= 0) { throw new RuntimeException('Falha ao cadastrar mídia da bandana M.'); }
    require_once ABSPATH . 'wp-admin/includes/image.php';
    wp_update_attachment_metadata($id, wp_generate_attachment_metadata($id, $upload['file']));
    update_post_meta($id, '_wp_attachment_image_alt', $title); update_post_meta($id, '_petshop_012_editor_visual', $key);
    return (int) $id;
};
$mockupId = $attachment($newMockupKey, 'Bandana M triangular — base de 27,47 cm e altura de 13,74 cm', $png($artwork['mockup']));
$maskId = $attachment($newMaskKey, 'Máscara da bandana M — base superior e ponta central inferior', $png($artwork['mask']));
$product = wc_get_product($productId);
foreach ([ProductSettings::META_WIDTH_MM => (string) $widthMm, ProductSettings::META_HEIGHT_MM => (string) $heightMm, ProductSettings::META_MOCKUP_ID => $mockupId, ProductSettings::META_MASK_ID => $maskId] as $key => $value) { $product->update_meta_data($key, $value); }
if ($product->get_image_id() === $settings->mockupId) { $product->set_image_id($mockupId); }
$product->save();
WP_CLI::success('Bandana M atualizada: 274,7 × 137,4 mm; máscara e mockup novos, mídia antiga preservada.');
