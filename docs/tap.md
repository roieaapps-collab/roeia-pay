# Tap — دليل الإعداد

## 1) افتح حساب تجريبي
- سجّل في https://www.tap.company/ واختر Test Mode.
- من لوحة التحكم (API Keys) خذ: **Secret Key** (`sk_test_...`) و **Public Key** (`pk_test_...`).

## 2) شغّل
```php
'tap' => ['secret_key' => 'sk_test_...', 'publishable_key' => 'pk_test_...']
```

## 3) بطاقات الاختبار
- بطاقة ناجحة: `4111 1111 1111 1111` — أي تاريخ مستقبلي، أي CVV.
- راجع صفحة Test Cards في توثيق Tap للبطاقات الفاشلة والمرفوضة.

## ملاحظات
- الدفع: `POST https://api.tap.company/v2/charges` — يرجع `transaction.url` للدفع.
- التحقق: `GET /v2/charges/{id}` — حالة `CAPTURED` تعني تم الدفع.
- الاسترداد: `POST /v2/refunds` مع `charge_id`.
- يدعم Apple Pay و Google Pay ومدى و KNET حسب الدولة.
- التوثيق الرسمي: https://developers.tap.company/
