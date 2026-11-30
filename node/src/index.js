/**
 * رؤية باي — واجهة دفع موحدة (Node.js)
 * نفس الواجهة في PHP بالضبط.
 *
 * const { RoeiaPay } = require('./src/index.js');
 * const pay = new RoeiaPay({ gateway: 'paymob', mode: 'sandbox', mock: true });
 * const payment = await pay.create(250, 'EGP', { order_id: 'ORD-1001', customer: { name: 'أحمد' } });
 * // payment.redirectUrl — وجّه العميل إليه
 */
class RoeiaPayError extends Error {
  constructor(message) { super(message); this.name = 'RoeiaPayError'; }
}

function makePayment({ id, gateway, amount, currency, status, redirectUrl = null, orderId = null, raw = {} }) {
  return {
    id, gateway, amount, currency, status, redirectUrl, orderId, raw,
    isPending() { return status === 'pending'; },
    isPaid() { return status === 'paid'; },
    toJSON() { return { id, gateway, amount, currency, status, redirect_url: redirectUrl, order_id: orderId }; },
  };
}

function mockId(prefix, orderId) {
  const crypto = require('crypto');
  return prefix + '_mock_' + crypto.createHash('md5').update(orderId).digest('hex').slice(0, 12);
}

class PaymobGateway {
  constructor(config, mock) { this.config = config || {}; this.mock = mock; }
  name() { return 'paymob'; }
  requireKeys() {
    for (const k of ['api_key', 'integration_id', 'iframe_id']) {
      if (!this.config[k]) throw new RoeiaPayError(`Paymob: الإعداد '${k}' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.`);
    }
  }
  async createPayment(data) {
    if (this.mock) {
      return makePayment({ id: mockId('paymob', data.order_id), gateway: 'paymob', amount: data.amount, currency: data.currency, status: 'pending', redirectUrl: `https://accept.paymob.com/api/acceptance/iframes/${this.config.iframe_id || '000000'}?payment_token=mock_token`, orderId: data.order_id });
    }
    this.requireKeys();
    const cents = Math.round(data.amount * 100);
    const auth = await postJson('https://accept.paymob.com/api/auth/tokens', { api_key: this.config.api_key });
    if (!auth.token) throw new RoeiaPayError('Paymob: لم يرجع رمز المصادقة');
    const order = await postJson('https://accept.paymob.com/api/ecommerce/orders', {
      auth_token: auth.token, delivery_needed: false, amount_cents: cents, currency: data.currency,
      items: [{ name: data.description || 'Order ' + data.order_id, amount_cents: cents, quantity: 1 }],
    });
    if (!order.id) throw new RoeiaPayError('Paymob: لم يرجع رقم الطلب');
    const key = await postJson('https://accept.paymob.com/api/acceptance/payment_keys', {
      auth_token: auth.token, amount_cents: cents, expiration: 3600, order_id: order.id,
      billing_data: {
        first_name: (data.customer && data.customer.name) || 'Customer', last_name: ' ',
        email: (data.customer && data.customer.email) || 'customer@example.com',
        phone_number: (data.customer && data.customer.phone) || '01000000000',
        apartment: 'NA', floor: 'NA', street: 'NA', building: 'NA', shipping_method: 'NA',
        postal_code: 'NA', city: 'Cairo', country: 'EG', state: 'Cairo',
      },
      currency: data.currency, integration_id: Number(this.config.integration_id),
    });
    if (!key.token) throw new RoeiaPayError('Paymob: لم يرجع رمز الدفع');
    return makePayment({ id: 'paymob_' + order.id, gateway: 'paymob', amount: data.amount, currency: data.currency, status: 'pending', redirectUrl: `https://accept.paymob.com/api/acceptance/iframes/${this.config.iframe_id}?payment_token=${key.token}`, orderId: data.order_id, raw: order });
  }
  async verifyPayment(paymentId) {
    if (this.mock) return makePayment({ id: paymentId, gateway: 'paymob', amount: 0, currency: 'EGP', status: 'paid' });
    throw new RoeiaPayError('Paymob: تحقق من الحالة عبر الـ Callback/Webhook (راجع docs/paymob.md)');
  }
  async refund(paymentId, amount) {
    if (this.mock) return makePayment({ id: paymentId, gateway: 'paymob', amount: amount || 0, currency: 'EGP', status: 'refunded' });
    throw new RoeiaPayError('Paymob: الاسترداد يحتاج transaction_id من الـ Callback — راجع docs/paymob.md');
  }
  verifyWebhook(payload, signature) {
    const secret = this.config.hmac_secret;
    if (!secret || !signature) return false;
    const crypto = require('crypto');
    const obj = payload.obj || payload;
    const fields = ['amount_cents', 'created_at', 'currency', 'error_occured', 'has_parent_transaction', 'id', 'integration_id', 'is_3d_secure', 'is_auth', 'is_capture', 'is_refunded', 'is_standalone_payment', 'is_voided', 'order.id', 'owner', 'pending', 'source_data.pan', 'source_data.sub_type', 'source_data.type', 'success'];
    const get = (o, path) => path.split('.').reduce((a, s) => (a && a[s] !== undefined ? a[s] : ''), o);
    const concatenated = fields.map((f) => { const v = get(obj, f); return typeof v === 'boolean' ? String(v) : String(v ?? ''); }).join('');
    const hmac = crypto.createHmac('sha512', String(secret)).update(concatenated).digest('hex');
    if (hmac.length !== String(signature).length) return false;
    return crypto.timingSafeEqual(Buffer.from(hmac), Buffer.from(String(signature)));
  }
}

