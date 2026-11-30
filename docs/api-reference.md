# مرجع الواجهة — API Reference

نفس الواجهة في PHP و Node.js. الأمثلة هنا بـ PHP؛ ترجمة Node.js هي نفس الاسم مع `await`.

## الإنشاء — `new RoeiaPay($config)`

| الخيار | النوع | الافتراضي | الوصف |
|---|---|---|---|
| `gateway` | string | `'paymob'` | `paymob` \| `fawry` \| `moyasar` |
| `mode` | string | `'sandbox'` | `sandbox` \| `live` |
| `mock` | bool | تلقائي* | `true` = محاكاة من غير اتصال حقيقي |
| `paymob` | array | — | `api_key`, `integration_id`, `iframe_id`, `hmac_secret` |
| `fawry` | array | — | `merchant_code`, `security_key` |
| `moyasar` | array | — | `secret_key`, `publishable_key` |

\* الـ Mock يتفعّل تلقائياً في Sandbox عند غياب مفاتيح البوابة المختارة.

## `create($amount, $currency, $options)` — إنشاء دفعة

```php
$payment = $pay->create(250.00, 'EGP', [
    'order_id' => 'ORD-1001', // اختياري — يُولَّد تلقائياً
    'description' => 'طلب متجر', // اختياري
    'customer' => [ // اختياري
        'name' => 'أحمد محمد',
        'email' => 'ahmed@example.com',
        'phone' => '01000000000',
    ],
    'return_url' => 'https://mystore.com/thank-you',
    'callback_url' => 'https://mystore.com/webhook.php',
    'payment_method' => 'PayAtFawry', // Fawry فقط — اختياري
]);
```

- `$amount`: أكبر من صفر. العملات المدعومة: `EGP` ، `SAR` ، `USD`.
- يرجع كائن `Payment`: `id`, `gateway`, `amount`, `currency`, `status`, `redirectUrl`, `orderId`, `raw`.
- `status` عند الإنشاء دائماً `pending`.
- أخطاء التحقق (مبلغ صفر/سالب، عملة غير مدعومة) ترمي `RoeiaPayException` / `RoeiaPayError`.

## `verify($paymentId)` — التحقق من دفعة

```php
$payment = $pay->verify('paymob_123456');
if ($payment->isPaid()) { /* أكّد الطلب */ }
```

- Moyasar و Fawry: استعلام مباشر من الـ API.
- Paymob: لا يوفر استعلاماً مباشراً — الحالة الحقيقية من الـ Webhook. في وضع Mock يرجع `paid`.
  راجع [paymob.md](paymob.md).

## `refund($paymentId, $amount = null)` — استرداد

```php
$pay->refund('moyasar_abc', 50.00); // استرداد جزئي
$pay->refund('moyasar_abc'); // استرداد كامل
```

- يرجع `Payment` بحالة `refunded`.
- Paymob: يحتاج `transaction_id` من الـ Callback. Fawry: الاسترداد من لوحة التحكم.
  راجع دليل كل بوابة.

## `useGateway($name)` — تبديل البوابة

```php
$pay->useGateway('moyasar');
```

يرجع نفس الكائن (سلسلة). يرمي استثناءً لبوابة غير مدعومة.

## `verifyWebhook($payload, $signature)` — التحقق من Webhook

```php
$ok = $pay->verifyWebhook($payload, $_SERVER['HTTP_X_SIGNATURE'] ?? null);
```

- Paymob: HMAC-SHA512 على الحقول المحددة في توثيق Paymob — يحتاج `hmac_secret`.
- Fawry: SHA256 على `merchantRefNumber + fawryRefNumber + paymentAmount + orderStatus + securityKey`.
- Moyasar: تحقق أساسي من وجود `type` و `id` والتوقيع.
- يرجع `true`/`false` — لا يرمي استثناءً. راجع [webhook.md](webhook.md).

## `gatewayName()` / `isMock()` / `mode()`

```php
$pay->gatewayName(); // 'paymob'
$pay->isMock(); // true
$pay->mode(); // 'sandbox'
```
