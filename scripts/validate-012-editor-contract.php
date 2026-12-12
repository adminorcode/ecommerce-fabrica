<?php

declare(strict_types=1);

defined('ABSPATH') || exit;
if (!defined('WP_CLI') || !WP_CLI) { throw new RuntimeException('Execute com WP-CLI.'); }

use Petshop\Core\Personalization\Application\CreateDraft;
use Petshop\Core\Personalization\Domain\DesignDocument;
use Petshop\Core\Personalization\Infrastructure\ImageProcessor;
use Petshop\Core\Personalization\Infrastructure\PersonalizationRepository;
use Petshop\Core\Personalization\Infrastructure\PrivateStorage;
use Petshop\Core\Personalization\Infrastructure\ProductSettings;
use Petshop\Core\Personalization\Infrastructure\UploadVault;
use Petshop\Core\Personalization\Infrastructure\Privacy;
use Petshop\Core\Personalization\Http\DownloadController;

$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void { $checks++; if (!$condition) { throw new RuntimeException($message); } };
$rejects = static function (callable $call, string $message) use ($assert): void {
    try { $call(); } catch (Throwable) { $assert(true, $message); return; } $assert(false, $message);
};
$png = static function (int $w, int $h, int $color = 0x17676a): string {
    $image = imagecreatetruecolor($w, $h); imagefill($image, 0, 0, $color); ob_start(); imagepng($image); $binary = (string) ob_get_clean(); imagedestroy($image); return $binary;
};
$actor = get_current_user_id();
$admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
wp_set_current_user((int) $admins[0]);
$product = new WC_Product_Simple(); $product->set_name('Contrato automatizado 012'); $product->set_sku('QA012-CONTRACT-' . wp_generate_uuid4()); $product->set_status('publish'); $product->set_catalog_visibility('hidden'); $productId = $product->save();
$packs = (require __DIR__ . '/lib/012-packs.php')($productId, ['10' => '1.00', '20' => '1.80'], false); $product = wc_get_product($productId);
$drafts = []; $uploads = []; $order = null;
try {
    foreach ([ProductSettings::META_ENABLED => 'yes', ProductSettings::META_ALLOW_IMAGE => 'yes', ProductSettings::META_ALLOW_TEXT => 'yes', ProductSettings::META_WIDTH_MM => '280', ProductSettings::META_HEIGHT_MM => '280', ProductSettings::META_DPI => '150', ProductSettings::META_BLEED_MM => '3', ProductSettings::META_SAFE_MARGIN_MM => '5'] as $key => $value) { update_post_meta($productId, $key, $value); }
    $settings = ProductSettings::forProduct($productId);
    $base = ['id' => 'text-1', 'type' => 'text', 'left' => .5, 'top' => .4, 'width' => .6, 'height' => .2, 'angle' => 15, 'locked' => true, 'text' => "Luna\nMeu pet", 'font' => 'Nunito Sans', 'color' => '#c723a8', 'fontSize' => .1, 'align' => 'left', 'bold' => true, 'italic' => true];
    $design = ['schema' => 2, 'objects' => [$base, array_replace($base, ['id' => 'text-2']), array_replace($base, ['id' => 'text-3'])]];
    foreach (['asset-1', 'asset-2'] as $index => $assetId) {
        $image = ImageProcessor::sanitizeUpload($png(200 + $index, 100 + $index));
        $path = PrivateStorage::writeBinary(PrivateStorage::opaqueRelativePath(wp_generate_uuid4(), 'upload', $image['extension']), $image['binary']);
        unset($image['binary']); $image['relative_path'] = $path;
        $uploads[$assetId] = UploadVault::store($image, $productId);
        $design['objects'][] = ['id' => 'image-' . $index, 'type' => 'image', 'left' => .3 + $index * .2, 'top' => .6, 'width' => .3, 'height' => .15, 'angle' => 0, 'locked' => false, 'assetId' => $assetId];
    }
    $canonical = DesignDocument::validate($design, true, true);
    $assert(!DesignDocument::validId('A') && DesignDocument::validId('a'), 'IDs com colisão de collation não foram recusados.');
    $assert($canonical['objects'][0]['text'] === "Luna\nMeu pet" && $canonical['objects'][0]['color'] === '#c723a8', 'Texto multilinha/cor livre foram alterados.');
    $assert(count($canonical['objects']) === 5 && $canonical['objects'][0]['locked'], 'Composição/camada perdida.');
    $many = ['schema' => 2, 'objects' => []];
    for ($i = 0; $i < 100; $i++) { $many['objects'][] = array_replace($base, ['id' => 'text-' . $i]); }
    $assert(count(DesignDocument::validate($many, true, true)['objects']) === 100, 'Limite comercial de quantidade permaneceu.');
    foreach ([['id' => 'text-2'], ['font' => 'https://invalid.test/font'], ['color' => 'red'], ['left' => INF], ['width' => -1], ['text' => '<script>bad</script>']] as $invalid) {
        $bad = $design; $bad['objects'][0] = array_replace($base, $invalid); $rejects(static fn () => DesignDocument::validate($bad, true, true), 'Documento inválido não foi recusado.');
    }
    $rejects(static fn () => ImageProcessor::sanitizeUpload('<?php echo 1; ?>'), 'MIME falso não foi recusado.');
    $rejects(static fn () => ImageProcessor::sanitizeUpload(str_repeat('x', 9 * 1024 * 1024)), 'Upload oversized não foi recusado.');
    $input = ['product_id' => $productId, 'design' => $design, 'preview_png' => 'data:image/png;base64,' . base64_encode($png(64, 64)), 'production_png' => 'data:image/png;base64,' . base64_encode($png(1689, 1689)), 'uploads' => $uploads];
    wp_set_current_user(0);
    $assert(UploadVault::peek($uploads['asset-1'], $productId) === null, 'Outra sessão acessou upload.');
    wp_set_current_user((int) $admins[0]);
    $bad = $input; unset($bad['uploads']['asset-2']); $rejects(static fn () => CreateDraft::handle($bad), 'Original ausente foi aceito.');
    $bad = $input; $bad['production_png'] = $input['preview_png']; $rejects(static fn () => CreateDraft::handle($bad), 'PNG com dimensão errada foi aceito.');
    $art = CreateDraft::handle($input); $drafts[] = $art;
    $again = CreateDraft::handle($input); $drafts[] = $again;
    $assert($art->designSchemaVersion === 2 && count(json_decode($art->designJson, true)['objects']) === 5, 'Schema v2 ou composição incorretos.');
    $files = PersonalizationRepository::files((int) $art->id);
    $assert(count($files) === 4, 'Nem todos os originais foram preservados.');
    $assert(UploadVault::peek($uploads['asset-1'], $productId) !== null, 'Retry consumiu original temporário.');
    foreach (['asset-1', 'asset-2'] as $assetId) { $assert(PersonalizationRepository::file((int) $art->id, 'original', $assetId) !== null, 'Original individual ausente.'); }
    $assert($files['production']['width_px'] === 1689 && $files['production']['height_px'] === 1689, 'Produção não corresponde a 1689×1689.');
    $snapshot = $art->snapshotHash; update_post_meta($productId, ProductSettings::META_WIDTH_MM, '200');
    $assert(PersonalizationRepository::findByPublicId($art->publicId)->snapshotHash === $snapshot, 'Mudança do produto alterou snapshot.');
    update_post_meta($productId, ProductSettings::META_INSTRUCTION, 'Instrução alterada pelo cliente');
    $beforeSeed = ProductSettings::forProduct($productId)->toEditorPayload();
    $loadSeed = static function (): callable { ob_start(); require __DIR__ . '/seed-012-personalizable-products.php'; ob_end_clean(); return $ensureProduct; };
    $ensureExisting = $loadSeed();
    $ensureExisting(['sku' => $product->get_sku(), 'name' => 'Não sobrescrever', 'width' => 100, 'height' => 100, 'dpi' => 300, 'allow_image' => false, 'category' => 'acessorios'], 0);
    $assert(ProductSettings::forProduct($productId)->toEditorPayload() === $beforeSeed, 'Reprovisionamento sobrescreveu configuração editorial ou mídia.');
    $legacy = CreateDraft::sanitizeDesign(['schema' => 1, 'objects' => [['type' => 'text', 'text' => 'Legado']]], $settings);
    $assert($legacy['schema'] === 1, 'Leitura legada mudou de versão.');
    $order = wc_create_order(); $order->set_billing_email('qa-contract-012@example.invalid'); $order->save();
    $art = PersonalizationRepository::attachToOrder($art, $order->get_id(), 1, null);
    $one = PersonalizationRepository::file((int) $art->id, 'original', 'asset-1'); PrivateStorage::delete($one['relative_path']);
    $request = new WP_REST_Request(); $request->set_param('order_id', $order->get_id());
    $result = DownloadController::serveOrderPackage($request);
    $assert(is_wp_error($result) && $result->get_error_code() === 'petshop_zip_incomplete', 'ZIP parcial foi entregue.');
    Privacy::erase('qa-contract-012@example.invalid');
    $remaining = PersonalizationRepository::files((int) $art->id);
    $assert(count($remaining) === 2 && isset($remaining['production'], $remaining['preview']), 'Privacidade não removeu todos os originais v2.');
    foreach ($uploads as $token) {
        $manifest = 'temporary/' . $token . '.json'; $record = json_decode(PrivateStorage::readBinary($manifest), true); $record['expires_at'] = time() - 1; PrivateStorage::writeBinary($manifest, wp_json_encode($record));
    }
    $dry = UploadVault::cleanupExpired(true); $assert($dry['candidates'] >= 2, 'Temporários expirados não são descobertos.');
    $assert(UploadVault::peek($uploads['asset-1'], $productId) !== null, 'Dry run consumiu upload.');
    UploadVault::cleanupExpired(false); $assert(UploadVault::peek($uploads['asset-1'], $productId) === null, 'Upload expirado não foi removido.');
    WP_CLI::success('Contrato 012 v2: ' . $checks . ' verificações passaram.');
} finally {
    foreach ($uploads as $token) {
        $manifest = 'temporary/' . $token . '.json';
        try {
            $record = json_decode(PrivateStorage::readBinary($manifest), true);
            PrivateStorage::delete((string) $record['relative_path']); PrivateStorage::delete($manifest);
        } catch (Throwable) { /* Already removed by the expiry scenario. */ }
        UploadVault::discard($token);
    }
    foreach ($drafts as $draft) { PersonalizationRepository::purge($draft); }
    if ($order instanceof WC_Order) { $order->delete(true); }
    foreach ($packs as $variationId) { wc_get_product($variationId)?->delete(true); }
    $product->delete(true); wp_set_current_user($actor);
}
