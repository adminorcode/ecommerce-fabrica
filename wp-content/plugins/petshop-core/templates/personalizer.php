<?php
/** @var \WC_Product $product @var \Petshop\Core\Personalization\Infrastructure\ProductSettings $settings */
declare(strict_types=1);
defined('ABSPATH') || exit;
$buttons = static function (array $actions): void {
    foreach ($actions as $action => $label) {
        echo '<button type="button" data-action="' . esc_attr($action) . '">' . esc_html($label) . '</button>';
    }
};
$iconButtons = static function (array $actions): void {
    $icons = [
        'centerX' => '<path d="M12 3v18"/><rect x="7" y="5" width="10" height="5" rx="1"/><rect x="4" y="14" width="16" height="5" rx="1"/>',
        'centerY' => '<path d="M3 12h18"/><rect x="5" y="7" width="5" height="10" rx="1"/><rect x="14" y="4" width="5" height="16" rx="1"/>',
        'proportions' => '<rect x="4" y="4" width="16" height="16" rx="2"/><path d="m8 16 8-8M11 8h5v5M8 11v5h5"/>',
        'forward' => '<rect x="8" y="3" width="13" height="13" rx="2"/><path d="M4 8H3v13h13v-1M12 10l3-3 3 3M15 7v6"/>',
        'backward' => '<rect x="3" y="8" width="13" height="13" rx="2"/><path d="M8 4V3h13v13h-1M6 14l3 3 3-3M9 11v6"/>',
        'duplicate' => '<rect x="8" y="8" width="13" height="13" rx="2"/><path d="M5 16H3V3h13v2"/>',
        'lock' => '<rect x="5" y="10" width="14" height="11" rx="2"/><path class="pe-lock-closed" d="M8 10V7a4 4 0 0 1 8 0v3"/><path class="pe-lock-open" d="M8 10V7a4 4 0 0 1 7.5-2"/>',
        'remove' => '<path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/>',
    ];
    foreach ($actions as $action => $label) {
        echo '<span class="pe-icon-action"><button type="button" class="pe-icon-button' . ($action === 'remove' ? ' pe-danger' : '') . '" data-action="' . esc_attr($action) . '" aria-label="' . esc_attr($label) . '" aria-describedby="editor-tooltip-' . esc_attr($action) . '">';
        // SVG geometry is a fixed internal map; uploaded SVG is never used here.
        echo '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $icons[$action] . '</svg></button>';
        echo '<span class="pe-action-tooltip" role="tooltip" id="editor-tooltip-' . esc_attr($action) . '">' . esc_html($label) . '</span></span>';
    }
};
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head><meta charset="<?php bloginfo('charset'); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?php echo esc_html($product->get_name() . ' — ' . __('Personalizar', 'petshop-core')); ?></title><?php wp_head(); ?></head>
<body class="petshop-editor-page">
<a class="pe-skip" href="#editor-workspace"><?php esc_html_e('Pular para a área de edição', 'petshop-core'); ?></a>
<main class="pe" data-petshop-personalizer aria-busy="true">
    <header class="pe-header">
        <a class="pe-back" href="<?php echo esc_url(get_permalink($product->get_id())); ?>">← <?php esc_html_e('Voltar ao produto', 'petshop-core'); ?></a>
        <div><span class="pe-eyebrow"><?php esc_html_e('Personalize', 'petshop-core'); ?></span><h1><?php echo esc_html($product->get_name()); ?></h1></div>
        <span class="pe-session" data-session-status role="status"></span>
    </header>
    <div class="pe-workspace" id="editor-workspace" data-workspace>
        <nav class="pe-tools" aria-label="<?php esc_attr_e('Ferramentas de criação', 'petshop-core'); ?>">
            <?php
            // Fixed internal SVG geometry, shared visual language with the property actions.
            $toolIcons = [
                'text' => '<path d="M5 6V4h14v2M12 4v16M9 20h6"/>',
                'images' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
                'layers' => '<path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 13 9 5 9-5"/>',
            ];
            foreach (['text' => __('Texto', 'petshop-core'), 'images' => __('Imagens', 'petshop-core'), 'layers' => __('Camadas', 'petshop-core')] as $key => $label) : ?>
                <button type="button" data-panel="<?php echo esc_attr($key); ?>" aria-expanded="false" aria-controls="editor-panel"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><?php echo $toolIcons[$key]; ?></svg><span class="pe-tool-label"><?php echo esc_html($label); ?></span></button>
            <?php endforeach; ?>
        </nav>
        <aside class="pe-panel" id="editor-panel" hidden>
            <div class="pe-panel-heading"><h2 data-panel-title><?php esc_html_e('Texto', 'petshop-core'); ?></h2><button type="button" data-action="closePanel" aria-label="<?php esc_attr_e('Fechar ferramentas', 'petshop-core'); ?>">×</button></div>
            <section data-pane="text" hidden><button type="button" class="pe-outline" data-action="addText" <?php disabled(!$settings->allowText); ?>>＋ <?php esc_html_e('Adicionar texto', 'petshop-core'); ?></button></section>
            <section data-pane="images" hidden>
                <label class="pe-upload" data-dropzone><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 16V4M7 9l5-5 5 5M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/></svg><strong><?php esc_html_e('Escolher imagens', 'petshop-core'); ?></strong><span><?php esc_html_e('ou arraste os arquivos para cá', 'petshop-core'); ?></span><input class="pe-sr-only" type="file" data-upload accept="image/jpeg,image/png,image/webp" multiple <?php disabled(!$settings->allowImage); ?>></label>
                <p class="pe-hint"><?php echo esc_html(sprintf(__('JPEG, PNG ou WebP. Até %s por arquivo.', 'petshop-core'), size_format(\Petshop\Core\Personalization\Infrastructure\RetentionPolicy::maxUploadBytes()))); ?></p>
                <div class="pe-image-list" data-image-list></div>
            </section>
            <section data-pane="layers" hidden><p class="pe-hint"><?php esc_html_e('A primeira camada fica à frente das demais.', 'petshop-core'); ?></p><ol class="pe-layers" data-layers></ol></section>
            <section class="pe-properties" data-properties hidden aria-label="<?php esc_attr_e('Propriedades da seleção', 'petshop-core'); ?>">
                <h3><?php esc_html_e('Seleção', 'petshop-core'); ?></h3>
                <fieldset data-text-properties><legend class="pe-sr-only"><?php esc_html_e('Propriedades do texto', 'petshop-core'); ?></legend>
                    <label><?php esc_html_e('Texto', 'petshop-core'); ?><textarea data-prop="text" rows="3"></textarea></label>
                    <label><?php esc_html_e('Fonte', 'petshop-core'); ?><select data-prop="fontFamily"><?php foreach (\Petshop\Core\Personalization\Infrastructure\EditorFonts::names() as $font) : ?><option style="font-family:<?php echo esc_attr($font); ?>"><?php echo esc_html($font); ?></option><?php endforeach; ?></select></label>
                    <label><?php esc_html_e('Tamanho do texto em mm', 'petshop-core'); ?><input data-font-size type="number" min="1" max="1000" step="0.1" inputmode="decimal"></label>
                    <div class="pe-button-row"><?php $buttons(['bold' => __('Negrito', 'petshop-core'), 'italic' => __('Itálico', 'petshop-core')]); ?></div>
                    <label><?php esc_html_e('Alinhamento do texto', 'petshop-core'); ?><select data-prop="textAlign"><option value="left"><?php esc_html_e('Esquerda', 'petshop-core'); ?></option><option value="center"><?php esc_html_e('Centro', 'petshop-core'); ?></option><option value="right"><?php esc_html_e('Direita', 'petshop-core'); ?></option></select></label>
                    <div class="pe-colors"><label><?php esc_html_e('Cor', 'petshop-core'); ?><input type="color" data-prop="fill"></label><label><?php esc_html_e('HEX', 'petshop-core'); ?><input data-hex value="#17676a" pattern="#[a-fA-F0-9]{6}" maxlength="7" spellcheck="false"></label></div>
                </fieldset>
                <label><?php esc_html_e('Rotação em graus', 'petshop-core'); ?><input data-prop="angle" type="number" min="-360" max="360" step="1"></label>
                <label><?php esc_html_e('Largura em mm', 'petshop-core'); ?><input data-width type="number" min="0.1" step="0.1"></label>
                <div class="pe-object-actions"><?php $iconButtons([
                    'centerX' => __('Centralizar horizontalmente', 'petshop-core'), 'centerY' => __('Centralizar verticalmente', 'petshop-core'),
                    'proportions' => __('Restaurar proporção', 'petshop-core'), 'forward' => __('Mover camada para frente', 'petshop-core'),
                    'backward' => __('Mover camada para trás', 'petshop-core'), 'duplicate' => __('Duplicar', 'petshop-core'),
                    'lock' => __('Bloquear camada', 'petshop-core'), 'remove' => __('Excluir camada', 'petshop-core'),
                ]); ?></div>
            </section>
        </aside>
        <section class="pe-stage-section" aria-label="<?php esc_attr_e('Área de composição', 'petshop-core'); ?>">
            <div class="pe-canvas-tools"><div><?php $buttons(['undo' => __('Desfazer', 'petshop-core'), 'redo' => __('Refazer', 'petshop-core')]); ?><button type="button" class="pe-reset" data-action="reset"><?php esc_html_e('Recomeçar', 'petshop-core'); ?></button></div><div><button type="button" data-action="zoomOut" aria-label="<?php esc_attr_e('Diminuir zoom', 'petshop-core'); ?>">−</button><output data-zoom>100%</output><button type="button" data-action="zoomIn" aria-label="<?php esc_attr_e('Aumentar zoom', 'petshop-core'); ?>">＋</button><?php $buttons(['fit' => __('Ajustar', 'petshop-core'), 'pan' => __('Mover vista', 'petshop-core')]); ?></div></div>
            <div class="pe-stage" data-stage><div class="pe-empty" data-empty hidden><p><?php esc_html_e('Comece sua arte', 'petshop-core'); ?></p><div><?php if ($settings->allowText) : ?><button type="button" class="pe-outline" data-action="emptyText"><?php esc_html_e('Adicionar texto', 'petshop-core'); ?></button><?php endif; ?><?php if ($settings->allowImage) : ?><button type="button" class="pe-outline" data-action="emptyImage"><?php esc_html_e('Enviar imagem', 'petshop-core'); ?></button><?php endif; ?></div></div><div class="pe-selection-tools" data-selection-tools hidden><button type="button" data-action="editSelection" aria-controls="editor-panel"><?php esc_html_e('Editar seleção', 'petshop-core'); ?></button></div><canvas id="petshop-personalizer-canvas" width="720" height="720" aria-label="<?php esc_attr_e('Composição da arte. Use o painel Camadas para selecionar e os campos para editar.', 'petshop-core'); ?>"></canvas></div>
            <div class="pe-stage-caption"><span><?php echo esc_html(sprintf('%s × %s mm · %d DPI', $settings->widthMm, $settings->heightMm, $settings->dpi)); ?></span><span><?php esc_html_e('Corte', 'petshop-core'); ?><?php if ($settings->bleedMm > 0) : ?> · <?php esc_html_e('Sangria', 'petshop-core'); ?><?php endif; ?><?php if ($settings->safeMarginMm > 0) : ?> · <?php esc_html_e('Margem de segurança', 'petshop-core'); ?><?php endif; ?></span></div>
            <?php if ($settings->instruction !== '') : ?><p class="pe-instruction"><?php echo esc_html($settings->instruction); ?></p><?php endif; ?>
        </section>
    </div>
    <section class="pe-review" data-review hidden tabindex="-1" aria-labelledby="review-title"><div><span class="pe-eyebrow"><?php esc_html_e('Revisão', 'petshop-core'); ?></span><h2 id="review-title"><?php esc_html_e('Confira sua arte', 'petshop-core'); ?></h2><div class="pe-carousel" data-carousel role="region" aria-roledescription="<?php esc_attr_e('carrossel', 'petshop-core'); ?>" aria-label="<?php esc_attr_e('Prévias da arte', 'petshop-core'); ?>"><div class="pe-carousel__viewport" data-carousel-viewport><div class="pe-carousel__slide" data-slide role="group" aria-roledescription="<?php esc_attr_e('slide', 'petshop-core'); ?>"><img data-review-image draggable="false" alt="<?php esc_attr_e('Prévia da sua personalização', 'petshop-core'); ?>"></div></div><div class="pe-carousel__controls" data-carousel-controls hidden><button type="button" class="pe-carousel__nav" data-carousel-prev aria-label="<?php esc_attr_e('Anterior', 'petshop-core'); ?>"><span aria-hidden="true">‹</span></button><div class="pe-carousel__dots" data-carousel-dots></div><button type="button" class="pe-carousel__nav" data-carousel-next aria-label="<?php esc_attr_e('Próxima', 'petshop-core'); ?>"><span aria-hidden="true">›</span></button></div><p class="pe-carousel__status" data-carousel-status aria-live="polite"></p></div></div><div><h3><?php echo esc_html($product->get_name()); ?></h3><dl class="pe-review-facts"><div><dt><?php esc_html_e('Medida da peça', 'petshop-core'); ?></dt><dd><?php echo esc_html(sprintf('%s × %s mm', wc_format_localized_decimal((string) $settings->widthMm), wc_format_localized_decimal((string) $settings->heightMm))); ?></dd></div><div><dt><?php esc_html_e('Pacote', 'petshop-core'); ?></dt><dd data-review-pack></dd></div><div><dt><?php esc_html_e('Pacotes', 'petshop-core'); ?></dt><dd data-review-quantity>1</dd></div><div><dt><?php esc_html_e('Total', 'petshop-core'); ?></dt><dd class="pe-review-price" data-review-total></dd></div></dl><div class="pe-review-warnings" data-review-warnings hidden><strong><?php esc_html_e('Antes de comprar', 'petshop-core'); ?></strong><ul></ul></div><div class="pe-observation"><label for="pe-observation"><?php esc_html_e('Tamanhos e observações', 'petshop-core'); ?> <span aria-hidden="true">*</span></label><p id="pe-observation-hint"><?php echo esc_html($settings->observationHint()); ?></p><textarea id="pe-observation" data-observation rows="3" required minlength="<?php echo esc_attr((string) \Petshop\Core\Personalization\WooCommerce\CartIntegration::OBSERVATION_MIN); ?>" maxlength="<?php echo esc_attr((string) \Petshop\Core\Personalization\WooCommerce\CartIntegration::OBSERVATION_MAX); ?>" aria-describedby="pe-observation-hint pe-observation-error"></textarea><p id="pe-observation-error" class="pe-field-error" data-observation-error hidden></p></div><p><?php esc_html_e('Confira os textos e o posicionamento na prévia.', 'petshop-core'); ?></p><button type="button" class="pe-outline" data-action="edit">← <?php esc_html_e('Voltar à edição', 'petshop-core'); ?></button></div></section>
    <div class="pe-feedback"><p data-warnings role="status"></p><p data-status role="status" aria-live="polite"></p></div>
    <footer class="pe-footer"><div class="pe-product-summary"><span><?php echo esc_html($product->get_name()); ?></span><strong data-pack-price><?php echo wp_kses_post(wc_price($packs[0]['price'])); ?></strong></div><div class="pe-purchase"><label class="pe-pack"><?php esc_html_e('Pacote', 'petshop-core'); ?><select data-pack required><?php foreach ($packs as $pack) : ?><option value="<?php echo esc_attr((string) $pack['id']); ?>"><?php echo esc_html($pack['label'] . ' — ' . wp_strip_all_tags(wc_price($pack['price']))); ?></option><?php endforeach; ?></select></label><label><?php esc_html_e('Pacotes', 'petshop-core'); ?><input type="number" data-quantity min="<?php echo esc_attr((string) $packs[0]['min']); ?>" step="1" value="<?php echo esc_attr((string) $packs[0]['min']); ?>" <?php if ($packs[0]['max'] > 0) : ?>max="<?php echo esc_attr((string) $packs[0]['max']); ?>"<?php endif; ?>></label><button type="button" class="pe-primary" data-action="review" disabled><?php esc_html_e('Revisar arte', 'petshop-core'); ?></button><button type="button" class="pe-primary" data-action="cart" hidden><?php esc_html_e('Adicionar ao carrinho', 'petshop-core'); ?></button></div></footer>
</main>
<?php wp_footer(); ?>
</body></html>
