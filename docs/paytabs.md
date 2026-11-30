# PayTabs — دليل الإعداد

## 1) افتح حساب تجريبي
- سجّل في https://site.paytabs.com/ واختر Test Mode.
- من لوحة التحكم خذ: **Profile ID** و **Server Key** و **Client Key**.

## 2) شغّل
```php
'paytabs' => ['profile_id' => 12345, 'server_key' => 'S...', 'client_key' => 'C...']
```

## ملاحظات
- الدفع: `POST https://secure.paytabs.com/payment/request` — يرجع `tran_ref` و `redirect_url`.
- التحقق: `POST /payment/query` مع `tran_ref` — `response_status: A` تعني موافق.
- الاسترداد: `tran_type: refund` مع نفس `tran_ref`.
- يدعم مدى و Apple Pay و STC Pay حسب إعدادات حسابك.
- التوثيق الرسمي: https://site.paytabs.com/en/developers/
