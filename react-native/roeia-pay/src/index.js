/**
 * رؤية باي — React Native SDK
 * نفس الواجهة الموحدة في PHP و Node.js و Flutter.
 * يعمل مع fetch المدمج في React Native (لا مكتبات خارجية).
 */
const SUPPORTED_GATEWAYS = ['paymob', 'fawry', 'moyasar', 'hyperpay', 'tap', 'paytabs', 'stripe', 'myfatoorah', 'checkout'];
const SUPPORTED_CURRENCIES = ['EGP', 'SAR', 'USD', 'KWD', 'AED', 'QAR', 'BHD'];

class RoeiaPayError extends Error {
  constructor(message) { super(message); this.name = 'RoeiaPayError'; }
}

function makePayment({ id, gateway, amount, currency, status, redirectUrl = null, orderId = null, raw = {} }) {
  return {
    id, gateway, amount, currency, status, redirect_url: redirectUrl, order_id: orderId, raw,
    isPaid() { return status === 'paid'; },
    isPending() { return status === 'pending'; },
    isRefunded() { return status === 'refunded'; },
    toJSON() { return { id, gateway, amount, currency, status, redirect_url: redirectUrl, order_id: orderId }; },
  };
}
function mockId(prefix, orderId) {
  let h = 0;
  for (const ch of String(orderId)) h = (h * 31 + ch.charCodeAt(0)) & 0x7fffffff;
  return prefix + '_mock_' + h.toString(16).padStart(8, '0');
}