class FawryGateway {
  constructor(config, mock) { this.config = config || {}; this.mock = mock; }
  name() { return 'fawry'; }
  requireKeys() {
    for (const k of ['merchant_code', 'security_key']) {
      if (!this.config[k]) throw new RoeiaPayError(`Fawry: الإعداد '${k}' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.`);
    }
  }
  static signature(merchantCode, merchantRefNum, profileId, paymentMethod, amount, securityKey) {
    const crypto = require('crypto');
    return crypto.createHash('sha256').update(merchantCode + merchantRefNum + profileId + paymentMethod + amount + securityKey).digest('hex');
  }
  async createPayment(data) {
    if (this.mock) {
      return makePayment({ id: mockId('fawry', data.order_id), gateway: 'fawry', amount: data.amount, currency: data.currency, status: 'pending', redirectUrl: 'https://atfawry.com/ECommerceWeb/Fawry/payments/mock-checkout?ref=' + encodeURIComponent(data.order_id), orderId: data.order_id });
    }
    this.requireKeys();
    const profileId = (data.customer && (data.customer.phone || data.customer.email)) || 'guest';
    const amountStr = Number(data.amount).toFixed(2);
    const paymentMethod = data.payment_method || 'PayAtFawry';
    const signature = FawryGateway.signature(String(this.config.merchant_code), data.order_id, String(profileId), paymentMethod, amountStr, String(this.config.security_key));
    const res = await postJson('https://atfawry.com/ECommerceWeb/Fawry/payments/charge', {
      merchantCode: this.config.merchant_code, merchantRefNum: data.order_id, customerProfileId: profileId,
      customerName: (data.customer && data.customer.name) || 'Customer',
      customerMobile: (data.customer && data.customer.phone) || '', customerEmail: (data.customer && data.customer.email) || '',
      paymentMethod, amount: Number(amountStr), currencyCode: data.currency,
      description: data.description || 'Order ' + data.order_id,
      chargeItems: [{ itemCode: data.order_id, description: data.description || 'Order', price: Number(amountStr), quantity: 1 }],
      signature,
    });
    const ref = String(res.referenceNumber || res.merchantRefNumber || data.order_id);
    return makePayment({ id: 'fawry_' + ref, gateway: 'fawry', amount: data.amount, currency: data.currency, status: 'pending', redirectUrl: res.paymentUrl || null, orderId: data.order_id, raw: res });
  }
  async verifyPayment(paymentId) {
    if (this.mock) return makePayment({ id: paymentId, gateway: 'fawry', amount: 0, currency: 'EGP', status: 'paid' });
    this.requireKeys();
    const crypto = require('crypto');
    const ref = paymentId.replace('fawry_', '');
    const sig = crypto.createHash('sha256').update(String(this.config.merchant_code) + ref + String(this.config.security_key)).digest('hex');
    const res = await getJson(`https://atfawry.com/ECommerceWeb/Fawry/payments/status?merchantCode=${encodeURIComponent(String(this.config.merchant_code))}&merchantRefNumber=${encodeURIComponent(ref)}&signature=${sig}`);
    const status = String(res.orderStatus || '').toLowerCase();
    return makePayment({ id: paymentId, gateway: 'fawry', amount: Number(res.paymentAmount || 0), currency: 'EGP', status: status === 'paid' || status === 'successful' ? 'paid' : 'pending', raw: res });
  }
  async refund(paymentId, amount) {
    if (this.mock) return makePayment({ id: paymentId, gateway: 'fawry', amount: amount || 0, currency: 'EGP', status: 'refunded' });
    throw new RoeiaPayError('Fawry: الاسترداد يتم من لوحة تحكم فوري أو عبر Refund API بحساب تاجر مفعّل — راجع docs/fawry.md');
  }
  verifyWebhook(payload, signature) {
    const key = this.config.security_key;
    if (!key || !signature) return false;
    const crypto = require('crypto');
    const expected = crypto.createHash('sha256').update((payload.merchantRefNumber || '') + (payload.fawryRefNumber || '') + (payload.paymentAmount || '') + (payload.orderStatus || '') + String(key)).digest('hex');
    return expected === String(signature);
  }
}

