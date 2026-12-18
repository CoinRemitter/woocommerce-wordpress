
const settings = window.wc.wcSettings.getPaymentMethodData("coinremitterpayments");
const label = window.wp.htmlEntities.decodeEntities(settings.title) || window.wp.i18n.__("Pay With Cryptocurrency", "coinremitter-crypto-payment-gateway");
const enabledCurrency = settings.enabledCurrency;
if (settings.enabledCurrency && settings.enabledCurrency.length > 0) {
  wallet_data = settings.enabledCurrency;
} else {
  wallet_data = settings;
}
const htmlToElem = (html) => wp.element.RawHTML({ children: html });

const Block_Gateway = {
  name: "coinremitterpayments",
  label: label,
  content: htmlToElem(wallet_data),
  edit: Object(window.wp.element.createElement)(htmlToElem, null),
  canMakePayment: () => true,
  ariaLabel: label,
  supports: {
    features: settings.supports,
  },
  description: settings.description,
};
window.wc.wcBlocksRegistry.registerPaymentMethod(Block_Gateway);