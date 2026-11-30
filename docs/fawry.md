# Fawry — دليل الإعداد

## 1) افتح حساب تاجر
- سجّل في https://developer.fawry.com/ واطلب حساب Merchant.
- خذ: **Merchant Code** و **Security Key**.

## 2) شغّل
```php
'fawry' => ['merchant_code' => '...', 'security_key' => '...']
```

## 3) طرق الدفع
- الافتراضي `PayAtFawry` (الدفع في منافذ فوري).
- للدفع بالبطاقة غيّر `payment_method` إلى `CARD` في خيارات `create()`.

## ملاحظات
- التوقيع: `SHA256(merchantCode + merchantRefNum + customerProfileId + paymentMethod + amount + securityKey)` — المكتبة تحسبه تلقائياً.
- الاستعلام عن الحالة: `GET /payments/status` — المكتبة تنفذه في `verify()`.
- الاسترداد يتم من لوحة تحكم فوري أو Refund API بحساب مفعّل.
- التوثيق الرسمي: https://developer.fawry.com/