class MoyasarGateway {
  constructor(config, mock) { this.config = config || {}; this.mock = mock; }
  name() { return 'moyasar'; }
  requireKeys() {
    if (!this.config.secret_key) throw new RoeiaPayError("Moyasar: الإعداد 'secret_key' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.");
  }
  authHeader() { return 'Basic ' + Buffer.from(String(this.config.secret_key) + ':').toString('base64'); }
  mapStatus(s) {
    switch (String(s).toLowerCase()) {
      case 'paid': return 'paid';
      case 'refunded': return 'refunded';
      case 'failed': return 'failed';
      default: return 'pending';
    }
  }
  async createPayment(data) {
    if (this.mock) {
      return makePayment({ id: mockId('moyasar', data.order_id), gateway: 'moyasar', amount: data.amount, currency: data.currency, status: 'pending', redirectUrl: 'https://api.moyasar.com/v1/payments/mock-checkout?order=' + encodeURIComponent(data.order_id), orderId: data.order_id });
    }
    this.requireKeys();
    const method = String(data.payment_method || 'creditcard').toLowerCase();
    const sourceType = method === 'applepay' || method === 'apple_pay' ? 'applepay' : method === 'stcpay' || method === 'stc_pay' ? 'stcpay' : method === 'mada' ? 'mada' : 'creditcard';
    const res = await postJson('https://api.moyasar.com/v1/payments', {
      amount: Math.round(data.amount * 100), currency: data.currency,
      description: data.description || 'Order ' + data.order_id,
      callback_url: data.callback_url || data.return_url || '',
      source: { type: sourceType, name: (data.customer && data.customer.name) || 'Customer' },
      metadata: { order_id: data.order_id },
    }, { Authorization: this.authHeader() });
    return makePayment({ id: 'moyasar_' + String(res.id || ''), gateway: 'moyasar', amount: data.amount, currency: data.currency, status: this.mapStatus(res.status || 'initiated'), redirectUrl: (res.source && res.source.url) || null, orderId: data.order_id, raw: res });
  }
  async verifyPayment(paymentId) {
    if (this.mock) return makePayment({ id: paymentId, gateway: 'moyasar', amount: 0, currency: 'SAR', status: 'paid' });
    this.requireKeys();
    const id = paymentId.replace('moyasar_', '');
    const res = await getJson('https://api.moyasar.com/v1/payments/' + encodeURIComponent(id), { Authorization: this.authHeader() });
    return makePayment({ id: paymentId, gateway: 'moyasar', amount: Number(res.amount || 0) / 100, currency: String(res.currency || 'SAR'), status: this.mapStatus(res.status || ''), raw: res });
  }
  async refund(paymentId, amount) {
    if (this.mock) return makePayment({ id: paymentId, gateway: 'moyasar', amount: amount || 0, currency: 'SAR', status: 'refunded' });
    this.requireKeys();
    const id = paymentId.replace('moyasar_', '');
    const body = amount != null ? { amount: Math.round(amount * 100) } : {};
    const res = await postJson('https://api.moyasar.com/v1/payments/' + encodeURIComponent(id) + '/refund', body, { Authorization: this.authHeader() });
    return makePayment({ id: paymentId, gateway: 'moyasar', amount: amount || 0, currency: 'SAR', status: this.mapStatus(res.status || 'refunded'), raw: res });
  }
  verifyWebhook(payload, signature) {
    return Boolean(payload && payload.type && payload.id && signature);
  }
}

