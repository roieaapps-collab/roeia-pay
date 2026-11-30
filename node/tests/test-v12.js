// اختبارات خدمات v1.2 — Node.js
// شغّل: node tests/test-v12.js
// يجب أن تطبع: 12/12 ناجحة
const { EtaInvoicing, ZidClient, WhatsAppNotifier } = require('../src/services.js');
const { RoeiaPayError } = require('../src/index.js');

let passed = 0;
let failed = 0;
function check(name, ok) {
  if (ok) { passed++; console.log('✓ ' + name); }
  else { failed++; console.log('✗ ' + name); }
}
async function expectThrow(name, fn) {
  try { await fn(); check(name, false); }
  catch (e) { check(name, e instanceof RoeiaPayError); }
}

(async () => {
  const inv = EtaInvoicing.buildInvoice({
    issuer: { name: 'شركة رؤية', id: '123456789', type: 'B' },
    receiver: { name: 'أحمد محمد', id: '01000000000', type: 'P' },
    lines: [{ description: 'منتج تجريبي', quantity: 2, unitPrice: 100, itemCode: 'EG-001' }],
  });
  check('ETA: صافي الفاتورة 200', Math.abs(inv.netAmount - 200) < 0.01);
  check('ETA: إجمالي الفاتورة 228', Math.abs(inv.totalAmount - 228) < 0.01);
  check('ETA: نوع المستند I', inv.documentType === 'I');
  const eta = new EtaInvoicing({}, true);
  const sub = await eta.submitInvoice(inv);
  check('ETA: إرسال تجريبي يرجع uuid وحالة Submitted', sub.uuid.startsWith('eta_mock_') && sub.status === 'Submitted');
  check('ETA: حالة المستند Valid في Mock', (await eta.getDocumentStatus(sub.uuid)).status === 'Valid');
  await expectThrow('ETA: فاتورة بلا سطور مرفوضة', () => EtaInvoicing.buildInvoice({ issuer: { name: 'x' }, receiver: { name: 'y' }, lines: [] }));

  const zid = new ZidClient({}, true);
  check('Zid: بيانات المتجر التجريبي', (await zid.getStore()).currency === 'SAR');
  check('Zid: قائمة منتجات فيها منتجان', (await zid.listProducts()).products.length === 2);
  const order = await zid.createOrder({ customer: { name: 'أحمد' }, items: [{ product_id: 1, quantity: 1 }], total: 99, currency: 'SAR' });
  check('Zid: إنشاء طلب تجريبي', order.id.startsWith('zid_mock_'));
  check('Zid: تسجيل دفع على الطلب', (await zid.markOrderPaid(order.id, { id: 'paymob_1', gateway: 'paymob', amount: 99, currency: 'SAR' })).status === 'paid');
  await expectThrow('Zid: طلب بلا items مرفوض', () => zid.createOrder({ customer: { name: 'أحمد' } }));

  const wa = new WhatsAppNotifier({}, true);
  const msg = await wa.sendPaymentNotification('201000000000', 'ORD-1001', { id: 'paymob_1', amount: 250, currency: 'EGP' });
  check('WhatsApp: إشعار دفع تجريبي', msg.message_id.startsWith('wamid_mock_') && msg.status === 'sent');

  console.log(`\n${passed}/${passed + failed} ناجحة`);
  process.exit(failed === 0 ? 0 : 1);
})();
