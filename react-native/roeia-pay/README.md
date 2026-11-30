# رؤية باي — React Native

بوابات دفع عربية موحدة لتطبيقات React Native: Paymob و Fawry و Moyasar و HyperPay و Tap و PayTabs و Stripe و MyFatoorah و Checkout.com — بنفس الواجهة في PHP و Node.js و Flutter.

## التثبيت

```bash
npm install roeia-pay-react-native
# أو من GitHub:
npm install git+https://github.com/roieaapps-collab/roeia-pay.git#main --prefix react-native/roeia-pay
```

## الاستخدام

```js
import { RoeiaPay } from 'roeia-pay-react-native';

const pay = new RoeiaPay({
  gateway: 'paymob',
  mode: 'sandbox',
  mock: true, // دفع وهمي للتجربة — أغلقه في الإنتاج
  paymob: { api_key: '...', integration_id: '...', iframe_id: '...' },
});

// إنشاء دفعة
const payment = await pay.create(250, 'EGP', {
  order_id: 'ORD-1001',
  customer: { name: 'أحمد محمد', email: 'a@example.com' },
});

// افتح payment.redirect_url في WebView (مثال: react-native-webview)
// ثم بعد عودة العميل تحقق:
const verified = await pay.verify(payment.id);
if (verified.isPaid()) {
  // أكّد الطلب
}

// استرداد
await pay.refund(payment.id, 250);

// Apple Pay / STC Pay / mada (Moyasar و HyperPay)
await pay.create(99, 'SAR', { order_id: 'ORD-2002', payment_method: 'applepay' });

// تغيير البوابة
pay.useGateway('moyasar');
```

## ملاحظات
- **أمان المفاتيح:** مفاتيح الـ Secret لا توضع في التطبيق أبداً — أنشئ الدفعة من سيرفرك (PHP/Node) ومرّر رابط الدفع فقط للتطبيق. هذه الحزمة تدعم المفاتيح للتجربة والتطوير فقط.
- فوري في التطبيق: أنشئ الدفعة من السيرفر — التوقيع يحتاج المفتاح السري.
- التحقق المباشر مدعوم لـ Moyasar و Tap و Stripe؛ باقي البوابات تحقّق عبر Webhook أو من السيرفر.
- الاختبارات: `node test/test.js` (16 اختباراً في وضع Mock).
