/**
 * رؤية باي — خدمات v1.6 (Node.js)
 * مخزن مدفوعات (ملف JSON) • إيميل • مولّد فواتير • موزّع Webhook مع إعادة المحاولة
 */
const fs = require('fs');
const path = require('path');
const { RoeiaPayError } = require('./index.js');

class PaymentStore {
  constructor(filePath) {
    this.filePath = filePath;
    const dir = path.dirname(filePath);
    if (!fs.existsSync(dir)) fs.mkdirSync(dir, { recursive: true });
    if (!fs.existsSync(filePath)) fs.writeFileSync(filePath, JSON.stringify({ payments: [] }));
  }
  _read() { return JSON.parse(fs.readFileSync(this.filePath, 'utf8')); }
  _write(data) { fs.writeFileSync(this.filePath, JSON.stringify(data, null, 2)); }
  record(payment) {
    if (!payment.id) throw new RoeiaPayError('تسجيل الدفعة يحتاج id');
    const data = this._read();
    const i = data.payments.findIndex((p) => p.id === payment.id);
    const row = { id: payment.id, gateway: payment.gateway || '', order_id: payment.order_id || null, amount: payment.amount || 0, currency: payment.currency || '', status: payment.status || 'pending', created_at: new Date().toISOString().slice(0, 19).replace('T', ' ') };
    if (i >= 0) data.payments[i] = { ...data.payments[i], ...row };
    else data.payments.push(row);
    this._write(data);
  }
  list(gateway = null, status = null, limit = 100) {
    return this._read().payments
      .filter((p) => (!gateway || p.gateway === gateway) && (!status || p.status === status))
      .slice(-limit).reverse();
  }
  totals() {
    const out = { paid_total: 0, paid_count: 0, refunded_total: 0, pending_count: 0, failed_count: 0 };
    for (const p of this._read().payments) {
      if (p.status === 'paid') { out.paid_total += p.amount; out.paid_count++; }
      if (p.status === 'refunded') out.refunded_total += p.amount;
      if (p.status === 'pending') out.pending_count++;
      if (p.status === 'failed') out.failed_count++;
    }
    return out;
  }
  salesByGateway() {
    const out = {};
    for (const p of this._read().payments) {
      if (p.status !== 'paid') continue;
      out[p.gateway] = out[p.gateway] || { count: 0, total: 0 };
      out[p.gateway].count++;
      out[p.gateway].total += p.amount;
    }
    return out;
  }
  exportCsv() {
    const rows = this.list(null, null, 10000);
    let csv = 'id,gateway,order_id,amount,currency,status,created_at\n';
    for (const r of rows) csv += Object.values(r).map((v) => '"' + String(v ?? '').replace(/"/g, '""') + '"').join(',') + '\n';
    return csv;
  }
}

class EmailNotifier {
  constructor(config = {}, mock = false) { this.config = config; this.mock = mock; }
  name() { return 'email'; }
  buildPaymentEmail(to, orderId, payment) {
    if (!to || !to.includes('@')) throw new RoeiaPayError('الإيميل غير صالح');
    const amount = Number(payment.amount || 0).toFixed(2) + ' ' + (payment.currency || '');
    return {
      to, subject: 'تأكيد الدفع — طلب ' + orderId,
      body: `تم استلام دفعتك بنجاح.\n\nرقم الطلب: ${orderId}\nرقم الدفع: ${payment.id || ''}\nالمبلغ: ${amount}\nالبوابة: ${payment.gateway || ''}\n\nشكراً لتعاملك معنا.`,
      html: `<div dir="rtl" style="font-family:system-ui"><h2>تم استلام دفعتك بنجاح</h2><p>رقم الطلب: <b>${orderId}</b></p><p>رقم الدفع: <b>${payment.id || ''}</b></p><p>المبلغ: <b>${amount}</b></p><p>البوابة: ${payment.gateway || ''}</p></div>`,
    };
  }
  async sendPaymentEmail(to, orderId, payment) {
    const email = this.buildPaymentEmail(to, orderId, payment);
    if (this.mock) return { ...email, status: 'sent (mock)' };
    if (this.config.api_key && this.config.api_url) {
      await fetch(this.config.api_url, { method: 'POST', headers: { 'Content-Type': 'application/json', Authorization: 'Bearer ' + this.config.api_key }, body: JSON.stringify({ from: this.config.from || 'noreply@roeia.com', to: [to], subject: email.subject, html: email.html }) });
      return { ...email, status: 'sent' };
    }
    return { ...email, status: 'no-transport (ضبط SMTP أو API بريد أولاً)' };
  }
}

class InvoiceGenerator {
  static buildHtml(payment, seller = {}, buyer = {}) {
    const amount = Number(payment.amount || 0).toFixed(2) + ' ' + (payment.currency || '');
    const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;');
    return `<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head><meta charset="UTF-8"><title>فاتورة ${esc(payment.order_id)}</title>
<style>body{font-family:system-ui;margin:40px;color:#1a1a1a}h1{color:#0f766e}table{width:100%;border-collapse:collapse;margin-top:20px}th,td{border:1px solid #ddd;padding:10px;text-align:right}th{background:#f0fdfa}</style>
</head>
<body>
<h1>فاتورة دفع</h1>
<p>من: <b>${esc(seller.name || 'شركة رؤية')}</b></p>
<p>إلى: <b>${esc(buyer.name || 'العميل')}</b></p>
<p>التاريخ: ${new Date().toISOString().slice(0, 16).replace('T', ' ')}</p>
<table>
<tr><th>البيان</th><th>القيمة</th></tr>
<tr><td>رقم الطلب</td><td>${esc(payment.order_id)}</td></tr>
<tr><td>رقم الدفع</td><td>${esc(payment.id)}</td></tr>
<tr><td>بوابة الدفع</td><td>${esc(payment.gateway)}</td></tr>
<tr><td>المبلغ</td><td><b>${esc(amount)}</b></td></tr>
</table>
<p style="margin-top:30px;color:#666">شكراً لتعاملك معنا — رؤية باي</p>
</body>
</html>`;
  }
  static save(payment, filePath, seller = {}, buyer = {}) {
    fs.writeFileSync(filePath, InvoiceGenerator.buildHtml(payment, seller, buyer));
    return filePath;
  }
}

class WebhookDispatcher {
  constructor(mock = false) { this.mock = mock; }
  async dispatch(url, event, maxAttempts = 3) {
    let attempts = 0;
    let lastError = null;
    while (attempts < maxAttempts) {
      attempts++;
      try {
        if (this.mock) {
          if (url.includes('fail')) throw new RoeiaPayError('Mock: فشل الإرسال التجريبي');
          return { url, attempts, status: 'delivered', event: event.type || 'payment' };
        }
        const res = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(event), signal: AbortSignal.timeout(10000) });
        if (!res.ok) throw new RoeiaPayError(`HTTP ${res.status}`);
        return { url, attempts, status: 'delivered', event: event.type || 'payment' };
      } catch (e) {
        lastError = e.message;
        if (attempts < maxAttempts) await new Promise((r) => setTimeout(r, attempts * 1000));
      }
    }
    return { url, attempts, status: 'failed', last_error: lastError, event: event.type || 'payment' };
  }
  async dispatchPaymentEvent(url, payment) {
    const type = payment.status === 'refunded' ? 'payment.refunded' : 'payment.paid';
    return this.dispatch(url, { type, payment, sent_at: new Date().toISOString() });
  }
}

module.exports = { PaymentStore, EmailNotifier, InvoiceGenerator, WebhookDispatcher };
