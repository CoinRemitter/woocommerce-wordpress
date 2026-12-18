<?php
if (!defined('ABSPATH')) {
    exit;
}

if (!defined("COINREMITTER_WORDPRESS")) {
    define("COINREMITTER_WORDPRESS", true);
}

// Step 1: Check POST request, 'receive' type, and clean required inputs
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    exit('only post method allowed.');
}

if (!isset($_POST['type']) || sanitize_text_field(wp_unslash($_POST['type'])) !== 'receive') {
    exit('Invalid webhook type');
}

$address       = isset($_POST['address']) ? sanitize_text_field(wp_unslash($_POST['address'])) : '';
$coin          = isset($_POST['coin_symbol']) ? sanitize_text_field(wp_unslash($_POST['coin_symbol'])) : '';
$id            = isset($_POST['id']) ? sanitize_text_field(wp_unslash($_POST['id'])) : '';

if (empty($id) || empty($address) || empty($coin)) {
    exit('Missing required webhook parameters.');
}
// Step 2: Find order in DB and check if order is valid
global $wpdb;
$addrSql = $wpdb->prepare(
    'SELECT * FROM ' . $wpdb->prefix . 'coinremitter_orders WHERE payment_address = %s AND coin_symbol = %s',
    $address,
    $coin
);
$getDatas = $wpdb->get_results($addrSql);

if (empty($getDatas)) {
    exit('no order found with given data.');
}
$getData = $getDatas[0];

$order_id =  $getData->order_id;
$order = wc_get_order($order_id);
if (!$order || !is_a($order, 'WC_Order')) {
    exit('Invalid order.');
}
$wcOrderStatus = $order->get_status();

// Stop if order is already expired or cancelled
if ((int) $getData->order_status === COINREMITTER_INV_EXPIRED || in_array($wcOrderStatus, array('cancelled', 'refunded'), true)) {
    exit('Order is expired or cancelled.');
}

// Step 3: Get coin wallet from DB and decrypt API keys
$tablename = $wpdb->prefix . 'coinremitter_wallets';
$wallet = $wpdb->get_row($wpdb->prepare("SELECT  wallet_name, coin_symbol, minimum_invoice_amount, api_key, password FROM $tablename WHERE coin_symbol = %s", $coin));
if (is_null($wallet)) {
    exit('Coin wallet not found in db');
}
$coin_symbol = $wallet->coin_symbol;
$CurrAPIKey = decrypt_data($wallet->api_key);
$CurrPassword = decrypt_data($wallet->password);


// Step 4: Verify payment with CoinRemitter API (address, coin, amount, min limit)
$check_transaction = createTransaction($id, $CurrAPIKey, $CurrPassword); //api call

if (!$check_transaction || empty($check_transaction['success'])) {
    exit('Transaction not found for this address ' . $address);
}
$addrTransaction = $check_transaction['data'];
if ($addrTransaction['type'] != 'receive') {
    exit('Transaction not found for this address ' . $address);
}

// [SECURITY FIX 1] Verify the API address matches the order payment address in database
if (!empty($addrTransaction['address']) && !empty($getData->payment_address)) {
    if (strtolower(trim($addrTransaction['address'])) !== strtolower(trim($getData->payment_address))) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('CoinRemitter Webhook: Address mismatch. API: ' . $addrTransaction['address'] . ' vs DB: ' . $getData->payment_address);
        }
        exit('Transaction address mismatch.');
    }
}

// [SECURITY FIX 2] Verify the coin received matches the order coin symbol
if (!empty($addrTransaction['coin_symbol']) && !empty($getData->coin_symbol)) {
    if (strtoupper(trim($addrTransaction['coin_symbol'])) !== strtoupper(trim($getData->coin_symbol))) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('CoinRemitter Webhook: Coin symbol mismatch. API: ' . $addrTransaction['coin_symbol'] . ' vs DB: ' . $getData->coin_symbol);
        }
        exit('Coin symbol mismatch.');
    }
}

$verified_crypto_amount = floatval($addrTransaction['amount'] ?? 0);
if ($verified_crypto_amount <= 0) { 
    exit('Invalid transaction amount from API.');
}

$order_crypto_req = floatval($getData->crypto_amount);
$order_fiat_req   = floatval($getData->fiat_amount);
if ($order_crypto_req <= 0) {
    exit('Invalid order crypto requirement.');
}
$fiat_amount = ($order_crypto_req > 0) ? ($addrTransaction['amount'] * $order_fiat_req) / $order_crypto_req : 0;
$minFiatAmount = isset($wallet->minimum_invoice_amount) ? floatval($wallet->minimum_invoice_amount) : 0;

if ($fiat_amount < $minFiatAmount) {
    exit('Order amount is less than minimum amount. Required fiat amount : ' . $minFiatAmount);
}
$required_confirmations = isset($addrTransaction['required_confirmations']) ? intval($addrTransaction['required_confirmations']) : 3;

// Step 5: Save transaction, update order status, and send 200 OK
coinremitter_sync_order_transactions(
    $order,
    $getData,
    array($addrTransaction),
    $required_confirmations,
    $coin_symbol,
    $coin,
    $getData->payment_address
);

exit('Webhook processed successfully');
