<?php

declare(strict_types=1);

/**
 * Plugin Name: MM Multi-Location Inventory Reference
 * Description: Reference architecture for WooCommerce multi-location inventory synchronization.
 * Version: 1.0.0
 * Author: Medium & Message
 * Requires at least: 6.0
 * Requires PHP: 8.1
 * WC requires at least: 8.0
 * License: GPL-2.0-or-later
 * Text Domain: mm-inventory
 */

if (! defined('ABSPATH')) {
    exit;
}

define('MM_INVENTORY_VERSION', '1.0.0');
define('MM_INVENTORY_PLUGIN_FILE', __FILE__);
define('MM_INVENTORY_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('MM_INVENTORY_PLUGIN_URL', plugin_dir_url(__FILE__));

$autoload = MM_INVENTORY_PLUGIN_DIR . 'vendor/autoload.php';
if (file_exists($autoload)) {
    require_once $autoload;
}

add_action('plugins_loaded', static function (): void {
    if (! class_exists('WooCommerce')) {
        add_action('admin_notices', static function (): void {
            echo '<div class="notice notice-error"><p>';
            esc_html_e('MM Multi-Location Inventory Reference requires WooCommerce.', 'mm-inventory');
            echo '</p></div>';
        });
        return;
    }

    \MMInventory\Plugin::instance()->boot();
}, 20);

register_activation_hook(__FILE__, static function (): void {
    if (! class_exists('WooCommerce')) {
        deactivate_plugins(plugin_basename(__FILE__));
        wp_die(esc_html__('WooCommerce must be active to use this plugin.', 'mm-inventory'));
    }

    require_once MM_INVENTORY_PLUGIN_DIR . 'vendor/autoload.php';
    \MMInventory\Plugin::instance()->activate();
});

register_deactivation_hook(__FILE__, static function (): void {
    if (file_exists(MM_INVENTORY_PLUGIN_DIR . 'vendor/autoload.php')) {
        require_once MM_INVENTORY_PLUGIN_DIR . 'vendor/autoload.php';
        \MMInventory\Plugin::instance()->deactivate();
    }
});
