<?php
if (!defined('ABSPATH')) {
    exit;
}

if (is_admin()) {
    require_once CR_PLUGIN_DIR . 'admin/coinremitter.php';
    require_once CR_PLUGIN_DIR . 'admin/coin-data.php';
    require_once CR_PLUGIN_DIR . 'admin/coinremitter-dashboard.php';
}



function coinremitter_wp_gateway_class($methods)
{
    if (!class_exists('WC_Payment_Gateway')) {
        return $methods;
    }
    $methods[] = 'WC_Gateway_CoinRemitter';
    return $methods;
}


function coinremitter_wp_payment_gateways()
{
    if (!class_exists('WC_Payment_Gateway')) {
        return;
    }

    if (class_exists('WC_Gateway_CoinRemitter')) {
        return;
    }

    class WC_Gateway_CoinRemitter extends WC_Payment_Gateway
    {
        private $notices = array();
        private $payments           = array();
        private $statuses           = array('processing' => 'Processing Payment', 'on-hold' => 'On Hold', 'completed' => 'Completed');
        private $url2               = '';
        private $url3               = 'https://coinremitter.com/';
        function __construct()
        {
            $this->url2 = admin_url('admin.php?page=wc-settings&tab=order&section=coinremitterpayments');
            $this->id                     = 'coinremitterpayments';
            $this->method_title           = __('CoinRemitter Crypto Payment Gateway', 'coinremitter-crypto-payment-gateway');
            $this->method_description      = "<a target='_blank' href='https://coinremitter.com/'></a>";
            $this->has_fields             = false;
            $this->supports                 = array('products', 'pay');

            //load the settings
            $this->init_form_fields();
            $this->enabled = $this->get_option('enabled');
            $this->title = $this->get_option('title');
            $this->description = $this->get_option('description');

            //process settings with parent method
            add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'coinremitter_process_admin_options'));
            add_action('admin_notices', array($this, 'display_admin_notices'));
        }

        public function coinremitter_process_admin_options()
        {
            $post_data = $this->get_post_data();
            if (!empty($post_data)) {
                if (isset($post_data['woocommerce_coinremitterpayments_invoice_expiry']) && !preg_match('/^[0-9]+$/', $post_data['woocommerce_coinremitterpayments_invoice_expiry'])) {
                    $this->add_notice('Invoice expiry only accepts numbers', 'error');
                } else if (isset($post_data['woocommerce_coinremitterpayments_invoice_expiry']) && ($post_data['woocommerce_coinremitterpayments_invoice_expiry'] < 0 || $post_data['woocommerce_coinremitterpayments_invoice_expiry'] > 1440)) {
                    $this->add_notice('Invoice expiry minutes should be 0 to 1440', 'error');
                } else {
                    foreach ($this->get_form_fields() as $key => $field) {
                        if ('title' !== $this->get_field_type($field)) {
                            try {
                                $this->settings[$key] = $this->get_field_value($key, $field, $post_data);
                            } catch (Exception $e) {
                                $this->add_error($e->getMessage());
                            }
                        }
                    }
                    return update_option($this->get_option_key(), apply_filters('woocommerce_settings_api_sanitized_fields_' . $this->id, $this->settings), 'yes');
                }
            }
        }
        private function add_notice($message, $type)
        {
            $this->notices[] = array(
                'message' => $message,
                'type'    => $type,
            );
        }
        public function display_admin_notices()
        {
            foreach ($this->notices as $notice) {
                $class = 'notice notice-' . esc_attr($notice['type']);
                $message = esc_html($notice['message']);
                echo "<div class='$class'><p>$message</p></div>";
            }
        }
        public function init_form_fields()
        {
            $this->form_fields = array(
                'enabled'        => array(
                    'title'             => __('Enable/Disable', 'coinremitter-crypto-payment-gateway'),
                    'type'              => 'checkbox',
                    'default'          => (COINREMITTERWC_AFFILIATE_KEY == 'coinremitter' ? 'yes' : 'no'),
                    'label'             => sprintf(__("Enable CoinRemitter Crypto Payments in WooCommerce with <a href='%s'>CoinRemitter Crypto Payment Gateway</a>", 'coinremitter-crypto-payment-gateway'), $this->url3)
                ),
                'title'            => array(
                    'title'           => __('Title', 'coinremitter-crypto-payment-gateway'),
                    'type'            => 'text',
                    'default'         => __('Pay Using Cryptocurrency', 'coinremitter-crypto-payment-gateway'),
                    'description'     => __('Payment method title that the customer will see on your checkout', 'coinremitter-crypto-payment-gateway')
                ),
                'description'     => array(
                    'title'           => __('Description', 'coinremitter-crypto-payment-gateway'),
                    'type'            => 'textarea',
                    'default'         => trim(sprintf(__('Secure, anonymous payment with virtual currency - %s', 'coinremitter-crypto-payment-gateway'), implode(", ", $this->payments)), " -") . ". <a target='_blank' href='https://coinremitter.com/'>" . __('What is coinremitter?', 'coinremitter-crypto-payment-gateway') . "</a>",
                    'description'     => __('Payment method description that the customer will see on your checkout', 'coinremitter-crypto-payment-gateway')
                ),
                'ostatus'         => array(
                    'title'         => __('Order Status - On Payment Received', 'coinremitter-crypto-payment-gateway'),
                    'type'             => 'select',
                    'options'         => $this->statuses,
                    'default'         => 'processing',
                    'description'     => sprintf(__("When customer pay coinremitter invoice, What order status should be ? Set it here", 'coinremitter-crypto-payment-gateway'), $this->url2)
                ),
                'invoice_expiry'        => array(
                    'title'           => __('Invoice expiry time in Minutes', 'coinremitter-crypto-payment-gateway'),
                    'type'            => 'text',
                    'default'         => "30",
                    'description'     => __("It indicates invoice validity. An invoice will not valid after expiry minutes. E.g if you set Invoice expiry time in Minutes 30 then the invoice will expire after 30 minutes. Set 0 to avoid expiry", 'coinremitter-crypto-payment-gateway')
                )

            );
            return true;
        }

        function coinremitterSetPaymnetOptDesc()
        {
            //    FIX: ORDER-PAY page custom message 
            if (is_wc_endpoint_url('order-pay')) {

                global $wpdb;

                // Get order ID
                $order_id = absint(get_query_var('order-pay'));

                // Fetch stored coin name from your table
                $table = $wpdb->prefix . 'coinremitter_orders';
                $coin = $wpdb->get_row(
                    $wpdb->prepare("SELECT coin_name, coin_symbol FROM $table WHERE order_id = %s ORDER BY id DESC LIMIT 1", $order_id),
                    ARRAY_A
                );

                // If coin is stored → show correct message and hidden inputs for form submission
                if (!empty($coin)) {
                    $coin_name   = esc_html($coin['coin_name']);         // Example: Bitcoin
                    $coin_symbol = esc_html(strtoupper($coin['coin_symbol'])); // BTC

                    return "<p class='wallet_error_checkout' style='color:#000;font-weight:600;'> 
                        Pay Using $coin_name ($coin_symbol)
                    </p>
                    <input type='hidden' name='coins' id='coins' value='" . esc_attr($coin['coin_symbol']) . "' />
                    <input type='hidden' name='currency_type' id='currency_type' value='" . esc_attr($coin['coin_symbol']) . "' />";
                }

                // If not found, fallback
                return "<p class='wallet_error_checkout' style='color:#000;font-weight:600;'> 
                    Pay Using Cryptocurrency
                </p>";
            }


            if (is_checkout()) {
                coinremitter_wp_plugin_scripts();

                global $wpdb;

                $html = '';
                $html .= '<div>';
                $html .= '<input type="hidden" rel="" name="currency_type" id="currency_type" value="" >';
                $html .= '<input type="hidden" rel="" name="site_url" id="site_url" value="' . esc_url(site_url()) . '" >';
                $html .= '</div>';
                $available_coins = array();
                $cryptobox_localisation_coinremitter    = array(
                    "name"        => "English",
                    "button"            => "Click Here if you have already sent %coinNames%",
                    "msg_not_received"     => "<b>%coinNames% have not yet been received.</b><br>If you have already sent %coinNames% (the exact %coinName% sum in one payment as shown in the box below), please wait a few minutes to receive them by %coinName% Payment System. If you send any other sum, Payment System will ignore the transaction and you will need to send the correct sum again, or contact the site owner for assistance.",
                    "msg_received"          => "%coinName% Payment System received %amountPaid% %coinLabel% successfully !",
                    "msg_received2"     => "%coinName% Captcha received %amountPaid% %coinLabel% successfully !",
                    "payment"            => "Select Payment Method",
                    "pay_in"            => "Payment in %coinName%",
                    "loading"            => "Loading ..."
                );
                $total_amt = 0;
                $count = 0;
                if (!defined('COINREMITTER_CRYPTOBOX_LOCALISATION')) define('COINREMITTER_CRYPTOBOX_LOCALISATION', wp_json_encode($cryptobox_localisation_coinremitter));
                $checkCoin = 0;
                if (isset(WC()->cart)) {
                    if (!WC()->cart->is_empty() && !did_action('woocommerce_after_calculate_totals')) {
                        WC()->cart->calculate_totals();
                    }
                    $total_amt = floatval(WC()->cart->get_total('edit'));
                }
                $tablename = $wpdb->prefix . 'coinremitter_wallets';
                $sql = $wpdb->get_results("SELECT * FROM $tablename");
                $wallets_by_symbol = array();
                foreach ($sql as $row) {
                    $wallets_by_symbol[strtolower(trim($row->coin_symbol))] = $row;
                    $coin_symbol = $row->coin_symbol;
                    $CurrAPIKey = decrypt_data($row->api_key);
                    $CurrPassword = decrypt_data($row->password);
                    $minimum_invoice_val = $row->minimum_invoice_amount;
                    $multiplier = $row->exchange_rate_multiplier;

                    if ($CurrAPIKey && $CurrPassword) {
                        if ($total_amt > 0) {
                            if ($multiplier <= 0 || $multiplier == '')
                                $multiplier = 1;

                            if ($minimum_invoice_val == '' || $minimum_invoice_val == null)
                                $minimum_invoice_val = 0.0001;

                            if ($total_amt >= $minimum_invoice_val) {
                                $available_coins[] = $coin_symbol;

                                $count = 1;
                                $checkCoin++;
                            } else {
                                $checkCoin++;
                            }
                        } else {
                            $available_coins[] = $coin_symbol;
                        }
                    }
                }
                if ($checkCoin == 0)
                    $count = -1;
                if ($count == -1) {
                    $temp = "<p class='noCoin wallet_error_checkout' >No coin wallet setup!</p>";
                    $CryptoOpt = $temp . '<input type="hidden" name="crpopt" id="crpopt" >';
                    $SetPaymentOpt = '<div>' . $CryptoOpt . '</div>';
                    return $SetPaymentOpt;
                } else if ($count == 0) {
                    if (isset(WC()->session)) {
                        WC()->session->__unset('coinremitter_selected_coin');
                    }
                    $temp = "<p class='noCoin wallet_error_checkout' >Invoice amount is too low. Choose other payment method !</p>";
                    $CryptoOpt = $temp . '<input type="hidden" name="crpopt" id="crpopt" >';
                    $SetPaymentOpt = '<div>' . $CryptoOpt . '</div>';
                    return $SetPaymentOpt;
                }



                $tmp = '';
                $available_coins_lower = array_map(function ($c) {
                    return trim(strtolower($c));
                }, $available_coins);
                $current_selected = '';
                if (isset(WC()->session)) {
                    $current_selected = trim(strtolower((string) WC()->session->get('coinremitter_selected_coin', '')));
                }
                if ((empty($current_selected) || !in_array($current_selected, $available_coins_lower, true)) && !empty($available_coins[0])) {
                    $current_selected = trim(strtolower($available_coins[0]));
                    if (isset(WC()->session)) {
                        WC()->session->set('coinremitter_selected_coin', $available_coins[0]);
                    }
                }

                if (is_array($available_coins) && sizeof($available_coins)) {
                    foreach ($available_coins as $v) {
                        $v = trim(strtolower($v));
                        $checked = ($v === $current_selected) ? ' checked' : '';
                        $wall_Coin_IM = cr_get_coin_logo_url($v);

                        $sql_wallet = isset($wallets_by_symbol[$v]) ? $wallets_by_symbol[$v] : null;
                        $coin_name = isset($sql_wallet->coin_name) ? $sql_wallet->coin_name : strtoupper($v);
                        $exchange_rate_multiplier = (isset($sql_wallet->exchange_rate_multiplier) && floatval($sql_wallet->exchange_rate_multiplier) > 0) ? floatval($sql_wallet->exchange_rate_multiplier) : 1;
                        $unit_fiat_amount = isset($sql_wallet->unit_fiat_amount) ? floatval($sql_wallet->unit_fiat_amount) : 0;
                        $total_amount = $total_amt * $exchange_rate_multiplier;
                        $currancy_type = get_woocommerce_currency();

                        if ($unit_fiat_amount > 0) {
                            $crypto_amount = $total_amount / $unit_fiat_amount;
                        } else {
                            $result_arr = fiat_cryoto($total_amount, $currancy_type, $v);
                            $crypto_amount = (is_array($result_arr) && isset($result_arr['data'][0]['price'])) ? floatval($result_arr['data'][0]['price']) : 0;
                        }

                        $usd_am_currency = number_format($crypto_amount, 8, '.', '');

                        $tmp .= "
                                    <label for='$v' class='align-items-center gap-3 coin_data py-main' rel='" . $v . "' coin='" . esc_attr($coin_name) . "'>
                                      <div class='py-left d-flex'>
                                        <input type='radio' name='coins' id='$v' value='$v' $checked>
                                        <div>
                                            <h5 class='m-0'>" . esc_html($coin_name) . "</h5>
                                            <h6 class='m-0'>" . esc_html($usd_am_currency . ' ' . strtoupper($v)) . "</h6>
                                        </div>
                                      </div>
                                      <div class='py-right'>
                                        <img src='" . esc_url($wall_Coin_IM) . "' alt='" . esc_attr($v) . "' class='waller_coin_img'>                        
                                      </div>
                                    </label>
                                  ";
                    }
                }

                $CryptoOpt = !empty($tmp) ? $tmp . '<input type="hidden" name="crpopt" id="crpopt" >' : '';
                $SetPaymentOpt = !empty($CryptoOpt) ? '
                    <div class="pay-box"> 
                    <div id="search-results"></div>
                    <div class="d-flex coins flex-wrap w-100">
                    ' . $CryptoOpt . '</div>
                    </div>' : '';

                echo $html . $SetPaymentOpt;
            }
        }

        function process_payment($order_id)
        {
            global $woocommerce;

            $order = new WC_Order($order_id);

            try {
                $redirect_url = $this->get_return_url($order);
            } catch (Exception $e) {
                return array(
                    'result'   => 'failure',
                    'redirect' => ''
                );
            }

            if (!$redirect_url || strpos($redirect_url, 'invoice-page') === false || wc_notice_count('error') > 0) {
                return array(
                    'result'   => 'failure',
                    'redirect' => ''
                );
            }

            $order->update_status('pending', __('Awaiting cryptocurrency payment via CoinRemitter', 'coinremitter-crypto-payment-gateway'));

            $woocommerce->cart->empty_cart();
            wc_maybe_reduce_stock_levels($order_id);

            return array(
                'result'   => 'success',
                'redirect' => $redirect_url
            );
        }


        public function payment_fields()
        {
            $coinsGet = $this->coinremitterSetPaymnetOptDesc();
            $this->description = $this->description . $coinsGet;
            echo wpautop(wp_kses_post($this->description));
        }
    }
}