class RoeiaPay {
  constructor(config = {}) {
    this._gateway = String(config.gateway || 'paymob').toLowerCase();
    if (!SUPPORTED_GATEWAYS.includes(this._gateway)) {
      throw new RoeiaPayError(`بوابة غير مدعومة: ${this._gateway} — المدعوم: ${SUPPORTED_GATEWAYS.join(', ')}`);
    }
    this._mode = config.mode || 'sandbox';
    this._mock = config.mock !== false; // الافتراضي Mock — آمن
    this._config = config;
  }
  gatewayName() { return this._gateway; }
  isMock() { return this._mock; }
  useGateway(name) {
    const g = String(name).toLowerCase();
    if (!SUPPORTED_GATEWAYS.includes(g)) throw new RoeiaPayError(`بوابة غير مدعومة: ${name}`);
    this._gateway = g;
    return this;
  }
  _gwConfig() { return this._config[this._gateway] || {}; }
  _requireKeys(keys) {
    const c = this._gwConfig();
    for (const k of keys) {
      if (!c[k]) throw new RoeiaPayError(`${this._gateway}: الإعداد '${k}' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.`);
    }
  }
  async _postJson(url, data, headers = {}) {
    const res = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...headers }, body: JSON.stringify(data) });
    const decoded = await res.json().catch(() => ({}));
    if (!res.ok) throw new RoeiaPayError(String(decoded.message || decoded.error || `خطأ (HTTP ${res.status})`));
    return decoded;
  }
  async _postForm(url, data, headers = {}) {
    const res = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json', ...headers }, body: new URLSearchParams(data) });
    const decoded = await res.json().catch(() => ({}));
    if (!res.ok) throw new RoeiaPayError(String((decoded.error && decoded.error.message) || decoded.message || decoded.error || `خطأ (HTTP ${res.status})`));
    return decoded;
  }
  async _getJson(url, headers = {}) {
    const res = await fetch(url, { headers: { Accept: 'application/json', ...headers } });
    const decoded = await res.json().catch(() => ({}));
    if (!res.ok) throw new RoeiaPayError(String(decoded.message || decoded.error || `خطأ (HTTP ${res.status})`));
    return decoded;
  }

  async create(amount, currency, options = {}) {
    if (!(amount > 0)) throw new RoeiaPayError('المبلغ يجب أن يكون أكبر من صفر');
    const cur = String(currency).toUpperCase();
    if (!SUPPORTED_CURRENCIES.includes(cur)) throw new RoeiaPayError(`عملة غير مدعومة: ${cur} — المدعوم: ${SUPPORTED_CURRENCIES.join(', ')}`);
    const orderId = options.order_id;
    if (!orderId) throw new RoeiaPayError('رقم الطلب (order_id) مطلوب');
    if (this._mock) {
      return makePayment({ id: mockId(this._gateway, orderId), gateway: this._gateway, amount, currency: cur, status: 'pending', redirectUrl: 'https://pay.mock.roeia.com/checkout?order=' + encodeURIComponent(orderId), orderId });
    }
    return this._createLive(amount, cur, options);
  }

  async _createLive(amount, cur, options) {
    const c = this._gwConfig();
    const orderId = options.order_id;
    const name = (options.customer && options.customer.name) || 'Customer';
    const email = (options.customer && options.customer.email) || 'customer@example.com';
    const b64 = (s) => Buffer.from(s).toString('base64');
    switch (this._gateway) {
      case 'paymob': {
        this._requireKeys(['api_key', 'integration_id', 'iframe_id']);
        const auth = await this._postJson('https://accept.paymob.com/api/auth/tokens', { api_key: c.api_key });
        const order = await this._postJson('https://accept.paymob.com/api/ecommerce/orders', { auth_token: auth.token, delivery_needed: false, amount_cents: Math.round(amount * 100), currency: cur, merchant_order_id: orderId });
        const key = await this._postJson('https://accept.paymob.com/api/acceptance/payment_keys', { auth_token: auth.token, amount_cents: Math.round(amount * 100), expiration: 3600, order_id: order.id, currency: cur, integration_id: c.integration_id, billing_data: { first_name: name, email, phone_number: (options.customer && options.customer.phone) || '' } });
        return makePayment({ id: 'paymob_' + order.id, gateway: 'paymob', amount, currency: cur, status: 'pending', redirectUrl: `https://accept.paymob.com/api/acceptance/iframes/${c.iframe_id}?payment_token=${key.token}`, orderId });
      }
      case 'moyasar': {
        this._requireKeys(['api_key']);
        const method = String(options.payment_method || 'creditcard').toLowerCase();
        const sourceType = method === 'applepay' || method === 'apple_pay' ? 'applepay' : method === 'stcpay' || method === 'stc_pay' ? 'stcpay' : method === 'mada' ? 'mada' : 'creditcard';
        const res = await this._postJson('https://api.moyasar.com/v1/payments', { amount: Math.round(amount * 100), currency: cur, description: options.description || 'Order ' + orderId, callback_url: options.callback_url || options.return_url || '', source: { type: sourceType, name } }, { Authorization: 'Basic ' + b64(c.api_key + ':') });
        return makePayment({ id: 'moyasar_' + res.id, gateway: 'moyasar', amount, currency: cur, status: 'pending', redirectUrl: (res.source && res.source.transaction_url) || null, orderId, raw: res });
      }
      case 'hyperpay': {
        this._requireKeys(['entity_id', 'access_token']);
        const base = this._mode === 'live' ? 'https://eu-prod.oppwa.com' : 'https://eu-test.oppwa.com';
        const brand = String(options.payment_method || 'VISA').toUpperCase();
        const res = await this._postJson(base + '/v1/checkouts', { entityId: c.entity_id, amount: amount.toFixed(2), currency: cur, paymentType: 'DB', merchantTransactionId: orderId, 'customer.email': email, 'billing.street1': 'NA', 'billing.city': 'Riyadh', 'billing.state': 'Riyadh', 'billing.country': cur === 'SAR' ? 'SA' : 'EG', 'billing.postcode': '11564', paymentBrand: brand === 'APPLEPAY' || brand === 'APPLE_PAY' ? 'APPLEPAY' : brand === 'MADA' ? 'MADA' : 'VISA' }, { Authorization: 'Bearer ' + c.access_token });
        return makePayment({ id: 'hyperpay_' + res.id, gateway: 'hyperpay', amount, currency: cur, status: 'pending', redirectUrl: base + '/v1/paymentWidgets.js?checkoutId=' + res.id, orderId, raw: res });
      }
      case 'tap': {
        this._requireKeys(['secret_key']);
        const res = await this._postJson('https://api.tap.company/v2/charges', { amount, currency: cur, threeDSecure: true, save_card: false, description: options.description || 'Order ' + orderId, statement_descriptor: 'ROEIA', metadata: { order_id: orderId }, reference: { transaction: orderId, order: orderId }, customer: { first_name: name, email, phone: { country_code: '966', number: (options.customer && options.customer.phone) || '500000000' } }, source: { id: 'src_all' }, redirect: { url: options.return_url || '' } }, { Authorization: 'Bearer ' + c.secret_key });
        return makePayment({ id: 'tap_' + res.id, gateway: 'tap', amount, currency: cur, status: 'pending', redirectUrl: (res.transaction && res.transaction.url) || null, orderId, raw: res });
      }
      case 'paytabs': {
        this._requireKeys(['profile_id', 'server_key']);
        const res = await this._postJson('https://secure.paytabs.com/payment/request', { profile_id: Number(c.profile_id), tran_type: 'sale', tran_class: 'ecom', cart_id: orderId, cart_currency: cur, cart_amount: amount, cart_description: options.description || 'Order ' + orderId, paypage_lang: 'ar', customer_details: { name, email, phone: (options.customer && options.customer.phone) || '', street1: 'NA', city: 'Riyadh', state: 'Riyadh', country: cur === 'SAR' ? 'SA' : 'EG', zip: '11564' }, return: options.return_url || '', callback: options.callback_url || '' }, { Authorization: String(c.server_key) });
        return makePayment({ id: 'paytabs_' + res.tran_ref, gateway: 'paytabs', amount, currency: cur, status: 'pending', redirectUrl: res.redirect_url || res.payment_url || null, orderId, raw: res });
      }
      case 'stripe': {
        this._requireKeys(['secret_key']);
        const res = await this._postForm('https://api.stripe.com/v1/checkout/sessions', { mode: 'payment', 'line_items[0][price_data][currency]': cur.toLowerCase(), 'line_items[0][price_data][product_data][name]': options.description || 'Order ' + orderId, 'line_items[0][price_data][unit_amount]': Math.round(amount * 100), 'line_items[0][quantity]': 1, success_url: options.return_url || '', cancel_url: options.return_url || '', 'metadata[order_id]': orderId }, { Authorization: 'Basic ' + b64(c.secret_key + ':') });
        return makePayment({ id: 'stripe_' + res.id, gateway: 'stripe', amount, currency: cur, status: 'pending', redirectUrl: res.url || null, orderId, raw: res });
      }
      case 'myfatoorah': {
        this._requireKeys(['api_key']);
        const base = this._mode === 'live' ? 'https://api.myfatoorah.com' : 'https://apitest.myfatoorah.com';
        const res = await this._postJson(base + '/v2/ExecutePayment', { PaymentMethodId: 2, CustomerName: name, DisplayCurrencyIso: cur, MobileCountryCode: '965', CustomerMobile: (options.customer && options.customer.phone) || '50000000', CustomerEmail: email, InvoiceValue: amount, CallBackUrl: options.callback_url || options.return_url || '', ErrorUrl: options.return_url || '', Language: 'ar', CustomerReference: orderId }, { Authorization: 'Bearer ' + c.api_key });
        return makePayment({ id: 'myfatoorah_' + (res.Data && res.Data.InvoiceId), gateway: 'myfatoorah', amount, currency: cur, status: 'pending', redirectUrl: (res.Data && res.Data.PaymentURL) || null, orderId, raw: res });
      }
      case 'checkout': {
        this._requireKeys(['secret_key']);
        const cardToken = options.customer && options.customer.card_token;
        if (!cardToken) throw new RoeiaPayError('checkout: رمز البطاقة (card_token) مطلوب — يأتي من Checkout Frames SDK.');
        const base = this._mode === 'live' ? 'https://api.checkout.com' : 'https://api.sandbox.checkout.com';
        const res = await this._postJson(base + '/payments', { source: { type: 'token', token: cardToken }, amount: Math.round(amount * 100), currency: cur, reference: orderId, success_url: options.return_url || '', failure_url: options.return_url || '', capture: true }, { Authorization: 'Bearer ' + c.secret_key });
        return makePayment({ id: 'checkout_' + res.id, gateway: 'checkout', amount, currency: cur, status: 'pending', redirectUrl: (res._links && res._links.redirect && res._links.redirect.href) || null, orderId, raw: res });
      }
      case 'fawry': {
        // فوري في التطبيق: أنشئ الدفعة من سيرفرك (PHP/Node) — التوقيع يحتاج المفتاح السري.
        throw new RoeiaPayError('fawry: أنشئ الدفعة من السيرفر (PHP/Node) — التوقيع يحتاج المفتاح السري ولا يوضع في التطبيق.');
      }
      default:
        throw new RoeiaPayError(`بوابة غير مدعومة: ${this._gateway}`);
    }
  }

  async verify(paymentId) {
    if (!paymentId) throw new RoeiaPayError('رقم الدفع مطلوب');
    if (this._mock) return makePayment({ id: paymentId, gateway: this._gateway, amount: 0, currency: 'SAR', status: 'paid' });
    const c = this._gwConfig();
    const b64 = (s) => Buffer.from(s).toString('base64');
    switch (this._gateway) {
      case 'moyasar': {
        this._requireKeys(['api_key']);
        const res = await this._getJson('https://api.moyasar.com/v1/payments/' + encodeURIComponent(paymentId.replace('moyasar_', '')), { Authorization: 'Basic ' + b64(c.api_key + ':') });
        return makePayment({ id: paymentId, gateway: 'moyasar', amount: Number(res.amount || 0) / 100, currency: String(res.currency || 'SAR'), status: res.status === 'paid' ? 'paid' : 'pending', raw: res });
      }
      case 'tap': {
        this._requireKeys(['secret_key']);
        const res = await this._getJson('https://api.tap.company/v2/charges/' + encodeURIComponent(paymentId.replace('tap_', '')), { Authorization: 'Bearer ' + c.secret_key });
        const st = String(res.status || '').toUpperCase();
        return makePayment({ id: paymentId, gateway: 'tap', amount: Number(res.amount || 0), currency: String(res.currency || 'SAR'), status: st === 'CAPTURED' ? 'paid' : st === 'FAILED' ? 'failed' : 'pending', raw: res });
      }
      case 'stripe': {
        this._requireKeys(['secret_key']);
        const res = await this._getJson('https://api.stripe.com/v1/checkout/sessions/' + encodeURIComponent(paymentId.replace('stripe_', '')), { Authorization: 'Basic ' + b64(c.secret_key + ':') });
        return makePayment({ id: paymentId, gateway: 'stripe', amount: Number((res.amount_total || 0) / 100), currency: String(res.currency || 'USD').toUpperCase(), status: res.payment_status === 'paid' ? 'paid' : 'pending', raw: res });
      }
      default:
        throw new RoeiaPayError(`التحقق المباشر من ${this._gateway} يتم عبر Webhook أو من السيرفر — راجع docs/webhook.md`);
    }
  }

  async refund(paymentId, amount) {
    if (!paymentId) throw new RoeiaPayError('رقم الدفع مطلوب');
    if (this._mock) return makePayment({ id: paymentId, gateway: this._gateway, amount: amount || 0, currency: 'SAR', status: 'refunded' });
    throw new RoeiaPayError(`الاسترداد الحي لـ ${this._gateway} يتم من السيرفر عبر نسخة PHP/Node — راجع docs/api-reference.md`);
  }

  verifyWebhook(payload, signature) {
    return Boolean(payload && payload.id && signature);
  }
}

module.exports = { RoeiaPay, RoeiaPayError, SUPPORTED_GATEWAYS, SUPPORTED_CURRENCIES };
