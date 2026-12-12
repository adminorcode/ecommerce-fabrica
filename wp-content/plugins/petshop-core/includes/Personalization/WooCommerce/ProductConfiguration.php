<?php

declare(strict_types=1);

namespace Petshop\Core\Personalization\WooCommerce;

use Petshop\Core\Personalization\Domain\PreviewPhotoSet;
use Petshop\Core\Personalization\Domain\ProductionSpecification;
use Petshop\Core\Personalization\Infrastructure\ProductSettings;

defined('ABSPATH') || exit;

/**
 * "Personalização" product data tab and the storefront call to action.
 */
final class ProductConfiguration
{
    public const QUERY_FLAG = 'petshop_personalize';

    public static function bootstrap(): void
    {
        add_filter('woocommerce_product_data_tabs', [self::class, 'registerTab']);
        add_action('woocommerce_product_data_panels', [self::class, 'renderPanel']);
        add_action('woocommerce_process_product_meta', [self::class, 'save']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueueAdminAssets']);
        add_action('admin_notices', [self::class, 'renderPreviewPhotoNotice']);
        add_action('petshop_product_personalization_slot', [self::class, 'renderCallToAction']);
        add_action('wp', [self::class, 'replaceSingleCartSurface']);
    }

    /** Required customization starts at the editor, without a competing direct-buy form. */
    public static function replaceSingleCartSurface(): void
    {
        if (!function_exists('is_product') || !is_product()) {
            return;
        }
        $product = wc_get_product(get_queried_object_id());
        if (!$product instanceof \WC_Product || !ProductSettings::isEnabledFor($product->get_id())) {
            return;
        }
        // Removes both the simple and the variations form: the pack is chosen in the editor.
        remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 30);
        add_action('woocommerce_single_product_summary', [self::class, 'renderEditorEntry'], 30);
    }

    public static function renderEditorEntry(): void
    {
        $product = wc_get_product(get_queried_object_id());
        if ($product instanceof \WC_Product) {
            self::renderCallToAction($product);
            \Petshop\Core\WooCommerce\ProductDetails::renderShippingCalculator();
        }
    }

    /**
     * @param array<string, array<string, mixed>> $tabs
     * @return array<string, array<string, mixed>>
     */
    public static function registerTab(array $tabs): array
    {
        $tabs['petshop_personalization'] = [
            'label' => __('Personalização', 'petshop-core'),
            'target' => 'petshop_personalization_data',
            'class' => ['show_if_simple', 'show_if_variable'],
            'priority' => 65,
        ];

        return $tabs;
    }

