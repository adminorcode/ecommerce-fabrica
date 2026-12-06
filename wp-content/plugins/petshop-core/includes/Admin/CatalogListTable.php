<?php

declare(strict_types=1);

namespace Petshop\Core\Admin;

defined('ABSPATH') || exit;

final class CatalogListTable
{
    public static function bootstrap(): void
    {
        add_action('admin_enqueue_scripts', [self::class, 'enqueueAdminAssets']);
    }

    public static function enqueueAdminAssets(string $hook): void
    {
        if (!in_array($hook, ['edit-tags.php', 'edit.php', 'upload.php'], true)) {
            return;
        }

        $cssPath = plugin_dir_path(PETSHOP_CORE_FILE) . 'assets/css/catalog-list.css';
        wp_enqueue_style(
            'petshop-catalog-list',
            plugins_url('assets/css/catalog-list.css', PETSHOP_CORE_FILE),
            [],
            is_file($cssPath) ? (string) filemtime($cssPath) : '1.0.0'
        );
    }
}