#--------------------------------------------------------------------------------
#region Database table create
#--------------------------------------------------------------------------------

function coinremitter_wp_table_create()
{
    global $wpdb;

    $wallet_table = $wpdb->prefix . 'coinremitter_wallets'; // Table name
    $order_table = $wpdb->prefix . 'coinremitter_orders'; // Table name
    $transaction_table = $wpdb->prefix . 'coinremitter_transactions'; // Table name
    $charset_collate = $wpdb->get_charset_collate();


    $wallet_sql = "CREATE TABLE IF NOT EXISTS $wallet_table (
        id INT(11) NOT NULL AUTO_INCREMENT,
        wallet_name VARCHAR(255),
        coin_symbol VARCHAR(255),
        coin_name VARCHAR(255),
        api_key VARCHAR(255),
        password VARCHAR(255),
        minimum_invoice_amount DOUBLE(20, 8) NOT NULL COMMENT 'value in coin',
        exchange_rate_multiplier DOUBLE(20, 8),
        unit_fiat_amount DOUBLE(20, 4),
        -- fiat_rate DECIMAL(20,8) NOT NULL,
        created_at TIMESTAMP,
        updated_at TIMESTAMP,
        PRIMARY KEY (id)
    ) $charset_collate ";

    $order_sql = "CREATE TABLE IF NOT EXISTS $order_table (
        id INT(11) NOT NULL AUTO_INCREMENT,
        order_id VARCHAR(255) NOT NULL,
        user_id VARCHAR(20) NOT NULL,
        coin_symbol VARCHAR(10) NOT NULL,
        coin_name VARCHAR(100) NOT NULL,
        crypto_amount DOUBLE(18, 8) NOT NULL,
        fiat_symbol VARCHAR(10) NOT NULL,
        fiat_amount DOUBLE(18, 2) NOT NULL,
        paid_crypto_amount DOUBLE(18, 8) DEFAULT NULL,
        paid_fiat_amount DOUBLE(18, 2) DEFAULT NULL,
        payment_address TEXT NOT NULL,
        qr_code TEXT DEFAULT NULL,
        order_status VARCHAR(50) NOT NULL DEFAULT '0',
        expiry_date datetime DEFAULT NULL, 
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) $charset_collate ";

    $transaction_sql = "CREATE TABLE IF NOT EXISTS $transaction_table (
        id INT(11) NOT NULL AUTO_INCREMENT,
        order_id VARCHAR(255) NOT NULL,
        user_id VARCHAR(20) NOT NULL DEFAULT '',
        meta TEXT NULL,
        PRIMARY KEY (id)
    ) $charset_collate ";

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($wallet_sql);
    dbDelta($order_sql);
    dbDelta($transaction_sql);
}



