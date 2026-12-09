<?php

declare(strict_types=1);
defined('ABSPATH') || exit;
if (!defined('WP_CLI') || !WP_CLI) { throw new RuntimeException('Execute com WP-CLI.'); }

use Petshop\Core\Personalization\Infrastructure\ProductSettings;

/*
 * Plan 045 fixture: a QA bandana with 2 procedural photos (striped piece + cutout),
 * a QA sticker without photos, a QA product for the wp-admin panel and a QA admin.
 * Everything is tagged with _petshop_045_qa and reused between runs.
 */
$ensurePacks = require __DIR__ . '/lib/012-packs.php';
$render = require __DIR__ . '/lib/012-bandana-artwork.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

$media = static function (string $name, string $mime, string $binary, string $alt): int {
    $hash = hash('sha256', $binary);
    $ids = get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'fields' => 'ids', 'posts_per_page' => 1, 'meta_key' => '_petshop_045_qa', 'meta_value' => $name . '-' . $hash]);
    $existing = $ids !== [] ? get_attached_file((int) $ids[0]) : false;
    if (is_string($existing) && is_file($existing) && hash_file('sha256', $existing) === $hash) {
        update_post_meta((int) $ids[0], '_wp_attachment_image_alt', $alt);
        return (int) $ids[0];
    }
    $upload = wp_upload_bits('qa045-' . $name . ($mime === 'image/png' ? '.png' : '.jpg'), null, $binary);
    if (!empty($upload['error'])) { throw new RuntimeException('Falha ao gerar mídia QA 045.'); }
    $id = wp_insert_attachment(['post_mime_type' => $mime, 'post_title' => 'Teste 045 — ' . $name, 'post_status' => 'inherit'], $upload['file']);
    if (is_wp_error($id) || $id <= 0) { throw new RuntimeException('Falha ao cadastrar mídia QA 045.'); }
    wp_update_attachment_metadata($id, wp_generate_attachment_metadata($id, $upload['file']));
    update_post_meta($id, '_petshop_045_qa', $name . '-' . $hash);
    update_post_meta($id, '_wp_attachment_image_alt', $alt);
    return (int) $id;
};
$png = static function (GdImage $image): string { ob_start(); imagepng($image); $binary = (string) ob_get_clean(); imagedestroy($image); return $binary; };
$jpeg = static function (GdImage $image): string { ob_start(); imagejpeg($image, null, 92); $binary = (string) ob_get_clean(); imagedestroy($image); return $binary; };

// Photo of a "pet" wearing a red/blue striped piece; the cutout is the same triangle, opaque on transparent.
$photo = static function (array $triangle, int $variant) use ($media, $jpeg, $png): array {
    [$width, $height] = [900, 700];
    $image = imagecreatetruecolor($width, $height);
    for ($y = 0; $y < $height; $y++) {
        imageline($image, 0, $y, $width - 1, $y, imagecolorallocate($image, 236 - (int) ($y / 20), 226 - (int) ($y / 25), 210 - $variant * 20));
    }
    imagefilledellipse($image, 450, 260, 420, 360, imagecolorallocate($image, 168, 112, 60));
    imagefilledellipse($image, 450, 560, 520, 300, imagecolorallocate($image, 150, 98, 52));
    $piece = imagecreatetruecolor($width, $height);
    for ($x = -$height; $x < $width; $x += 24) {
        imagefilledpolygon($piece, [$x, 0, $x + 12, 0, $x + 12 + $height, $height, $x + $height, $height], imagecolorallocate($piece, 255, 0, 0));
        imagefilledpolygon($piece, [$x + 12, 0, $x + 24, 0, $x + 24 + $height, $height, $x + 12 + $height, $height], imagecolorallocate($piece, 0, 0, 255));
    }
    $mask = imagecreatetruecolor($width, $height);
    imagealphablending($mask, false); imagesavealpha($mask, true);
    imagefill($mask, 0, 0, imagecolorallocatealpha($mask, 0, 0, 0, 127));
    imagefilledpolygon($mask, $triangle, imagecolorallocatealpha($mask, 0, 0, 0, 0));
    for ($y = 0; $y < $height; $y++) {
        for ($x = 0; $x < $width; $x++) {
            if (((imagecolorat($mask, $x, $y) >> 24) & 0x7F) === 0) {
                imagesetpixel($image, $x, $y, imagecolorat($piece, $x, $y));
            }
        }
    }
    imagedestroy($piece);
    $points = [];
    foreach ([[0, 1], [2, 3], [4, 5]] as [$xi, $yi]) {
        $points[] = [round($triangle[$xi] / $width * 100, 2), round($triangle[$yi] / $height * 100, 2)];
    }
    $alt = 'Pet de teste 045 usando a bandana, foto ' . $variant;
    return [
        'photoId' => $media('foto-' . $variant, 'image/jpeg', $jpeg($image), $alt),
        'cutoutId' => $media('recorte-' . $variant, 'image/png', $png($mask), ''),
        'points' => $points,
        'triangle' => $triangle,
        'alt' => $alt,
    ];
};
$photos = [
    $photo([240, 300, 660, 300, 450, 600], 1),
    $photo([200, 260, 690, 330, 420, 640], 2),
];

