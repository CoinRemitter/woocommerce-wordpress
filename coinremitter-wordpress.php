<?php

/*
Plugin Name:        CoinRemitter Crypto Payment Gateway
Plugin URI:         https://coinremitter.com/plugins
Description:        <a href="https://coinremitter.com">coinremitter.com</a> CoinRemitter Crypto Payment Gateway.
Version:            1.2.5
Author:             CoinRemitter
Author URI:         https://coinremitter.com
Requires Plugins:   woocommerce
Requires at least:  6.8
Tested up to:       7.1
License:            GNU Version 3 or Any Later Version
License URI:        https://www.gnu.org/licenses/gpl-3.0.html
Text Domain:        coinremitter-crypto-payment-gateway
Domain Path:        /languages
WC requires at least: 7.0
WC tested up to:     10.9

 *
 * CoinRemitter Crypto Payment Gateway is free software:
 * you can redistribute/resell it and/or modify it under the terms of the
 * GNU General Public License as published by  the Free Software Foundation,
 * either version 2 of the License, or any later version.
 *
 * CoinRemitter Crypto Payment Gateway is distributed
 * in the hope that it will be useful, but WITHOUT ANY WARRANTY;
 * without even the implied warranty of MERCHANTABILITY or
 * FITNESS FOR A PARTICULAR PURPOSE.    
 * See the GNU General Public License for more details.
*/

if (!defined('ABSPATH')) {
    exit;
}

