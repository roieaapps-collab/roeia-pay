// مثال: إنشاء دفعة — Node.js
// شغّل: node examples/create-payment.js
// ملاحظة: هذا المثال في وضع Mock (محاكاة) — لا فلوس حقيقية ولا مفاتيح.
const { RoeiaPay } = require('../src/index.js');

(async () => {
  const pay = new RoeiaPay({ gateway: 'paymob', mode: 'sandbox', mock: true });

  const payment = await pay.create(250, 'EGP', {
    order_id: 'ORD-1001',
    description: 'طلب متجر تجريبي',
    customer: { name: 'أحمد محمد', email: 'ahmed@example.com', phone: '01000000000' },
    return_url: 'https://mystore.com/thank-you',
  });

  console.log('البوابة:', pay.gatewayName());
  console.log('رقم الدفع:', payment.id);
  console.log('الحالة:', payment.status);
  console.log('رابط الدفع:', payment.redirectUrl);
  console.log(JSON.stringify(payment.toJSON(), null, 2));

  // جرّب بوابة تانية بنفس الكود:
  pay.useGateway('moyasar');
  const p2 = await pay.create(99, 'SAR', { order_id: 'ORD-1002' });
  console.log('Moyasar:', p2.id, '—', p2.redirectUrl);
})();