    public static function renderPanel(): void
    {
        global $post;
        $productId = $post instanceof \WP_Post ? (int) $post->ID : 0;
        $settings = ProductSettings::forProduct($productId);

        echo '<div id="petshop_personalization_data" class="panel woocommerce_options_panel hidden">';
        echo '<div class="options_group">';

        woocommerce_wp_checkbox([
            'id' => ProductSettings::META_ENABLED,
            'label' => __('Habilitar personalização', 'petshop-core'),
            'description' => __('Exibe o botão “Personalizar produto” na página do produto.', 'petshop-core'),
            'value' => $settings->enabled ? 'yes' : 'no',
        ]);

        woocommerce_wp_textarea_input([
            'id' => ProductSettings::META_INSTRUCTION,
            'label' => __('Instrução para o cliente', 'petshop-core'),
            'description' => __('Texto administrável exibido acima do editor.', 'petshop-core'),
            'desc_tip' => true,
            'rows' => 3,
            'value' => $settings->instruction,
        ]);

        woocommerce_wp_textarea_input([
            'id' => ProductSettings::META_OBSERVATION_HINT,
            'label' => __('Orientação da observação', 'petshop-core'),
            'description' => __('Exibida acima do campo obrigatório “Tamanhos e observações” na revisão da arte.', 'petshop-core'),
            'desc_tip' => true,
            'rows' => 2,
            'value' => $settings->observationHint(),
        ]);

        $product = $productId > 0 ? wc_get_product($productId) : null;
        $sellsPacks = $product instanceof \WC_Product && PackCatalog::isPackProduct($product);
        echo '<p class="form-field"><span class="description"' . ($settings->enabled && !$sellsPacks ? ' style="color:#b32d2e;font-weight:600"' : '') . '>'
            . esc_html__('Venda por pacote: use produto variável com o atributo Pacote (ex.: “10 unidades”) e informe preço e estoque em cada variação. Sem pelo menos um pacote à venda, o editor não é oferecido.', 'petshop-core')
            . '</span></p>';

        echo '</div><div class="options_group">';

        self::renderMediaField(
            ProductSettings::META_MOCKUP_ID,
            __('Mockup base', 'petshop-core'),
            __('Foto do produto usada como fundo do editor.', 'petshop-core'),
            $settings->mockupId
        );
        self::renderMediaField(
            ProductSettings::META_MASK_ID,
            __('Máscara de recorte (PNG com transparência)', 'petshop-core'),
            __('Contorno da linha de corte. Sem máscara, o corte é o retângulo da largura × altura.', 'petshop-core'),
            $settings->maskId
        );

        echo '</div>';

        self::renderPreviewPhotos($settings);

        echo '<div class="options_group">';

        woocommerce_wp_text_input([
            'id' => ProductSettings::META_WIDTH_MM,
            'label' => __('Largura imprimível (mm)', 'petshop-core'),
            'type' => 'number',
            'custom_attributes' => ['step' => '0.1', 'min' => '1'],
            'value' => $settings->widthMm > 0 ? (string) $settings->widthMm : '',
        ]);
        woocommerce_wp_text_input([
            'id' => ProductSettings::META_HEIGHT_MM,
            'label' => __('Altura imprimível (mm)', 'petshop-core'),
            'type' => 'number',
            'custom_attributes' => ['step' => '0.1', 'min' => '1'],
            'value' => $settings->heightMm > 0 ? (string) $settings->heightMm : '',
        ]);
        woocommerce_wp_text_input([
            'id' => ProductSettings::META_DPI,
            'label' => __('DPI alvo', 'petshop-core'),
            'type' => 'number',
            'custom_attributes' => ['step' => '1', 'min' => '72', 'max' => '600'],
            'description' => __('Entre 72 e 600. O corte usa mm ÷ 25,4 × DPI. A sangria aumenta o arquivo.', 'petshop-core'),
            'desc_tip' => true,
            'value' => (string) $settings->dpi,
        ]);
        woocommerce_wp_text_input([
            'id' => ProductSettings::META_BLEED_MM,
            'label' => __('Sangria (mm)', 'petshop-core'),
            'type' => 'number',
            'custom_attributes' => ['step' => '0.1', 'min' => '0', 'max' => '25'],
            'description' => __('Faixa além da linha de corte, nos dois lados. Entra no PNG. De 0 a 25 mm.', 'petshop-core'),
            'desc_tip' => true,
            'value' => $settings->bleedMm > 0 ? (string) $settings->bleedMm : '0',
        ]);
        woocommerce_wp_text_input([
            'id' => ProductSettings::META_SAFE_MARGIN_MM,
            'label' => __('Margem de segurança (mm)', 'petshop-core'),
            'type' => 'number',
            'custom_attributes' => ['step' => '0.1', 'min' => '0'],
            'description' => __('Faixa interna da linha de corte. É só guia: o editor avisa se o texto sair dela.', 'petshop-core'),
            'desc_tip' => true,
            'value' => $settings->safeMarginMm > 0 ? (string) $settings->safeMarginMm : '0',
        ]);

        $specification = $settings->specification();
        $specificationError = $settings->specificationError();
        if ($specificationError !== null && $settings->widthMm > 0 && $settings->heightMm > 0) {
            echo '<p class="form-field"><span class="description">' . esc_html($specificationError) . '</span></p>';
        } elseif ($specification instanceof ProductionSpecification) {
            echo '<p class="form-field"><span class="description">';
            echo esc_html(sprintf(
                /* translators: 1: width in pixels, 2: height in pixels, 3: megapixels */
                __('Arquivo de produção: %1$d × %2$d px (%3$s MP).', 'petshop-core'),
                $specification->productionWidthPx(),
                $specification->productionHeightPx(),
                number_format_i18n($specification->megapixels(), 2)
            ));
            echo '</span></p>';
        }

        echo '</div><div class="options_group">';

        woocommerce_wp_checkbox([
            'id' => ProductSettings::META_ALLOW_TEXT,
            'label' => __('Permitir texto', 'petshop-core'),
            'value' => $settings->allowText ? 'yes' : 'no',
        ]);
        woocommerce_wp_checkbox([
            'id' => ProductSettings::META_ALLOW_IMAGE,
            'label' => __('Permitir imagem do cliente', 'petshop-core'),
            'value' => $settings->allowImage ? 'yes' : 'no',
        ]);
        echo '<p class="form-field">' . esc_html__('O editor usa fontes locais e cores livres. A quantidade de camadas é limitada somente pelos limites técnicos globais.', 'petshop-core') . '</p>';

        echo '</div></div>';
    }

