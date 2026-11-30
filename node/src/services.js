/**
 * رؤية باي — خدمات v1.2 (Node.js)
 * الفاتورة الإلكترونية المصرية (ETA) • زد (Zid) • واتساب (WhatsApp Business Cloud API)
 * نفس الواجهة في PHP بالضبط. وضع Mock من غير مفاتيح ولا إرسال حقيقي.
 */
const { RoeiaPayError } = require('./index.js');

async function postJson(url, data, headers = {}) {
  const res = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...headers }, body: JSON.stringify(data), signal: AbortSignal.timeout(15000) });
  const decoded = await res.json().catch(() => ({}));
  if (!res.ok) throw new RoeiaPayError(String(decoded.message || decoded.error || `خطأ (HTTP ${res.status})`));
  return decoded;
}
async function getJson(url, headers = {}) {
  const res = await fetch(url, { headers: { Accept: 'application/json', ...headers }, signal: AbortSignal.timeout(15000) });
  const decoded = await res.json().catch(() => ({}));
  if (!res.ok) throw new RoeiaPayError(String(decoded.message || decoded.error || `خطأ (HTTP ${res.status})`));
  return decoded;
}
function mockId(prefix, seed) {
  const crypto = require('crypto');
  return prefix + '_mock_' + crypto.createHash('md5').update(String(seed)).digest('hex').slice(0, 12);
}

class EtaInvoicing {
  constructor(config = {}, mock = false, mode = 'sandbox') { this.config = config; this.mock = mock; this.mode = mode; this.token = null; }
  name() { return 'eta'; }
  base() { return this.mode === 'live' ? 'https://api.invoicing.eta.gov.eg/api/v1' : 'https://api.preprod.invoicing.eta.gov.eg/api/v1'; }
  requireKeys() {
    for (const k of ['client_id', 'client_secret']) {
      if (!this.config[k]) throw new RoeiaPayError(`ETA: الإعداد '${k}' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.`);
    }
  }
  static buildInvoice(data) {
    for (const k of ['issuer', 'receiver', 'lines']) {
      if (!data[k]) throw new RoeiaPayError(`ETA: بيانات الفاتورة ناقصة: '${k}'`);
    }
    if (!Array.isArray(data.lines) || !data.lines.length) throw new RoeiaPayError('ETA: الفاتورة تحتاج سطراً واحداً على الأقل');
    const taxRate = Number(data.taxRate ?? 14);
    let net = 0;
    const lines = data.lines.map((line, i) => {
      const qty = Number(line.quantity ?? 1);
      const price = Number(line.unitPrice ?? 0);
      if (!(qty > 0) || price < 0) throw new RoeiaPayError(`ETA: سطر الفاتورة رقم ${i + 1} فيه كمية أو سعر غير صالح`);
      const total = Math.round(qty * price * 100) / 100;
      net += total;
      return {
        description: line.description || 'Item', itemType: 'EGS', itemCode: line.itemCode || 'EG-000000', unitType: 'EA', quantity: qty,
        unitValue: { currencySold: data.currency || 'EGP', amountEGP: price }, salesTotal: total, netTotal: total, valueDifference: 0, totalTaxableFees: 0, itemsDiscount: 0,
        taxableItems: [{ taxType: 'T1', amount: Math.round(total * taxRate) / 100, subType: 'V009', rate: taxRate }],
      };
    });
    net = Math.round(net * 100) / 100;
    const tax = Math.round(net * taxRate) / 100;
    return {
      issuer: { address: { branchID: '0', country: 'EG', governate: 'Cairo', regionCity: 'Cairo', street: 'NA', buildingNumber: '0' }, type: (data.issuer && data.issuer.type) || 'B', id: (data.issuer && data.issuer.id) || '', name: (data.issuer && data.issuer.name) || '' },
      receiver: { address: { branchID: '0', country: 'EG', governate: 'Cairo', regionCity: 'Cairo', street: 'NA', buildingNumber: '0' }, type: (data.receiver && data.receiver.type) || 'P', id: (data.receiver && data.receiver.id) || '', name: (data.receiver && data.receiver.name) || '' },
      documentType: 'I', documentTypeVersion: '1.0', dateTimeIssued: new Date().toISOString().replace(/\.\d+Z$/, 'Z'),
      taxpayerActivityCode: data.activityCode || '0000', internalID: data.internalID || ('INV-' + Date.now()),
      invoiceLines: lines, totalSalesAmount: net + tax, totalDiscountAmount: 0, netAmount: net,
      taxTotals: [{ taxType: 'T1', amount: tax }], totalAmount: net + tax, extraDiscountAmount: 0, totalItemsDiscountAmount: 0,
    };
  }
  async login() {
    if (this.mock) { this.token = 'mock_eta_token'; return this.token; }
    this.requireKeys();
    const res = await postJson(this.base() + '/connect/token', { client_id: this.config.client_id, client_secret: this.config.client_secret, grant_type: 'client_credentials', scope: 'InvoicingAPI' });
    if (!res.access_token) throw new RoeiaPayError('ETA: فشل تسجيل الدخول — تحقق من client_id و client_secret');
    this.token = res.access_token;
    return this.token;
  }
  async submitInvoice(invoice) {
    if (this.mock) return { uuid: mockId('eta', invoice.internalID || 'x'), status: 'Submitted', totalAmount: invoice.totalAmount || 0 };
    const token = this.token || (await this.login());
    const res = await postJson(this.base() + '/api/v1.0/documentsubmissions', { documents: [invoice] }, { Authorization: 'Bearer ' + token });
    const accepted = res.acceptedDocuments || [];
    if (!accepted.length) throw new RoeiaPayError('ETA: لم تُقبل الفاتورة — ' + JSON.stringify(res));
    return { uuid: String(accepted[0].uuid || ''), status: 'Submitted' };
  }
  async getDocumentStatus(uuid) {
    if (this.mock) return { uuid, status: 'Valid', totalAmount: 0 };
    const token = this.token || (await this.login());
    return getJson(this.base() + '/api/v1.0/documents/' + encodeURIComponent(uuid) + '/raw', { Authorization: 'Bearer ' + token });
  }
}

