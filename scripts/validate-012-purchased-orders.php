<?php

declare(strict_types=1);
defined('ABSPATH') || exit;
if (!defined('WP_CLI') || !WP_CLI) { throw new RuntimeException('Execute com WP-CLI.'); }

use Petshop\Core\Personalization\Application\SnapshotOrderItem;
use Petshop\Core\Personalization\Domain\PersonalizationStatus;
use Petshop\Core\Personalization\Http\DownloadController;
use Petshop\Core\Personalization\Infrastructure\PersonalizationRepository;
use Petshop\Core\Personalization\Infrastructure\PrivateStorage;
use Petshop\Core\Personalization\WooCommerce\OrderIntegration;

$checks = 0; $ordersChecked = [];
$assert = static function (bool $condition, string $message) use (&$checks): void { $checks++; if (!$condition) { throw new RuntimeException($message); } };
$previousUser = get_current_user_id(); $admin = (int) get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID'])[0];
$suppressQaMail = static function ($result, $args) { return str_contains(implode(',', (array) ($args['to'] ?? [])), 'qa012-') ? true : $result; };
add_filter('pre_wp_mail', $suppressQaMail, 10, 2);
try {
    foreach (['qa012-guest@example.invalid', 'qa012-editor@example.invalid'] as $email) {
        $orders = wc_get_orders(['billing_email' => $email, 'limit' => 1, 'orderby' => 'ID', 'order' => 'DESC', 'status' => ['on-hold', 'processing', 'completed', 'pending']]);
        $assert(count($orders) === 1, 'Compra por Blocks ausente: ' . $email);
        $order = $orders[0]; $ids = array_map(static fn ($item) => $item->get_product_id(), $order->get_items());
        $assert(count($ids) === 2 && in_array(wc_get_product_id_by_sku('QA012-EDITOR-BANDANA'), $ids, true) && in_array(wc_get_product_id_by_sku('QA012-EDITOR-ADESIVO'), $ids, true), 'Pedido não preservou bandana e adesivo em linhas distintas.');
        $assert(str_contains($email, 'guest') ? $order->get_customer_id() === 0 : $order->get_customer_id() > 0, 'Papel convidado/cliente incorreto.');
        $order->payment_complete('qa012-local-' . $order->get_id());
        foreach ($order->get_items() as $item) {
            $publicId = (string) $item->get_meta(SnapshotOrderItem::META_PUBLIC_ID);
            $art = PersonalizationRepository::findByPublicId($publicId);
            $assert($art !== null && $art->orderId === $order->get_id() && $art->designSchemaVersion === 2, 'Snapshot HPOS incorreto.');
            $details = SnapshotOrderItem::purchaseDetails($art);
            $assert($item->get_variation_id() > 0 && $details !== null && $details['pack'] === '10 unidades' && $details['quantity'] === 2, 'Pacote ou quantidade de pacotes incorretos no pedido.');
            $assert(str_contains($details['observation'], '5 P e 5 M'), 'Observação de tamanhos ausente no pedido.');
            $design = json_decode($art->designJson, true);
            $assert(count($design['objects']) === 5 && str_contains($art->textSummary, 'Versão final'), 'Arte final ou camada perdida no pedido.');
            $assert($art->status === PersonalizationStatus::Review, 'Pagamento não levou à fila de revisão.');
            $countHistory = count(PersonalizationRepository::history((int) $art->id));
            OrderIntegration::onPaid($order->get_id()); OrderIntegration::onPaid($order->get_id());
            $assert(count(PersonalizationRepository::history((int) $art->id)) === $countHistory, 'Webhook repetido duplicou transição.');
            $files = PersonalizationRepository::files((int) $art->id);
            $assert(count($files) === 4, 'Pedido não preservou dois originais + prévia + produção.');
            foreach ($files as $file) {
                $assert(hash('sha256', PrivateStorage::readBinary($file['relative_path'])) === $file['content_hash'], 'Hash do arquivo privado divergente.');
            }
            wp_set_current_user(0);
            $assert(!DownloadController::canViewPreview($art), 'Visitante de outra sessão obteve prévia.');
            $assert(DownloadController::canViewPreview($art, $order->get_order_key()), 'Confirmação autorizada não obteve prévia.');
            if ($order->get_customer_id() > 0) {
                wp_set_current_user($order->get_customer_id());
                $assert(DownloadController::canViewPreview($art), 'Comprador não acessa a própria prévia.');
                $request = new WP_REST_Request(); $request->set_param('_petshop_nonce', wp_create_nonce(DownloadController::DOWNLOAD_NONCE));
                $assert(!DownloadController::canManage($request), 'Comprador acessa arquivos técnicos.');
            }
            wp_set_current_user($admin);
            $request = new WP_REST_Request(); $request->set_param('_petshop_nonce', wp_create_nonce(DownloadController::DOWNLOAD_NONCE));
            $assert(DownloadController::canManage($request), 'Operador autorizado não acessa downloads.');
        }
        $assert(count(PersonalizationRepository::findByOrder($order->get_id())) === 2, 'Fila duplicou ou perdeu personalização.');
        $ordersChecked[] = $order->get_id();
    }
    WP_CLI::success('Pedidos Blocks ' . implode(', ', $ordersChecked) . ': ' . $checks . ' verificações HPOS/fila/arquivos/autorização passaram.');
} finally {
    remove_filter('pre_wp_mail', $suppressQaMail, 10); wp_set_current_user($previousUser);
}
