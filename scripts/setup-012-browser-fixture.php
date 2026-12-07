<?php

declare(strict_types=1);
defined('ABSPATH') || exit;
if (!defined('WP_CLI') || !WP_CLI) { throw new RuntimeException('Execute com WP-CLI.'); }
use Petshop\Core\Personalization\Infrastructure\ProductSettings;

$ensurePacks = require __DIR__ . '/lib/012-packs.php';
$fixture = ['products' => []];
$qaMedia = static function (string $kind, GdImage $image): int {
    ob_start(); imagepng($image); $binary = (string) ob_get_clean(); imagedestroy($image); $hash = hash('sha256', $binary);
    $ids = get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'fields' => 'ids', 'posts_per_page' => 1, 'meta_key' => '_petshop_012_qa_visual', 'meta_value' => $kind . '-' . $hash]);
    $existing = $ids !== [] ? get_attached_file((int) $ids[0]) : false;
    if (is_string($existing) && is_file($existing) && hash_file('sha256', $existing) === $hash) { return (int) $ids[0]; }
    $upload = wp_upload_bits('qa012-bandana-' . $kind . '.png', null, $binary);
    if (!empty($upload['error'])) { throw new RuntimeException('Falha ao gerar mídia QA.'); }
    $id = wp_insert_attachment(['post_mime_type' => 'image/png', 'post_title' => 'Teste 012 — bandana M ' . $kind, 'post_status' => 'inherit'], $upload['file']);
    if (is_wp_error($id) || $id <= 0) { throw new RuntimeException('Falha ao cadastrar mídia QA.'); }
    require_once ABSPATH . 'wp-admin/includes/image.php'; wp_update_attachment_metadata($id, wp_generate_attachment_metadata($id, $upload['file']));
    update_post_meta($id, '_petshop_012_qa_visual', $kind . '-' . $hash); update_post_meta($id, '_wp_attachment_image_alt', 'Bandana M — mídia de teste ' . $kind); return (int) $id;
};
foreach (['bandana' => [274.7, 137.4, 150, 3], 'adesivo' => [100, 100, 300, 0]] as $kind => [$widthMm, $heightMm, $dpi, $bleed]) {
    $sku = 'QA012-EDITOR-' . strtoupper($kind); $id = wc_get_product_id_by_sku($sku);
    $p = $id > 0 ? wc_get_product($id) : new WC_Product_Variable();
    if ($id > 0 && $p->get_meta('_petshop_012_qa') !== 'yes') { throw new RuntimeException('Colisão com produto não gerenciado.'); }
    $p->set_name('Teste editor 012 — ' . $kind); $p->set_sku($sku); $p->set_catalog_visibility('hidden'); $p->set_status('publish');
    $p->set_stock_status('instock'); $p->set_manage_stock(false); $p->set_weight('0.1'); $p->set_length('30'); $p->set_width('30'); $p->set_height('1'); $p->update_meta_data('_petshop_012_qa', 'yes');
    $p->save(); $id = $p->get_id();
    $sampleId = wc_get_product_id_by_sku('PLAN012-' . strtoupper($kind)); $sample = ProductSettings::forProduct($sampleId);
    $mockupId = $sample->mockupId; $maskId = $sample->maskId;
    if ($kind === 'bandana') { $render = require __DIR__ . '/lib/012-bandana-artwork.php'; $artwork = $render($widthMm, $heightMm, $bleed); $mockupId = $qaMedia('mockup', $artwork['mockup']); $maskId = $qaMedia('mask', $artwork['mask']); }
    foreach ([ProductSettings::META_ENABLED => 'yes', ProductSettings::META_ALLOW_TEXT => 'yes', ProductSettings::META_ALLOW_IMAGE => 'yes', ProductSettings::META_WIDTH_MM => (string) $widthMm, ProductSettings::META_HEIGHT_MM => (string) $heightMm, ProductSettings::META_DPI => (string) $dpi, ProductSettings::META_BLEED_MM => (string) $bleed, ProductSettings::META_SAFE_MARGIN_MM => '5', ProductSettings::META_MOCKUP_ID => (string) $mockupId, ProductSettings::META_MASK_ID => (string) $maskId] as $key => $value) { update_post_meta($id, $key, $value); }
    // QA packs have fixed, cheap prices so the browser gate can assert the totals.
    $packs = $ensurePacks($id, ['10' => '1.00', '20' => '1.80'], false);
    $fixture['products'][$kind] = ['id' => $id, 'packs' => $packs, 'editor' => home_url('/personalize/editor/' . $id . '/'), 'legacy' => add_query_arg('petshop_personalize', '1', get_permalink($id))];
}
$login = 'qa012_editor'; $user = get_user_by('login', $login);
if ($user instanceof WP_User && get_user_meta($user->ID, '_petshop_012_qa', true) !== 'yes') { throw new RuntimeException('Colisão com usuário não gerenciado.'); }
$password = wp_generate_password(24, true, false);
$id = wp_insert_user(['ID' => $user instanceof WP_User ? $user->ID : 0, 'user_login' => $login, 'user_pass' => $password, 'user_email' => 'qa012-editor@example.invalid', 'role' => 'customer', 'first_name' => 'Teste', 'last_name' => 'Editor']);
if (is_wp_error($id)) { throw new RuntimeException($id->get_error_message()); }
wp_set_password($password, $id);
update_user_meta($id, '_petshop_012_qa', 'yes');
delete_user_meta($id, '_woocommerce_persistent_cart_' . get_current_blog_id());
(new WC_Session_Handler())->delete_session((string) $id);
// Reset only this explicitly managed QA identity between gate runs.
delete_transient('petshop_pz_rate_' . substr(hash('sha256', 'user:' . $id), 0, 32));
$fixture['customer'] = ['login' => $login, 'password' => $password, 'id' => $id];
$operatorLogin = 'qa012_producao'; $operator = get_user_by('login', $operatorLogin);
if ($operator instanceof WP_User && get_user_meta($operator->ID, '_petshop_012_qa', true) !== 'yes') { throw new RuntimeException('Colisão com operador não gerenciado.'); }
$operatorPassword = wp_generate_password(24, true, false);
$operatorId = wp_insert_user(['ID' => $operator instanceof WP_User ? $operator->ID : 0, 'user_login' => $operatorLogin, 'user_pass' => $operatorPassword, 'user_email' => 'qa012-producao@example.invalid', 'role' => 'shop_manager']);
if (is_wp_error($operatorId)) { throw new RuntimeException('Falha ao criar operador QA.'); }
wp_set_password($operatorPassword, $operatorId);
update_user_meta($operatorId, '_petshop_012_qa', 'yes');
$fixture['operator'] = ['login' => $operatorLogin, 'password' => $operatorPassword];
echo wp_json_encode($fixture);
