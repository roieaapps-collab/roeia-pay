# البداية السريعة — Getting Started

## 1) اختر لغتك

| اللغة | المتطلبات | التثبيت |
|---|---|---|
| PHP | PHP 8.1+ مع `curl` | `composer require roeia/roeia-pay` |
| Node.js | Node 18+ | `npm install roeia-pay` |

بدون Composer/npm؟ انسخ `php/src` أو `node/src` في مشروعك مباشرة — لا مكتبات خارجية.

## 2) جرّب من غير مفاتيح (Mock)

```php
// PHP
$pay = new RoeiaPay(['gateway' => 'paymob', 'mode' => 'sandbox', 'mock' => true]);
$payment = $pay->create(250.00, 'EGP', ['order_id' => 'ORD-1001']);
echo $payment->redirectUrl;
```

```js
// Node.js
const pay = new RoeiaPay({ gateway: 'paymob', mode: 'sandbox', mock: true });
const payment = await pay.create(250, 'EGP', { order_id: 'ORD-1001' });
console.log(payment.redirectUrl);
```

ستحصل على دفعة `pending` ورابط دفع تجريبي — من غير أي اتصال حقيقي.

## 3) بدّل البوابة بسطر واحد

```php
$pay->useGateway('fawry');
$pay->useGateway('moyasar');
```

```js
pay.useGateway('fawry');
pay.useGateway('moyasar');
```

باقي الكود لا يتغير.

## 4) ضع مفاتيح Sandbox الحقيقية

1. افتح حساباً تجريبياً في البوابة (الخطوات في `docs/paymob.md` و `docs/fawry.md` و `docs/moyasar.md`).
2. ضع المفاتيح في متغيرات بيئة، لا في الكود.
3. غيّر `'mock' => false` (أو احذفه — مع وجود مفاتيح يتعطل الـ Mock تلقائياً في وضع Sandbox).

```php
$pay = new RoeiaPay([
    'gateway' => 'paymob',
    'mode' => 'sandbox',
    'mock' => false,
    'paymob' => [
        'api_key' => getenv('PAYMOB_API_KEY'),
        'integration_id' => 123,
        'iframe_id' => 456,
    ],
]);
```

## 5) استقبل النتيجة

بعد الدفع، البوابة تعيد العميل إلى `return_url`، وترسل Webhook إلى `callback_url`.
تحقق دائماً من الحالة عبر `verify()` أو الـ Webhook قبل تأكيد الطلب — لا تعتمد على `return_url` وحدها.
راجع [webhook.md](webhook.md).

## مثال كامل: متجر

```php
// 1) أنشئ الدفعة عند تأكيد الطلب
$payment = $pay->create($order->total, 'EGP', [
    'order_id' => $order->number,
    'customer' => ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone],
    'return_url' => 'https://mystore.com/thank-you?order=' . $order->number,
    'callback_url' => 'https://mystore.com/webhook.php?gateway=paymob',
]);
// 2) احفظ $payment->id مع الطلب، ثم وجّه العميل
header('Location: ' . $payment->redirectUrl);
```

مثال جاهز كامل في `php/examples/create-payment.php` و `node/examples/create-payment.js`.
صفحة عرض تفاعلية في `demo/index.html`.