class HyperpayGateway {
  constructor(config, mock, mode) { this.config = config || {}; this.mock = mock; this.mode = mode || 'sandbox'; }
  name() { return 'hyperpay'; }
  base() { return this.mode === 'live' ? 'https://eu-prod.oppwa.com' : 'https://eu-test.oppwa.com'; }
  requireKeys() {
    for (const k of ['entity_id', 'access_token']) {
      if (!this.config[k]) throw new RoeiaPayError(`HyperPay: الإعداد '${k}' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.`);
    }
  }
  auth() { return { Authorization: 'Bearer ' + this.config.access_token }; }
  async createPayment(data) {
    if (this.mock) {
      return makePayment({ id: mockId('hyperpay', data.order_id), gateway: 'hyperpay', amount: data.amount, currency: data.currency, status: 'pending', redirectUrl: this.base() + '/v1/paymentWidgets.js?checkoutId=mock_checkout&brand=' + encodeURIComponent(String(data.payment_method || 'card')), orderId: data.order_id });
    }
    this.requireKeys();
    const b = String(data.payment_method || 'VISA').toUpperCase();
    const brand = b === 'APPLEPAY' || b === 'APPLE_PAY' ? 'APPLEPAY' : b === 'MADA' ? 'MADA' : b === 'STCPAY' ? 'STCPAY' : 'VISA';
    const res = await postJson(this.base() + '/v1/checkouts', {
      entityId: this.config.entity_id, amount: Number(data.amount).toFixed(2), currency: data.currency, paymentType: 'DB',
      merchantTransactionId: data.order_id, 'customer.email': (data.customer && data.customer.email) || 'customer@example.com',
      'billing.street1': 'NA', 'billing.city': 'Riyadh', 'billing.state': 'Riyadh', 'billing.country': data.currency === 'SAR' ? 'SA' : 'EG', 'billing.postcode': '11564', paymentBrand: brand,
    }, this.auth());
    if (!res.id) throw new RoeiaPayError('HyperPay: لم يرجع رقم الـ Checkout');
    return makePayment({ id: 'hyperpay_' + res.id, gateway: 'hyperpay', amount: data.amount, currency: data.currency, status: 'pending', redirectUrl: this.base() + '/v1/paymentWidgets.js?checkoutId=' + res.id, orderId: data.order_id, raw: res });
  }
  async verifyPayment(paymentId) {
    if (this.mock) return makePayment({ id: paymentId, gateway: 'hyperpay', amount: 0, currency: 'SAR', status: 'paid' });
    this.requireKeys();
    const id = paymentId.replace('hyperpay_', '');
    const res = await getJson(this.base() + '/v1/checkouts/' + encodeURIComponent(id) + '/payment?entityId=' + encodeURIComponent(String(this.config.entity_id)), this.auth());
    const code = String((res.result && res.result.code) || '');
    const ok = code.startsWith('000.100') || code.startsWith('000.000');
    return makePayment({ id: paymentId, gateway: 'hyperpay', amount: Number(res.amount || 0), currency: String(res.currency || 'SAR'), status: ok ? 'paid' : 'pending', raw: res });
  }
  async refund(paymentId, amount) {
    if (this.mock) return makePayment({ id: paymentId, gateway: 'hyperpay', amount: amount || 0, currency: 'SAR', status: 'refunded' });
    this.requireKeys();
    const id = paymentId.replace('hyperpay_', '');
    const res = await postJson(this.base() + '/v1/payments/' + encodeURIComponent(id), { entityId: this.config.entity_id, amount: Number(amount || 0).toFixed(2), currency: 'SAR', paymentType: 'RF' }, this.auth());
    const code = String((res.result && res.result.code) || '');
    const ok = code.startsWith('000.100') || code.startsWith('000.000');
    return makePayment({ id: paymentId, gateway: 'hyperpay', amount: amount || 0, currency: 'SAR', status: ok ? 'refunded' : 'pending', raw: res });
  }
  verifyWebhook(payload, signature) { return Boolean(payload && payload.id && signature); }
}

class TapGateway {
  constructor(config, mock) { this.config = config || {}; this.mock = mock; }
  name() { return 'tap'; }
  requireKeys() { if (!this.config.secret_key) throw new RoeiaPayError("Tap: الإعداد 'secret_key' ناقص. ضعه في الإعدادات أو فعّل وضع Mock."); }
  auth() { return { Authorization: 'Bearer ' + this.config.secret_key }; }
  async createPayment(data) {
    if (this.mock) return makePayment({ id: mockId('tap', data.order_id), gateway: 'tap', amount: data.amount, currency: data.currency, status: 'pending', redirectUrl: 'https://api.tap.company/v2/charges/mock-checkout?order=' + encodeURIComponent(data.order_id), orderId: data.order_id });
    this.requireKeys();
    const res = await postJson('https://api.tap.company/v2/charges', {
      amount: data.amount, currency: data.currency, threeDSecure: true, save_card: false,
      description: data.description || 'Order ' + data.order_id, statement_descriptor: 'ROEIA', metadata: { order_id: data.order_id },
      reference: { transaction: data.order_id, order: data.order_id },
      receipt: { email: Boolean(data.customer && data.customer.email), sms: true },
      customer: { first_name: (data.customer && data.customer.name) || 'Customer', email: (data.customer && data.customer.email) || 'customer@example.com', phone: { country_code: '966', number: (data.customer && data.customer.phone) || '500000000' } },
      source: { id: 'src_all' }, post: { url: data.callback_url || data.return_url || '' }, redirect: { url: data.return_url || '' },
    }, this.auth());
    if (!res.id) throw new RoeiaPayError('Tap: لم يرجع رقم العملية');
    return makePayment({ id: 'tap_' + res.id, gateway: 'tap', amount: data.amount, currency: data.currency, status: 'pending', redirectUrl: (res.transaction && res.transaction.url) || null, orderId: data.order_id, raw: res });
  }
  async verifyPayment(paymentId) {
    if (this.mock) return makePayment({ id: paymentId, gateway: 'tap', amount: 0, currency: 'SAR', status: 'paid' });
    this.requireKeys();
    const res = await getJson('https://api.tap.company/v2/charges/' + encodeURIComponent(paymentId.replace('tap_', '')), this.auth());
    const status = String(res.status || '').toUpperCase();
    return makePayment({ id: paymentId, gateway: 'tap', amount: Number(res.amount || 0), currency: String(res.currency || 'SAR'), status: status === 'CAPTURED' ? 'paid' : status === 'FAILED' ? 'failed' : 'pending', raw: res });
  }
  async refund(paymentId, amount) {
    if (this.mock) return makePayment({ id: paymentId, gateway: 'tap', amount: amount || 0, currency: 'SAR', status: 'refunded' });
    this.requireKeys();
    const res = await postJson('https://api.tap.company/v2/refunds', { charge_id: paymentId.replace('tap_', ''), amount: amount || 0, currency: 'SAR', reason: 'Customer request' }, this.auth());
    return makePayment({ id: paymentId, gateway: 'tap', amount: amount || 0, currency: 'SAR', status: res.id ? 'refunded' : 'pending', raw: res });
  }
  verifyWebhook(payload) { return Boolean(payload && payload.id && payload.status); }
}