    public static function save(int $productId): void
    {
        if (!current_user_can('edit_post', $productId)) {
            return;
        }

        self::saveFlag($productId, ProductSettings::META_ENABLED);
        self::saveFlag($productId, ProductSettings::META_ALLOW_IMAGE);
        self::saveFlag($productId, ProductSettings::META_ALLOW_TEXT);

        $instruction = isset($_POST[ProductSettings::META_INSTRUCTION]) && is_scalar($_POST[ProductSettings::META_INSTRUCTION])
            ? sanitize_textarea_field(wp_unslash((string) $_POST[ProductSettings::META_INSTRUCTION]))
            : '';
        self::saveOrDelete($productId, ProductSettings::META_INSTRUCTION, $instruction);

        $hint = isset($_POST[ProductSettings::META_OBSERVATION_HINT]) && is_scalar($_POST[ProductSettings::META_OBSERVATION_HINT])
            ? sanitize_textarea_field(wp_unslash((string) $_POST[ProductSettings::META_OBSERVATION_HINT]))
            : '';
        self::saveOrDelete($productId, ProductSettings::META_OBSERVATION_HINT, $hint);

        foreach ([ProductSettings::META_MOCKUP_ID, ProductSettings::META_MASK_ID] as $metaKey) {
            $attachmentId = isset($_POST[$metaKey]) ? absint($_POST[$metaKey]) : 0;
            if ($attachmentId > 0 && get_post_type($attachmentId) !== 'attachment') {
                $attachmentId = 0;
            }
            self::saveOrDelete($productId, $metaKey, $attachmentId > 0 ? (string) $attachmentId : '');
        }

        foreach ([ProductSettings::META_WIDTH_MM, ProductSettings::META_HEIGHT_MM, ProductSettings::META_BLEED_MM, ProductSettings::META_SAFE_MARGIN_MM] as $metaKey) {
            $raw = isset($_POST[$metaKey]) && is_scalar($_POST[$metaKey]) ? wp_unslash((string) $_POST[$metaKey]) : '';
            $value = (float) str_replace(',', '.', $raw);
            $isOffset = $metaKey === ProductSettings::META_BLEED_MM || $metaKey === ProductSettings::META_SAFE_MARGIN_MM;
            if ($isOffset) {
                $value = ProductSettings::normalizeOffset($value);
                self::saveOrDelete($productId, $metaKey, $value > 0 ? (string) $value : '');
                continue;
            }
            self::saveOrDelete($productId, $metaKey, $value > 0 ? (string) round($value, 2) : '');
        }

        $dpi = isset($_POST[ProductSettings::META_DPI]) ? absint($_POST[ProductSettings::META_DPI]) : 0;
        self::saveOrDelete($productId, ProductSettings::META_DPI, (string) ProductSettings::normalizeDpi($dpi));

        if (isset($_POST[ProductSettings::META_PREVIEW_PHOTOS]) && is_string($_POST[ProductSettings::META_PREVIEW_PHOTOS])) {
            $photos = [];
            foreach (PreviewPhotoSet::sanitize(wp_unslash($_POST[ProductSettings::META_PREVIEW_PHOTOS])) as $item) {
                foreach (['photoId', 'cutoutId'] as $key) {
                    if ($item[$key] > 0 && get_post_type($item[$key]) !== 'attachment') {
                        $item[$key] = 0;
                    }
                }
                if ($item['photoId'] > 0 || $item['cutoutId'] > 0) {
                    $photos[] = $item;
                }
            }
            self::saveOrDelete($productId, ProductSettings::META_PREVIEW_PHOTOS, $photos === [] ? '' : (string) wp_json_encode($photos));
        }

    }