#--------------------------------------------------------------------------------
#region cr admin order data
#--------------------------------------------------------------------------------


if (!function_exists('coinremitter_cd_meta_box_add')) {
    function coinremitter_cd_meta_box_add()
    {
        global $wpdb;
        $order_id = isset($_GET['id']) ? absint($_GET['id']) : (isset($_GET['post']) ? absint($_GET['post']) : 0);
        if (!$order_id) {
            return;
        }
        $method = "Payment Detail (Coinremitter)";
        $order_table = $wpdb->prefix . 'coinremitter_orders';
        $payment_query = $wpdb->prepare("SELECT * FROM $order_table WHERE order_id = %d ORDER BY id DESC", $order_id);
        $payment_details = $wpdb->get_results($payment_query);

        if (!empty($payment_details)) {
            $screen = function_exists('wc_get_page_screen_id') ? wc_get_page_screen_id('shop-order') : 'shop_order';
            add_meta_box('my-meta-box-id', $method, 'coinremitter_cd_meta_box_cb', $screen, 'advanced', 'high');
            if ($screen !== 'shop_order') {
                add_meta_box('my-meta-box-id', $method, 'coinremitter_cd_meta_box_cb', 'shop_order', 'advanced', 'high');
            }
        }
    }
}

if (!function_exists('coinremitter_cd_meta_box_cb')) {
    function coinremitter_cd_meta_box_cb($post_or_order = null)
    {
        global $wpdb;
        if ($post_or_order instanceof WC_Order) {
            $order_id = $post_or_order->get_id();
        } elseif (is_object($post_or_order) && isset($post_or_order->ID)) {
            $order_id = absint($post_or_order->ID);
        } else {
            $order_id = isset($_GET['id']) ? absint($_GET['id']) : (isset($_GET['post']) ? absint($_GET['post']) : 0);
        }
        if (!$order_id) {
            return;
        }
        $order = ($post_or_order instanceof WC_Order) ? $post_or_order : wc_get_order($order_id);
        if (!$order || !is_a($order, 'WC_Order')) {
            return;
        }

        $order_table = $wpdb->prefix . 'coinremitter_orders';
        $payment_query = $wpdb->prepare("SELECT * FROM $order_table WHERE order_id = %d ORDER BY id DESC", $order_id);
        $get_order_data = $wpdb->get_results($payment_query);
        if (empty($get_order_data)) {
            return "";
        }
        $address = $get_order_data[0]->payment_address;
        $coin_type = $get_order_data[0]->coin_symbol;
        $order_statusData = $get_order_data[0]->order_status;

        // --- [START] Direct API check (Active fallback alongside Webhook) ---
        if ($order_statusData == COINREMITTER_INV_PENDING || $order_statusData == COINREMITTER_INV_UNDER_PAID) {
            $fetched                = coinremitter_fetch_address_transactions($address, $coin_type);
            $required_confirmations = $fetched['required_confirmations'];
            $coin                   = $fetched['coin_name'];
            $transactions           = $fetched['transactions'];

            $address_matches = empty($fetched['address']) || empty($address)
                || strtolower(trim($fetched['address'])) === strtolower(trim($address));
            $coin_matches    = empty($fetched['coin_symbol']) || empty($coin_type)
                || strtoupper(trim($fetched['coin_symbol'])) === strtoupper(trim($coin_type));

            if (!$address_matches || !$coin_matches) {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log('CoinRemitter Admin Sync: Address/Coin mismatch. API: ' . $fetched['coin_symbol'] . ' / ' . $fetched['address'] . ' vs DB: ' . $coin_type . ' / ' . $address);
                }
            } elseif (!empty($transactions)) {
                $sync_result = coinremitter_sync_order_transactions(
                    $order,
                    $get_order_data[0],
                    $transactions,
                    $required_confirmations,
                    $coin_type,
                    $coin,
                    $address
                );
                if (is_array($sync_result)) {
                    // Refresh order data object so table display below reflects the latest state
                    $get_order_data = $wpdb->get_results($payment_query);
                }
            }
        }
        // --- [END] Direct API check ---
        $status = $get_order_data[0]->order_status;
        if ($status == COINREMITTER_INV_PENDING) {

            $order_status = "Pending";
        } else if ($status == COINREMITTER_INV_UNDER_PAID) {

            $order_status = "Under paid";
        } else if ($status == COINREMITTER_INV_OVER_PAID) {

            $order_status = "Over paid";
        } else if ($status == COINREMITTER_INV_PAID) {

            $order_status = "Paid";
        } else if ($status == COINREMITTER_INV_EXPIRED) {

            $order_status = "Expired";
        }

        $coin = $get_order_data[0]->coin_symbol;
        $base_currency = $get_order_data[0]->fiat_symbol;
        $test_order = new WC_Order($order_id);
        $test_order_key = $test_order->get_order_key();
        $s_url = site_url();
        $sss_url = $s_url . '/index.php/invoice-page/' . $order_id . '/?pay_for_order=true&key=' . $test_order_key;
        $invoice_url = $sss_url;
        $created_date = $get_order_data[0]->created_at;
        $expiry_date = ($get_order_data[0]->expiry_date == "" ? "-" : $get_order_data[0]->expiry_date);

        if ($get_order_data[0]->order_id != "") {
            $paid_amount = json_decode($get_order_data[0]->paid_crypto_amount, true);
            $total_amount = json_decode($get_order_data[0]->crypto_amount, true);
        } else {
            $total_amount = $get_order_data[0]->crypto_amount;
            $paid_amount = ($get_order_data[0]->paid_crypto_amount == "" ? 0 : $get_order_data[0]->paid_crypto_amount);
        }
        $total_amount = floatval($total_amount);
        $paid_amount = floatval($paid_amount);
        $pending_amount = max(0, $total_amount - $paid_amount);
        $overpaid_amount = max(0, $paid_amount - $total_amount);
        $tr_tablename = $wpdb->prefix . 'coinremitter_transactions';
        $sql = $wpdb->prepare("SELECT * FROM $tr_tablename WHERE order_id = %s", $order_id);
        $webhook = $wpdb->get_results($sql);


        $temp2 = "";
        if (!empty($webhook)) {

            foreach ($webhook as $value) {
                $v = $value->meta;
                $metaData = json_decode($v, true);

                foreach ($metaData as $mdata) {
                    $explorer_url = $mdata['explorer_url'];
                    $crypto_amount = $mdata['crypto_amount'];
                    $coin_symbol = $mdata['coin_symbol'];
                    $trx_id = $mdata['trx_id'];
                    $created_at = $mdata['created_at'];

                    $temp2 .= '<tr>
                    <td class="label greeColour"><a title="' . esc_attr(__('Transaction Details', 'coinremitter-crypto-payment-gateway') . ' - ' . $trx_id) . '" href="' . esc_url($explorer_url) . '" target="_blank"><strong>' . esc_html(substr($trx_id, 0, 20)) . '....</strong></a></td>
                    <td> ' . esc_html(sprintf('%.8f', $crypto_amount) . ' ' . $coin_symbol) . '</td>
                    <td>' . esc_html($created_at) . '</td>
                    <td style="text-align:center"><img src="' . esc_url(CR_PLUGIN_PATH . 'images/checked.gif') . '"></td>
                    </tr>';
                }
            }
        } else {
            $temp2 .= '<tr>
			<td colspan="4" style="text-align:center"> - </td>
			</tr>';
        }


        if ($overpaid_amount > 0) {
            $overpaid_html = "<div class='inside cr_table' id='postcustomstuff'><table class='wc-crpto-data'>
		<thead>
		<tr>
		<th style='text-align: left' colspan='2'>Overpaid Amount</th>
		</tr>
		</thead>
		<tbody>
		<table class='wc-crpto-data'>
		<tbody><tr><td style='color:#28a745;font-weight:bold;'>" . number_format($overpaid_amount, 8, '.', '') . "</td></tr></tbody>
		</table>
		</tbody>
		</table></div>";
        } else {
            $overpaid_html = '';
        }

        $pending_html = "<div class='inside cr_table' id='postcustomstuff'><table class='wc-crpto-data'>
		<thead>
		<tr>
		<th style='text-align: left' colspan='2'>Pending Amount</th>
		</tr>
		</thead>
		<tbody>
		<table class='wc-crpto-data'>
		<tbody><tr><td>" . number_format($pending_amount, 8, '.', '') . "</td></tr></tbody>
		</table>
		</tbody>
		</table></div>";
        $desc_html = "<div class='inside cr_table' id='postcustomstuff'><table class='wc-crpto-data'>
		<thead>
		<tr>
		<th style='text-align: left' colspan='2'>Description</th>
		</tr>
		</thead>
		<tbody>
		<table class='wc-crpto-data'>
		<tbody><tr><td>" . esc_html($order_id) . "</td></tr></tbody>
		</table>
		</tbody>
		</table></div>";
        $url = "<div class='inside cr_table' id='postcustomstuff'>
		<table class='wc-crpto-data'>

		<thead>
		<tr>
		<th style='text-align: left'>Invoice Url</th>
		</tr>
		</thead>
		<tbody><tr><td><a href='" . esc_url($invoice_url) . "' target='_blank'>" . esc_html($invoice_url) . "</a></td></tr></tbody>
		</table>
		</div>";
        $t_html = "<div class='inside cr_table' id='postcustomstuff'><table class='wc-crpto-data'>
		<thead>
		<tr>
		<th style='text-align: left' colspan='2'>Order Amount</th>
		</tr>
		</thead>
		<tbody>
		<table class='wc-crpto-data'>
		<tbody><tr><td>" . number_format($total_amount, 8, '.', '') . "</td></tr></tbody>
		</table>
		</tbody>
		</table></div>";
        $p_html = "<div class='inside cr_table' id='postcustomstuff'><table class='wc-crpto-data'>
		<thead>
		<tr>
		<th style='text-align: left' colspan='2'> Paid Amount</th>
		</tr>
		</thead>
		<tbody>
		<table class='wc-crpto-data'>
		<tbody><tr><td>" . number_format($paid_amount, 8, '.', '') . "</td></tr></tbody>
		</table>
		</tbody>
		</table></div>";
        $detail = "<div class='inside cr_table' id='postcustomstuff'><table class='wc-crpto-data'>
		<thead>
		<tr>
		<th style='text-align: left' colspan='2'>Order Detail</th>
		</tr>
		</thead>
		<tbody>
		<table class='wc-crpto-data'>
		<thead>
		<tr>
		<td class='label'>Invoice Id</td>
		<td >Base Currency</td>
		<td >Coin</td>
		<td >Status</td>
		<td class='total'>Create On</td>
		<td class='total'>Expiry On</td>
		</tr>
		</thead>
		<tbody>
		<tr>
		<td>#" . esc_html($order_id) . "</td>
		<td>" . esc_html($base_currency) . "</td>
		<td>" . esc_html($coin) . "</td>
		<td>" . esc_html($order_status) . "</td>
		<td>" . esc_html($created_date) . "</td>
		<td>" . esc_html($expiry_date) . "</td>

		</tr>
		</tbody>
		</table>
		</tbody>
		</table></div>";



        $payment_html = '<div class="cr_table" id="postcustomstuff">
		<table >
		<thead>
		<tr>
		<th style="text-align: left" colspan="2">Payment History</th>
		</tr>
		</thead>
		<tbody id="the-list" data-wp-lists="list:meta">
		<tr>
		<table class="wc-crpto-data">
		<thead>
		<tr>
		<td class="label">Transaction Id</td>
		<td >Amount</td>
		<td class="total">Date</td>
		<td style="text-align:center">Confirmation</td>
		</tr>' . $temp2 . '
		</thead>
		</table>
		</tr>
		</tbody>
		</table>
		</div>';
        echo '<style>
            #my-meta-box-id .cr_table { overflow-x: auto; max-width: 100%; box-sizing: border-box; padding: 0; margin: 0 0 12px; }
            #my-meta-box-id .cr_table table { border: none !important; width: 100%; }
            #my-meta-box-id .cr_table a { overflow-wrap: anywhere; word-break: break-word; }
            #my-meta-box-id .cr-meta-grid {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
                gap: 12px;
                padding: 0;
                margin: 0 0 12px;
                box-sizing: border-box;
            }
            #my-meta-box-id .cr-meta-grid .cr_table {
                margin: 0;
                padding: 0;
                min-width: 0;
            }
            @media (max-width: 480px) {
                #my-meta-box-id .cr-meta-grid {
                    grid-template-columns: 1fr;
                }
                #my-meta-box-id .cr_table th,
                #my-meta-box-id .cr_table td {
                    padding: 6px;
                    font-size: 12px;
                    word-break: break-word;
                }
            }
        </style>';
        $amount_boxes = '<div class="cr-meta-grid">' . $desc_html . $t_html . $p_html . $pending_html . $overpaid_html . '</div>';
        echo wp_kses_post($detail . $url . $amount_boxes . $payment_html);
    }
}




