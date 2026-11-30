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
    const res = await postJson('https://api.moyasar.com/v1/payments', {
      amount: Math.round(data.amount * 100), currency: data.currency,
      description: data.description || 'Order ' + data.order_id,
      callback_url: data.callback_url || data.return_url || '',
      source: { type: 'creditcard', name: (data.customer && data.customer.name) || 'Customer' },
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
    else throw new RoeiaPayError(`بوابة غير مدعومة: ${gw} — المدعوم: paymob, fawry, moyasar`);
    return this;
  }
  useGateway(name) { return this.setGateway(name); }
  gatewayName() { return this.gateway.name(); }
  isMock() { return this._mock; }
  mode() { return this._mode; }
  async create(amount, currency, options = {}) {
    if (!(amount > 0)) throw new RoeiaPayError('المبلغ يجب أن يكون أكبر من صفر');
    const cur = String(currency).toUpperCase();
    if (!['EGP', 'SAR', 'USD'].includes(cur)) throw new RoeiaPayError(`عملة غير مدعومة: ${cur} — المدعوم: EGP, SAR, USD`);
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

module.exports = { RoeiaPay, RoeiaPayError, PaymobGateway, FawryGateway, MoyasarGateway };
