<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Add two 8-decimal crypto amounts without IEEE-754 float drift when bcmath is available.
 *
 * @param string|float $a First amount.
 * @param string|float $b Second amount.
 * @return string 8-decimal formatted sum.
 */
function coinremitter_amount_add($a, $b)
{
    $a_str = number_format(floatval($a), 8, '.', '');
    $b_str = number_format(floatval($b), 8, '.', '');
    if (function_exists('bcadd')) {
        return bcadd($a_str, $b_str, 8);
    }
    return number_format(round(floatval($a_str) + floatval($b_str), 8), 8, '.', '');
}

/**
 * Compare two 8-decimal crypto amounts (-1 if $a < $b, 0 if equal, 1 if $a > $b).
 *
 * @param string|float $a First amount.
 * @param string|float $b Second amount.
 * @return int Comparison result (-1, 0, or 1).
 */
function coinremitter_amount_compare($a, $b)
{
    $a_str = number_format(floatval($a), 8, '.', '');
    $b_str = number_format(floatval($b), 8, '.', '');
    if (function_exists('bccomp')) {
        return bccomp($a_str, $b_str, 8);
    }
    $diff = round(floatval($a_str) - floatval($b_str), 8);
    if ($diff > 0) {
        return 1;
    }
    return ($diff < 0) ? -1 : 0;
}

/**
 * Fetch and normalize address transactions from CoinRemitter API for an order.
 *
 * @param string $address     Payment address.
 * @param string $coin_symbol Coin symbol (e.g. BTC, ETH).
 * @return array Normalized response with address, required_confirmations, coin_name, coin_symbol, transactions.
 */
function coinremitter_fetch_address_transactions($address, $coin_symbol)
{
    global $wpdb;

    $address     = sanitize_text_field((string) $address);
    $coin_symbol = sanitize_text_field((string) $coin_symbol);

    $wallets_table = $wpdb->prefix . 'coinremitter_wallets';
    $wallet_data   = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT  coin_symbol, api_key, password FROM {$wallets_table} WHERE coin_symbol = %s",
            $coin_symbol
        )
    );

    $api_key      = '';
    $api_password = '';
    if ($wallet_data) {
        $api_key      = decrypt_data($wallet_data->api_key);
        $api_password = decrypt_data($wallet_data->password);
    }

    $transaction_details = create_transaction_check($address, $api_key, $api_password);
    $api_data            = (is_array($transaction_details) && isset($transaction_details['data']) && is_array($transaction_details['data']))
        ? $transaction_details['data']
        : array();

    $resolved_coin_name = $coin_symbol;
    if (!empty($api_data['coin_name'])) {
        $resolved_coin_name = $api_data['coin_name'];
    } elseif (!empty($api_data['coin'])) {
        $resolved_coin_name = $api_data['coin'];
    }

    return array(
        'address'                => !empty($api_data['address']) ? sanitize_text_field((string) $api_data['address']) : $address,
        'required_confirmations' => isset($api_data['required_confirmations']) ? max(0, intval($api_data['required_confirmations'])) : 3,
        'coin_name'              => sanitize_text_field((string) $resolved_coin_name),
        'coin_symbol'            => !empty($api_data['coin_symbol']) ? sanitize_text_field((string) $api_data['coin_symbol']) : $coin_symbol,
        'transactions'           => (isset($api_data['transactions']) && is_array($api_data['transactions'])) ? $api_data['transactions'] : array(),
        'raw_data'               => $api_data,
    );
}

/**
 * Sync verified CoinRemitter receive transactions with WooCommerce order and plugin tables.
 *
 * @param WC_Order $order                  WooCommerce order object.
 * @param object   $order_data             Row from coinremitter_orders table.
 * @param array    $transactions           List of transaction arrays from CoinRemitter API.
 * @param int      $required_confirmations Required confirmations for payment to be confirmed.
 * @param string   $coin_symbol            Coin symbol (e.g. BTC, ETH).
 * @param string   $coin_name              Coin name.
 * @param string   $payment_address        Order payment address.
 * @return array|false Summary array on update, or false if skipped/invalid.
 */
