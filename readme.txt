=== Coinremitter Crypto Payment Gateway ===
Contributors: coinremitter
Tags: best crypto payment gateway,crypto payment processor,woocommerce,blockchain API,bitcoin api
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 8.1
Stable Tag: 1.2.6
License: GNU Version 3 or Any Later Version
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Coinremitter Official Bitcoin/Altcoin Payment Gateway for WordPress & WooCommerce. Accept Crypto Payments on your WooCommerce site.

== Description ==
= What Is Crypto Payment Gateway? =

[Crypto Payment Gateway](https://coinremitter.com?utm_source=wordpress&utm_medium=plugin&utm_campaign=cr) acts as a bridge between the merchant's website and the cryptocurrency network, allowing the merchant to receive payments in the form of cryptocurrency.

= What kind of services we are providing on our plugin? =

* 100% free plugin
* No bank account required
* No chargebacks
* Accept crypto payments from all over the world
* Accept all major cryptocurrencies
* Multiple wallets support
* Free customer support
* Low transaction fee

== Installation ==
1. First you must have to install latest woocommerce plugin and activate it.
2. Click on the **PLUGIN** option (you will find It In the sidebar). 	
3. Then select on **ADD NEW PLUGINS** option (you will find it on the top of the page)
4. Now click on the search option and type **Coinremitter Crypto Payment Gateway**.
5. After finding the plugin click on the **INSTALL NOW** and Install it.
6. After the completion of the plugin, click on **ACTIVATE**. When you activate our plugin you will see **COIN REMITTER** appear in the sidebar.
7. Congratulations! You have successfully installed our plugin on your website.

== Configuration of Plugin ==
* Go to the sidebar of wordpress’s admin panel.
* Click the **Woocommerce** option and select Settings.
* Now, you will need to locate the **Payments** section in Settings.
* You’ll find a **CoinRemitter Crypto Payment Gateway** there.
* Click **Manage** at the end of the same line.
* The configure settings page will be opened.
* **TITLE:** The title written by you will appear on the checkout page.
* **DESCRIPTION:** You can add a few details to tell the customer something important before the customer takes any step during checkout.
* **ORDER STATUS:** Set the order status, when customers successfully make a payment using cryptocurrency.
* **INVOICE EXPIRY TIME IN MINUTES:** If you’ve set the value to 30 then the generated invoice will expire after 30 minutes.
* That’s all, save the setting.


= How to link a Coinremitter wallet on your website? =

* First you install and activate this plugin. Read installation instructions first
* click on the sidebar menu name "Coinremitter"
* Click on **Add New Wallet**. It will open a popup.
* Add **API key** and **Password** You can get it from your coinremitter account. If you don't have wallet on coinremitter.com, Please follow this instruction to create a wallet. [How to create a wallet in Coinremitter ?](https://blog.coinremitter.com/how-to-create-a-wallet-on-coinremitter)
* Paste the API key and Password from your Coinremitter wallet.
* **Minimum Order Value**: Setting the minimum Order limit is necessary, This wallet option will not display on checkout page if total order value is less than minimum order value.
* **Order Multiplier**: We suggest you set it to 1. For instance, if you set it to 1.10, then prices for cryptocurrencies will be increased by 10%, and you can set it to 0.95 in this text box for a 5% discount.

* Now click on **Add Wallet**.
* Congratulations! You have successfully linked your wallet. It will display the wallet on the same page.
* Now you can accept and receive payments in your wallet.
* You can also add multiple wallets the same way for other coins.
* If you want to Delete your wallet then, click on the **Delete** button. It will just disconnect your wallet from your WordPress but you can still use the same credential in the future.
* If you want to change the password of your wallet. First you have to change the password of that wallet from your Coinremitter wallet then you can change it on your WordPress site using **Edit** Option.

= How to withdraw coin? =
Withdrawal is only available on our official website only. You can log in to your account on Coinremitter and withdraw coins from there



== Screenshots ==
1. Manage Payments.
2. Configuration.
3. Add wallet.
4. Api Key And Password.
5. Remove Wallet.
6. Edit Wallet.
7. Check Out.
8. Invoice.
9. Order summary.
10. Admin Order Status


== Frequently Asked Questions ==
=Which cryptocurrencies are supported in this plugin? = 
	Bitcoin Cash, Binance (BSC), Bitcoin, Dash, Dogecoin, Ethereum, Litecoin, Testcoin, Tron, USDC ERC20, Tether USD ERC20, Tether USD TRC20 , Zano.

=Can I accept multiple coins on my WordPress website?=
	Yes! you can accept multiple coins in your WordPress websites. As per the different coin wallets which you have created on your WordPress website. 


=Can I withdraw my coin to my external wallet ?=
	Yes! we are offering this functionality. You can do it from our official website only.

=Can I accept cryptocurrency without registering myself on Coinremitter ?=
	No, you can not. if you want to register yourself then click on this link [Coinremitter](https://blog.coinremitter.com/know-how-to-register-yourself-on-coinremitter)

=What credentials do I need to accept coins on my WordPress website?=
	All you have to do is to fill up the API key and password in order to accept coins on your WordPress website. if you don't know how to create an API key and password then click on this link [Coinremitter](https://blog.coinremitter.com/how-to-get-api-key-and-password-of-coinremitter-wallet/)


=Do I need to install woocommerce plugin to this plugin?=
	Yes! You have to install WooCommerce (version 7.0 or higher) before using/installing the CoinRemitter plugin. Both legacy order storage and HPOS (High-Performance Order Storage), as well as Classic and Block Checkout, are supported.

=How can I test this plugin?=
	You can link the test coin wallet. Coinremitter will give you 10 TCN as free credit for testing purposes. [Read More](https://blog.coinremitter.com/what-is-test-coin-tcn-and-how-to-use-it-during-integration/)

== Changelog ==
= 1.2.6 =
* Fix: Added countdown timer display for Underpaid orders on the Invoice Page.
* Fix: Updated Classic and Block Checkout to include full order totals (shipping, tax, coupons, and fees) in crypto calculations, with live updates on Block Checkout.
* Fix: Improved invoice countdown timer accuracy, order expiry handling, and inventory stock restoration on cancelled orders.
* Fix: Improved exchange rate handling for multi-currency stores.

= 1.2.5 =
* Fix: Added live exchange rate fallback in WooCommerce Block Checkout when cached rate is unavailable.
* Fix: Improved WooCommerce Refunded and Completed order status handling, partial payment webhook support, and invoice page redirects.
* Fix: Improved output escaping across admin and frontend views and database transaction saving.

= 1.2.4 =
* Security: Improved payment verification checks during order status updates.

= 1.2.3 =
* New: Added CoinRemitter Admin Dashboard with crypto order and coin overview (Last 7 Days, Last 30 Days, and All Time).
* Compatibility: Added WooCommerce HPOS (High-Performance Order Storage) support alongside legacy order storage.
* Security: Improved checkout validation and output escaping.
* Fix: Improved invoice address handling, checkout coin selection, and settings preservation on reactivation.
* Fix: Added hourly cron to automatically cancel expired pending and underpaid orders.
* Tweak: Optimized checkout queries and cleaned up redundant debug logs and unused code.

= 1.2.2 =
* Security: Enhanced wallet security and prevented credential exposure in admin wallet management.
* Fix: Added validation to block zero or negative order multipliers in wallet settings.
* Fix: Improved admin modal behavior and fixed page reload on modal close.
* Fix: Resolved stylesheet 404 error on order thank-you page and cleaned up asset URL paths.
* Tweak: Optimized admin asset loading to run only on CoinRemitter admin pages.
* Tweak: Code cleanup, improved response handling, and consolidated script dependencies.

= 1.2.1 =
* Security: Improved order endpoint authorization and data protection.
* Fix: Improved address handling and checkout session isolation.
* Security: Added automatic wallet credential encryption migration.
* Fix: Removed pending status option from paid order settings to prevent cron cancellation conflicts.

= 1.2.0 =
* Security: Implemented dynamic encryption for saved wallet credentials.
* Security: Improved order cancellation authorization checks.
* Security: Improved database query security and output escaping in order details.
* Security: Enabled strict SSL/TLS certificate verification on all API requests.
* Fix: Optimized server memory usage and improved order cancellation redirect.

= 1.1.9 =
* Security: Hardened webhook transaction verification and order cancellation authorization checks.
* Security: Improved database query sanitization and direct file access protection across PHP files.
* Fix: Fixed large-amount comma formatting bug in crypto calculations ($1,000+ orders).
* Fix: Resolved invoice 404 template error and timezone shifts.
* Fix: Added global store compatibility for cart discounts, coupons, shipping, and VAT/sales taxes.
* Fix: Resolved Block Checkout button click obstruction.
* Fix: Added WooCommerce class guards to eliminate `WC_Payment_Gateway` fatal crashes.
* Optimization: Standardized WordPress text domains to `coinremitter-crypto-payment-gateway`.

= 1.1.8 =
* Security: Added capability and nonce verification to admin wallet endpoints.

= 1.1.7 =
* Code Optimization and compatibility with wordpress 7.0 and woocommerce 10.3.7.

= 1.1.6 =
* Code Optimization and compatibility with wordpress 6.9 and woocommerce 10.3.7.
* Fixes: Fixed an issue where payment gateways could conflict with each other.
* New Feature: If a customer doesn't complete payment at checkout, they can complete it later using order->pay.

= 1.1.5 =
* Bug fix and compatibility with wordpress 6.8.2.

= 1.1.4 =
* Code Optimization and compatibility with wordpress 6.8.2.

= 1.1.3 =
* Code Optimization, block checkout integration, and updated UI designs.

= 1.1.2 =
* Code Optimization and Bug fix.

= 1.1.1 =
* Code Optimization and Bug fix.

= 1.1.0 =
* Code Optimization and Bug fix.

= 1.0.9 =
* Code Optimization and Bug fix.

= 1.0.8 =
* Code Optimization and Bug fix.

= 1.0.7 =
* Code Optimization and compatibility with wordpress 6.3.

= 1.0.6 =
* Code Optimization and compatibility with wordpress 6.2.2.

= 1.0.5 =
* Security Improved and compatibility with WooCommerce.

= 1.0.4 =
* Code Optimization and Bug fix.

= 1.0.3 =
* DASH support added.

= 1.0.2 =
* Invoice feature added.

= 1.0.1 =
* Security Improved.
* ETH support added.

= 1.0.0 =
* First version of the CoinRemitter Crypto Payment Gateway Plugin.

== Upgrade Notice ==
= 1.2.6 =
Stability and compatibility update: adds Underpaid order timer display, full-total crypto calculation in Classic and Block Checkout, improved invoice expiry and stock handling, and multi-currency rate improvements.

= 1.2.5 =
Bug fix and stability update: improves Block Checkout rate display, partial payment webhooks, refunded and completed order handling, and invoice page redirects.

= 1.2.4 =
Security update: improved payment verification checks during order status updates.

= 1.2.3 =
Feature, compatibility, and security update: adds the CoinRemitter Admin Dashboard, WooCommerce HPOS support, automatic expired-order cancellation, and checkout security improvements.

= 1.2.2 =
Security and stability update: enhanced wallet management security, improved order multiplier validation, and fixed asset loading paths.

= 1.2.1 =
Security and stability update: improved endpoint authorization, address handling, and wallet encryption migration.

= 1.2.0 =
Critical security update with encryption, authorization, and query security improvements. Please update immediately.

= 1.1.9 =
Critical update: improved payment verification and authorization checks, calculation fixes for large amounts, global tax/coupon support, and WooCommerce compatibility improvements.