<?php

declare(strict_types=1);

defined('ABSPATH') || exit;

require_once __DIR__ . '/inc/institutional-footer.php';
require_once __DIR__ . '/inc/commercial-menu.php';

Petshop_Commercial_Menu::bootstrap();

add_filter('blocksy:builder:header:enabled', '__return_false');
add_filter('blocksy:builder:footer:enabled', '__return_false');
add_filter('blocksy:footer:theme-author', '__return_false');
add_filter('blocksy:footer:copyright:value', static fn (): string => '');
add_filter(
    'blocksy:single:has-default-hero',
    static function (bool $hasDefaultHero): bool {
        if (function_exists('is_account_page') && is_account_page() && !is_user_logged_in()
            && !is_wc_endpoint_url() && get_post_meta(get_queried_object_id(), '_petshop_account_login_042', true)) {
            return false;
        }
        if (function_exists('is_product') && is_product()) {
            return false;
        }

        if (function_exists('is_woocommerce') && is_woocommerce()) {
            return false;
        }

        if (!is_page()) {
            return $hasDefaultHero;
        }

        $page = get_queried_object();
        if (!$page instanceof \WP_Post) {
            return $hasDefaultHero;
        }

        return (bool) get_post_meta((int) $page->ID, '_petshop_managed_commercial_page_018', true)
            ? false
            : $hasDefaultHero;
    }
);
add_filter('blocksy:archive:has-default-hero', '__return_false');
add_filter('blocksy:woocommerce:archive:has-default-hero', '__return_false');
add_filter('blocksy:woo:archive:has-default-hero', '__return_false');

add_filter(
    'body_class',
    static function (array $classes): array {
        if (is_page('lista-de-desejos')) {
            $classes[] = 'page-lista-de-desejos';
        }

        if (is_page()) {
            $page = get_queried_object();
            if ($page instanceof \WP_Post && get_post_meta((int) $page->ID, '_petshop_managed_commercial_page_018', true)) {
                $classes[] = 'petshop-commercial-managed';
            }
        }

        return $classes;
    }
);

/*
 * Plano 046: a galeria do produto abre em tela cheia (PhotoSwipe) ao clicar.
 * O Blocksy só declara wc-product-gallery-lightbox e renderiza o gatilho quando
 * este theme mod vale "yes"; a loja mantém o recurso sempre ligado.
 */
add_filter('theme_mod_has_product_single_lightbox', static fn (): string => 'yes');

add_action(
    'after_setup_theme',
    static function (): void {
        add_theme_support('woocommerce');
        add_theme_support('title-tag');
        add_theme_support('custom-logo', [
            'height' => 140,
            'width' => 458,
            'flex-height' => true,
            'flex-width' => true,
        ]);

        register_nav_menus([
            'petshop-primary' => __('Navegação principal', 'petshop-theme'),
            'petshop-footer' => __('Navegação do rodapé', 'petshop-theme'),
        ]);

        add_theme_support('editor-styles');
        add_editor_style([
            'style.css',
            'assets/css/editor-storefront.css',
            'assets/css/account-login.css',
        ]);
    }
);

add_filter(
    'get_product_search_form',
    static function (string $form): string {
        if (preg_match('/class="[^"]*search-field[^"]*"[^>]*\baria-label=/', $form)) {
            return $form;
        }

        if (preg_match('/<label\b[^>]*\bfor="[^"]*"/', $form)) {
            return $form;
        }

        $label = esc_attr__('Buscar produtos', 'petshop-theme');

        return (string) preg_replace(
            '/(<input[^>]*class="[^"]*search-field[^"]*"[^>]*)(>)/',
            '$1 aria-label="' . $label . '"$2',
            $form,
            1
        );
    }
);

/**
 * @param non-empty-string $url
 * @param non-empty-string $label
 * @param 'support'|'wishlist'|'account' $iconKey
 */
function petshop_render_header_action(string $url, string $label, string $iconKey): void
{
    $icons = [
        'support' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>',
        'wishlist' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>',
        'account' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
    ];

    if (!isset($icons[$iconKey])) {
        return;
    }

    ?>
    <a href="<?php echo esc_url($url); ?>" class="petshop-header-action petshop-header-action--<?php echo esc_attr($iconKey); ?>" aria-label="<?php echo esc_attr($label); ?>">
        <span class="petshop-header-action__icon" aria-hidden="true">
            <?php echo $icons[$iconKey]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?>
            <?php if ($iconKey === 'wishlist') : ?>
                <span class="petshop-header-action__count" data-petshop-wishlist-count hidden>0</span>
            <?php endif; ?>
        </span>
        <span class="petshop-header-action__label"><?php echo esc_html($label); ?></span>
    </a>
    <?php
}