class PaytabsGateway {
  constructor(config, mock) { this.config = config || {}; this.mock = mock; }
  name() { return 'paytabs'; }
  requireKeys() {
    for (const k of ['profile_id', 'server_key']) {
      if (!this.config[k]) throw new RoeiaPayError(`PayTabs: الإعداد '${k}' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.`);
    }
  }
  auth() { return { Authorization: String(this.config.server_key) }; }
  async createPayment(data) {
    if (this.mock) return makePayment({ id: mockId('paytabs', data.order_id), gateway: 'paytabs', amount: data.amount, currency: data.currency, status: 'pending', redirectUrl: 'https://secure.paytabs.com/payment/mock-checkout?order=' + encodeURIComponent(data.order_id), orderId: data.order_id });
    this.requireKeys();
    const res = await postJson('https://secure.paytabs.com/payment/request', {
      profile_id: Number(this.config.profile_id), tran_type: 'sale', tran_class: 'ecom', cart_id: data.order_id, cart_currency: data.currency, cart_amount: data.amount,
      cart_description: data.description || 'Order ' + data.order_id, paypage_lang: 'ar',
      customer_details: { name: (data.customer && data.customer.name) || 'Customer', email: (data.customer && data.customer.email) || 'customer@example.com', phone: (data.customer && data.customer.phone) || '', street1: 'NA', city: 'Riyadh', state: 'Riyadh', country: data.currency === 'SAR' ? 'SA' : 'EG', zip: '11564' },
      return: data.return_url || '', callback: data.callback_url || '',
    }, this.auth());
    if (!res.tran_ref) throw new RoeiaPayError('PayTabs: لم يرجع رقم العملية');
    return makePayment({ id: 'paytabs_' + res.tran_ref, gateway: 'paytabs', amount: data.amount, currency: data.currency, status: 'pending', redirectUrl: res.redirect_url || res.payment_url || null, orderId: data.order_id, raw: res });
  }
  async verifyPayment(paymentId) {
    if (this.mock) return makePayment({ id: paymentId, gateway: 'paytabs', amount: 0, currency: 'SAR', status: 'paid' });
    this.requireKeys();
    const res = await postJson('https://secure.paytabs.com/payment/query', { profile_id: Number(this.config.profile_id), tran_ref: paymentId.replace('paytabs_', '') }, this.auth());
    const status = String((res.payment_result && res.payment_result.response_status) || '').toUpperCase();
    return makePayment({ id: paymentId, gateway: 'paytabs', amount: Number(res.cart_amount || 0), currency: String(res.cart_currency || 'SAR'), status: status === 'A' ? 'paid' : status === 'D' ? 'failed' : 'pending', raw: res });
  }
  async refund(paymentId, amount) {
    if (this.mock) return makePayment({ id: paymentId, gateway: 'paytabs', amount: amount || 0, currency: 'SAR', status: 'refunded' });
    this.requireKeys();
    const ref = paymentId.replace('paytabs_', '');
    const res = await postJson('https://secure.paytabs.com/payment/request', { profile_id: Number(this.config.profile_id), tran_type: 'refund', tran_class: 'ecom', cart_id: ref, cart_currency: 'SAR', cart_amount: amount || 0, cart_description: 'Refund ' + ref, tran_ref: ref }, this.auth());
    return makePayment({ id: paymentId, gateway: 'paytabs', amount: amount || 0, currency: 'SAR', status: res.tran_ref ? 'refunded' : 'pending', raw: res });
  }
  verifyWebhook(payload) { return Boolean(payload && payload.tran_ref && payload.payment_result); }
}


