// اختبارات v1.5: روابط الدفع — Node.js
// شغّل: node tests/test-v15.js
// يجب أن تطبع: 8/8 ناجحة
const { PaymentLinkManager } = require('../src/services.js');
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
  const links = new PaymentLinkManager('https://demo.roeia.com/pay');
  const link = links.create(250, 'EGP', { order_id: 'ORD-1001', description: 'طلب متجر' });
  check('رابط: يُنشأ نشطاً برابط كامل', link.status === 'active' && link.url.startsWith('https://demo.roeia.com/pay/plink_'));
  check('رابط: المبلغ والعملة صحيحان', link.amount === 250 && link.currency === 'EGP');
  check('رابط: يُسترجع بالرمز', links.resolve(link.token).order_id === 'ORD-1001');
  const used = links.markUsed(link.token, 'paymob_mock_123');
  check('رابط: بعد الاستخدام يصبح used', used.status === 'used' && used.uses === 1 && used.payment_id === 'paymob_mock_123');
  await expectThrow('رابط: استخدام رابط مستخدم مرفوض', () => links.resolve(link.token));
  const link2 = links.create(99, 'SAR', { max_uses: 2 });
  links.markUsed(link2.token, 'p1');
  check('رابط: استخدامان مسموحان — الأول يبقيه نشطاً', links.resolve(link2.token).status === 'active');
  const cancelled = links.cancel(link2.token);
  check('رابط: الإلغاء يغيّر الحالة', cancelled.status === 'cancelled');
  await expectThrow('رابط: مبلغ صفر مرفوض', () => links.create(0, 'EGP'));

  console.log(`\n${passed}/${passed + failed} ناجحة`);
  process.exit(failed === 0 ? 0 : 1);
})();
