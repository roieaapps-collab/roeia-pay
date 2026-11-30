// اختبارات v1.4: سلة + تقسيط — Node.js
// شغّل: node tests/test-v14.js
// يجب أن تطبع: 10/10 ناجحة
const { SallaClient, InstallmentPlan } = require('../src/services.js');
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
  const salla = new SallaClient({}, true);
  check('Salla: بيانات المتجر التجريبي', (await salla.getStore()).domain === 'demo.salla.sa');
  check('Salla: قائمة منتجات فيها منتجان', (await salla.listProducts()).products.length === 2);
  const order = await salla.createOrder({ customer: { name: 'سارة' }, items: [{ product_id: 1, quantity: 1 }], total: 99, currency: 'SAR' });
  check('Salla: إنشاء طلب تجريبي', order.id.startsWith('salla_mock_'));
  check('Salla: تسجيل دفع على الطلب', (await salla.markOrderPaid(order.id, { id: 'moyasar_1', gateway: 'moyasar' })).status === 'paid');

  const plan = InstallmentPlan.calculate(1200, 12, 'valu', 0);
  check('تقسيط: قسط شهري 100 بدون فوائد', Math.abs(plan.monthly_amount - 100) < 0.01 && Math.abs(plan.total_amount - 1200) < 0.01);
  const plan2 = InstallmentPlan.calculate(1200, 12, 'contact', 10);
  check('تقسيط: قسط 110 بفائدة 10%', Math.abs(plan2.monthly_amount - 110) < 0.01 && Math.abs(plan2.total_interest - 120) < 0.01);
  check('تقسيط: خطط ڤاليو 5 خطط', InstallmentPlan.plansFor(1200, 'valu').length === 5);
  check('تقسيط: تابي 4 أشهر فقط', InstallmentPlan.calculate(1000, 4, 'tabby').months === 4);
  await expectThrow('تقسيط: شركة غير مدعومة مرفوضة', () => InstallmentPlan.calculate(1000, 12, 'unknown'));
  await expectThrow('تقسيط: أشهر غير مدعومة مرفوضة', () => InstallmentPlan.calculate(1000, 5, 'valu'));

  console.log(`\n${passed}/${passed + failed} ناجحة`);
  process.exit(failed === 0 ? 0 : 1);
})();
