// اختبارات رؤية باي — Node.js
// شغّل: node tests/test.js  أو  npm test
// يجب أن تطبع: 34/34 ناجحة
const { RoeiaPay, RoeiaPayError } = require('../src/index.js');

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
  for (const gw of ['paymob', 'fawry', 'moyasar', 'hyperpay', 'tap', 'paytabs', 'stripe', 'myfatoorah', 'checkout']) {
    const pay = new RoeiaPay({ gateway: gw, mode: 'sandbox', mock: true });
    const cur = ['moyasar', 'hyperpay', 'tap', 'paytabs'].includes(gw) ? 'SAR' : gw === 'myfatoorah' ? 'KWD' : ['stripe', 'checkout'].includes(gw) ? 'USD' : 'EGP';
    const p = await pay.create(100, cur, { order_id: 'ORD-TEST-' + gw });
    check(`${gw}: إنشاء دفعة pending`, p.isPending() && p.redirectUrl !== null && p.gateway === gw);
    check(`${gw}: التحقق يرجع paid في Mock`, (await pay.verify(p.id)).isPaid());
    check(`${gw}: الاسترداد يرجع refunded`, (await pay.refund(p.id, 50)).status === 'refunded');
  }

  const pay = new RoeiaPay({ gateway: 'paymob', mode: 'sandbox', mock: true });
  check('تبديل البوابة بنفس الكائن', pay.useGateway('fawry').gatewayName() === 'fawry');
  check('وضع Mock مفعّل', pay.isMock() === true);
  await expectThrow('مبلغ صفر مرفوض', () => pay.create(0, 'EGP'));
  await expectThrow('مبلغ سالب مرفوض', () => pay.create(-5, 'EGP'));
  await expectThrow('عملة غير مدعومة مرفوضة', () => pay.create(10, 'EUR'));
  await expectThrow('بوابة غير مدعومة مرفوضة', () => new RoeiaPay({ gateway: 'unknown_gateway', mock: true }));
  await expectThrow('رقم دفع فارغ مرفوض', () => pay.verify(''));

  console.log(`\n${passed}/${passed + failed} ناجحة`);
  process.exit(failed === 0 ? 0 : 1);
})();
