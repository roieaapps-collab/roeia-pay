// اختبارات v1.6: مخزن + إيميل + فاتورة + Webhook — Node.js
// شغّل: node tests/test-v16.js
// يجب أن تطبع: 10/10 ناجحة
const os = require('os');
const path = require('path');
const fs = require('fs');
const { PaymentStore, EmailNotifier, InvoiceGenerator, WebhookDispatcher } = require('../src/store.js');

let passed = 0;
let failed = 0;
function check(name, ok) {
  if (ok) { passed++; console.log('✓ ' + name); }
  else { failed++; console.log('✗ ' + name); }
}

(async () => {
  const file = path.join(os.tmpdir(), 'roeia-pay-test-' + process.pid + '.json');
  try { fs.unlinkSync(file); } catch {}
  const store = new PaymentStore(file);
  store.record({ id: 'paymob_1', gateway: 'paymob', order_id: 'ORD-1', amount: 250, currency: 'EGP', status: 'paid' });
  store.record({ id: 'moyasar_2', gateway: 'moyasar', order_id: 'ORD-2', amount: 99, currency: 'SAR', status: 'paid' });
  store.record({ id: 'tap_3', gateway: 'tap', order_id: 'ORD-3', amount: 120, currency: 'SAR', status: 'refunded' });
  check('مخزن: يسجّل ويسترجع 3 مدفوعات', store.list().length === 3);
  check('مخزن: فلترة حسب البوابة', store.list('paymob').length === 1);
  const totals = store.totals();
  check('مخزن: إجمالي المدفوع 349 وعدد 2', Math.abs(totals.paid_total - 349) < 0.01 && totals.paid_count === 2);
  check('مخزن: المسترد 120', Math.abs(totals.refunded_total - 120) < 0.01);
  check('مخزن: مبيعات حسب البوابة', store.salesByGateway().paymob.total === 250);
  check('مخزن: تصدير CSV فيه 3 صفوف', (store.exportCsv().match(/\n/g) || []).length === 4);

  const email = new EmailNotifier({}, true);
  const sent = await email.sendPaymentEmail('a@example.com', 'ORD-1', { id: 'paymob_1', amount: 250, currency: 'EGP', gateway: 'paymob' });
  check('إيميل: رسالة تأكيد فيها المبلغ والطلب', sent.body.includes('250.00 EGP') && sent.subject.includes('ORD-1'));

  const html = InvoiceGenerator.buildHtml({ id: 'paymob_1', order_id: 'ORD-1', amount: 250, currency: 'EGP', gateway: 'paymob' }, { name: 'شركة رؤية' }, { name: 'أحمد' });
  check('فاتورة: HTML فيه المبلغ والطلب', html.includes('250.00 EGP') && html.includes('ORD-1'));

  const wh = new WebhookDispatcher(true);
  const ok = await wh.dispatchPaymentEvent('https://example.com/webhook', { id: 'paymob_1', status: 'paid' });
  check('Webhook: إرسال ناجح من أول محاولة', ok.status === 'delivered' && ok.attempts === 1);
  const fail = await wh.dispatchPaymentEvent('https://example.com/fail-webhook', { id: 'paymob_1', status: 'paid' });
  check('Webhook: فشل بعد 3 محاولات', fail.status === 'failed' && fail.attempts === 3);

  try { fs.unlinkSync(file); } catch {}
  console.log(`\n${passed}/${passed + failed} ناجحة`);
  process.exit(failed === 0 ? 0 : 1);
})();
