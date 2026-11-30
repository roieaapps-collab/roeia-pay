# Stripe — دليل الإعداد

## 1) افتح حساباً
- سجّل في https://dashboard.stripe.com/ وفعّل Test Mode.
- من Developers → API keys خذ: **Secret Key** (`sk_test_...`) و **Publishable Key** (`pk_test_...`).

## 2) شغّل
```php
'stripe' => ['secret_key' => 'sk_test_...', 'publishable_key' => 'pk_test_...']
```

## ملاحظات
- الدفع عبر Checkout Sessions: `POST /v1/checkout/sessions` يرجع رابط دفع `url`.
- التحقق: `GET /v1/checkout/sessions/{id}` — `payment_status: paid` تعني تم الدفع.
- الاسترداد: `POST /v1/refunds` برقم الـ Payment Intent من الجلسة.
- يدعم Apple Pay و Google Pay تلقائياً في صفحة الدفع.
- العملات الجديدة المدعومة في رؤية باي: EGP, SAR, USD, KWD, AED, QAR, BHD.
- التوثيق الرسمي: https://docs.stripe.com/