/**
 * Fetch supported currencies using the Coinremitter API.
 */
function fetch_supported_currencies()
{
    $curl = COINREMITTER_CURL . '/rate/supported-currency';
    $userAgent = 'wordpress@' . WORDPRESS_VERSION . ', Woocommerce@'.WOOOCOMMERCE_VERSION.' crplugin@' . COINREMITTER_PLUGIN_VERSION;
    $args = array(
        'method'    => 'POST',
        'sslverify' => true,
        'user-agent'  => $userAgent,
        'headers'   => array('Content-Type' => 'application/json'),
        'body'      => wp_json_encode(array()),
    );

    $response = wp_remote_post($curl, $args);
    return handle_api_response($response);
}

/**
 * Find currency data by coin symbol.
 */
function find_currency_data($supported_currencies, $coin_symbol)
{
    foreach ($supported_currencies['data'] as $currency) {
        if ($currency['coin_symbol'] === $coin_symbol) {
            return $currency;
        }
    }
    return null;
}

/**
 * Calculate the minimum invoice amount in USD.
 */
function calculate_min_invoice_amount($currency_data)
{
    $minimum_deposit_amount = $currency_data['minimum_deposit_amount'];
    $price_in_usd = $currency_data['price_in_usd'];
    $min_invoice_val = $price_in_usd * $minimum_deposit_amount;
    return number_format(round($min_invoice_val, 4), 8, '.', '');
}