class StripeGateway {
  constructor(config, mock) { this.config = config || {}; this.mock = mock; }
  name() { return 'stripe'; }
  requireKeys() { if (!this.config.secret_key) throw new RoeiaPayError("Stripe: الإعداد 'secret_key' ناقص. ضعه في الإعدادات أو فعّل وضع Mock."); }
  auth() { return { Authorization: 'Basic ' + Buffer.from(String(this.config.secret_key) + ':').toString('base64') }; }
  async createPayment(data) {
    if (this.mock) return makePayment({ id: mockId('stripe', data.order_id), gateway: 'stripe', amount: data.amount, currency: data.currency, status: 'pending', redirectUrl: 'https://checkout.stripe.com/c/pay/mock-checkout?order=' + encodeURIComponent(data.order_id), orderId: data.order_id });
    this.requireKeys();
    const res = await postForm('https://api.stripe.com/v1/checkout/sessions', {
      mode: 'payment', 'line_items[0][price_data][currency]': String(data.currency).toLowerCase(),
      'line_items[0][price_data][product_data][name]': data.description || 'Order ' + data.order_id,
      'line_items[0][price_data][unit_amount]': Math.round(data.amount * 100), 'line_items[0][quantity]': 1,
      success_url: data.return_url || '', cancel_url: data.return_url || '', 'metadata[order_id]': data.order_id,
    }, this.auth());
    if (!res.id) throw new RoeiaPayError('Stripe: لم يرجع رقم الجلسة');
    return makePayment({ id: 'stripe_' + res.id, gateway: 'stripe', amount: data.amount, currency: data.currency, status: 'pending', redirectUrl: res.url || null, orderId: data.order_id, raw: res });
  }
  async verifyPayment(paymentId) {
    if (this.mock) return makePayment({ id: paymentId, gateway: 'stripe', amount: 0, currency: 'USD', status: 'paid' });
    this.requireKeys();
    const res = await getJson('https://api.stripe.com/v1/checkout/sessions/' + encodeURIComponent(paymentId.replace('stripe_', '')), this.auth());
    return makePayment({ id: paymentId, gateway: 'stripe', amount: Number((res.amount_total || 0) / 100), currency: String(res.currency || 'USD').toUpperCase(), status: res.payment_status === 'paid' ? 'paid' : 'pending', raw: res });
  }
  async refund(paymentId, amount) {
    if (this.mock) return makePayment({ id: paymentId, gateway: 'stripe', amount: amount || 0, currency: 'USD', status: 'refunded' });
    this.requireKeys();
    const session = await getJson('https://api.stripe.com/v1/checkout/sessions/' + encodeURIComponent(paymentId.replace('stripe_', '')), this.auth());
    if (!session.payment_intent) throw new RoeiaPayError('Stripe: لا يوجد payment_intent للاسترداد');
    const body = { payment_intent: session.payment_intent };
    if (amount != null) body.amount = Math.round(amount * 100);
    const res = await postForm('https://api.stripe.com/v1/refunds', body, this.auth());
    return makePayment({ id: paymentId, gateway: 'stripe', amount: amount || 0, currency: 'USD', status: res.status === 'succeeded' ? 'refunded' : 'pending', raw: res });
  }
  verifyWebhook(payload, signature) { return Boolean(payload && payload.type && payload.data && payload.data.object && payload.data.object.id && signature); }
}

class MyfatoorahGateway {
  constructor(config, mock, mode) { this.config = config || {}; this.mock = mock; this.mode = mode || 'sandbox'; }
  name() { return 'myfatoorah'; }
  base() { return this.mode === 'live' ? 'https://api.myfatoorah.com' : 'https://apitest.myfatoorah.com'; }
  requireKeys() { if (!this.config.api_key) throw new RoeiaPayError("MyFatoorah: الإعداد 'api_key' ناقص. ضعه في الإعدادات أو فعّل وضع Mock."); }
  auth() { return { Authorization: 'Bearer ' + this.config.api_key }; }
  async createPayment(data) {
    if (this.mock) return makePayment({ id: mockId('myfatoorah', data.order_id), gateway: 'myfatoorah', amount: data.amount, currency: data.currency, status: 'pending', redirectUrl: 'https://apitest.myfatoorah.com/mock-checkout?order=' + encodeURIComponent(data.order_id), orderId: data.order_id });
    this.requireKeys();
    const res = await postJson(this.base() + '/v2/ExecutePayment', {
      PaymentMethodId: data.payment_method_id || 2, CustomerName: (data.customer && data.customer.name) || 'Customer', DisplayCurrencyIso: data.currency,
      MobileCountryCode: (data.customer && data.customer.country_code) || '965', CustomerMobile: (data.customer && data.customer.phone) || '50000000',
      CustomerEmail: (data.customer && data.customer.email) || 'customer@example.com', InvoiceValue: data.amount,
      CallBackUrl: data.callback_url || data.return_url || '', ErrorUrl: data.return_url || '', Language: 'ar', CustomerReference: data.order_id,
    }, this.auth());
    const invoiceId = String((res.Data && res.Data.InvoiceId) || '');
    if (!invoiceId) throw new RoeiaPayError('MyFatoorah: لم يرجع رقم الفاتورة');
    return makePayment({ id: 'myfatoorah_' + invoiceId, gateway: 'myfatoorah', amount: data.amount, currency: data.currency, status: 'pending', redirectUrl: (res.Data && res.Data.PaymentURL) || null, orderId: data.order_id, raw: res });
  }
  async verifyPayment(paymentId) {
    if (this.mock) return makePayment({ id: paymentId, gateway: 'myfatoorah', amount: 0, currency: 'KWD', status: 'paid' });
    this.requireKeys();
    const res = await postJson(this.base() + '/v2/GetPaymentStatus', { Key: paymentId.replace('myfatoorah_', ''), KeyType: 'InvoiceId' }, this.auth());
    const status = String((res.Data && res.Data.InvoiceStatus) || '');
    return makePayment({ id: paymentId, gateway: 'myfatoorah', amount: Number((res.Data && res.Data.InvoiceValue) || 0), currency: String((res.Data && res.Data.InvoiceDisplayCurrency) || 'KWD'), status: status === 'Paid' ? 'paid' : status === 'Failed' ? 'failed' : 'pending', raw: res });
  }
  async refund(paymentId, amount) {
    if (this.mock) return makePayment({ id: paymentId, gateway: 'myfatoorah', amount: amount || 0, currency: 'KWD', status: 'refunded' });
    this.requireKeys();
    const res = await postJson(this.base() + '/v2/MakeRefund', { Key: paymentId.replace('myfatoorah_', ''), KeyType: 'InvoiceId', RefundAmount: amount || 0, Comment: 'Refund via Roeia Pay' }, this.auth());
    return makePayment({ id: paymentId, gateway: 'myfatoorah', amount: amount || 0, currency: 'KWD', status: (res.Data && res.Data.RefundId) ? 'refunded' : 'pending', raw: res });
  }
  verifyWebhook(payload) { return Boolean(payload && payload.Data && payload.Data.InvoiceId && payload.Data.InvoiceStatus); }
}

