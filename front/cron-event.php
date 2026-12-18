<?php
if (!defined('ABSPATH')) {
    exit;
}

add_filter('cron_schedules', 'coinremitter_wp_cron_interval');
function coinremitter_wp_cron_interval($schedules)
{
    $schedules['every_one_minute'] = array(
        'interval' => 60, // 1 minute in seconds
        'display'  => __('Every 1 Minute', 'coinremitter-crypto-payment-gateway'),
    );
    return $schedules;
}

function coinremitter_wp_update_fiat_rate()
{
    global $wpdb;
    $currancy_type = get_woocommerce_currency();
    $tablename     = $wpdb->prefix . 'coinremitter_wallets';

    $coins = $wpdb->get_col("SELECT DISTINCT coin_symbol FROM $tablename");
    if (empty($coins)) {
        return;
    }

    $supported_currencies = fetch_supported_currencies();
    if (!$supported_currencies) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('CoinRemitter Cron: Failed to fetch supported currencies.');
        }
        return;
    }

    foreach ($coins as $coin_symbol) {
        $currency_data = find_currency_data($supported_currencies, $coin_symbol);
        if (!$currency_data) {
            continue;
        }

        $unit_fiat_amount = isset($currency_data['price_in_usd']) ? floatval($currency_data['price_in_usd']) : 0;

        if ($currancy_type !== 'USD') {
            $fiat_request = crypto_to_fiat($currancy_type, $coin_symbol, 1);
            if (!is_wp_error($fiat_request) && is_numeric($fiat_request) && floatval($fiat_request) > 0) {
                $unit_fiat_amount = floatval($fiat_request);
            } else {
                continue;
            }
        }

        $updated = $wpdb->update(
            $tablename,
            array('unit_fiat_amount' => $unit_fiat_amount),
            array('coin_symbol' => $coin_symbol),
            array('%f'),
            array('%s')
        );
        if ($updated === false && defined('WP_DEBUG') && WP_DEBUG) {
            error_log('CoinRemitter Cron: Failed to update fiat_rate: ' . $wpdb->last_error);
        }
    }
}

// Schedule all CoinRemitter cron events
function coinremitter_wp_schedule_crons()
{
    $crons = array(
        'update_fiat_rate_hook'                   => 'every_one_minute',
        'coinremitter_cancel_expired_orders_hook' => 'hourly',
    );

    foreach ($crons as $hook => $interval) {
        $scheduled = wp_next_scheduled($hook);
        if ($scheduled && wp_get_schedule($hook) !== $interval) {
            wp_clear_scheduled_hook($hook);
            $scheduled = false;
        }
        if (!$scheduled) {
            wp_schedule_event(time(), $interval, $hook);
        }
    }

}

// Cancel expired pending and underpaid CoinRemitter orders
function coinremitter_cancel_expired_orders()
{
    global $wpdb;

    $table = $wpdb->prefix . 'coinremitter_orders';
    $now   = gmdate('Y-m-d H:i:s');

    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT order_id, order_status FROM $table
             WHERE expiry_date IS NOT NULL
               AND expiry_date <= %s
               AND order_status IN (%d, %d)
             ORDER BY expiry_date ASC
             LIMIT 50",
            $now,
            COINREMITTER_INV_PENDING,
            COINREMITTER_INV_UNDER_PAID
        )
    );

    if (empty($rows)) {
        return;
    }

    foreach ($rows as $row) {
        $order_id = (int) $row->order_id;
        $order    = wc_get_order($order_id);

        if (!$order || !is_a($order, 'WC_Order')) {
            continue;
        }
        if ($order->get_payment_method() !== 'coinremitterpayments') {
            continue;
        }

        if ($order->has_status(array('pending', 'on-hold'))) {
            $note = ((int) $row->order_status === COINREMITTER_INV_UNDER_PAID)
                ? __('Order expired with partial cryptocurrency payment received.', 'coinremitter-crypto-payment-gateway')
                : __('Order expired before cryptocurrency payment was received.', 'coinremitter-crypto-payment-gateway');
            $order->update_status('cancelled', $note);
        } elseif (!$order->has_status('cancelled')) {
            continue;
        }

        $wpdb->update(
            $table,
            array('order_status' => COINREMITTER_INV_EXPIRED),
            array('order_id' => $order_id),
            array('%d'),
            array('%d')
        );
    }
}

function coinremitter_clear_scheduled_crons()
{
    wp_clear_scheduled_hook('coinremitter_cancel_expired_orders_hook');
    wp_clear_scheduled_hook('update_fiat_rate_hook');
}