/**
 * Convert currency using the Coinremitter API.
 */
function fiat_cryoto($amount, $from_currency, $coin_symbol)
{
    $curl = COINREMITTER_CURL . '/rate/fiat-to-crypto';
    $userAgent = 'wordpress@' . WORDPRESS_VERSION . ', Woocommerce@'.WOOOCOMMERCE_VERSION.' crplugin@' . COINREMITTER_PLUGIN_VERSION;
    $body = array(
        'fiat'        => $from_currency,
        'fiat_amount' => $amount,
        'crypto'      => $coin_symbol,
    );

    $args = array(
        'method'    => 'POST',
        'sslverify' => true,
        'user-agent'  => $userAgent,
        'headers'   => array('Content-Type' => 'application/json'),
        'body'      => wp_json_encode($body),
    );

    $response = wp_remote_post($curl, $args);
    $result = handle_api_response($response);
    return $result;
}

/**
 * Update wallet data in the database.
 */
function update_wallet_data($table_name, $coin_symbol, $min_invoice_amount,$unit_fiat_amount)
{
    global $wpdb;

    $data = array(
        'unit_fiat_amount' => $unit_fiat_amount,
        'minimum_invoice_amount' => $min_invoice_amount,
    );
    $where = array('coin_symbol' => $coin_symbol);

    $wpdb->update($table_name, $data, $where);
}

