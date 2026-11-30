// اختبارات React Native SDK — Node.js (وضع Mock)
// شغّل: node test/test.js
// يجب أن تطبع: 16/16 ناجحة
const { RoeiaPay, RoeiaPayError, SUPPORTED_GATEWAYS } = require('../src/index.js');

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
  check('البوابات المدعومة 9', SUPPORTED_GATEWAYS.length === 9);
  for (const gw of SUPPORTED_GATEWAYS) {
    const pay = new RoeiaPay({ gateway: gw, mock: true });
    const p = await pay.create(100, gw === 'myfatoorah' ? 'KWD' : 'SAR', { order_id: 'ORD-TEST-' + gw });
    check(gw + ': إنشاء دفعة pending', p.status === 'pending' && p.gateway === gw && Boolean(p.redirect_url));
  }
  const pay = new RoeiaPay({ gateway: 'paymob', mock: true });
  const p = await pay.create(100, 'EGP', { order_id: 'ORD-1' });
  check('التحقق يرجع paid في Mock', (await pay.verify(p.id)).isPaid());
  check('الاسترداد يرجع refunded في Mock', (await pay.refund(p.id, 100)).isRefunded());
  pay.useGateway('tap');
  check('تبديل البوابة بنفس الكائن', pay.gatewayName() === 'tap');
  await expectThrow('مبلغ صفر مرفوض', () => pay.create(0, 'EGP', { order_id: 'ORD-1' }));
  await expectThrow('بوابة غير مدعومة مرفوضة', () => new RoeiaPay({ gateway: 'unknown_gateway' }));
  await expectThrow('عملة غير مدعومة مرفوضة', () => pay.create(100, 'XXX', { order_id: 'ORD-1' }));

  console.log(`\n${passed}/${passed + failed} ناجحة`);
  process.exit(failed === 0 ? 0 : 1);
})();