    public static function enqueueAdminAssets(string $hookSuffix): void
    {
        if (!in_array($hookSuffix, ['post.php', 'post-new.php'], true)) {
            return;
        }

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen instanceof \WP_Screen || $screen->post_type !== 'product') {
            return;
        }

        wp_enqueue_media();
        $relative = 'assets/js/personalization-admin.js';
        $path = plugin_dir_path(PETSHOP_CORE_FILE) . $relative;
        wp_enqueue_script(
            'petshop-personalization-admin',
            plugins_url($relative, PETSHOP_CORE_FILE),
            ['jquery'],
            is_file($path) ? (string) filemtime($path) : '1.0.0',
            true
        );
        wp_localize_script('petshop-personalization-admin', 'petshopPersonalizationAdmin', [
            'title' => __('Selecionar imagem', 'petshop-core'),
            'button' => __('Usar esta imagem', 'petshop-core'),
            'preview' => [
                'max' => PreviewPhotoSet::MAX_ITEMS,
                /* translators: %d: photo number. */
                'item' => __('Foto %d', 'petshop-core'),
                'selectPhoto' => __('Selecionar foto', 'petshop-core'),
                'selectCutout' => __('Selecionar recorte da peça', 'petshop-core'),
                'photoTitle' => __('Foto de prévia', 'petshop-core'),
                'cutoutTitle' => __('Recorte da peça (PNG com fundo transparente, do mesmo tamanho da foto)', 'petshop-core'),
                'up' => __('Subir', 'petshop-core'),
                'down' => __('Descer', 'petshop-core'),
                'remove' => __('Remover', 'petshop-core'),
                /* translators: %d: point number from 1 to 3. */
                'point' => __('Ponto %d', 'petshop-core'),
                'steps' => [
                    __('Clique na ponta superior esquerda da peça.', 'petshop-core'),
                    __('Clique na ponta superior direita da peça.', 'petshop-core'),
                    __('Clique na ponta inferior da peça.', 'petshop-core'),
                ],
                'adjust' => __('Arraste os pontos, ou use as setas do teclado num ponto focado, para ajustar.', 'petshop-core'),
                'needMedia' => __('Selecione a foto e o recorte da peça para marcar os pontos.', 'petshop-core'),
            ],
        ]);
    }

    public static function renderCallToAction(\WC_Product $product): void
    {
        $settings = ProductSettings::forProduct($product->get_id());
        if (!ProductSettings::isEnabledFor($product->get_id())) {
            return;
        }

        $editorUrl = EditorSurface::editorUrl($product->get_id());

        echo '<div class="petshop-personalization-cta">';
        if (trim($settings->instruction) !== '') {
            echo '<p class="petshop-personalization-cta__instruction">' . esc_html($settings->instruction) . '</p>';
        }
        echo '<a class="button petshop-personalization-cta__button" href="' . esc_url($editorUrl) . '"'
            . ' data-petshop-personalize-open="' . esc_attr((string) $product->get_id()) . '">'
            . esc_html__('Personalizar produto', 'petshop-core')
            . '</a>';
        echo '</div>';
    }

    public static function renderPreviewPhotoNotice(): void
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen instanceof \WP_Screen || $screen->base !== 'post' || $screen->post_type !== 'product') {
            return;
        }
        global $post;
        if (!$post instanceof \WP_Post) {
            return;
        }
        $messages = ProductSettings::forProduct((int) $post->ID)->previewPhotoMessages();
        if ($messages === []) {
            return;
        }
        echo '<div class="notice notice-warning" data-petshop-preview-notice><p><strong>'
            . esc_html__('Fotos de prévia da personalização fora do carrossel:', 'petshop-core')
            . '</strong></p><ul>';
        foreach ($messages as $message) {
            echo '<li>' . esc_html($message) . '</li>';
        }
        echo '</ul></div>';
    }

    private static function renderPreviewPhotos(ProductSettings $settings): void
    {
        $items = [];
        foreach ($settings->previewPhotos as $item) {
            $photo = $item['photoId'] > 0 ? wp_get_attachment_image_src($item['photoId'], 'large') : false;
            $cutout = $item['cutoutId'] > 0 ? wp_get_attachment_image_src($item['cutoutId'], 'large') : false;
            $items[] = $item + [
                'photoUrl' => is_array($photo) ? (string) $photo[0] : '',
                'cutoutUrl' => is_array($cutout) ? (string) $cutout[0] : '',
            ];
        }
        $stored = array_map(static fn (array $item): array => ['photoId' => $item['photoId'], 'cutoutId' => $item['cutoutId'], 'points' => $item['points']], $settings->previewPhotos);
        $messages = $settings->previewPhotoMessages();

        echo '<div class="options_group petshop-preview-photos" data-petshop-preview-photos data-items="' . esc_attr((string) wp_json_encode($items)) . '">';
        echo '<p class="form-field"><strong>' . esc_html__('Fotos de prévia', 'petshop-core') . '</strong>';
        echo '<span class="description" style="display:block">' . esc_html(sprintf(
            /* translators: %d: maximum number of photos. */
            __('Até %d fotos do produto em uso, exibidas em carrossel na revisão da arte. Para cada foto, envie o recorte da peça (PNG sem fundo, do mesmo tamanho da foto) e marque as 3 pontas da peça.', 'petshop-core'),
            PreviewPhotoSet::MAX_ITEMS
        )) . '</span></p>';
        if ($messages !== []) {
            echo '<ul class="petshop-preview-photos__issues" style="margin:0 12px 12px 162px;color:#b32d2e" data-preview-photos-issues>';
            foreach ($messages as $message) {
                echo '<li>' . esc_html($message) . '</li>';
            }
            echo '</ul>';
        }
        echo '<input type="hidden" name="' . esc_attr(ProductSettings::META_PREVIEW_PHOTOS) . '" value="' . esc_attr((string) wp_json_encode($stored)) . '" data-preview-photos-input>';
        echo '<ol class="petshop-preview-photos__list" data-preview-photos-list></ol>';
        echo '<p class="form-field"><button type="button" class="button" data-preview-photos-add>' . esc_html__('Adicionar foto de prévia', 'petshop-core') . '</button></p>';
        echo '</div>';
    }

    private static function renderMediaField(string $metaKey, string $label, string $description, int $attachmentId): void
    {
        $imageUrl = $attachmentId > 0 ? (string) wp_get_attachment_image_url($attachmentId, 'thumbnail') : '';
        $fieldId = esc_attr($metaKey);

        echo '<p class="form-field ' . $fieldId . '_field" data-petshop-media-field>';
        echo '<label for="' . $fieldId . '">' . esc_html($label) . '</label>';
        echo '<input type="hidden" id="' . $fieldId . '" name="' . $fieldId . '" value="' . esc_attr((string) ($attachmentId > 0 ? $attachmentId : '')) . '" data-petshop-media-input>';
        echo '<span class="petshop-media-preview" data-petshop-media-preview>';
        if ($imageUrl !== '') {
            echo '<img src="' . esc_url($imageUrl) . '" alt="" style="max-width:80px;height:auto;vertical-align:middle">';
        }
        echo '</span> ';
        echo '<button type="button" class="button" data-petshop-media-select>' . esc_html__('Selecionar imagem', 'petshop-core') . '</button> ';
        echo '<button type="button" class="button" data-petshop-media-clear>' . esc_html__('Remover', 'petshop-core') . '</button>';
        echo '<span class="description" style="display:block">' . esc_html($description) . '</span>';
        echo '</p>';
    }

    private static function saveFlag(int $productId, string $metaKey): void
    {
        $value = isset($_POST[$metaKey]) && $_POST[$metaKey] === 'yes' ? 'yes' : 'no';
        update_post_meta($productId, $metaKey, $value);
    }

    private static function saveOrDelete(int $productId, string $metaKey, string $value): void
    {
        if ($value === '') {
            delete_post_meta($productId, $metaKey);

            return;
        }

        update_post_meta($productId, $metaKey, $value);
    }
}