/**
 * Handle API response.
 */
function handle_api_response($response)
{
    if (is_wp_error($response)) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('API Request Error: ' . $response->get_error_message());
        }
        return null;
    }

    $response_body = wp_remote_retrieve_body($response);
    return json_decode($response_body, true);
}

function crypto_to_fiat($currancy_type, $coin_symbol,$crypto_amount=1)
{
    $crypto_curl =  COINREMITTER_CURL . '/rate/crypto-to-fiat';
    $userAgent = 'wordpress@' . WORDPRESS_VERSION . ', Woocommerce@'.WOOOCOMMERCE_VERSION.' crplugin@' . COINREMITTER_PLUGIN_VERSION;
    $fiat_body = array(
        "fiat" => $currancy_type,
        "crypto_amount" => $crypto_amount,
        "crypto" => $coin_symbol
    );
    $fiat_args = array(
        'method'      => 'POST',
        'sslverify'   => true,
        'user-agent'  => $userAgent,
        'headers'     => array(
            'Content-Type'  => 'application/json',
        ),
        'body'        => wp_json_encode($fiat_body),
    );

    $fiat_request = wp_remote_post($crypto_curl, $fiat_args);
    $fiat_response = wp_remote_retrieve_body($fiat_request);
    $fiat_data = json_decode($fiat_response, true);
    if (isset($fiat_data['data']) && isset($fiat_data['data'][0]['amount'])) {
        return $fiat_data['data'][0]['amount'];  // Return the exchange rate
    } else {
        return new WP_Error('invalid_data', 'Invalid response data');
    }
}