class ZidClient {
  constructor(config = {}, mock = false) { this.config = config; this.mock = mock; this.token = null; }
  name() { return 'zid'; }
  requireKeys() {
    for (const k of ['client_id', 'client_secret']) {
      if (!this.config[k]) throw new RoeiaPayError(`Zid: الإعداد '${k}' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.`);
    }
  }
  async login() {
    if (this.mock) { this.token = 'mock_zid_token'; return this.token; }
    this.requireKeys();
    const res = await postJson('https://oauth.zid.sa/oauth/token', { grant_type: 'client_credentials', client_id: this.config.client_id, client_secret: this.config.client_secret });
    if (!res.access_token) throw new RoeiaPayError('Zid: فشل تسجيل الدخول — تحقق من client_id و client_secret');
    this.token = res.access_token;
    return this.token;
  }
  async auth() {
    const token = this.token || (await this.login());
    return { Authorization: 'Bearer ' + token, 'Accept-Language': 'ar' };
  }
  async getStore() {
    if (this.mock) return { id: 1, name: 'متجر تجريبي', domain: 'demo.zid.store', currency: 'SAR' };
    return getJson('https://api.zid.sa/v1/managers/store/profile', await this.auth());
  }
  async listProducts(page = 1) {
    if (this.mock) return { products: [{ id: 1, name: 'منتج تجريبي 1', price: 99, currency: 'SAR' }, { id: 2, name: 'منتج تجريبي 2', price: 149, currency: 'SAR' }], page };
    return getJson('https://api.zid.sa/v1/products?page=' + page, await this.auth());
  }
  async createOrder(order) {
    if (!order.items || !order.items.length || !order.customer) throw new RoeiaPayError('Zid: الطلب يحتاج customer و items');
    if (this.mock) return { id: mockId('zid', JSON.stringify(order.items)), status: 'created', total: order.total || 0, currency: order.currency || 'SAR' };
    return postJson('https://api.zid.sa/v1/orders', { customer: order.customer, items: order.items, total: order.total || 0, currency: order.currency || 'SAR' }, await this.auth());
  }
  async markOrderPaid(orderId, payment) {
    if (this.mock) return { order_id: orderId, status: 'paid', payment_id: (payment && payment.id) || '', gateway: (payment && payment.gateway) || '' };
    return postJson('https://api.zid.sa/v1/orders/' + encodeURIComponent(orderId) + '/pay', { payment_id: (payment && payment.id) || '', gateway: (payment && payment.gateway) || '', amount: (payment && payment.amount) || 0, currency: (payment && payment.currency) || 'SAR' }, await this.auth());
  }
}

