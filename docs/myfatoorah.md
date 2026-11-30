# MyFatoorah — دليل الإعداد

## 1) افتح حساباً
- سجّل في https://www.myfatoorah.com/ واختر Test Mode.
- من لوحة التحكم خذ: **API Key**.

## 2) شغّل
```php
'myfatoorah' => ['api_key' => 'rLtt6p...']
```

## ملاحظات
- الدفع: `POST /v2/ExecutePayment` — يرجع `PaymentURL` و `InvoiceId`.
- التحقق: `POST /v2/GetPaymentStatus` — `InvoiceStatus: Paid` تعني تم الدفع.
- الاسترداد: `POST /v2/MakeRefund`.
- البيئة التجريبية: `https://apitest.myfatoorah.com` — الحية: `https://api.myfatoorah.com`.
- التوثيق الرسمي: https://docs.myfatoorah.com/
