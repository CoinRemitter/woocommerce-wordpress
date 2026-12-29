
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

if (window.wp && window.wp.data && typeof window.wp.data.subscribe === "function") {
  let lastTotal = null;
  window.wp.data.subscribe(function () {
    const store = window.wp.data.select("wc/store/cart");
    if (!store || typeof store.getCartTotals !== "function") {
      return;
    }
    const totals = store.getCartTotals();
    if (!totals || typeof totals.total_price === "undefined") {
      return;
    }
    const minorUnit = typeof totals.currency_minor_unit === "number" ? totals.currency_minor_unit : 2;
    const grandTotal = parseFloat(totals.total_price) / Math.pow(10, minorUnit);
    if (isNaN(grandTotal) || grandTotal === lastTotal) {
      return;
    }
    lastTotal = grandTotal;

    document.querySelectorAll(".coin_data[data-unit-fiat]").forEach(function (labelEl) {
      const unitFiat = parseFloat(labelEl.getAttribute("data-unit-fiat"));
      const multiplier = parseFloat(labelEl.getAttribute("data-multiplier")) || 1;
      const coin = labelEl.getAttribute("rel") || "";
      const amountEl = labelEl.querySelector("h6");
      if (amountEl && unitFiat > 0) {
        const converted = ((grandTotal * multiplier) / unitFiat).toFixed(8);
        amountEl.textContent = converted + " " + coin;
      }
    });
  });
}
window.wc.wcBlocksRegistry.registerPaymentMethod(Block_Gateway);