add_action(
    'wp_body_open',
    static function (): void {
        $petshopDefault = static fn (string $id): mixed => class_exists(\Petshop\Core\Settings\DefaultSettings::class)
            ? \Petshop\Core\Settings\DefaultSettings::get($id)
            : null;
        $benefitText = trim((string) preg_replace(
            '/\s+/u',
            ' ',
            (string) get_theme_mod(
                'petshop_benefit_text',
                $petshopDefault('petshop_benefit_text')
            )
        ));
        $benefitUrl = (string) get_theme_mod('petshop_benefit_url', '');
        $supportUrl = trim((string) get_theme_mod('petshop_footer_whatsapp', ''));
        if ($supportUrl === '') {
            $supportPageId = (int) get_theme_mod('petshop_support_page', 0);
            $supportPage = $supportPageId > 0 ? get_post($supportPageId) : null;
            $supportUrl = $supportPage instanceof \WP_Post && $supportPage->post_status === 'publish'
                ? (string) get_permalink($supportPage)
                : '';
        }
        $supportLabel = trim((string) get_theme_mod('petshop_support_label', $petshopDefault('petshop_support_label')));
        $checkoutAssuranceText = trim((string) get_theme_mod(
            'petshop_checkout_assurance_text',
            $petshopDefault('petshop_checkout_assurance_text')
        ));
        $wishlistLabel = trim((string) get_theme_mod('petshop_wishlist_label', $petshopDefault('petshop_wishlist_label')));
        $wishlistUrl = class_exists(\Petshop\Core\StorefrontWishlist::class)
            ? \Petshop\Core\StorefrontWishlist::getPageUrl()
            : '';
        $accountLabel = trim((string) get_theme_mod('petshop_account_label', $petshopDefault('petshop_account_label')));
        $accountUrl = class_exists('WooCommerce')
            ? (string) wc_get_page_permalink('myaccount')
            : wp_login_url();
        ?>
        <?php if (trim($benefitText) !== '') : ?>
            <aside class="petshop-promo-bar" aria-label="<?php esc_attr_e('Mensagem promocional', 'petshop-theme'); ?>">
                <div class="ct-container">
                    <?php if ($benefitUrl !== '') : ?>
                        <a href="<?php echo esc_url($benefitUrl); ?>"><?php echo esc_html($benefitText); ?></a>
                    <?php else : ?>
                        <span><?php echo esc_html($benefitText); ?></span>
                    <?php endif; ?>
                </div>
            </aside>
        <?php endif; ?>
        <header class="petshop-commercial-header" itemscope itemtype="https://schema.org/WPHeader">
            <div class="petshop-commercial-header__main ct-container">
                <?php if (has_nav_menu('petshop-primary')) : ?>
                    <button class="petshop-commercial-header__menu-toggle" type="button" aria-label="<?php esc_attr_e('Abrir categorias', 'petshop-theme'); ?>" aria-expanded="false" aria-controls="petshop-commercial-menu-panel">
                        <span class="petshop-commercial-header__menu-icon" aria-hidden="true"></span>
                    </button>
                <?php endif; ?>
                <div class="petshop-commercial-header__brand" itemscope itemtype="https://schema.org/Organization">
                    <?php if (has_custom_logo()) : ?>
                        <?php the_custom_logo(); ?>
                    <?php else : ?>
                        <a href="<?php echo esc_url(home_url('/')); ?>" rel="home"><?php echo esc_html(get_bloginfo('name')); ?></a>
                    <?php endif; ?>
                </div>
                <?php if ($checkoutAssuranceText !== '') : ?>
                    <div class="petshop-checkout-header__assurance" data-petshop-checkout-assurance aria-label="<?php esc_attr_e('Status do checkout', 'petshop-theme'); ?>">
                        <span class="petshop-checkout-header__assurance-mark" aria-hidden="true"></span>
                        <span><?php echo esc_html($checkoutAssuranceText); ?></span>
                    </div>
                <?php endif; ?>
                <?php if (class_exists('WooCommerce')) : ?>
                    <div class="petshop-commercial-header__search">
                        <?php get_product_search_form(); ?>
                    </div>
                <?php endif; ?>
                <nav class="petshop-commercial-header__actions" aria-label="<?php esc_attr_e('Conta e atendimento', 'petshop-theme'); ?>">
                    <?php if ($supportUrl !== '' && $supportLabel !== '') : ?>
                        <?php petshop_render_header_action($supportUrl, $supportLabel, 'support'); ?>
                    <?php endif; ?>
                    <?php if ($wishlistUrl !== '' && $wishlistLabel !== '') : ?>
                        <?php petshop_render_header_action($wishlistUrl, $wishlistLabel, 'wishlist'); ?>
                    <?php endif; ?>
                    <?php if ($accountLabel !== '') : ?>
                        <?php petshop_render_header_action($accountUrl, $accountLabel, 'account'); ?>
                    <?php endif; ?>
                    <?php if (class_exists('WooCommerce')) : ?>
                        <?php echo do_blocks('<!-- wp:woocommerce/mini-cart /-->'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php endif; ?>
                </nav>
            </div>
            <?php if (has_nav_menu('petshop-primary')) : ?>
                <div class="petshop-commercial-header__menu-overlay" data-petshop-menu-overlay hidden></div>
                <div class="petshop-commercial-header__navigation">
                    <div class="ct-container">
                        <div id="petshop-commercial-menu-panel" class="petshop-commercial-header__menu-panel" aria-label="<?php esc_attr_e('Categorias e coleções', 'petshop-theme'); ?>">
                            <div class="petshop-commercial-header__drawer-head">
                                <strong><?php esc_html_e('Categorias', 'petshop-theme'); ?></strong>
                                <button class="petshop-commercial-header__drawer-close" type="button" aria-label="<?php esc_attr_e('Fechar categorias', 'petshop-theme'); ?>">
                                    <span aria-hidden="true">&times;</span>
                                </button>
                            </div>
                        <?php
                        wp_nav_menu([
                            'theme_location' => 'petshop-primary',
                            'container' => 'nav',
                            'container_aria_label' => __('Categorias e coleções', 'petshop-theme'),
                            'menu_class' => 'petshop-commercial-menu',
                            'depth' => 2,
                            'fallback_cb' => false,
                        ]);
                        ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </header>
        <?php
    },
    5
);

add_action(
    'wp_enqueue_scripts',
    static function (): void {
        $theme = wp_get_theme();
        $version = (string) $theme->get('Version');

        wp_enqueue_style(
            'petshop-theme-fonts',
            'https://fonts.googleapis.com/css2?family=Nunito+Sans:ital,wght@0,400;0,600;0,700;0,800;1,600&display=swap',
            [],
            null
        );

        wp_enqueue_style(
            'petshop-theme',
            get_stylesheet_uri(),
            ['petshop-theme-fonts'],
            $version
        );
        if (function_exists('is_account_page') && is_account_page() && !is_user_logged_in() && !is_wc_endpoint_url()) {
            wp_enqueue_style('petshop-account-login', get_stylesheet_directory_uri() . '/assets/css/account-login.css',
                ['petshop-theme', 'petshop-account-registration'],
                (string) filemtime(get_stylesheet_directory() . '/assets/css/account-login.css'));
        }

        wp_enqueue_script(
            'petshop-commercial-menu',
            get_stylesheet_directory_uri() . '/assets/js/commercial-menu.js',
            [],
            $version,
            true
        );
        if (function_exists('is_product') && is_product()) {
            wp_enqueue_script('petshop-product-lightbox',
                get_stylesheet_directory_uri() . '/assets/js/product-lightbox.js', [], $version, true);
            wp_add_inline_script('petshop-product-lightbox', 'window.petshopProductLightbox=' . wp_json_encode([
                'open' => __('Ampliar imagem', 'petshop-theme'),
            ]) . ';', 'before');
        }
        if (function_exists('is_checkout') && is_checkout() && !is_order_received_page() && !is_checkout_pay_page()) {
            wp_enqueue_script('petshop-checkout-address-layout',
                get_stylesheet_directory_uri() . '/assets/js/checkout-address-layout.js', [], $version, true);
            wp_add_inline_script('petshop-checkout-address-layout', 'window.petshopAddressLayout=' . wp_json_encode([
                'recipient' => __('Destinatário', 'petshop-theme'),
                'address' => __('Endereço', 'petshop-theme'),
            ]) . ';', 'before');

            // Rótulo e texto de exemplo do bloco nativo de observações (Personalizar → Conteúdo da loja).
            $notesDefault = static fn (string $id): string => class_exists(\Petshop\Core\Settings\DefaultSettings::class)
                ? (string) \Petshop\Core\Settings\DefaultSettings::get($id)
                : '';
            $notesStrings = array_filter([
                'Add a note to your order' => trim((string) get_theme_mod(
                    'petshop_checkout_notes_label',
                    $notesDefault('petshop_checkout_notes_label')
                )),
                'Notes about your order, e.g. special notes for delivery.' => trim((string) get_theme_mod(
                    'petshop_checkout_notes_placeholder',
                    $notesDefault('petshop_checkout_notes_placeholder')
                )),
            ]);
            if ($notesStrings !== []) {
                wp_enqueue_script('wp-hooks');
                wp_add_inline_script('wp-hooks', sprintf(
                    '(function(map){wp.hooks.addFilter("i18n.gettext_woocommerce","petshop/checkout-notes",function(t,text){return Object.prototype.hasOwnProperty.call(map,text)?map[text]:t;});})(%s);',
                    wp_json_encode($notesStrings)
                ));
            }
        }
    }
);

add_action(
    'enqueue_block_editor_assets',
    static function (): void {
        wp_enqueue_style(
            'petshop-theme-fonts',
            'https://fonts.googleapis.com/css2?family=Nunito+Sans:ital,wght@0,400;0,600;0,700;0,800;1,600&display=swap',
            [],
            null
        );
    }
);
