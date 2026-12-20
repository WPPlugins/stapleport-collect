<?php
/**
 * Plugin Name: Stapleport Collect
 * Description: Accept BSC USDT in WooCommerce with a separate payment address per order and server-side verification.
 * Version: 0.1.0
 * Author: Stapleport
 * Author URI: https://stapleport.com/
 * Requires at least: 6.5
 * WC tested up to: 11.3
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * Text Domain: stapleport-collect
 * License: GPL-2.0-or-later
 */

defined('ABSPATH') || exit;

use Automattic\WooCommerce\Utilities\FeaturesUtil;
use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

define('STAPLEPORT_COLLECT_FILE', __FILE__);
define('STAPLEPORT_COLLECT_VERSION', '0.1.0');

add_action('before_woocommerce_init', static function () {
    if (class_exists(FeaturesUtil::class)) {
        FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

add_action('plugins_loaded', static function () {
    if (!class_exists('WC_Payment_Gateway')) {
        return;
    }
    require_once __DIR__ . '/includes/collect.php';
    require_once __DIR__ . '/includes/orders.php';
    require_once __DIR__ . '/includes/gateway.php';
    require_once __DIR__ . '/includes/display.php';
    add_filter('woocommerce_payment_gateways', static function ($gateways) {
        $gateways[] = WC_Gateway_Stapleport_Collect::class;
        return $gateways;
    });
    add_action('stapleport_collect_check', [Stapleport_Collect_Orders::class, 'check']);
    add_action('woocommerce_thankyou_stapleport_collect', [Stapleport_Collect_Display::class, 'customer']);
    add_action('woocommerce_order_details_before_order_table', [Stapleport_Collect_Display::class, 'customer']);
    add_action('woocommerce_admin_order_data_after_order_details', [Stapleport_Collect_Display::class, 'admin']);
    add_action('admin_init', static function () {
        if (function_exists('wp_add_privacy_policy_content')) {
            wp_add_privacy_policy_content('Stapleport Collect', '<p>' . esc_html(WC_Gateway_Stapleport_Collect::privacy()) . '</p>');
        }
    });
}, 20);

add_action('woocommerce_blocks_payment_method_type_registration', static function ($registry) {
    if (class_exists(AbstractPaymentMethodType::class) && class_exists('WC_Gateway_Stapleport_Collect')) {
        require_once __DIR__ . '/includes/blocks.php';
        $registry->register(new Stapleport_Collect_Blocks());
    }
});
