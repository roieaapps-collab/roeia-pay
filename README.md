# رؤية باي — Roeia Pay

<div dir="rtl">

**واجهة دفع موحدة بالعربي. سطر واحد يبدّل البوابة، من غير ما تعيد كتابة الكود.**

[![Version](https://img.shields.io/badge/version-1.7.0-green)](https://github.com/roieaapps-collab/roeia-pay/releases)
[![PHP](https://img.shields.io/badge/PHP-8.1%2B-777BB4)](https://www.php.net/)
[![Node](https://img.shields.io/badge/Node.js-18%2B-339933)](https://nodejs.org/)
[![Tests](https://img.shields.io/badge/tests-25%2F25%20PHP%20•%2025%2F25%20Node-brightgreen)](#الاختبارات)
[![License](https://img.shields.io/badge/license-MIT-blue)](LICENSE)

> **9 بوابات دفع** + الفاتورة الإلكترونية المصرية + زد + سلة + واتساب + تقسيط + روابط دفع + اشتراكات — بواجهة واحدة في PHP و Node.js و Flutter و React Native، وتوثيق عربي كامل.

</div>

---

## لماذا رؤية باي؟

| قبل رؤية باي | مع رؤية باي |
|---|---|
| أسبوع تقرأ توثيق كل بوابة لوحدها | 10 دقايق وتركّب الدفع |
| كود مختلف لكل بوابة | كود واحد لكل البوابات |
| التوقيع وتحويل العملة عليك | المكتبة تحسبها تلقائياً |
| التوثيق بالإنجليزي | توثيق عربي كامل وأمثلة جاهزة |

## البداية السريعة

### PHP

```php
use RoeiaPay\RoeiaPay;

$pay = new RoeiaPay([
    'gateway' => 'paymob',   // paymob | fawry | moyasar
    'mode'    => 'sandbox',
    'mock'    => true,       // جرّب من غير مفاتيح
]);

$payment = $pay->create(250.00, 'EGP', [
    'order_id' => 'ORD-1001',
    'customer' => ['name' => 'أحمد', 'email' => 'a@example.com', 'phone' => '01000000000'],
    'return_url' => 'https://mystore.com/thank-you',
]);

header('Location: ' . $payment->redirectUrl);
```

### Node.js

```js
const { RoeiaPay } = require('roeia-pay');

const pay = new RoeiaPay({ gateway: 'moyasar', mode: 'sandbox', mock: true });
const payment = await pay.create(99, 'SAR', { order_id: 'ORD-1002' });
console.log(payment.redirectUrl);
```

## التثبيت

```bash
# PHP (Composer)
composer require roeia/roeia-pay

# Node.js (npm)
npm install roeia-pay
```

> بدون Composer/npm؟ انسخ مجلد `php/src` أو `node/src` في مشروعك — لا مكتبات خارجية مطلوبة.

## الواجهة الموحدة

نفس الدوال في PHP و Node بالضبط:

| العملية | PHP | Node.js |
|---|---|---|
| إنشاء دفعة | `$pay->create(250, 'EGP', $opts)` | `await pay.create(250, 'EGP', opts)` |
| التحقق من دفعة | `$pay->verify($id)` | `await pay.verify(id)` |
| استرداد | `$pay->refund($id, 100)` | `await pay.refund(id, 100)` |
| تبديل البوابة | `$pay->useGateway('fawry')` | `pay.useGateway('fawry')` |
| تحقق Webhook | `$pay->verifyWebhook($payload, $sig)` | `pay.verifyWebhook(payload, sig)` |

### نتيجة الدفع — نفس الشكل دائماً

```json
{
  "id": "paymob_mock_952d1e02ea7c",
  "gateway": "paymob",
  "amount": 250,
  "currency": "EGP",
  "status": "pending",
  "redirect_url": "https://accept.paymob.com/...",
  "order_id": "ORD-1001"
}
```

الحالات: `pending` (بانتظار الدفع) • `paid` (تم الدفع) • `failed` (فشل) • `refunded` (تم الاسترداد).

## الإعداد بالمفاتيح الحقيقية

ضع المفاتيح في متغيرات بيئة — **لا تكتبها في الكود أبداً**:

```php
$pay = new RoeiaPay([
    'gateway' => 'paymob',
    'mode' => 'sandbox', // أو 'live'
    'mock' => false,
    'paymob'  => ['api_key' => getenv('PAYMOB_API_KEY'), 'integration_id' => 123, 'iframe_id' => 456, 'hmac_secret' => getenv('PAYMOB_HMAC')],
    'fawry'   => ['merchant_code' => getenv('FAWRY_MERCHANT'), 'security_key' => getenv('FAWRY_KEY')],
    'moyasar' => ['secret_key' => getenv('MOYASAR_SECRET'), 'publishable_key' => getenv('MOYASAR_PUBLIC')],
]);
```

كيف تحصل على المفاتيح؟ راجع [docs/](docs/) — لكل بوابة دليل إعداد بالخطوات والروابط.

## الاختبارات

```bash
php php/tests/run-tests.php   # 25/25 ناجحة
node node/tests/test.js       # 25/25 ناجحة
```

## الملفات

```
roeia-pay/
├── README.md
├── LICENSE
├── CHANGELOG.md
├── php/
│   ├── composer.json
│   ├── src/RoeiaPay.php          # العميل الموحد
│   ├── src/Core.php              # Payment + GatewayInterface
│   ├── src/HttpClient.php        # cURL من غير مكتبات خارجية
│   ├── src/Gateways/             # Paymob / Fawry / Moyasar
│   ├── examples/create-payment.php
│   ├── examples/webhook.php
│   └── tests/run-tests.php
├── node/
│   ├── package.json
│   ├── src/index.js              # نفس الواجهة — كل البوابات
│   ├── examples/create-payment.js
│   └── tests/test.js
├── demo/
│   └── index.html                # صفحة عرض تجريبية تفاعلية
├── php/src/Services/         # EtaInvoicing / ZidClient / WhatsAppNotifier
├── node/src/services.js      # نفس الخدمات في Node
└── docs/
    ├── getting-started.md
    ├── api-reference.md
    ├── webhook.md
    ├── errors.md
    ├── paymob.md
    ├── fawry.md
    ├── moyasar.md
    ├── hyperpay.md
    ├── tap.md
    ├── paytabs.md
    ├── e-invoicing.md
    ├── zid.md
    └── whatsapp.md
```

## ملاحظات مهمة

- **لا فلوس حقيقية** في الوضع الافتراضي: Mock/Sandbox.
- Paymob: الحالة الحقيقية تأتي من الـ Callback/Webhook، وليس من استعلام مباشر — راجع [docs/paymob.md](docs/paymob.md).
- Moyasar: المبلغ يُرسل بالهللة (SAR × 100) — المكتبة تحوّل تلقائياً.
- Fawry: التوقيع SHA256 — المكتبة تحسبه تلقائياً.

## ما الجديد في v1.7.0

- **SDK للموبايل — Flutter:** حزمة `flutter/roeia_pay/` — نفس الواجهة الموحدة، 9 بوابات، Apple Pay / STC Pay / mada، واختبارات `flutter test`.
- **SDK للموبايل — React Native:** حزمة `react-native/roeia-pay/` — نفس الواجهة مع TypeScript، **16/16 اختباراً ناجحاً** في وضع Mock.
- تنبيه أمان: مفاتيح الـ Secret لا توضع في التطبيق — الدفعة تُنشأ من السيرفر.

## ما الجديد في v1.6.0

- **لوحة تحكم حقيقية:** `dashboard/index.php` — مخزن مدفوعات (SQLite أو JSON)، إجماليات، مبيعات حسب البوابة، فلترة، تصدير CSV.
- **إشعارات إيميل:** تأكيد الدفع عبر `mail()` أو API بريد (Resend/SendGrid).
- **فواتير PDF:** مولّد فواتير HTML عربية جاهزة للطباعة كـ PDF.
- **Webhook مع إعادة المحاولة:** حتى 3 محاولات مع انتظار متزايد.
- اختبارات v1.6: 10/10 ناجحة في PHP و 10/10 في Node.

## ما الجديد في v1.5.0

- **روابط دفع:** رابط جاهز يُرسل للعميل واتساب من غير كود — برمز عشوائي وتاريخ انتهاء وعدد استخدامات.
- **صفحة دفع جاهزة:** `demo/checkout.html` — عربية، اختيار البوابة، نموذج بطاقة، وتأكيد نجاح.
- اختبارات روابط الدفع: 8/8 ناجحة في PHP و 8/8 في Node.

## ما الجديد في v1.4.0

- بوابات جديدة: **Stripe** و **MyFatoorah** و **Checkout.com** — الإجمالي 9 بوابات بنفس الواجهة.
- **سلة (Salla):** بيانات المتجر والمنتجات وإنشاء طلب وتسجيل الدفع عليه.
- **التقسيط:** ڤاليو وكونتكت وسهولة وتابي وتمارا — حساب القسط الشهري والإجمالي والفوائد.
- عملات جديدة: KWD و AED و QAR و BHD.
- الاختبارات: 34/34 بوابات + 10/10 سلة وتقسيط، في PHP و Node.

## ما الجديد في v1.3.0

- **اشتراكات متكررة:** إنشاء اشتراك شهري/سنوي وتحصيل دوراته وإلغاؤه — `SubscriptionManager` في PHP و Node.
- **باكدج Laravel:** `laravel/` — ServiceProvider + Facade + ملف إعدادات جاهز، تثبيت بخطوة واحدة.
- **بلجن WooCommerce:** `woocommerce/roeia-pay/` — بوابة دفع كاملة في ووكومرس مع استرداد.
- **لوحة متابعة:** `demo/dashboard.html` — مبيعات واستردادات وتقارير حسب البوابة مع فلترة.
- الاختبارات: 25/25 بوابات + 12/12 خدمات v1.2 + 8/8 اشتراكات، في PHP و Node.

## ما الجديد في v1.2.0

- **الفاتورة الإلكترونية المصرية (ETA):** بناء فاتورة والتحقق من حساباتها وإرسالها — `php/src/Services/EtaInvoicing.php`.
- **زد (Zid):** بيانات المتجر والمنتجات وإنشاء طلب وتسجيل الدفع عليه.
- **واتساب:** إشعار دفع جاهز وقوالب مخصصة عبر WhatsApp Business Cloud API.
- مثال كامل: دفع → فاتورة → واتساب في `php/examples/full-flow.php`.
- الاختبارات: 25/25 بوابات + 12/12 خدمات، في PHP و Node.

## ما الجديد في v1.1.0

- بوابات جديدة: **HyperPay** و **Tap** و **PayTabs** — نفس الواجهة الموحدة.
- **Apple Pay / STC Pay / mada** عبر Moyasar و HyperPay (`payment_method`).
- الاختبارات: 25/25 في PHP و 25/25 في Node.

## خارطة الطريق

- كل التطويرات المخططة لـ v1.1–v1.7 أصبحت مبنية: 9 بوابات، الفاتورة المصرية، زد وسلة، واتساب وإيميل، تقسيط، روابط دفع، اشتراكات، Laravel و WooCommerce، لوحة تحكم حقيقية، و SDK للموبايل.
- **v1.2:** أداة تحويل Figma لكود RTL (مشروع شقيق ضمن Roeia Dev Tools)

## المساهمة

مرحب بأي مساهمة! راجع [CONTRIBUTING.md](CONTRIBUTING.md).

## الترخيص

MIT — راجع [LICENSE](LICENSE).

---

<div dir="rtl">

صُنع بحب في مصر 🇪🇬 — **Roeia Dev Tools**

</div>