$fixture = ['products' => []];
$sample = ProductSettings::forProduct(wc_get_product_id_by_sku('PLAN012-ADESIVO'));
foreach (['bandana' => [274.7, 137.4, 150, 3], 'adesivo' => [100, 100, 300, 0], 'admin' => [274.7, 137.4, 150, 0]] as $kind => [$widthMm, $heightMm, $dpi, $bleed]) {
    $sku = 'QA045-' . strtoupper($kind);
    $id = wc_get_product_id_by_sku($sku);
    $product = $id > 0 ? wc_get_product($id) : new WC_Product_Variable();
    if ($id > 0 && $product->get_meta('_petshop_045_qa') !== 'yes') { throw new RuntimeException('Colisão com produto não gerenciado.'); }
    $product->set_name('Teste prévia em foto 045 — ' . $kind); $product->set_sku($sku); $product->set_catalog_visibility('hidden'); $product->set_status('publish');
    $product->set_stock_status('instock'); $product->set_manage_stock(false); $product->update_meta_data('_petshop_045_qa', 'yes');
    $product->save(); $id = $product->get_id();
    $mockupId = $sample->mockupId; $maskId = $sample->maskId;
    if ($kind !== 'adesivo') {
        $artwork = $render($widthMm, $heightMm, $bleed);
        $mockupId = $media('mockup-' . $kind, 'image/png', $png($artwork['mockup']), '');
        $maskId = $media('mascara-' . $kind, 'image/png', $png($artwork['mask']), '');
    }
    foreach ([ProductSettings::META_ENABLED => 'yes', ProductSettings::META_ALLOW_TEXT => 'yes', ProductSettings::META_ALLOW_IMAGE => 'yes', ProductSettings::META_WIDTH_MM => (string) $widthMm, ProductSettings::META_HEIGHT_MM => (string) $heightMm, ProductSettings::META_DPI => (string) $dpi, ProductSettings::META_BLEED_MM => (string) $bleed, ProductSettings::META_MOCKUP_ID => (string) $mockupId, ProductSettings::META_MASK_ID => (string) $maskId] as $key => $value) {
        update_post_meta($id, $key, $value);
    }
    delete_post_meta($id, ProductSettings::META_PREVIEW_PHOTOS);
    if ($kind === 'bandana') {
        update_post_meta($id, ProductSettings::META_PREVIEW_PHOTOS, wp_json_encode(array_map(static fn (array $item): array => ['photoId' => $item['photoId'], 'cutoutId' => $item['cutoutId'], 'points' => $item['points']], $photos)));
    }
    $packs = $ensurePacks($id, ['10' => '1.00', '20' => '1.80'], false);
    $fixture['products'][$kind] = ['id' => $id, 'packs' => $packs, 'editor' => home_url('/personalize/editor/' . $id . '/'), 'edit' => admin_url('post.php?post=' . $id . '&action=edit')];
}
$fixture['photos'] = array_map(static function (array $item): array {
    return ['photoId' => $item['photoId'], 'cutoutId' => $item['cutoutId'], 'points' => $item['points'], 'triangle' => $item['triangle'], 'alt' => $item['alt'], 'url' => (string) wp_get_attachment_url($item['photoId']), 'cutoutUrl' => (string) wp_get_attachment_url($item['cutoutId'])];
}, $photos);
// Invalid cutout for the panel warning: a PNG of the right size without transparency.
$opaque = imagecreatetruecolor(900, 700); imagefill($opaque, 0, 0, imagecolorallocate($opaque, 0, 0, 0));
$fixture['opaqueCutoutId'] = $media('recorte-opaco', 'image/png', $png($opaque), '');

$login = 'qa045_admin';
$user = get_user_by('login', $login);
if ($user instanceof WP_User && get_user_meta($user->ID, '_petshop_045_qa', true) !== 'yes') { throw new RuntimeException('Colisão com usuário não gerenciado.'); }
$password = wp_generate_password(24, true, false);
$userId = wp_insert_user(['ID' => $user instanceof WP_User ? $user->ID : 0, 'user_login' => $login, 'user_pass' => $password, 'user_email' => 'qa045-admin@example.invalid', 'role' => 'shop_manager']);
if (is_wp_error($userId)) { throw new RuntimeException($userId->get_error_message()); }
wp_set_password($password, $userId);
update_user_meta($userId, '_petshop_045_qa', 'yes');
$fixture['admin'] = ['login' => $login, 'password' => $password, 'id' => $userId];
echo wp_json_encode($fixture);
