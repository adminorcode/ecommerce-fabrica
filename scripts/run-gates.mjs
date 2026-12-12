import { spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, writeFileSync, unlinkSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const isWindows = process.platform === 'win32';
const args = process.argv.slice(2);
const browser = args.includes('--browser');
const pdp = args.includes('--pdp');
const cart = args.includes('--cart');
const contentAudit = args.includes('--content-audit');
const skipProvision = args.includes('--skip-provision');
const changed = args.includes('--changed');

const run = (command, commandArgs, options = {}) => {
    const result = spawnSync(command, commandArgs, {
        cwd: root,
        stdio: options.capture ? ['ignore', 'pipe', 'pipe'] : 'inherit',
        encoding: 'utf8',
        env: { ...process.env, ...(options.env || {}) },
    });

    if ((result.status ?? 1) !== 0) {
        if (options.capture) {
            process.stderr.write(result.stderr || result.stdout || '');
        }
        throw new Error(`${command} ${commandArgs.join(' ')} falhou com codigo ${result.status ?? 1}`);
    }

    return options.capture ? (result.stdout || '').trim() : '';
};

const dockerCli = (...wpArgs) => run('docker', ['compose', '--profile', 'tools', 'run', '--rm', '--no-deps', 'cli', 'wp', ...wpArgs]);
const dockerCliOutput = (...wpArgs) => run('docker', ['compose', '--profile', 'tools', 'run', '--rm', '--no-deps', 'cli', 'wp', ...wpArgs], { capture: true });
const evalFile = (script) => script.includes('042-')
    ? dockerCli('eval', `require "/var/www/html/scripts/${script}";`)
    : dockerCli('eval-file', `/var/www/html/scripts/${script}`);

const changedFiles = () => {
    const tracked = run('git', ['diff', '--name-only', '--diff-filter=ACMRTUXB', 'HEAD'], { capture: true })
        .split(/\r?\n/)
        .filter(Boolean);
    const untracked = run('git', ['ls-files', '--others', '--exclude-standard'], { capture: true })
        .split(/\r?\n/)
        .filter(Boolean);

    return [...new Set([...tracked, ...untracked])]
        .filter((file) => !file.startsWith('.opencode/') && file !== 'opencode.json' && !file.startsWith('.local/'))
        .sort();
};

const containerPhpPath = (file) => {
    if (file.startsWith('wp-content/')) {
        return `/var/www/html/${file}`;
    }
    if (file.startsWith('scripts/')) {
        return `/var/www/html/${file}`;
    }

    return null;
};

const runtimePath = (file) => {
    if (file.startsWith('wp-content/plugins/petshop-core/') || file.startsWith('wp-content/themes/petshop-theme/') || file.startsWith('scripts/')) {
        return `/var/www/html/${file}`;
    }

    return null;
};

const versionedThirdPartyPluginPrefixes = [
    'wp-content/plugins/melhor-envio-cotacao/',
    'wp-content/plugins/woo-better-shipping-calculator-for-brazil/',
];

const isVersionedThirdPartyPluginFile = (file) => versionedThirdPartyPluginPrefixes.some((prefix) => file.startsWith(prefix));

const syncChangedRuntimeFiles = (files) => {
    for (const file of files) {
        const destination = runtimePath(file);
        if (destination === null || !existsSync(join(root, file))) {
            continue;
        }

        const destinationDirectory = destination.split('/').slice(0, -1).join('/');
        run('docker', ['exec', 'petshop-wordpress-1', 'mkdir', '-p', destinationDirectory]);
        run('docker', ['cp', file, `petshop-wordpress-1:${destination}`]);
    }
};

const lintChangedFiles = (files) => {
    for (const file of files) {
        if (isVersionedThirdPartyPluginFile(file)) {
            continue;
        }

        if (file.endsWith('.mjs') || file.endsWith('.js')) {
            if (file.startsWith('scripts/') && existsSync(join(root, file))) {
                run('node', ['--check', file]);
            }
        }

        if (file.endsWith('.php')) {
            const phpPath = containerPhpPath(file);
            if (phpPath !== null) {
                run('docker', ['compose', '--profile', 'tools', 'run', '--rm', '--no-deps', 'cli', 'php', '-l', phpPath]);
            }
        }
    }
};

const ensureLocalDir = () => {
    mkdirSync(join(root, '.local'), { recursive: true });
};

const runFocusedProvision = (suites) => {
    if (suites.has('shipping-integrity-041') && !skipProvision) {
        const fixture = dockerCliOutput('eval-file', '/var/www/html/scripts/setup-041-browser-customer.php');
        ensureLocalDir();
        writeFileSync(join(root, '.local', '041-browser-fixture.json'), fixture);
    }
    if (skipProvision) {
        return false;
    }

    if (suites.has('storefront') || suites.has('commercial') || suites.has('product-grid') || suites.has('order-received-030') || suites.has('search-032')) {
        dockerCli('eval', 'Petshop\\Core\\StorefrontCatalog::maybeEnsureCategories();');
        dockerCli('eval', 'Petshop\\Core\\StorefrontExperience::maybeEnsureStorefront();');
    }

    if (suites.has('commercial') || suites.has('search-032')) {
        evalFile('seed-storefront-placeholders.php');
        evalFile('seed-013-catalog-samples.php');
    }

    if (suites.has('commercial')) {
        evalFile('seed-animal-republik-launches.php');
        evalFile('sync-commercial-page-catalog-links.php');
    }

    if (suites.has('product-card-031')) {
        evalFile('setup-031-product-card-fixture.php');
    }

    return true;
};

const runFocusedCleanup = (suites) => {
    try {
        if (suites.has('shipping-integrity-041')) {
            try { evalFile('cleanup-041-browser-customer.php'); }
            finally {
                const fixturePath = join(root, '.local', '041-browser-fixture.json');
                if (existsSync(fixturePath)) unlinkSync(fixturePath);
            }
        }
    } finally {
        if (suites.has('product-card-031')) evalFile('cleanup-031-product-card-fixture.php');
    }
};

const classifySuites = (files) => {
    const suites = new Set();
    const browserScripts = new Set();

    for (const file of files) {
        if (file === 'package.json' || file === 'scripts/run-gates.mjs' || file === 'scripts/run-gates.sh' || file === 'scripts/run-gates.ps1') {
            suites.add('runner');
            browserScripts.add('validate-037-cart-auto-update-browser.mjs');
            browserScripts.add('validate-039-cart-qty-browser.mjs');
        }
        if (file.startsWith('docs/') || file.startsWith('Plans/')) {
            suites.add('docs');
        }
        if (
            file.includes('ProductGridBlock.php')
            || file.startsWith('wp-content/plugins/petshop-core/blocks/product-grid/')
            || file.startsWith('wp-content/plugins/petshop-core/blocks/build/product-grid')
            || file.includes('validate-016-product-grid')
        ) {
            suites.add('product-grid');
            browserScripts.add('validate-016-product-grid-browser.mjs');
        }
        if (
            file.includes('StorefrontProvisioning.php')
            || file.includes('StorefrontProvisioner.php')
            || file.includes('class-storefront-experience.php')
        ) {
            suites.add('storefront');
        }
        if (
            file.includes('018-commercial')
            || file.includes('animal-republik')
            || file.includes('sync-commercial-page-catalog-links')
            || file.includes('commercial-animal-republik')
            || file.includes('commercial-premium')
        ) {
            suites.add('commercial');
            browserScripts.add('validate-018-commercial-pages-browser.mjs');
        }
        if (file.includes('validate-no-theme-hero') || file.startsWith('wp-content/themes/petshop-theme/')) {
            suites.add('theme');
            browserScripts.add('validate-no-theme-hero-browser.mjs');
        }
        if (file.includes('005-session-01')) {
            suites.add('storefront-005-01');
            browserScripts.add('validate-005-session-01-browser.mjs');
        }
        if (file.includes('005-session-02')) {
            suites.add('storefront-005-02');
            browserScripts.add('validate-005-session-02-browser.mjs');
        }
        if (file.includes('005-catalog-layout')) {
            browserScripts.add('validate-005-catalog-layout-browser.mjs');
        }
        if (
            file.includes('CatalogFilter.php')
            || file.includes('catalog-filter.js')
            || file.includes('validate-021-catalog-filters')
            || file.startsWith('wp-content/themes/petshop-theme/')
        ) {
            browserScripts.add('validate-021-catalog-filters-browser.mjs');
        }
        if (
            file.includes('032-busca-lupa-enter-resultados')
            || file.includes('SearchExperience.php')
            || file.includes('CatalogFilter.php')
            || file.includes('storefront-search.js')
            || file.includes('validate-032-search')
            || file.startsWith('wp-content/themes/petshop-theme/')
        ) {
            suites.add('search-032');
            browserScripts.add('validate-032-search-browser.mjs');
        }
        if (
            file.includes('031-card-variavel-comprar-preco')
            || file.includes('product-card.js')
            || file.includes('class-storefront-product-card.php')
            || file.startsWith('wp-content/themes/petshop-theme/')
            || file.includes('validate-031-product-card')
            || file.includes('setup-031-product-card-fixture')
            || file.includes('cleanup-031-product-card-fixture')
        ) {
            suites.add('product-card-031');
            browserScripts.add('validate-031-product-card-browser.mjs');
        }
        if (file.includes('005-pdp')) {
            browserScripts.add('validate-005-pdp-browser.mjs');
        }
        if (file.includes('005-cart')) {
            browserScripts.add('validate-005-cart-browser.mjs');
        }
        if (file.includes('013-')) {
            suites.add('checkout-013');
            browserScripts.add('validate-013-browser.mjs');
        }
        if (
            file.includes('025-cadastro-senha-escolhida')
            || file.includes('AccountRegistration')
            || file.includes('AccountPrivacy')
            || file.includes('account-registration')
            || file.includes('checkout-account-password-confirmation')
            || file.includes('validate-025-account-registration')
            || file.includes('GuestAccount.php')
            || file.includes('AddressLookup')
        ) {
            suites.add('account-025');
            browserScripts.add('validate-025-account-registration-browser.mjs');
        }
        if (file.includes('042-') || file.includes('AccountLoginContent') || file.includes('account-login')
            || file.includes('account-registration')) {
            suites.add('login-042');
            browserScripts.add('validate-042-login-browser.mjs');
            browserScripts.add('validate-042-editor-browser.mjs');
        }
        if (file.includes('014-identity') || file.includes('validate-014-docs-and-tokens')) {
            suites.add('identity-014');
        }
        if (file.includes('015-support')) {
            suites.add('support-015');
        }
        if (
            file.includes('CategoryIcons')
            || file.includes('category-icon')
            || file.includes('CategoryGrid')
            || file.includes('CategoryTermMeta')
            || file.includes('validate-022-category-icons')
            || file.includes('022-icones-vitrine')
        ) {
            suites.add('category-icons-022');
            browserScripts.add('validate-022-category-icons-browser.mjs');
        }
        if (
            file.includes('Personalization')
            || file.includes('personalizer')
            || file.includes('personalizable-products')
            || file.includes('validate-012-personalization')
            || file.includes('validate-012-personalizer')
            || file.includes('012-bandana')
            || file.includes('012-browser-fixture')
            || file.includes('012-personalizador')
            || file.includes('012-sessoes-00')
            || file.includes('guia-personalizacao')
            || file.includes('operacao-personalizacoes')
        ) {
            suites.add('personalization-012');
            browserScripts.add('validate-012-personalizer-browser.mjs');
            browserScripts.add('validate-012-personalizer-accessibility.mjs');
            browserScripts.add('validate-012-personalizer-selection.mjs');
            browserScripts.add('validate-012-bandana-shape-browser.mjs');
        }
        if (
            file.includes('Personalization')
            || file.includes('personalizer')
            || file.includes('personalization-admin')
            || file.includes('045-')
        ) {
            suites.add('photo-preview-045');
            browserScripts.add('validate-045-photo-preview-browser.mjs');
            browserScripts.add('validate-045-photo-admin-browser.mjs');
        }
        if (
            file.includes('046-')
            || file.includes('product-lightbox')
            || file === 'wp-content/themes/petshop-theme/functions.php'
            || file === 'wp-content/themes/petshop-theme/style.css'
        ) {
            suites.add('product-lightbox-046');
            browserScripts.add('validate-046-product-lightbox-browser.mjs');
        }
        if (
            file.includes('030-frase-pedido-recebido')
            || file.includes('OrderReceivedMessage')
            || file.includes('validate-030')
            || file.includes('petshop_order_received_text')
        ) {
            suites.add('order-received-030');
            browserScripts.add('validate-030-order-received-browser.mjs');
        }
        if (
            file.includes('034-layout-emails-compra')
            || file.includes('TransactionalEmails')
            || file.includes('validate-034-emails')
            || file.includes('petshop_email_')
        ) {
            suites.add('emails-034');
        }
        if (
            file.includes('039-quantidade-carrinho')
            || file.includes('CartQuantityStability')
            || file.includes('cart-quantity-guard')
            || file.includes('cart-quantity-stability')
            || file.includes('validate-039-cart-qty')
        ) {
            suites.add('shipping-quote-destination');
            suites.add('cart-qty-039');
            browserScripts.add('validate-039-cart-qty-browser.mjs');
            suites.add('cart-auto-update-037');
            browserScripts.add('validate-037-cart-auto-update-browser.mjs');
        }
        if (
            file.includes('037-atualizacao-automatica-valores-carrinho')
            || file.includes('validate-037-cart-auto-update')
        ) {
            suites.add('cart-auto-update-037');
            browserScripts.add('validate-037-cart-auto-update-browser.mjs');
            suites.add('cart-qty-039');
            browserScripts.add('validate-039-cart-qty-browser.mjs');
        }
        if (
            file.includes('035-dropdown-subcategorias-menu-comercial')
            || file.includes('commercial-menu')
            || file.includes('validate-035-menu-dropdown')
            || file === 'wp-content/themes/petshop-theme/functions.php'
            || file === 'wp-content/themes/petshop-theme/style.css'
        ) {
            suites.add('menu-035');
            browserScripts.add('validate-035-menu-dropdown-browser.mjs');
        }
        if (
            file.includes('026-checkout-dados-salvos-viacep')
            || file.includes('CheckoutCustomerData')
            || file.includes('AddressLookup')
            || file.includes('address-lookup')
            || file.includes('validate-026-checkout')
            || file.includes('validate-041-checkout-address')
        ) {
            suites.add('checkout-026');
            browserScripts.add('validate-026-checkout-browser.mjs');
            browserScripts.add('validate-041-checkout-address-browser.mjs');
        }
        if (
            file.includes('043-desconto-meio-pagamento')
            || file.includes('PaymentDiscount')
            || file.includes('payment-discount')
            || file.includes('validate-043-payment-discount')
            || file.includes('setup-043-payment-discount-fixture')
            || file.includes('cleanup-043-payment-discount-fixture')
            || file.includes('create-043-variable-discount')
        ) {
            suites.add('payment-discount-043');
            browserScripts.add('validate-043-payment-discount-browser.mjs');
        }
        if (
            file.includes('041-integridade-frete-carrinho-checkout')
            || file.includes('ShippingQuoteCartExtension')
            || file.includes('CartBlocksIntegration')
            || file.includes('CartShippingQuoteBlocksIntegration')
            || file.includes('validate-041-shipping-destination')
            || file.includes('validate-041-shipping-preview')
            || file.includes('validate-041-cart-consistency')
            || file.includes('validate-041-cart-delivery')
            || file.includes('validate-041-delivery-performance')
            || file.includes('validate-041-shipping-selection-cache')
            || file.includes('ShippingRateSelection')
            || file.includes('validate-041-address-races')
            || file.includes('validate-041-product-quote')
            || file.includes('validate-041-quote-preference')
            || file.includes('validate-041-cart-operations')
            || file.includes('validate-041-cart-request-coordinator')
            || file.includes('validate-041-cart-estimate')
            || file.includes('validate-041-cart-performance')
            || file.includes('validate-041-cart-concurrency')
            || file.includes('validate-041-native-commerce')
            || file.includes('validate-041-runner-cleanup')
            || file.includes('041-editor')
            || file.startsWith('wp-content/plugins/petshop-core/assets/src/shared/')
            || file.includes('cart-shipping-quote-block')
            || file.startsWith('wp-content/plugins/petshop-core/assets/src/cart-shipping-quote/')
        ) {
            suites.add('shipping-integrity-041');
            browserScripts.add('validate-041-cart-consistency-browser.mjs');
            browserScripts.add('validate-041-address-races-browser.mjs');
            browserScripts.add('validate-041-product-quote-browser.mjs');
            browserScripts.add('validate-041-editor-browser.mjs');
            browserScripts.add('validate-041-cart-delivery-browser.mjs');
            browserScripts.add('validate-041-cart-concurrency-browser.mjs');
            browserScripts.add('validate-041-cart-performance-browser.mjs');
            browserScripts.add('validate-041-cart-failures-browser.mjs');
            browserScripts.add('validate-041-delivery-performance-browser.mjs');
        }
        if (
            file.includes('ShippingQuoteDestination')
            || file.includes('BrazilianPostcode')
            || file.includes('validate-shipping-quote-destination')
        ) {
            suites.add('shipping-quote-destination');
        }
        if (
            file.includes('027-calculadora-frete-hub')
            || file.includes('036-dependencias-frete-checkout-versionadas')
            || file.includes('ShippingQuotes')
            || file.includes('ProductDetails.php')
            || file.includes('product-experience.js')
            || file.includes('validate-027-shipping-hub')
            || file.includes('validate-036-versioned-shipping-dependencies')
            || file.startsWith('wp-content/plugins/melhor-envio-cotacao/')
            || file.startsWith('wp-content/plugins/woo-better-shipping-calculator-for-brazil/')
        ) {
            suites.add('shipping-hub-027');
            suites.add('shipping-quote-destination');
            suites.add('shipping-dependencies-036');
            browserScripts.add('validate-027-shipping-hub-browser.mjs');
        }
        if (
            file.includes('023-rodape')
            ||             file.includes('validate-023-footer')
            || file.includes('petshop_footer')
            || file.includes('institutional-footer')
            || (file.includes('DefaultSettings.php') && file.includes('petshop-core'))
            || file.includes('Admin/Customizer.php')
        ) {
            suites.add('footer-023');
            browserScripts.add('validate-023-footer-browser.mjs');
        }
        if (
            file.includes('home-campaign')
            || file.includes('HomeCampaign')
            || file.includes('class-home-campaign-blocks')
            || file.includes('validate-024-home-campaigns')
            || file.includes('024-carrossel-banner')
        ) {
            suites.add('campaigns-024');
            browserScripts.add('validate-024-home-campaigns-carousel-browser.mjs');
        }
    }

    return { suites, browserScripts };
};

const runFocusedSuites = (suites) => {
    if (suites.has('docs') || suites.has('identity-014') || suites.has('runner')) {
        run('node', ['scripts/validate-014-docs-and-tokens.mjs']);
    }
    if (suites.has('storefront')) {
        evalFile('validate-storefront.php');
    }
    if (suites.has('storefront-005-01')) {
        evalFile('validate-005-session-01.php');
        evalFile('test-005-session-01-persistence.php');
    }
    if (suites.has('storefront-005-02')) {
        evalFile('validate-005-session-02.php');
        evalFile('test-005-session-02-persistence.php');
    }
    if (suites.has('checkout-013')) {
        evalFile('validate-013-hpos.php');
        evalFile('validate-013-security.php');
        evalFile('test-013-persistence.php');
    }
    if (suites.has('account-025')) {
        evalFile('validate-025-account-registration.php');
    }
    if (suites.has('login-042')) {
        evalFile('validate-042-login.php');
    }
    if (suites.has('identity-014')) {
        evalFile('validate-014-identity-campaigns.php');
    }
    if (suites.has('support-015')) {
        evalFile('validate-015-support-section.php');
    }
    if (suites.has('category-icons-022')) {
        evalFile('validate-022-category-icons.php');
    }
    if (suites.has('personalization-012')) {
        evalFile('validate-012-personalization.php');
        dockerCli('eval', 'require "/var/www/html/scripts/validate-012-editor-contract.php";');
        evalFile('smoke-012-order-flow.php');
    }
    if (suites.has('photo-preview-045')) {
        run('docker', ['compose', '--profile', 'tools', 'run', '--rm', '--no-deps', 'cli', 'sh', '-lc', 'cd /var/www/html/wp-content/plugins/petshop-core && ./vendor/bin/phpunit tests/PreviewPhotoSetTest.php']);
        const fixture = dockerCliOutput('eval', 'require "/var/www/html/scripts/setup-045-photo-preview-fixture.php";');
        ensureLocalDir();
        writeFileSync(join(root, '.local', '045-photo-preview-fixture.json'), fixture);
        evalFile('validate-045-photo-preview.php');
    }
    if (suites.has('product-lightbox-046')) {
        evalFile('validate-046-product-lightbox.php');
        const samples = dockerCliOutput('eval-file', '/var/www/html/scripts/setup-046-lightbox-samples.php');
        ensureLocalDir();
        writeFileSync(join(root, '.local', '046-lightbox-samples.json'), samples);
    }
    if (suites.has('footer-023')) {
        evalFile('validate-023-footer.php');
    }
    if (suites.has('campaigns-024')) {
        evalFile('validate-024-home-campaigns-carousel.php');
    }
    if (suites.has('order-received-030')) {
        evalFile('validate-030.php');
    }
    if (suites.has('shipping-hub-027')) {
        evalFile('validate-027-shipping-hub.php');
    }
    if (suites.has('shipping-quote-destination')) {
        evalFile('validate-shipping-quote-destination.php');
    }
    if (suites.has('shipping-integrity-041')) {
        evalFile('validate-041-shipping-destination.php');
        evalFile('validate-041-shipping-preview.php');
        dockerCli('eval', 'require "/var/www/html/scripts/validate-041-shipping-selection-cache.php";');
        evalFile('validate-041-block-persistence.php');
        evalFile('validate-041-native-commerce.php');
        run('docker', ['compose', '--profile', 'tools', 'run', '--rm', 'node', 'node', '/workspace/scripts/validate-041-quote-preference.mjs']);
        run('docker', ['compose', '--profile', 'tools', 'run', '--rm', 'node', 'node', '/workspace/scripts/validate-041-cart-operations.mjs']);
        run('docker', ['compose', '--profile', 'tools', 'run', '--rm', 'node', 'node', '/workspace/scripts/validate-041-cart-request-coordinator.mjs']);
        run('docker', ['compose', '--profile', 'tools', 'run', '--rm', 'node', 'node', '/workspace/scripts/validate-041-cart-estimate.mjs']);
        run('docker', ['compose', '--profile', 'tools', 'run', '--rm', 'node', 'node', '/workspace/scripts/validate-041-runner-cleanup.mjs']);
    }
    if (suites.has('shipping-dependencies-036')) {
        evalFile('validate-036-versioned-shipping-dependencies.php');
    }
    if (suites.has('search-032')) {
        evalFile('validate-032-search.php');
    }
    if (suites.has('product-card-031')) {
        run('node', ['scripts/validate-031-product-card.mjs']);
    }
    if (suites.has('payment-discount-043')) {
        evalFile('validate-043-payment-discount.php');
        run('docker', ['compose', '--profile', 'tools', 'run', '--rm', '--no-deps', 'cli', 'sh', '-lc', 'cd /var/www/html/wp-content/plugins/petshop-core && ./vendor/bin/phpunit tests/PaymentDiscountTest.php']);
    }
    if (suites.has('cart-qty-039')) {
        evalFile('validate-039-cart-qty.php');
    }
    if (suites.has('cart-auto-update-037')) {
        run('node', ['--check', 'scripts/validate-037-cart-auto-update-browser.mjs']);
    }
    if (suites.has('emails-034')) {
        evalFile('validate-034-emails.php');
    }
    if (suites.has('menu-035')) {
        evalFile('validate-035-menu-dropdown.php');
    }
    if (suites.has('checkout-026')) {
        evalFile('validate-026-checkout.php');
    }
    if (suites.has('product-grid')) {
        evalFile('validate-016-product-grid.php');
    }
    if (suites.has('commercial')) {
        evalFile('validate-018-commercial-pages.php');
        evalFile('validate-animal-republik-products.php');
    }
};

const runBrowserScripts = (browserScripts) => {
    if (!browser || browserScripts.size === 0) {
        return;
    }

    const originalHome = dockerCliOutput('option', 'get', 'home');
    const originalSiteUrl = dockerCliOutput('option', 'get', 'siteurl');
    const publicHome = process.env.PETSHOP_PUBLIC_URL || 'http://localhost:8888';
    const restoreHome = originalHome.includes('://wordpress') ? publicHome : originalHome;
    const restoreSiteUrl = originalSiteUrl.includes('://wordpress') ? publicHome : originalSiteUrl;
    try {
        dockerCli('option', 'update', 'home', 'http://wordpress');
        dockerCli('option', 'update', 'siteurl', 'http://wordpress');
        dockerCli('cache', 'flush');

        if (browserScripts.has('validate-041-editor-browser.mjs')) {
            const fixture = dockerCliOutput('eval-file', '/var/www/html/scripts/setup-041-editor-fixture.php');
            ensureLocalDir();
            writeFileSync(join(root, '.local', '041-editor-fixture.json'), fixture);
        }
        if (browserScripts.has('validate-042-editor-browser.mjs')) {
            const fixture = dockerCliOutput('eval', 'require "/var/www/html/scripts/setup-042-editor-fixture.php";');
            ensureLocalDir();
            writeFileSync(join(root, '.local', '042-editor-fixture.json'), fixture);
        }
        if (browserScripts.has('validate-012-personalizer-browser.mjs')) {
            dockerCli('eval', 'require "/var/www/html/scripts/provision-012-bandana-shape.php";');
            const fixture = dockerCliOutput('eval', 'require "/var/www/html/scripts/setup-012-browser-fixture.php";');
            ensureLocalDir();
            writeFileSync(join(root, '.local', '012-browser-fixture.json'), fixture);
        }
        for (const script of browserScripts) {
            try {
                run('docker', ['compose', '--profile', 'tools', 'run', '--rm', '-e', 'PETSHOP_BASE_URL=http://wordpress', '-e', 'PETSHOP_CANONICAL_HOST=wordpress', 'node', 'node', `/workspace/scripts/${script}`]);
            } finally {
                if (script === 'validate-042-login-browser.mjs') {
                    const report = join(root, '.local/evidence/042/report.json');
                    if (existsSync(report)) {
                        for (const email of JSON.parse(readFileSync(report, 'utf8')).fixtureEmails || []) {
                            const payload = Buffer.from(JSON.stringify(['cleanup', email])).toString('base64');
                            dockerCli('eval', `$args = json_decode(base64_decode("${payload}"), true); require "/var/www/html/scripts/validate-042-login.php";`);
                        }
                    }
                }
            }
        }
    } finally {
        try {
            if (browserScripts.has('validate-042-editor-browser.mjs')) {
                evalFile('cleanup-042-editor-fixture.php');
                const fixturePath = join(root, '.local', '042-editor-fixture.json');
                if (existsSync(fixturePath)) unlinkSync(fixturePath);
            }
            if (browserScripts.has('validate-041-editor-browser.mjs')) {
                evalFile('cleanup-041-editor-fixture.php');
                const fixturePath = join(root, '.local', '041-editor-fixture.json');
                if (existsSync(fixturePath)) unlinkSync(fixturePath);
            }
        } finally {
            try { dockerCli('option', 'update', 'home', restoreHome); }
            finally {
                try { dockerCli('option', 'update', 'siteurl', restoreSiteUrl); }
                finally { dockerCli('cache', 'flush'); }
            }
        }
    }
};

const runChangedValidation = () => {
    const files = changedFiles();
    if (files.length === 0) {
        console.log('validate:changed: nenhum arquivo alterado detectado.');
        return;
    }

    console.log(`validate:changed: ${files.length} arquivo(s) alterado(s) detectado(s).`);
    syncChangedRuntimeFiles(files);
    lintChangedFiles(files);

    const { suites, browserScripts } = classifySuites(files);
    let focusedProvisionRan = false;
    try {
        // Provision may create a fixture before a later step or JSON write fails.
        focusedProvisionRan = !skipProvision;
        runFocusedProvision(suites);
        runFocusedSuites(suites);
        runBrowserScripts(browserScripts);
    } finally {
        if (focusedProvisionRan) {
            runFocusedCleanup(suites);
        }
    }

    if (suites.size === 0 && (!browser || browserScripts.size === 0)) {
        console.log('validate:changed: apenas lint/check sintatico foi necessario para os arquivos alterados.');
        return;
    }

    console.log(`validate:changed: suites=${[...suites].sort().join(', ') || 'nenhuma'} browser=${browser ? [...browserScripts].sort().join(', ') || 'nenhum' : 'desativado'}`);
};

const runFullValidation = () => {
    const script = isWindows
        ? join(root, 'scripts', 'run-gates.ps1')
        : join(root, 'scripts', 'run-gates.sh');

    if (isWindows) {
        const pwshArgs = [
            '-NoProfile',
            '-ExecutionPolicy',
            'Bypass',
            '-File',
            script,
            ...(browser ? ['-Browser'] : []),
            ...(pdp ? ['-Pdp'] : []),
            ...(cart ? ['-Cart'] : []),
            ...(contentAudit ? ['-ContentAudit'] : []),
            ...(skipProvision ? ['-SkipProvision'] : []),
        ];
        run('powershell', pwshArgs);
        return;
    }

    if (!existsSync(script)) {
        console.error(`Script nao encontrado: ${script}`);
        process.exit(1);
    }

    run('bash', [
        script,
        ...(browser ? ['--browser'] : []),
        ...(pdp ? ['--pdp'] : []),
        ...(cart ? ['--cart'] : []),
        ...(contentAudit ? ['--content-audit'] : []),
        ...(skipProvision ? ['--skip-provision'] : []),
    ]);
};

try {
    if (changed) {
        runChangedValidation();
    } else {
        runFullValidation();
        runBrowserScripts(new Set(['validate-042-login-browser.mjs', 'validate-042-editor-browser.mjs']));
    }
} catch (error) {
    console.error(error instanceof Error ? error.message : String(error));
    process.exit(1);
}
