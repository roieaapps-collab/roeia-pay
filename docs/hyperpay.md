# HyperPay — دليل الإعداد

## 1) افتح حساب تجريبي
- سجّل في https://www.hyperpay.com/ واطلب حساب Merchant (Test).
- من لوحة التحكم خذ: **Entity ID** و **Access Token** (Bearer).

## 2) شغّل
```php
'hyperpay' => ['entity_id' => '8a829417...', 'access_token' => 'OGE4Mjk0MTc...']
```

## 3) Apple Pay / mada
- مرّر `payment_method` في `create()`: `'applepay'` أو `'mada'` أو `'stcpay'`.
- مثال: `$pay->create(99, 'SAR', ['payment_method' => 'applepay'])`.

## ملاحظات
- الاختبار: `https://eu-test.oppwa.com` — الحي: `https://eu-prod.oppwa.com` (يتحدد من `mode`).
- التدفق: `POST /v1/checkouts` يرجع `id`، ثم صفحة الدفع `paymentWidgets.js?checkoutId={id}`.
- التحقق: `GET /v1/checkouts/{id}/payment` — كود `000.100.110` يعني نجاح.
- الاسترداد: `POST /v1/payments/{id}` مع `paymentType: RF`.
- التوثيق الرسمي: https://www.hyperpay.com/documentation/