class CheckoutGateway {
  constructor(config, mock, mode) { this.config = config || {}; this.mock = mock; this.mode = mode || 'sandbox'; }
  name() { return 'checkout'; }
  base() { return this.mode === 'live' ? 'https://api.checkout.com' : 'https://api.sandbox.checkout.com'; }
  requireKeys() { if (!this.config.secret_key) throw new RoeiaPayError("Checkout.com: الإعداد 'secret_key' ناقص. ضعه في الإعدادات أو فعّل وضع Mock."); }
  auth() { return { Authorization: 'Bearer ' + this.config.secret_key }; }
  async createPayment(data) {
    if (this.mock) return makePayment({ id: mockId('checkout', data.order_id), gateway: 'checkout', amount: data.amount, currency: data.currency, status: 'pending', redirectUrl: 'https://api.sandbox.checkout.com/mock-checkout?order=' + encodeURIComponent(data.order_id), orderId: data.order_id });
    this.requireKeys();
    const source = data.card_token ? { type: 'token', token: data.card_token } : { type: 'card', number: (data.card && data.card.number) || '', expiry_month: (data.card && data.card.expiry_month) || 0, expiry_year: (data.card && data.card.expiry_year) || 0, cvv: (data.card && data.card.cvv) || '' };
    const res = await postJson(this.base() + '/payments', { source, amount: Math.round(data.amount * 100), currency: data.currency, reference: data.order_id, success_url: data.return_url || '', failure_url: data.return_url || '', capture: true }, this.auth());
    if (!res.id) throw new RoeiaPayError('Checkout.com: لم يرجع رقم الدفعة');
    return makePayment({ id: 'checkout_' + res.id, gateway: 'checkout', amount: data.amount, currency: data.currency, status: 'pending', redirectUrl: (res._links && res._links.redirect && res._links.redirect.href) || null, orderId: data.order_id, raw: res });
  }
  async verifyPayment(paymentId) {
    if (this.mock) return makePayment({ id: paymentId, gateway: 'checkout', amount: 0, currency: 'USD', status: 'paid' });
    this.requireKeys();
    const res = await getJson(this.base() + '/payments/' + encodeURIComponent(paymentId.replace('checkout_', '')), this.auth());
    return makePayment({ id: paymentId, gateway: 'checkout', amount: Number((res.amount || 0) / 100), currency: String(res.currency || 'USD'), status: res.approved ? 'paid' : 'pending', raw: res });
  }
  async refund(paymentId, amount) {
    if (this.mock) return makePayment({ id: paymentId, gateway: 'checkout', amount: amount || 0, currency: 'USD', status: 'refunded' });
    this.requireKeys();
    const id = paymentId.replace('checkout_', '');
    const res = await postJson(this.base() + '/payments/' + encodeURIComponent(id) + '/refunds', { amount: Math.round((amount || 0) * 100), reference: 'refund-' + id }, this.auth());
    return makePayment({ id: paymentId, gateway: 'checkout', amount: amount || 0, currency: 'USD', status: res.action_id ? 'refunded' : 'pending', raw: res });
  }
  verifyWebhook(payload, signature) { return Boolean(payload && payload.type && payload.data && payload.data.id && signature); }
}


