<?php
if (!defined('ABSPATH')) {
    exit;
}

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

final class My_Custom_Gateway_Blocks extends AbstractPaymentMethodType
{

    public function __construct($payment_request_configuration = null)
    {
    }

    private $methods;
    protected $name = 'coinremitterpayments'; // your payment gateway name

    public function initialize()
    {
        $this->settings = get_option('woocommerce_coinremitterpayments_settings', []);
        if (class_exists('WC_Gateway_CoinRemitter')) {
            $this->methods = new WC_Gateway_CoinRemitter();
        }
    }

    public function is_active()
    {
        return (!empty($this->methods) && is_object($this->methods)) ? $this->methods->is_available() : false;
    }

    public function get_payment_method_script_handles()
    {

        wp_register_script(
            'my_custom_gateway-blocks-integration',
            CR_PLUGIN_PATH . 'js/front-checkout.js',
            [
                'wc-blocks-registry',
                'wc-settings',
                'wp-element',
                'wp-html-entities',
                'wp-i18n',
            ],
            null,
            true
        );
        if (function_exists('wp_set_script_translations')) {
            wp_set_script_translations('my_custom_gateway-blocks-integration');
        }
        return ['my_custom_gateway-blocks-integration'];
    }


    private function format_payment_method_data($enabled_currency_html, $description = '')
    {
        $title = !empty($this->get_setting('title')) ? $this->get_setting('title') : __('Pay With Cryptocurrency', 'coinremitter-crypto-payment-gateway');
        $supports = (!empty($this->methods) && is_object($this->methods))
            ? array_filter($this->methods->supports, [$this->methods, 'supports'])
            : ['products', 'pay'];

        return [
            'title' => $title,
            'enabledCurrency' => $enabled_currency_html,
            'description' => $description,
            'supports' => $supports,
        ];
    }

    public function get_payment_method_data()
    {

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
        $main_total = 0;
        $count = 0;
        if (!defined('COINREMITTER_CRYPTOBOX_LOCALISATION')) define('COINREMITTER_CRYPTOBOX_LOCALISATION', wp_json_encode($cryptobox_localisation_coinremitter));
        $checkCoin = 0;
        if (isset(WC()->cart)) {
            if (!WC()->cart->is_empty() && !did_action('woocommerce_after_calculate_totals')) {
                WC()->cart->calculate_totals();
            }
            $main_total = floatval(WC()->cart->get_total('edit'));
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
            if ($CurrAPIKey && $CurrPassword) {
                if ($main_total > 0) {
                    if ($minimum_invoice_val == '' || $minimum_invoice_val == null)
                        $minimum_invoice_val = 0.0001;

                    if ($main_total >= $minimum_invoice_val) {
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
            return $this->format_payment_method_data($SetPaymentOpt . $html);
        } else if ($count == 0) {
            if (isset(WC()->session)) {
                WC()->session->__unset('coinremitter_selected_coin');
            }
            $temp = "<p class='noCoin wallet_error_checkout' >Invoice amount is too low. Choose other payment method !</p>";
            $CryptoOpt = $temp . '<input type="hidden" name="crpopt" id="crpopt" >';
            $SetPaymentOpt = '<div>' . $CryptoOpt . '</div>';
            return $this->format_payment_method_data($SetPaymentOpt . $html);
        }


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

        $tmp = '';
        if (is_array($available_coins) && sizeof($available_coins)) {

            foreach ($available_coins as $v) {

                $v = trim(strtolower($v));
                $checked = ($v === $current_selected) ? ' checked' : '';
                $wall_Coin_IM = cr_get_coin_logo_url($v);

                $sql_wallet = isset($wallets_by_symbol[$v]) ? $wallets_by_symbol[$v] : null;
                $exchange_rate_multiplier = (isset($sql_wallet->exchange_rate_multiplier) && floatval($sql_wallet->exchange_rate_multiplier) > 0) ? floatval($sql_wallet->exchange_rate_multiplier) : 1;

                $total_amount = $main_total * $exchange_rate_multiplier;
                $currancy_type = get_woocommerce_currency();

                $unit_fiat_amount = isset($sql_wallet->unit_fiat_amount) ? floatval($sql_wallet->unit_fiat_amount) : 0;
                if ($unit_fiat_amount > 0) {
                    $convert_amount = $total_amount / $unit_fiat_amount;
                } else {
                    $result_arr = fiat_cryoto($total_amount, $currancy_type, $v);
                    $convert_amount = (is_array($result_arr) && isset($result_arr['data'][0]['price'])) ? floatval($result_arr['data'][0]['price']) : 0;
                }
                $coin_name = isset($sql_wallet->coin_name) ? $sql_wallet->coin_name : strtoupper($v);
                $effective_unit_fiat = ($unit_fiat_amount > 0) ? $unit_fiat_amount : (($convert_amount > 0 && $total_amount > 0) ? ($total_amount / $convert_amount) : 0);
                $usd_am_currency = number_format($convert_amount, 8, '.', '');
                $escaped_v = esc_attr($v);
                $tmp .= "
                        <label for='$escaped_v' class='align-items-center gap-3 coin_data py-main' rel='" . $escaped_v . "' coin='" . esc_attr($coin_name) . "' data-unit-fiat='" . esc_attr($effective_unit_fiat) . "' data-multiplier='" . esc_attr($exchange_rate_multiplier) . "'>
                          <div class='py-left d-flex'>
                            <input type='radio' name='coins' id='$escaped_v' value='$escaped_v' $checked>
                            <div>
                                <h5 class='m-0'>" . esc_html($coin_name) . "</h5>
                                <h6 class='m-0'>" . esc_html($usd_am_currency . ' ' . $v) . "</h6>
                            </div>
                          </div>
                          <div class='py-right'>
                            <img src='" . esc_url($wall_Coin_IM) . "' alt='$escaped_v' class='waller_coin_img'>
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


        $des = !empty($this->get_setting('description')) ? wp_kses_post($this->get_setting('description')) : __('Enter your payment details below:', 'coinremitter-crypto-payment-gateway'); // Add description field
        $dataa = '<p style="margin-top: 10px; font-size: 14px;">' . $des . '</p>';
        return $this->format_payment_method_data($SetPaymentOpt . $dataa . $html, $des);
    }
    
}