class WhatsAppNotifier {
  constructor(config = {}, mock = false) { this.config = config; this.mock = mock; }
  name() { return 'whatsapp'; }
  requireKeys() {
    for (const k of ['access_token', 'phone_number_id']) {
      if (!this.config[k]) throw new RoeiaPayError(`WhatsApp: الإعداد '${k}' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.`);
    }
  }
  async sendTemplate(to, template, params = [], language = 'ar') {
    const clean = String(to).replace(/\D/g, '');
    if (!clean || !template) throw new RoeiaPayError('WhatsApp: الرقم واسم القالب مطلوبان');
    if (this.mock) return { message_id: mockId('wamid', clean + template), to: clean, template, status: 'sent' };
    this.requireKeys();
    const components = params.length ? [{ type: 'body', parameters: params.map((p) => ({ type: 'text', text: String(p) })) }] : [];
    return postJson('https://graph.facebook.com/v20.0/' + this.config.phone_number_id + '/messages', {
      messaging_product: 'whatsapp', to: clean, type: 'template',
      template: { name: template, language: { code: language }, components },
    }, { Authorization: 'Bearer ' + this.config.access_token });
  }
  async sendPaymentNotification(to, orderId, payment, template = 'payment_confirmation') {
    return this.sendTemplate(to, template, [orderId, Number((payment && payment.amount) || 0).toFixed(2) + ' ' + ((payment && payment.currency) || ''), String((payment && payment.id) || '')]);
  }
}

class SubscriptionManager {
  constructor(pay) { this.pay = pay; this.subscriptions = new Map(); }
  create(customerId, amount, currency, interval = 'monthly', options = {}) {
    if (!(amount > 0)) throw new RoeiaPayError('مبلغ الاشتراك يجب أن يكون أكبر من صفر');
    if (!['monthly', 'yearly'].includes(interval)) throw new RoeiaPayError(`دورية غير مدعومة: ${interval} — المدعوم: monthly, yearly`);
    const crypto = require('crypto');
    const id = 'sub_' + crypto.createHash('md5').update(customerId + amount + Date.now()).digest('hex').slice(0, 12);
    const next = new Date();
    if (interval === 'monthly') next.setMonth(next.getMonth() + 1); else next.setFullYear(next.getFullYear() + 1);
    const sub = {
      id, customer_id: customerId, amount, currency: String(currency).toUpperCase(), interval,
      gateway: this.pay.gatewayName(), status: 'active', created_at: new Date().toISOString().slice(0, 19).replace('T', ' '),
      next_charge_at: next.toISOString().slice(0, 19).replace('T', ' '), charges: 0,
      card_token: options.card_token || null, order_id: options.order_id || null,
    };
    this.subscriptions.set(id, sub);
    return sub;
  }
  get(id) { return this.subscriptions.get(id) || null; }
  list(status = 'active') { return [...this.subscriptions.values()].filter((s) => s.status === status); }
  cancel(id) {
    const sub = this.subscriptions.get(id);
    if (!sub) throw new RoeiaPayError(`اشتراك غير موجود: ${id}`);
    sub.status = 'cancelled';
    return sub;
  }
  async charge(id) {
    const sub = this.subscriptions.get(id);
    if (!sub) throw new RoeiaPayError(`اشتراك غير موجود: ${id}`);
    if (sub.status !== 'active') throw new RoeiaPayError('الاشتراك غير نشط — لا يمكن التحصيل');
    const payment = await this.pay.create(sub.amount, sub.currency, { order_id: (sub.order_id || 'SUB') + '-' + (sub.charges + 1), description: 'اشتراك ' + sub.interval + ' — ' + sub.id });
    sub.charges++;
    const next = new Date();
    if (sub.interval === 'monthly') next.setMonth(next.getMonth() + 1); else next.setFullYear(next.getFullYear() + 1);
    sub.next_charge_at = next.toISOString().slice(0, 19).replace('T', ' ');
    return payment;
  }
  async chargeDue() {
    const results = {};
    const now = new Date().toISOString().slice(0, 19).replace('T', ' ');
    for (const [id, sub] of this.subscriptions) {
      if (sub.status === 'active' && sub.next_charge_at <= now) results[id] = await this.charge(id);
    }
    return results;
  }
}


