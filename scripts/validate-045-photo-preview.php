<?php

defined('ABSPATH') || exit;
if (!defined('WP_CLI') || !WP_CLI) { throw new RuntimeException('Execute com WP-CLI.'); }

use Petshop\Core\Personalization\Infrastructure\ProductSettings;

// Plan 045 server contract: valid photos reach the editor, invalid ones are named, production data is untouched.
$failures = [];
$id = wc_get_product_id_by_sku('QA045-BANDANA');
if ($id <= 0) {
    WP_CLI::error('Rode scripts/setup-045-photo-preview-fixture.php antes.');
}
$raw = (string) get_post_meta($id, ProductSettings::META_PREVIEW_PHOTOS, true);
$items = json_decode($raw, true);
$settings = ProductSettings::forProduct($id);
$photos = $settings->toEditorPayload()['photos'] ?? null;
if (!is_array($photos) || count($photos) !== 2) {
    $failures[] = 'O editor deve receber as 2 fotos válidas.';
} else {
    foreach ($photos as $index => $photo) {
        foreach (['url', 'cutoutUrl', 'alt'] as $key) {
            if (!is_string($photo[$key] ?? null) || $photo[$key] === '') { $failures[] = "Foto {$index}: {$key} ausente."; }
        }
        if (($photo['points'] ?? null) !== \Petshop\Core\Personalization\Domain\PreviewPhotoSet::sanitize($raw)[$index]['points']) { $failures[] = "Foto {$index}: pontos alterados."; }
    }
}
if ($settings->previewPhotoMessages() !== []) {
    $failures[] = 'Fotos válidas não podem gerar aviso.';
}

// Criterion 3: each invalid item is named; valid items stay in the carousel.
$snapshotHash = static function (int $productId): string {
    $snapshot = ProductSettings::forProduct($productId)->toSnapshot();
    unset($snapshot['frozen_at']);
    return hash('sha256', (string) wp_json_encode($snapshot));
};
$withPhotos = $snapshotHash($id);
$invalid = $items;
$invalid[] = ['photoId' => $items[0]['photoId'], 'cutoutId' => 0, 'points' => $items[0]['points']];
$invalid[] = ['photoId' => $items[0]['photoId'], 'cutoutId' => $items[1]['photoId'], 'points' => [[10, 10], [50, 10], [90, 10]]];
$invalid[] = ['photoId' => $items[0]['photoId'], 'cutoutId' => $items[1]['cutoutId'], 'points' => [[10, 10]]];
update_post_meta($id, ProductSettings::META_PREVIEW_PHOTOS, wp_json_encode($invalid));
try {
    $settings = ProductSettings::forProduct($id);
    $messages = $settings->previewPhotoMessages();
    $expected = [
        'Foto 3: selecione o recorte da peça.',
        'Foto 4: o recorte da peça precisa ser PNG com fundo transparente.',
        'Foto 4: os 3 pontos estão alinhados; marque as pontas da peça.',
        'Foto 5: marque os 3 pontos da peça.',
    ];
    if ($messages !== $expected) {
        $failures[] = 'Avisos inesperados: ' . implode(' | ', $messages);
    }
    if (count($settings->previewPhotosPayload()) !== 2) {
        $failures[] = 'Itens inválidos devem ficar fora do carrossel sem derrubar os válidos.';
    }
    // Criterion 9: the frozen configuration does not depend on preview photos.
    delete_post_meta($id, ProductSettings::META_PREVIEW_PHOTOS);
    if ($snapshotHash($id) !== $withPhotos) {
        $failures[] = 'O snapshot do pedido mudou com as fotos de prévia.';
    }
    if (array_key_exists('preview_photos', ProductSettings::forProduct($id)->toSnapshot())) {
        $failures[] = 'Fotos de prévia não podem entrar no snapshot.';
    }
    if (ProductSettings::forProduct($id)->toEditorPayload()['photos'] !== []) {
        $failures[] = 'Sem fotos, o editor recebe lista vazia.';
    }
} finally {
    update_post_meta($id, ProductSettings::META_PREVIEW_PHOTOS, $raw);
}

if ($failures !== []) {
    WP_CLI::error(implode("\n", $failures));
}
WP_CLI::success('045 photo preview contract ok');