// balance api call
function balance_request($api_key, $password, $body = array())
{   
    $api_url = COINREMITTER_CURL . '/wallet/balance';
    $userAgent = 'wordpress@' . WORDPRESS_VERSION . ', Woocommerce@'.WOOOCOMMERCE_VERSION.' crplugin@' . COINREMITTER_PLUGIN_VERSION;
    $args = array(
        'method'    => 'POST',
        'sslverify' => true,
        'user-agent'  => $userAgent,
        'headers'   => array(
            'x-api-key'        => $api_key,
            'x-api-password'   => $password,
            'Content-Type'     => 'application/json',
        ),
        'body'      => wp_json_encode($body),
    );

    $response = wp_remote_post($api_url, $args);    
    $response_body = wp_remote_retrieve_body($response);
    return json_decode($response_body, true); // Return the decoded response
}

function create_transaction_check($addr, $api_key, $api_password)
{
    $curl = COINREMITTER_CURL . '/wallet/address/transactions';
    $userAgent = 'wordpress@' . WORDPRESS_VERSION . ', Woocommerce@'.WOOOCOMMERCE_VERSION.' crplugin@' . COINREMITTER_PLUGIN_VERSION;
    $body = array(
        'address' => $addr,
    );

    $args = array(
        'method'      => 'POST',
        'timeout'     => 45,
        'sslverify'   => true,
        'user-agent'  => $userAgent,
        'headers'     => array(
            'x-api-key'     => $api_key,
            'x-api-password' => $api_password,
            'Content-Type'  => 'application/json',
        ),
        'body'        => wp_json_encode($body),
    );
    $request = wp_remote_post($curl, $args);
    $response = wp_remote_retrieve_body($request);
    $check_transaction = json_decode($response, true);

    if (is_array($check_transaction)) {
        return $check_transaction;
    } else {
        return 'Error: Unable to fetch transaction details or API returned an error.';
    }
}