class SallaClient {
  constructor(config = {}, mock = false) { this.config = config; this.mock = mock; this.token = null; }
  name() { return 'salla'; }
  requireKeys() {
    for (const k of ['client_id', 'client_secret']) {
      if (!this.config[k]) throw new RoeiaPayError(`Salla: الإعداد '${k}' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.`);
    }
  }
  async login() {
    if (this.mock) { this.token = 'mock_salla_token'; return this.token; }
    this.requireKeys();
    const res = await postJson('https://accounts.salla.sa/oauth2/token', { grant_type: 'client_credentials', client_id: this.config.client_id, client_secret: this.config.client_secret });
    if (!res.access_token) throw new RoeiaPayError('Salla: فشل تسجيل الدخول — تحقق من client_id و client_secret');
    this.token = res.access_token;
    return this.token;
  }
  async auth() {
    const token = this.token || (await this.login());
    return { Authorization: 'Bearer ' + token, 'Accept-Language': 'ar' };
  }
  async getStore() {
    if (this.mock) return { id: 1, name: 'متجر تجريبي', domain: 'demo.salla.sa', currency: 'SAR' };
    return getJson('https://api.salla.dev/admin/v2/store/info', await this.auth());
  }
  async listProducts(page = 1) {
    if (this.mock) return { products: [{ id: 1, name: 'منتج تجريبي 1', price: 99, currency: 'SAR' }, { id: 2, name: 'منتج تجريبي 2', price: 149, currency: 'SAR' }], page };
    return getJson('https://api.salla.dev/admin/v2/products?page=' + page, await this.auth());
  }
  async createOrder(order) {
    if (!order.items || !order.items.length || !order.customer) throw new RoeiaPayError('Salla: الطلب يحتاج customer و items');
    if (this.mock) return { id: mockId('salla', JSON.stringify(order.items)), status: 'created', total: order.total || 0, currency: order.currency || 'SAR' };
    return postJson('https://api.salla.dev/admin/v2/orders', { customer: order.customer, items: order.items, total: order.total || 0, currency: order.currency || 'SAR' }, await this.auth());
  }
  async markOrderPaid(orderId, payment) {
    if (this.mock) return { order_id: orderId, status: 'paid', payment_id: (payment && payment.id) || '', gateway: (payment && payment.gateway) || '' };
    return postJson('https://api.salla.dev/admin/v2/orders/' + encodeURIComponent(orderId) + '/pay', { payment_id: (payment && payment.id) || '', gateway: (payment && payment.gateway) || '', amount: (payment && payment.amount) || 0, currency: (payment && payment.currency) || 'SAR' }, await this.auth());
  }
}