$wordpress_version = get_bloginfo('version');
$woocommerce_version = get_option('woocommerce_version');
define('COINREMITTER', 'coinremitter');
// Legacy key fallback for backward-compatibility with previously stored wallets
if (!defined('COINREMITTER_SKEY')) {
    define('COINREMITTER_SKEY', 'coinremitterdata');
}
define('COINREMITTER_CURL', 'https://api.coinremitter.com/v1');
DEFINE('COINREMITTER_PLUGIN_VERSION', '1.2.5');
DEFINE('WORDPRESS_VERSION', $wordpress_version);
DEFINE('WOOOCOMMERCE_VERSION', $woocommerce_version);
define('COINREMITTERWC', 'coinremitter-woocommerce');
define('COINREMITTERWC_AFFILIATE_KEY','coinremitter');
define('CR_PLUGIN_PATH', plugin_dir_url(__FILE__));
define('CR_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('COINREMITTER_WORDPRESS', true);
define('COINREMITTER_INV_PENDING', 0);
define('COINREMITTER_INV_PAID', 1);
define('COINREMITTER_INV_UNDER_PAID', 2);
define('COINREMITTER_INV_OVER_PAID', 3);
define('COINREMITTER_INV_EXPIRED', 4);



add_action('init', 'coinre_actions_call');
function coinre_actions_call()
{
    if (is_admin()) {
        // admin script
        add_action('admin_enqueue_scripts', 'coinremitter_wp_admin_script');
        
        // wallet add
        add_action('wp_ajax_coinremitter_wp_wallet_add', 'coinremitter_wp_wallet_add');

        // wallet edit
        add_action('wp_ajax_coinremitter_wp_wallet_edit', 'coinremitter_wp_wallet_edit');

        // wallet get (fetch for edit modal)
        add_action('wp_ajax_coinremitter_wp_wallet_get', 'coinremitter_wp_wallet_get');

        // wallet delete
        add_action('wp_ajax_coinremitter_wp_wallet_delete', 'coinremitter_wp_wallet_delete');

        // admin menu create
        add_action('admin_menu', 'coinremitter_wp_admin_menu');

        add_action('add_meta_boxes', 'coinremitter_cd_meta_box_add');

        // woocommerce setting page curency update
        add_action('update_option', 'track_currency_change', 10, 3);
        
    } 
}

add_filter('woocommerce_get_return_url', 'coinremitter_override_return_url', 20, 2);
add_action('plugins_loaded', 'coinremitter_wp_payment_gateways');

// Declare WooCommerce High-Performance Order Storage (HPOS) compatibility
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

add_action('wp_enqueue_scripts', 'coinremitter_wp_plugin_scripts', 20);
add_filter('body_class', 'add_custom_class_to_body');

// Webhook data
add_action('wc_ajax_coinremitter_webhook_data', 'coinremitter_webhook_data');
add_action('wc_ajax_nopriv_coinremitter_webhook_data', 'coinremitter_webhook_data');

// Cancel order action
add_action('wc_ajax_coinremitter_cancel_order', 'coinremitter_cancel_order');
add_action('wc_ajax_nopriv_coinremitter_cancel_order', 'coinremitter_cancel_order');

// Display custom meta data on the Order Received page
add_action('woocommerce_order_details_after_order_table', 'coinremitter_thank_you_field_display_cust_order_meta', 10, 1);
add_action('parse_request', 'callback_parse_request_coinremitter', 1);
add_action('wp_ajax_store_rel_value', 'store_rel_value');
add_action('wp_ajax_nopriv_store_rel_value', 'store_rel_value');
add_filter('woocommerce_payment_gateways', 'coinremitter_wp_gateway_class');
// Cron events (fiat rate update + cancel expired unpaid orders)
add_action('update_fiat_rate_hook', 'coinremitter_wp_update_fiat_rate');
add_action('coinremitter_cancel_expired_orders_hook', 'coinremitter_cancel_expired_orders');
add_action('init', 'coinremitter_wp_schedule_crons');
register_deactivation_hook(__FILE__, 'coinremitter_clear_scheduled_crons');
add_action('admin_notices', 'coinremitter_webhook_admin_notice');
add_action('woocommerce_order_status_cancelled', 'coinremitter_sync_wc_order_cancelled', 10, 2);
add_action('woocommerce_order_status_refunded', 'coinremitter_sync_wc_order_refunded', 10, 2);
add_action('before_delete_post', 'coinremitter_delete_order_records_legacy');
add_action('woocommerce_before_delete_order', 'coinremitter_delete_order_records');

/**
 * Sync CoinRemitter order status to EXPIRED for specific CoinRemitter statuses.
 *
 * @param int           $order_id           WooCommerce order ID.
 * @param WC_Order|null $order              WooCommerce order object.
 * @param int[]         $statuses_to_expire CoinRemitter order_status values to expire.
 */
function coinremitter_expire_order_statuses($order_id, $order, $statuses_to_expire)
{
    global $wpdb;

    if (empty($statuses_to_expire)) {
        return;
    }

    if (!$order || !is_a($order, 'WC_Order')) {
        $order = wc_get_order($order_id);
    }
    if (!$order || $order->get_payment_method() !== 'coinremitterpayments') {
        return;
    }

    $table        = $wpdb->prefix . 'coinremitter_orders';
    $placeholders = implode(', ', array_fill(0, count($statuses_to_expire), '%d'));
    $params       = array_merge(
        array(COINREMITTER_INV_EXPIRED, (int) $order_id),
        array_map('intval', $statuses_to_expire)
    );

    $wpdb->query(
        $wpdb->prepare(
            "UPDATE {$table}
             SET order_status = %d
             WHERE order_id = %d
               AND order_status IN ({$placeholders})",
            $params
        )
    );
}

/**
 * Sync CoinRemitter order status to EXPIRED when a WooCommerce order is cancelled.
 *
 * @param int           $order_id WooCommerce order ID.
 * @param WC_Order|null $order    WooCommerce order object.
 */
function coinremitter_sync_wc_order_cancelled($order_id, $order = null)
{
    coinremitter_expire_order_statuses(
        $order_id,
        $order,
        array(COINREMITTER_INV_PENDING, COINREMITTER_INV_UNDER_PAID)
    );
}

/**
 * Sync CoinRemitter PENDING order status to EXPIRED when a WooCommerce order is refunded.
 * Keeps PAID, OVER_PAID, and UNDER_PAID statuses unchanged.
 *
 * @param int           $order_id WooCommerce order ID.
 * @param WC_Order|null $order    WooCommerce order object.
 */
function coinremitter_sync_wc_order_refunded($order_id, $order = null)
{
    coinremitter_expire_order_statuses(
        $order_id,
        $order,
        array(COINREMITTER_INV_PENDING)
    );
}

/**
 * Legacy post-delete wrapper for permanently deleting CoinRemitter order records.
 *
 * @param int $post_id WordPress post ID.
 */
function coinremitter_delete_order_records_legacy($post_id)
{
    if (get_post_type($post_id) !== 'shop_order') {
        return;
    }
    coinremitter_delete_order_records($post_id);
}

/**
 * Delete CoinRemitter order and transaction records when a WooCommerce order is permanently deleted.
 *
 * @param int $order_id WooCommerce order ID.
 */
function coinremitter_delete_order_records($order_id)
{
    global $wpdb;

    $order_id = (int) $order_id;
    if ($order_id <= 0) {
        return;
    }

    if (function_exists('wc_get_order')) {
        $order = wc_get_order($order_id);
        if ($order && is_a($order, 'WC_Order') && $order->get_payment_method() !== 'coinremitterpayments') {
            return;
        }
    }

    $wpdb->delete($wpdb->prefix . 'coinremitter_orders', array('order_id' => $order_id), array('%d'));
    $wpdb->delete($wpdb->prefix . 'coinremitter_transactions', array('order_id' => $order_id), array('%d'));
}

// Migration Wallets
add_action('admin_init', 'coinremitter_migrate_wallets');

#--------------------------------------------------------------------------------
#region coinremitter payment block setting
#--------------------------------------------------------------------------------

require_once CR_PLUGIN_DIR . 'front/payment-setting.php';


#--------------------------------------------------------------------------------
#region invoice page create
#--------------------------------------------------------------------------------


register_activation_hook(__FILE__, 'cr_create_page');
function cr_create_page()
{
    // Check if the page already exists
    $page_title = 'Invoice Page';
    $pages = get_posts(array(
        'title'       => $page_title,
        'post_type'   => 'page',
        'post_status' => 'any',
        'numberposts' => 1,
    ));
    $page_check = !empty($pages) ? $pages[0] : null;

    // If the page doesn't exist, create it
    if (!$page_check) {
        $new_page_id = wp_insert_post(array(
            'post_title' => $page_title,
            'post_status' => 'publish',
            'post_type' => 'page',
        ));

        // Set the custom template for the new page
        if ($new_page_id) {
            update_post_meta($new_page_id, '_wp_page_template', 'template-page.php');
        }
    }
}
// Register the custom template
function cr_register_template($page_template)
{
    if (is_page('invoice-page')) {
        $page_template = plugin_dir_path(__FILE__) . 'template-page.php';
    }
    return $page_template;
}
add_filter('page_template', 'cr_register_template');


add_filter('theme_page_templates', 'cr_template_to_select', 10, 4);
function cr_template_to_select($post_templates, $wp_theme, $post, $post_type)
{
    $post_templates['template-page.php'] = __('Templateconfigurator', 'coinremitter-crypto-payment-gateway');

    return $post_templates;
}




#--------------------------------------------------------------------------------
#region plugin activation invoice timer set 
#--------------------------------------------------------------------------------
class CoinremitterPlugin
{
    // Constructor for CoinremitterPlugin object
    function __construct()
    {
        // Register activation hook
        register_activation_hook(__FILE__, array($this, 'coinrimitter_plugin_activate'));
    }

    // Activation function
    function coinrimitter_plugin_activate()
    {
        // Set WooCommerce settings for cryptocurrency payment
        $woocommerce_setting_data = [
            'enabled' => 'yes',
            'title' => 'Pay Using Cryptocurrency',
            'description' => 'Secure, anonymous payment with cryptocurrency. <a target="_blank" href="https://en.wikipedia.org/wiki/Cryptocurrency">What is it?</a>',
            'ostatus' => 'processing',
            'invoice_expiry' => '30'
        ];

        // Save default WooCommerce settings only on fresh install (preserve existing settings on reactivation)
        if (get_option('woocommerce_coinremitterpayments_settings') === false) {
            add_option('woocommerce_coinremitterpayments_settings', $woocommerce_setting_data);
        }
        coinremitter_wp_table_create();
        // Optional: Flush output buffers (not usually necessary here)
        ob_flush();
    }
}

// Instantiate the CoinremitterPlugin class
if (class_exists('CoinremitterPlugin')) {
    $my_plugin = new CoinremitterPlugin();
}

add_action( 'upgrader_process_complete', 'update_cr_tables', 10, 2 );
function update_cr_tables( $upgrader, $options ) {
    coinremitter_wp_table_create();
}


//Get Logo URL Automatically
function cr_get_coin_logo_url($coin_symbol)
{
    $coin_symbol = strtolower(sanitize_text_field($coin_symbol));

    // 1. Plugin folder
    $plugin_path = CR_PLUGIN_DIR . "images/{$coin_symbol}.png";
    $plugin_url  = CR_PLUGIN_PATH . "images/{$coin_symbol}.png";

    if (file_exists($plugin_path)) {
        return $plugin_url;
    }

    // 2. Uploads folder
    $upload_dir = wp_upload_dir();
    $upload_path = $upload_dir["basedir"] . "/coinremitter/{$coin_symbol}.png";
    $upload_url  = $upload_dir["baseurl"] . "/coinremitter/{$coin_symbol}.png";

    if (file_exists($upload_path)) {
        return $upload_url;
    }

    // No image found
    return '';
}

function coinremitter_webhook_admin_notice()
{
    // Only show for users who can manage WooCommerce / settings
    if (!current_user_can('manage_options')) {
        return;
    }
    // Get current screen
    $screen = get_current_screen();
    if (!$screen || $screen->id !== 'coin-remitter_page_coinremitter-wallets') {
        return;
    }

    // Build dynamic webhook URL
    $webhook_url = home_url('/?coinremitter_webhook');
?>
    <div class="notice notice-info">
        <p>
            <strong>CoinRemitter:</strong> <?php esc_html_e('To ensure your cryptocurrency payments are updated automatically, please set the following Webhook URL in your CoinRemitter wallet.', 'coinremitter-crypto-payment-gateway'); ?>
        </p>
        <p>
            <strong><?php esc_html_e('Webhook URL:', 'coinremitter-crypto-payment-gateway'); ?></strong> <code style="overflow-wrap:anywhere;word-break:break-word;"><?php echo esc_url($webhook_url); ?></code>
        </p>
        <p>
            <?php esc_html_e('Go to CoinRemitter Wallet → General → Webhook URL and save this URL.', 'coinremitter-crypto-payment-gateway'); ?>
        </p>
    </div>
<?php
}
