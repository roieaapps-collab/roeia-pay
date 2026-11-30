# رؤية باي — Flutter

بوابات دفع عربية موحدة لتطبيقات Flutter: Paymob و Fawry و Moyasar و HyperPay و Tap و PayTabs و Stripe و MyFatoorah و Checkout.com — بنفس الواجهة في PHP و Node.js.

## التثبيت

```yaml
dependencies:
  roeia_pay:
    git:
      url: https://github.com/roieaapps-collab/roeia-pay
      path: flutter/roeia_pay
```

## الاستخدام

```dart
import 'package:roeia_pay/roeia_pay.dart';

final pay = RoeiaPay(
  gateway: 'paymob',
  mode: 'sandbox',
  mock: true, // دفع وهمي للتجربة — أغلقه في الإنتاج
  config: {
    'paymob': {
      'api_key': '...',
      'integration_id': '...',
      'iframe_id': '...',
      'hmac_secret': '...',
    },
  },
);

// إنشاء دفعة
final payment = await pay.create(250, 'EGP',
    orderId: 'ORD-1001',
    customer: {'name': 'أحمد محمد', 'email': 'a@example.com'});

// افتح payment.redirectUrl في WebView (مثال: webview_flutter)
// ثم بعد عودة العميل تحقق:
final verified = await pay.verify(payment.id);
if (verified.isPaid) {
  // أكّد الطلب
}

// استرداد
await pay.refund(payment.id, 250);

// Apple Pay / STC Pay / mada (Moyasar و HyperPay)
await pay.create(99, 'SAR',
    orderId: 'ORD-2002', paymentMethod: 'applepay');

// تغيير البوابة
pay.useGateway('moyasar');
```

## ملاحظات
- **أمان المفاتيح:** مفاتيح الـ Secret لا توضع في التطبيق أبداً — أنشئ الدفعة من سيرفرك (PHP/Node) ومرّر رابط الدفع فقط للتطبيق. هذه الحزمة تدعم المفاتيح للتجربة والتطوير فقط.
- التحقق المباشر مدعوم لـ Moyasar و Tap و Stripe؛ باقي البوابات تحقّق عبر Webhook أو من السيرفر.
- الاختبارات: `flutter test` (7 اختبارات في وضع Mock).
