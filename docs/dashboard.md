# لوحة التحكم والإيميل والفواتير والـ Webhook — دليل الإعداد

## 1) لوحة التحكم الحقيقية
- افتح `dashboard/index.php` على سيرفر PHP.
- التخزين: SQLite إن توفّر (`dashboard/data/payments.db`)، وإلا ملف JSON تلقائياً.
- سجّل كل دفعة بعد إنشائها والتحقق منها:
```php
use RoeiaPay\Services\PaymentStore;

$store = new PaymentStore(__DIR__ . '/dashboard/data/payments.db');
$store->record($payment->toArray()); // بعد create() و verify()
```
- اللوحة تعرض: إجمالي المبيعات، عدد المدفوعات، المسترد، قيد الانتظار، مبيعات حسب البوابة، وفلترة حسب البوابة والحالة، وتصدير CSV من زر "تصدير CSV".

## 2) إشعارات الإيميل
```php
use RoeiaPay\Services\EmailNotifier;

$email = new EmailNotifier(['from' => 'noreply@your-store.com'], mock: false);
$email->sendPaymentEmail('customer@example.com', 'ORD-1001', $payment->toArray());
// أو عبر API بريد (Resend/SendGrid):
$email = new EmailNotifier(['api_key' => '...', 'api_url' => 'https://api.resend.com/emails', 'from' => 'noreply@your-store.com']);
```

## 3) فواتير PDF
```php
use RoeiaPay\Services\InvoiceGenerator;

$html = InvoiceGenerator::buildHtml($payment->toArray(), ['name' => 'شركة رؤية'], ['name' => 'أحمد محمد']);
// افتح الـ HTML في المتصفح ← طباعة ← حفظ كـ PDF
InvoiceGenerator::save($payment->toArray(), 'invoice-ORD-1001.html');
```

## 4) Webhook مع إعادة المحاولة
```php
use RoeiaPay\Services\WebhookDispatcher;

$wh = new WebhookDispatcher(mock: false);
$result = $wh->dispatchPaymentEvent('https://your-store.com/webhook', $payment->toArray());
// يرسل حتى 3 محاولات مع انتظار متزايد؛ ['status' => 'delivered' | 'failed', 'attempts' => N]
```

## ملاحظات
- في وضع Mock لا يُرسل إيميل ولا Webhook حقيقي — تُرجع نتائج تجريبية للمعاينة.
- فعّل SMTP في السيرفر إذا استخدمت `mail()` في PHP.