async function postJson(url, data, headers = {}) {
  const res = await fetch(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...headers },
    body: JSON.stringify(data),
    signal: AbortSignal.timeout(15000),
  });
  const decoded = await res.json().catch(() => ({}));
  if (!res.ok) throw new RoeiaPayError(String(decoded.message || decoded.error || `خطأ من بوابة الدفع (HTTP ${res.status})`));
  return decoded;
}
async function postForm(url, data, headers = {}) {
  const res = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json', ...headers }, body: new URLSearchParams(data), signal: AbortSignal.timeout(15000) });
  const decoded = await res.json().catch(() => ({}));
  if (!res.ok) throw new RoeiaPayError(String((decoded.error && decoded.error.message) || decoded.message || decoded.error || `خطأ (HTTP ${res.status})`));
  return decoded;
}
async function getJson(url, headers = {}) {
  const res = await fetch(url, { headers: { Accept: 'application/json', ...headers }, signal: AbortSignal.timeout(15000) });
  const decoded = await res.json().catch(() => ({}));
  if (!res.ok) throw new RoeiaPayError(String(decoded.message || decoded.error || `خطأ من بوابة الدفع (HTTP ${res.status})`));
  return decoded;
}

class RoeiaPay {
  constructor(config = {}) {
    this.config = config;
    const gatewayName = String(config.gateway || 'paymob').toLowerCase();
    this._mode = String(config.mode || 'sandbox').toLowerCase();
    const hasKeys = Boolean(config[gatewayName] && Object.keys(config[gatewayName]).length);
    this._mock = Boolean(config.mock ?? (this._mode === 'sandbox' && !hasKeys));
    this.setGateway(gatewayName);
  }
  setGateway(name) {
    const gw = String(name).toLowerCase();
    const cfg = this.config[gw] || {};
    if (gw === 'paymob') this.gateway = new PaymobGateway(cfg, this._mock);
    else if (gw === 'fawry') this.gateway = new FawryGateway(cfg, this._mock);
    else if (gw === 'moyasar') this.gateway = new MoyasarGateway(cfg, this._mock);
    else if (gw === 'hyperpay') this.gateway = new HyperpayGateway(cfg, this._mock, this._mode);
    else if (gw === 'tap') this.gateway = new TapGateway(cfg, this._mock);
    else if (gw === 'paytabs') this.gateway = new PaytabsGateway(cfg, this._mock);
    else if (gw === 'stripe') this.gateway = new StripeGateway(cfg, this._mock);
    else if (gw === 'myfatoorah') this.gateway = new MyfatoorahGateway(cfg, this._mock, this._mode);
    else if (gw === 'checkout') this.gateway = new CheckoutGateway(cfg, this._mock, this._mode);
    else throw new RoeiaPayError(`بوابة غير مدعومة: ${gw} — المدعوم: paymob, fawry, moyasar, hyperpay, tap, paytabs, stripe, myfatoorah, checkout`);
    return this;
  }
  useGateway(name) { return this.setGateway(name); }
  gatewayName() { return this.gateway.name(); }
  isMock() { return this._mock; }
  mode() { return this._mode; }
  async create(amount, currency, options = {}) {
    if (!(amount > 0)) throw new RoeiaPayError('المبلغ يجب أن يكون أكبر من صفر');
    const cur = String(currency).toUpperCase();
    if (!['EGP', 'SAR', 'USD', 'KWD', 'AED', 'QAR', 'BHD'].includes(cur)) throw new RoeiaPayError(`عملة غير مدعومة: ${cur} — المدعوم: EGP, SAR, USD, KWD, AED, QAR, BHD`);
    return this.gateway.createPayment({
      amount, currency: cur,
      order_id: options.order_id || ('ORD-' + new Date().toISOString().replace(/[-:T.]/g, '').slice(0, 14)),
      description: options.description || null,
      customer: options.customer || {},
      return_url: options.return_url || null,
      callback_url: options.callback_url || null,
      payment_method: options.payment_method || null,
    });
  }
  async verify(paymentId) {
    if (!paymentId) throw new RoeiaPayError('رقم الدفع فارغ');
    return this.gateway.verifyPayment(paymentId);
  }
  async refund(paymentId, amount) {
    if (amount != null && !(amount > 0)) throw new RoeiaPayError('مبلغ الاسترداد يجب أن يكون أكبر من صفر');
    return this.gateway.refund(paymentId, amount);
  }
  verifyWebhook(payload, signature) { return this.gateway.verifyWebhook(payload, signature); }
}

module.exports = { RoeiaPay, RoeiaPayError, PaymobGateway, FawryGateway, MoyasarGateway, HyperpayGateway, TapGateway, PaytabsGateway, StripeGateway, MyfatoorahGateway, CheckoutGateway };
