<?php

declare(strict_types=1);

namespace Petshop\Core\Personalization\WooCommerce;

use Petshop\Core\Personalization\Http\UploadController;
use Petshop\Core\Personalization\Http\DraftController;
use Petshop\Core\Personalization\Http\EditorCartController;
use Petshop\Core\Personalization\Infrastructure\ProductSettings;
use Petshop\Core\Personalization\Infrastructure\SessionIdentity;

defined('ABSPATH') || exit;

/** Dedicated editor document, independent of storefront header/footer templates. */
final class EditorSurface
{
    public const FIELD_NAME = 'petshop_personalization';

    public static function bootstrap(): void
    {
        add_action('template_redirect', [self::class, 'route'], 0);
    }

    public static function editorUrl(int $productId): string
    {
        return home_url('/personalize/editor/' . $productId . '/');
    }

    public static function route(): void
    {
        if (is_product() && isset($_GET[ProductConfiguration::QUERY_FLAG]) && $_GET[ProductConfiguration::QUERY_FLAG] === '1') {
            wp_safe_redirect(self::editorUrl(get_queried_object_id()), 302);
            exit;
        }
        global $wp;
        if (!$wp instanceof \WP || preg_match('#^personalize/editor/([1-9][0-9]*)/?$#D', $wp->request, $matches) !== 1) {
            return;
        }
        $product = wc_get_product((int) $matches[1]);
        $settings = ProductSettings::forProduct((int) $matches[1]);
        if (!$product instanceof \WC_Product_Variable || !ProductSettings::isEnabledFor($product->get_id())) {
            wp_die(esc_html__('Este produto não está disponível para personalização.', 'petshop-core'), esc_html__('Produto indisponível', 'petshop-core'), ['response' => 404]);
        }
        if (!WC()->session) {
            wc_load_cart();
        }
        $packs = PackCatalog::packs($product);
        $session = SessionIdentity::hash();
        status_header(200);
        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow');
        remove_action('wp_footer', 'petshop_render_institutional_footer', 5);
        self::enqueueAssets($settings, $packs, $session);
        require plugin_dir_path(PETSHOP_CORE_FILE) . 'templates/personalizer.php';
        exit;
    }

    /** @param list<array{id: int, label: string, price: float, min: int, max: int}> $packs */
    private static function enqueueAssets(ProductSettings $settings, array $packs, ?string $session): void
    {
        $base = plugin_dir_path(PETSHOP_CORE_FILE);
        wp_enqueue_script('petshop-fabric', plugins_url('assets/personalizer/vendor/fabric.min.js', PETSHOP_CORE_FILE), [], '5.3.0', true);
        wp_enqueue_script('petshop-personalizer', plugins_url('assets/personalizer/editor-v2.js', PETSHOP_CORE_FILE), ['petshop-fabric'], (string) filemtime($base . 'assets/personalizer/editor-v2.js'), true);
        $css = get_stylesheet_directory() . '/assets/css/personalizer.css';
        wp_enqueue_style('petshop-personalizer', get_stylesheet_directory_uri() . '/assets/css/personalizer.css', [], is_file($css) ? (string) filemtime($css) : '2');
        wp_localize_script('petshop-personalizer', 'petshopPersonalizerConfig', [
            'ajaxUrl' => admin_url('admin-ajax.php', 'relative'),
            'nonce' => wp_create_nonce(UploadController::NONCE),
            'uploadAction' => UploadController::ACTION,
            'draftAction' => DraftController::ACTION,
            'cartAction' => EditorCartController::ACTION,
            'product' => $settings->toEditorPayload(),
            // Each pack is a variation; the total is the pack price × number of packs, in the store's format.
            'packs' => $packs,
            'observation' => [
                'field' => CartIntegration::OBSERVATION_FIELD,
                'min' => CartIntegration::OBSERVATION_MIN,
                'max' => CartIntegration::OBSERVATION_MAX,
            ],
            'currency' => [
                'symbol' => html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8'),
                'format' => html_entity_decode(get_woocommerce_price_format(), ENT_QUOTES, 'UTF-8'),
                'decimals' => wc_get_price_decimals(),
                'decimalSeparator' => wc_get_price_decimal_separator(),
                'thousandSeparator' => wc_get_price_thousand_separator(),
            ],
            'sessionKey' => hash('sha256', ($session ?? '') . ':' . get_current_user_id()),
            'i18n' => self::labels(),
        ]);
    }