class InstallmentPlan {
  static PROVIDERS = {
    valu: { country: 'EG', months: [6, 12, 18, 24, 36], currency: 'EGP' },
    contact: { country: 'EG', months: [6, 12, 18, 24], currency: 'EGP' },
    souhoola: { country: 'EG', months: [6, 12, 18, 24], currency: 'EGP' },
    tabby: { country: 'SA', months: [4], currency: 'SAR' },
    tamara: { country: 'SA', months: [3, 4, 6], currency: 'SAR' },
  };
  static calculate(amount, months, provider = 'valu', annualRate = 0, downPayment = 0) {
    provider = String(provider).toLowerCase();
    const info = InstallmentPlan.PROVIDERS[provider];
    if (!info) throw new RoeiaPayError(`تقسيط: شركة غير مدعومة: ${provider} — المدعوم: ${Object.keys(InstallmentPlan.PROVIDERS).join(', ')}`);
    if (!(amount > 0)) throw new RoeiaPayError('مبلغ التقسيط يجب أن يكون أكبر من صفر');
    if (!info.months.includes(months)) throw new RoeiaPayError(`تقسيط: ${provider} لا يدعم ${months} شهراً — المدعوم: ${info.months.join(', ')}`);
    if (downPayment < 0 || downPayment >= amount) throw new RoeiaPayError('الدفعة الأولى يجب أن تكون بين صفر والمبلغ الكامل');
    const financed = amount - downPayment;
    const interest = financed * (annualRate / 100) * (months / 12);
    const total = Math.round((financed + interest) * 100) / 100;
    return {
      provider, amount, down_payment: downPayment, months, annual_rate: annualRate,
      monthly_amount: Math.round((total / months) * 100) / 100, total_amount: total + downPayment,
      total_interest: Math.round(interest * 100) / 100, currency: info.currency,
    };
  }
  static plansFor(amount, provider = 'valu', annualRate = 0) {
    return (InstallmentPlan.PROVIDERS[String(provider).toLowerCase()]?.months || []).map((m) => InstallmentPlan.calculate(amount, m, provider, annualRate));
  }
}


class PaymentLinkManager {
  constructor(baseUrl = 'https://your-store.com/pay') { this.baseUrl = baseUrl; this.links = new Map(); }
  create(amount, currency, options = {}) {
    if (!(amount > 0)) throw new RoeiaPayError('مبلغ رابط الدفع يجب أن يكون أكبر من صفر');
    const cur = String(currency).toUpperCase();
    if (!['EGP', 'SAR', 'USD', 'KWD', 'AED', 'QAR', 'BHD'].includes(cur)) throw new RoeiaPayError(`عملة غير مدعومة: ${cur}`);
    const crypto = require('crypto');
    const token = 'plink_' + crypto.randomBytes(12).toString('hex');
    const expiresIn = Number(options.expires_in_hours ?? 24);
    const link = {
      token, url: this.baseUrl.replace(/\/$/, '') + '/' + token, amount, currency: cur,
      order_id: options.order_id || null, description: options.description || null, gateway: options.gateway || null,
      status: 'active', max_uses: Number(options.max_uses ?? 1), uses: 0,
      created_at: new Date().toISOString().slice(0, 19).replace('T', ' '),
      expires_at: new Date(Date.now() + expiresIn * 3600 * 1000).toISOString().slice(0, 19).replace('T', ' '),
      payment_id: null,
    };
    this.links.set(token, link);
    return link;
  }
  resolve(token) {
    const link = this.links.get(token);
    if (!link) throw new RoeiaPayError('رابط دفع غير موجود');
    if (link.status !== 'active') throw new RoeiaPayError('رابط الدفع غير نشط (حالة: ' + link.status + ')');
    if (new Date(link.expires_at).getTime() < Date.now()) { link.status = 'expired'; throw new RoeiaPayError('رابط الدفع منتهي الصلاحية'); }
    if (link.uses >= link.max_uses) throw new RoeiaPayError('رابط الدفع استُخدم بالكامل');
    return link;
  }
  markUsed(token, paymentId) {
    const link = this.resolve(token);
    link.uses++;
    link.payment_id = paymentId;
    if (link.uses >= link.max_uses) link.status = 'used';
    return link;
  }
  cancel(token) {
    const link = this.links.get(token);
    if (!link) throw new RoeiaPayError('رابط دفع غير موجود');
    link.status = 'cancelled';
    return link;
  }
  list(status = 'active') { return [...this.links.values()].filter((l) => l.status === status); }
}


module.exports = { EtaInvoicing, ZidClient, SallaClient, WhatsAppNotifier, SubscriptionManager, InstallmentPlan, PaymentLinkManager };
