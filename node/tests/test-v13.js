// اختبارات الاشتراكات v1.3 — Node.js
// شغّل: node tests/test-v13.js
// يجب أن تطبع: 8/8 ناجحة
const { RoeiaPay, RoeiaPayError } = require('../src/index.js');
const { SubscriptionManager } = require('../src/services.js');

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
  const pay = new RoeiaPay({ gateway: 'moyasar', mode: 'sandbox', mock: true });
  const subs = new SubscriptionManager(pay);

  const sub = subs.create('CUST-1', 99, 'SAR', 'monthly', { order_id: 'ORD-SUB-1' });
  check('اشتراك: يُنشأ نشطاً شهرياً', sub.status === 'active' && sub.interval === 'monthly' && sub.amount === 99);
  check('اشتراك: البوابة moyasar', sub.gateway === 'moyasar');
  check('اشتراك: يُسترجع بالمعرف', subs.get(sub.id).id === sub.id);
  const payment = await subs.charge(sub.id);
  check('اشتراك: التحصيل ينشئ دفعة pending', payment.status === 'pending' && payment.currency === 'SAR');
  check('اشتراك: عدّاد التحصيل يزيد', subs.get(sub.id).charges === 1);
  const cancelled = subs.cancel(sub.id);
  check('اشتراك: الإلغاء يغيّر الحالة', cancelled.status === 'cancelled');
  await expectThrow('اشتراك: تحصيل ملغى مرفوض', () => subs.charge(sub.id));
  await expectThrow('اشتراك: مبلغ صفر مرفوض', () => subs.create('CUST-2', 0, 'SAR', 'monthly'));

  console.log(`\n${passed}/${passed + failed} ناجحة`);
  process.exit(failed === 0 ? 0 : 1);
})();