    /** @return array<string, string> */
    private static function labels(): array
    {
        return [
            'empty' => __('Adicione texto ou imagem para começar.', 'petshop-core'),
            'text' => __('Texto', 'petshop-core'), 'image' => __('Imagem', 'petshop-core'),
            'select' => __('Selecionar camada', 'petshop-core'),
            'lock' => __('Bloquear camada', 'petshop-core'), 'unlock' => __('Desbloquear camada', 'petshop-core'),
            'saved' => __('Rascunho salvo nesta sessão.', 'petshop-core'),
            'saving' => __('Salvando rascunho…', 'petshop-core'),
            'restored' => __('Rascunho restaurado nesta sessão.', 'petshop-core'),
            'expired' => __('O rascunho desta sessão expirou. Comece uma nova arte.', 'petshop-core'),
            'storageError' => __('Não foi possível guardar o rascunho neste navegador. Mantenha esta página aberta.', 'petshop-core'),
            'invalidFile' => __('Envie uma imagem JPEG, PNG ou WebP dentro dos limites indicados.', 'petshop-core'),
            'limit' => __('A arte excede o limite técnico. Reduza o tamanho dos arquivos ou simplifique a composição.', 'petshop-core'),
            'error' => __('Não foi possível concluir. Sua composição foi mantida; tente novamente.', 'petshop-core'),
            'loading' => __('Preparando o editor…', 'petshop-core'),
            'uploading' => __('Enviando imagens e gerando arquivos…', 'petshop-core'),
            'lowResolution' => __('Uma imagem tem resolução abaixo do DPI recomendado. Reduza seu tamanho na arte ou envie uma imagem maior.', 'petshop-core'),
            /* translators: %s: uploaded image file name. */
            'lowResolutionNamed' => __('A imagem “%s” tem resolução abaixo do DPI recomendado. Reduza seu tamanho na arte ou envie uma imagem maior.', 'petshop-core'),
            'resetDone' => __('Arte apagada. Use Desfazer para recuperar.', 'petshop-core'),
            'panMode' => __('Mover vista ativo: arraste para deslocar a área. Toque em Mover vista de novo para editar os objetos.', 'petshop-core'),
            'dropHere' => __('Solte as imagens para adicioná-las à arte.', 'petshop-core'),
            'safetyWarning' => __('Um texto atravessa a margem de segurança e pode sair no corte.', 'petshop-core'),
            'outsideWarning' => __('Parte de um texto fica fora da área de impressão e será cortada.', 'petshop-core'),
            'ready' => __('Confira a prévia antes de adicionar ao carrinho.', 'petshop-core'),
            'colorError' => __('Use uma cor no formato #RRGGBB.', 'petshop-core'),
            'reset' => __('Apagar a composição e começar novamente?', 'petshop-core'),
            'leave' => __('Há uma alteração ainda não salva neste navegador.', 'petshop-core'),
            'zoom' => __('Zoom', 'petshop-core'),
            'packRequired' => __('Escolha um pacote.', 'petshop-core'),
            /* translators: 1: current preview number, 2: total previews. */
            'slideOf' => __('Prévia %1$d de %2$d', 'petshop-core'),
            /* translators: %d: preview number. */
            'goToSlide' => __('Ir para a prévia %d', 'petshop-core'),
            'photoLoading' => __('Montando a prévia em foto…', 'petshop-core'),
            'photoUnavailable' => __('Uma prévia em foto ficou indisponível.', 'petshop-core'),
            /* translators: %d: minimum number of characters. */
            'observationShort' => __('Informe os tamanhos e observações com pelo menos %d caracteres.', 'petshop-core'),
            /* translators: %d: maximum number of characters. */
            'observationLong' => __('Use no máximo %d caracteres em tamanhos e observações.', 'petshop-core'),
        ];
    }
}