function coinremitter_sync_order_transactions(
    $order,
    $order_data,
    $transactions,
    $required_confirmations,
    $coin_symbol,
    $coin_name,
    $payment_address
) {
    if (!$order || !is_a($order, 'WC_Order') || empty($order_data) || empty($transactions) || !is_array($transactions)) {
        return false;
    }

    // Security guard: never reopen or modify an expired, cancelled, refunded, or completed order
    $wc_order_status = $order->get_status();
    if (
        (int) $order_data->order_status === COINREMITTER_INV_EXPIRED ||
        in_array($wc_order_status, array('cancelled', 'refunded', 'completed'), true)
    ) {
        return false;
    }

    // Security guard: reject late payments/syncs once a pending or underpaid invoice has passed expiry_date
    if (
        in_array((int) $order_data->order_status, array(COINREMITTER_INV_PENDING, COINREMITTER_INV_UNDER_PAID), true) &&
        !empty($order_data->expiry_date) &&
        strtotime($order_data->expiry_date) <= strtotime(gmdate('Y-m-d H:i:s'))
    ) {
        return false;
    }

    global $wpdb;

    $order_id               = sanitize_text_field((string) $order_data->order_id);
    $required_confirmations = max(0, intval($required_confirmations));
    $coin_symbol            = sanitize_text_field((string) $coin_symbol);
    $coin_name              = sanitize_text_field((string) $coin_name);
    $payment_address        = sanitize_text_field((string) $payment_address);

    // Defense-in-depth: ensure caller-supplied address and coin match the DB order row
    if (!empty($order_data->payment_address) && strtolower(trim($payment_address)) !== strtolower(trim((string) $order_data->payment_address))) {
        return false;
    }
    if (!empty($order_data->coin_symbol) && strtoupper(trim($coin_symbol)) !== strtoupper(trim((string) $order_data->coin_symbol))) {
        return false;
    }
    $order_crypto_req       = number_format(floatval($order_data->crypto_amount), 8, '.', '');
    $order_fiat_req         = floatval($order_data->fiat_amount);
    $store_currency         = !empty($order_data->fiat_symbol)
        ? sanitize_text_field((string) $order_data->fiat_symbol)
        : sanitize_text_field((string) get_woocommerce_currency());

    // Atomic MySQL lock (waits up to 5s if another request is syncing the same order)
    $mysql_lock_name = 'coinremitter_sync_' . md5($order_id);
    $got_mysql_lock  = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $mysql_lock_name));
    $used_transient  = false;
    $transient_key   = 'coinremitter_sync_lock_' . $order_id;

    if ($got_mysql_lock !== '1') {
        if ($got_mysql_lock === '0') {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('CoinRemitter: Timed out waiting for MySQL lock on order ' . $order_id);
            }
            return false;
        }
        // Fallback to transient lock if GET_LOCK is unavailable
        if (get_transient($transient_key)) {
            return false;
        }
        set_transient($transient_key, 1, 15);
        $used_transient = true;
    }

    try {
        // 1. Load existing transactions for this order from DB
        $trx_table      = $wpdb->prefix . 'coinremitter_transactions';
        $orders_table   = $wpdb->prefix . 'coinremitter_orders';
        $existing_order = $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM {$trx_table} WHERE order_id = %s", $order_id)
        );

        $has_existing_order = (is_array($existing_order) && count($existing_order) > 0);
        $trx_meta           = array();
        if ($has_existing_order) {
            $decoded = json_decode($existing_order[0]->meta, true);
            if (is_array($decoded)) {
                $trx_meta = $decoded;
            }
        }

        $now = current_time('mysql');

        // 2. Filter valid receive transactions and merge/append into transaction list
        foreach ($transactions as $transaction) {
            if (!is_array($transaction)) {
                continue;
            }
            if (!isset($transaction['type']) || $transaction['type'] !== 'receive') {
                continue;
            }

            $txid = isset($transaction['txid']) ? sanitize_text_field((string) $transaction['txid']) : '';
            if (empty($txid)) {
                continue;
            }

            $trx_crypto_amount = isset($transaction['amount']) ? floatval($transaction['amount']) : 0;
            if ($trx_crypto_amount <= 0) {
                continue;
            }

            // Verify transaction address and coin_symbol if provided by API item
            if (!empty($transaction['address']) && strtolower(trim((string) $transaction['address'])) !== strtolower(trim($payment_address))) {
                continue;
            }
            if (!empty($transaction['coin_symbol']) && strtoupper(trim((string) $transaction['coin_symbol'])) !== strtoupper(trim($coin_symbol))) {
                continue;
            }

            $confirmations = isset($transaction['confirmations']) ? max(0, intval($transaction['confirmations'])) : 0;
            $explorer_url  = isset($transaction['explorer_url']) ? esc_url_raw((string) $transaction['explorer_url']) : '';
            $trx_date      = !empty($transaction['date']) ? sanitize_text_field((string) $transaction['date']) : $now;
            $is_confirmed  = ($confirmations >= $required_confirmations) ? 1 : 0;
            $formatted_amt = number_format($trx_crypto_amount, 8, '.', '');

            $trx_exists = false;
            foreach ($trx_meta as &$item) {
                if (isset($item['trx_id']) && $item['trx_id'] === $txid) {
                    $trx_exists            = true;
                    $item['confirmations'] = $confirmations;
                    // Never downgrade an already-confirmed transaction
                    if ($is_confirmed === 1) {
                        $item['status'] = 1;
                    }
                    $item['crypto_amount'] = $formatted_amt;
                    if (!empty($explorer_url)) {
                        $item['explorer_url'] = $explorer_url;
                    }
                    $item['updated_at'] = $now;
                    break;
                }
            }
            unset($item);

            if (!$trx_exists) {
                $trx_meta[] = array(
                    'payment_address' => $payment_address,
                    'explorer_url'    => $explorer_url,
                    'crypto_amount'   => $formatted_amt,
                    'coin_symbol'     => $coin_symbol,
                    'confirmations'   => $confirmations,
                    'coin_name'       => $coin_name,
                    'fiat_symbol'     => $store_currency,
                    'trx_id'          => $txid,
                    'status'          => $is_confirmed,
                    'created_at'      => $trx_date,
                    'updated_at'      => $now,
                );
            }
        }

        if (empty($trx_meta)) {
            return false;
        }

        // 3. Add up all confirmed crypto amounts for this order's coin and address (8-decimal safe)
        $total_confirmed_crypto_str = '0.00000000';
        $normalized_coin            = strtolower(trim($coin_symbol));
        $normalized_address         = strtolower(trim($payment_address));

        foreach ($trx_meta as $m_trx) {
            $m_coin = isset($m_trx['coin_symbol']) ? strtolower(trim((string) $m_trx['coin_symbol'])) : '';
            $m_addr = isset($m_trx['payment_address']) ? strtolower(trim((string) $m_trx['payment_address'])) : '';
            if (
                isset($m_trx['status']) && intval($m_trx['status']) === 1 &&
                $m_coin === $normalized_coin &&
                $m_addr === $normalized_address
            ) {
                $total_confirmed_crypto_str = coinremitter_amount_add($total_confirmed_crypto_str, $m_trx['crypto_amount']);
            }
        }

        $total_confirmed_crypto = floatval($total_confirmed_crypto_str);
        $order_crypto_req_float = floatval($order_crypto_req);
        $total_paid_fiat        = ($order_crypto_req_float > 0) ? ($total_confirmed_crypto * $order_fiat_req) / $order_crypto_req_float : 0.0;

        // 4. Update WooCommerce order status/notes and save totals to DB
        $option_data = get_option('woocommerce_coinremitterpayments_settings');
        $ostatus     = (!empty($option_data['ostatus']) && $option_data['ostatus'] !== 'pending') ? $option_data['ostatus'] : 'processing';
        $cmp_req     = ($order_crypto_req_float > 0) ? coinremitter_amount_compare($total_confirmed_crypto_str, $order_crypto_req) : -1;

        if ($order_crypto_req_float > 0 && $cmp_req >= 0) {
            $order_status_code = ($cmp_req > 0) ? COINREMITTER_INV_OVER_PAID : COINREMITTER_INV_PAID;
            $target_status     = str_replace('wc-', '', $ostatus);

            if ($wc_order_status !== $target_status) {
                $order->update_status(
                    $target_status,
                    __('Cryptocurrency payment received in full via CoinRemitter.', 'coinremitter-crypto-payment-gateway')
                );
            }
        } elseif ($total_confirmed_crypto > 0) {
            $order_status_code = COINREMITTER_INV_UNDER_PAID;
            $remaining_crypto  = max(0, round($order_crypto_req_float - $total_confirmed_crypto, 8));
            if (coinremitter_amount_compare($order_data->paid_crypto_amount, $total_confirmed_crypto_str) !== 0) {
                $order->add_order_note(sprintf(
                    __('Partial cryptocurrency payment received: %s %s. Remaining pending balance: %s %s.', 'coinremitter-crypto-payment-gateway'),
                    $total_confirmed_crypto_str,
                    strtoupper($coin_symbol),
                    number_format($remaining_crypto, 8, '.', ''),
                    strtoupper($coin_symbol)
                ));
            }
        } else {
            $order_status_code = COINREMITTER_INV_PENDING;
        }

        $wpdb->update(
            $orders_table,
            array(
                'paid_crypto_amount' => $total_confirmed_crypto_str,
                'paid_fiat_amount'   => number_format($total_paid_fiat, 2, '.', ''),
                'order_status'       => $order_status_code,
            ),
            array('order_id' => $order_id),
            array('%s', '%s', '%d'),
            array('%s')
        );

        $encoded_meta = wp_json_encode($trx_meta);
        if ($has_existing_order) {
            $wpdb->update(
                $trx_table,
                array('meta' => $encoded_meta),
                array('order_id' => $order_id),
                array('%s'),
                array('%s')
            );
        } else {
            $wpdb->insert(
                $trx_table,
                array(
                    'order_id' => $order_id,
                    'user_id'  => (string) $order->get_user_id(),
                    'meta'     => $encoded_meta,
                ),
                array('%s', '%s', '%s')
            );
        }

        return array(
            'paid_crypto'  => $total_confirmed_crypto,
            'paid_fiat'    => $total_paid_fiat,
            'order_status' => $order_status_code,
        );
    } finally {
        if ($got_mysql_lock === '1') {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $mysql_lock_name));
        }
        if ($used_transient) {
            delete_transient($transient_key);
        }
    }
}
