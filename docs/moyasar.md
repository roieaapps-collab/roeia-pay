# Moyasar — دليل الإعداد

## 1) افتح حساب تجريبي
- سجّل في https://moyasar.com/ واختر Test Mode.
- من لوحة التحكم (API Keys) خذ: **Publishable Key** (`pk_test_...`) و **Secret Key** (`sk_test_...`).

## 2) شغّل
```php
'moyasar' => ['secret_key' => 'sk_test_...', 'publishable_key' => 'pk_test_...']
```

## 3) بطاقات الاختبار
- بطاقة ناجحة: `4111 1111 1111 1111` — أي تاريخ مستقبلي، أي CVV.
- راجع صفحة Test Cards في توثيق Moyasar للبطاقات الفاشلة.

## ملاحظات
- المبلغ يُرسل بالهللة (SAR × 100) — المكتبة تحوّل تلقائياً.
- الدفع: `POST /v1/payments` بمصادقة Basic بالـ Secret Key.
- التحقق: `GET /v1/payments/{id}` — المكتبة تنفذه في `verify()`.
- الاسترداد: `POST /v1/payments/{id}/refund`.
- Apple Pay و STC Pay مدعومان عبر نفس الـ API بتغيير `source.type`.
- التوثيق الرسمي: https://moyasar.com/docs/
