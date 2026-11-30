# Paymob — دليل الإعداد

## 1) افتح حساب تجريبي
- سجّل في https://accept.paymob.com/portal/register واختر Sandbox.
- من لوحة التحكم خذ: **API Key** (Settings → Account Info → API Key).

## 2) أنشئ Integration
- Settings → Payment Integrations → أضف Integration (Card).
- خذ رقم **Integration ID**، وفعّل **HMAC** وخذ الـ **HMAC Secret** (للـ Webhook).

## 3) أنشئ Iframe
- Developers → Iframes → أضف Iframe واربطه بالـ Integration.
- خذ رقم **Iframe ID**.

## 4) شغّل
```php
'paymob' => [
  'api_key' => '...', 'integration_id' => 123, 'iframe_id' => 456,
  'hmac_secret' => '...',
]
```

## ملاحظات
- التدفق: Auth Token → Order → Payment Key → Iframe URL. المكتبة تنفذه كاملاً.
- **التحقق من الحالة:** Paymob لا يوفر استعلاماً مباشراً؛ الحالة الحقيقية تأتي من Transaction Processed Callback / Webhook. استخدم `verifyWebhook($payload, $hmac)` ثم حدّث طلبك.
- الاسترداد يحتاج `transaction_id` من الـ Callback: `POST /api/acceptance/void_refund/refund`.
- التوثيق الرسمي: https://developers.paymob.com/
