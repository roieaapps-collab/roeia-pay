# الـ Webhook — استقبال إشعارات الدفع

الـ Webhook هو الطريقة الصحيحة لتأكيد الدفع. لا تعتمد على `return_url` وحدها — العميل قد يغلق المتصفح قبل العودة.

## الخطوات

1. في لوحة تحكم البوابة، سجّل رابط الـ Webhook، مثال: `https://mystore.com/webhook.php?gateway=paymob`
2. عند وصول إشعار، تحقق من التوقيع أولاً، ثم حدّث حالة الطلب.
3. أرجع `200 OK` بسرعة.

## مثال PHP كامل

```php
<?php
require __DIR__ . '/../src/Core.php';
require __DIR__ . '/../src/HttpClient.php';
require __DIR__ . '/../src/Gateways/PaymobGateway.php';
require __DIR__ . '/../src/Gateways/FawryGateway.php';
require __DIR__ . '/../src/Gateways/MoyasarGateway.php';
require __DIR__ . '/../src/RoeiaPay.php';

use RoeiaPay\RoeiaPay;

$payload = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
$signature = $_SERVER['HTTP_X_SIGNATURE'] ?? $_GET['hmac'] ?? null;

$pay = new RoeiaPay([
    'gateway' => $_GET['gateway'] ?? 'paymob',
    'mode' => 'sandbox',
    'paymob' => ['hmac_secret' => getenv('PAYMOB_HMAC_SECRET')],
    'fawry' => ['security_key' => getenv('FAWRY_KEY')],
]);

if (!$pay->verifyWebhook($payload, $signature)) {
    http_response_code(400);
    echo 'توقيع غير صحيح';
    exit;
}

// التوقيع صحيح — حدّث طلبك هنا حسب $payload
// مثال: $orderId = $payload['merchantRefNumber'] ?? $payload['metadata']['order_id'] ?? null;

http_response_code(200);
echo 'OK';
```

ملف جاهز: `php/examples/webhook.php`.

## مثال Node.js (Express)

```js
const express = require('express');
const { RoeiaPay } = require('roeia-pay');
const app = express();
app.use(express.json());

app.post('/webhook', (req, res) => {
  const pay = new RoeiaPay({
    gateway: req.query.gateway || 'paymob',
    paymob: { hmac_secret: process.env.PAYMOB_HMAC_SECRET },
  });
  const signature = req.headers['x-signature'] || req.query.hmac;
  if (!pay.verifyWebhook(req.body, signature)) return res.status(400).send('توقيع غير صحيح');
  // حدّث طلبك هنا
  res.send('OK');
});
```

## ملاحظات لكل بوابة

| البوابة | التوقيع | ملاحظة |
|---|---|---|
| Paymob | HMAC-SHA512 | يحتاج `hmac_secret` من إعدادات الـ Integration |
| Fawry | SHA256 | يُحسب من حقول الإشعار + `security_key` |
| Moyasar | أساسي | تحقق من `type` و `id` والتوقيع |

> عالج الإشعار المكرر: البوابة قد ترسل نفس الإشعار مرتين. تحقق من `payment_id` قبل تحديث الطلب، ولا تؤكد الطلب مرتين.