// address create api call
function create_address($coin, $api_key, $api_password)
{
    $url = COINREMITTER_CURL . '/wallet/address/create';
    $userAgent = 'wordpress@' . WORDPRESS_VERSION . ', Woocommerce@'.WOOOCOMMERCE_VERSION.' crplugin@' . COINREMITTER_PLUGIN_VERSION;
    $body = json_encode(['label' => $coin]);
    $args = [
        'method' => 'POST',
        'timeout' => 30,
        'sslverify' => true,
        'user-agent'  => $userAgent,
        'headers' => [
            'Content-Type'  => 'application/json',
            'x-api-key'     => $api_key,
            'x-api-password' => $api_password,
        ],
        'body' => $body,
    ];

    $response = wp_remote_post($url, $args);
    if (is_wp_error($response)) {
        return [
            'success' => 0,
            'msg' => $response->get_error_message()
        ];
    }
    $data = wp_remote_retrieve_body($response);
    $result = json_decode($data, true);
    if (!is_array($result)) {
        return [
            'success' => 0,
            'msg' => sprintf(__('%s server is currently unavailable or offline.', 'coinremitter-crypto-payment-gateway'), strtoupper($coin))
        ];
    }
    return $result;
}

// transaction create api call
function createTransaction($id, $CurrAPIKey, $CurrPassword)
{
    $trx_url = COINREMITTER_CURL . '/wallet/transaction'; 
    $userAgent = 'wordpress@' . WORDPRESS_VERSION . ', Woocommerce@'.WOOOCOMMERCE_VERSION.' crplugin@' . COINREMITTER_PLUGIN_VERSION;
    $body = array('id' => $id);
    $args = array(
        'method'      => 'POST',
        'timeout'     => 45,
        'sslverify'   => true,
        'user-agent'  => $userAgent,
        'headers'     => array(
            'x-api-key'    => $CurrAPIKey,  
            'x-api-password' => $CurrPassword,
            'Content-Type' => 'application/json',
        ),
        'body'        => wp_json_encode($body),
    );

    $request = wp_remote_post($trx_url, $args);
    if (is_wp_error($request) || wp_remote_retrieve_response_code($request) != 200) {
        return false;
    }
    $response = wp_remote_retrieve_body($request);
    $check_transaction = json_decode($response, true);

    if (isset($check_transaction['error'])) {
        return false;
    }
    return $check_transaction;
}
