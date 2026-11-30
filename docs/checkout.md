# Checkout.com — دليل الإعداد

## 1) افتح حساباً
- سجّل في https://www.checkout.com/ وفعّل Sandbox.
- من لوحة التحكم خذ: **Secret Key** (`sk_sbox_...`) و **Public Key** (`pk_sbox_...`).

## 2) شغّل
```php
'checkout' => ['secret_key' => 'sk_sbox_...', 'public_key' => 'pk_sbox_...']
```

## ملاحظات
- الدفع: `POST /payments` بالمبلغ بالوحدة الصغرى (مثال: 100 جنيه = 10000 قرش) — المكتبة تحوّل تلقائياً.
- التحقق: `GET /payments/{id}` — `approved: true` تعني تم الدفع.
- الاسترداد: `POST /payments/{id}/refunds`.
- البيئة التجريبية: `https://api.sandbox.checkout.com` — الحية: `https://api.checkout.com`.
- التوثيق الرسمي: https://www.checkout.com/docs/
