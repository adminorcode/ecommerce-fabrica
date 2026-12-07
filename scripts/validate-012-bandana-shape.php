<?php

declare(strict_types=1);
defined('ABSPATH') || exit;
if (!defined('WP_CLI') || !WP_CLI) { throw new RuntimeException('Execute com WP-CLI.'); }

use Petshop\Core\Personalization\Domain\ProductionSpecification;
use Petshop\Core\Personalization\Infrastructure\PersonalizationRepository;
use Petshop\Core\Personalization\Infrastructure\PrivateStorage;
use Petshop\Core\Personalization\Infrastructure\ProductSettings;

$checks = 0; $historical = [];
$assert = static function (bool $value, string $message) use (&$checks): void { $checks++; if (!$value) { throw new RuntimeException($message); } };
foreach (['qa012-guest@example.invalid', 'qa012-editor@example.invalid'] as $email) {
    foreach (wc_get_orders(['billing_email' => $email, 'limit' => 5, 'orderby' => 'ID', 'order' => 'DESC']) as $order) {
        foreach (PersonalizationRepository::findByOrder($order->get_id()) as $art) {
            $historical[$art->publicId] = ['document' => hash('sha256', $art->designJson . $art->configSnapshot . $art->snapshotHash), 'files' => []];
            foreach (PersonalizationRepository::files((int) $art->id) as $key => $file) { $historical[$art->publicId]['files'][$key] = hash('sha256', PrivateStorage::readBinary($file['relative_path'])); }
        }
    }
}
$productId = wc_get_product_id_by_sku('PLAN012-BANDANA'); $assert($productId > 0, 'Amostra ausente.');
$before = ProductSettings::forProduct($productId); $oldMedia = [];
foreach ([$before->mockupId, $before->maskId] as $mediaId) { if ($mediaId > 0) { $oldMedia[$mediaId] = hash_file('sha256', get_attached_file($mediaId)); } }
$run = static function (): void { require __DIR__ . '/provision-012-bandana-shape.php'; };
$run(); $settings = ProductSettings::forProduct($productId);
$assert($settings->widthMm === 274.7 && $settings->heightMm === 137.4, 'Medidas da amostra não correspondem ao M autorizado.');
$assert($settings->dpi === $before->dpi && $settings->bleedMm === $before->bleedMm && $settings->safeMarginMm === $before->safeMarginMm, 'DPI/sangria/margem foram alterados.');
$mask = imagecreatefrompng(get_attached_file($settings->maskId));
$assert(imagesx($mask) === 720 && imagesy($mask) === 360, 'Máscara não tem proporção M.');
$alpha = static fn (int $x, int $y): int => (imagecolorat($mask, $x, $y) >> 24) & 0x7f;
$assert($alpha(72, 36) === 0 && $alpha(648, 36) === 0, 'Base superior não cobre os dois lados.');
$assert($alpha(360, 300) === 0, 'Ponta inferior central ausente.');
$assert($alpha(72, 300) === 127 && $alpha(648, 300) === 127, 'Recorte inferior não é triangular.'); imagedestroy($mask);
$spec = new ProductionSpecification(274.7, 137.4, 150, 3, 5);
$assert($spec->productionWidthPx() === 1658 && $spec->productionHeightPx() === 847, 'Produção M com sangria incorreta.');
foreach ($oldMedia as $mediaId => $hash) { $assert(hash_file('sha256', get_attached_file($mediaId)) === $hash, 'Attachment antigo alterado ou removido.'); }
$payload = $settings->toEditorPayload(); $run();
$assert(ProductSettings::forProduct($productId)->toEditorPayload() === $payload, 'Reprovisionamento não é idempotente.');
try {
    update_post_meta($productId, ProductSettings::META_WIDTH_MM, '300'); $run();
    $assert(ProductSettings::forProduct($productId)->widthMm === 300.0, 'Reprovisionamento sobrescreveu medida editada.');
    update_post_meta($productId, ProductSettings::META_WIDTH_MM, '274.7');
    $otherMask = ProductSettings::forProduct(wc_get_product_id_by_sku('PLAN012-ADESIVO'))->maskId;
    $assert($otherMask > 0 && $otherMask !== $settings->maskId, 'Máscara alternativa de teste ausente.');
    update_post_meta($productId, ProductSettings::META_MASK_ID, $otherMask); $run();
    $assert(ProductSettings::forProduct($productId)->maskId === $otherMask, 'Reprovisionamento sobrescreveu mídia escolhida no painel.');
} finally {
    update_post_meta($productId, ProductSettings::META_WIDTH_MM, '274.7'); update_post_meta($productId, ProductSettings::META_MASK_ID, $settings->maskId);
}
foreach ($historical as $publicId => $baseline) {
    $art = PersonalizationRepository::findByPublicId($publicId);
    $assert($art !== null && hash('sha256', $art->designJson . $art->configSnapshot . $art->snapshotHash) === $baseline['document'], 'Snapshot histórico mudou.');
    $files = PersonalizationRepository::files((int) $art->id);
    $expectedKeys = array_keys($baseline['files']); $actualKeys = array_keys($files); sort($expectedKeys); sort($actualKeys);
    $assert($actualKeys === $expectedKeys, 'Arquivo histórico removido ou adicionado.');
    foreach ($files as $key => $file) { $assert(hash('sha256', PrivateStorage::readBinary($file['relative_path'])) === $baseline['files'][$key], 'Arquivo histórico mudou.'); }
}
WP_CLI::success('Bandana M: ' . $checks . ' verificações passaram; ' . count($historical) . ' artes históricas preservadas.');
