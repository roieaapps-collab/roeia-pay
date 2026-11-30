# SDK الموبايل — Flutter و React Native

## Flutter
- الحزمة: `flutter/roeia_pay/` — `pubspec.yaml` + `lib/roeia_pay.dart`.
- التثبيت من GitHub (انظر `flutter/roeia_pay/README.md`).
- نفس الواجهة: `create()` و `verify()` و `refund()` و `useGateway()`، مع Apple Pay / STC Pay / mada عبر `paymentMethod`.
- التحقق المباشر مدعوم لـ Moyasar و Tap و Stripe؛ باقي البوابات عبر Webhook أو السيرفر.
- الاختبارات: `flutter test` (7 اختبارات في وضع Mock) — تحتاج Flutter مثبّتاً على جهازك.

## React Native
- الحزمة: `react-native/roeia-pay/` — `src/index.js` + `src/index.d.ts` (TypeScript).
- التثبيت: `npm install roeia-pay-react-native` (انظر `react-native/roeia-pay/README.md`).
- نفس الواجهة الموحدة، ويعمل مع `fetch` المدمج (لا مكتبات خارجية).
- الاختبارات: `node test/test.js` — **16/16 ناجحة** في وضع Mock (تم تشغيلها هنا).

## أمان المفاتيح — مهم جداً
مفاتيح الـ Secret **لا توضع في التطبيق أبداً**. الطريقة الصحيحة:
1. التطبيق يطلب من سيرفرك إنشاء دفعة (PHP/Node).
2. السيرفر يرجع `redirect_url`.
3. التطبيق يفتح الرابط في WebView.
4. بعد العودة، السيرفر يتحقق من الدفعة عبر `verify()` أو Webhook.

حزم الموبايل تدعم المفاتيح للتجربة والتطوير فقط (وضع Mock افتراضي).
