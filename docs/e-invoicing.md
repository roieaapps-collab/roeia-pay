# الفاتورة الإلكترونية المصرية — دليل الإعداد

## 1) افتح حساباً على منظومة ETA
- سجّل شركتك في https://www.eta.gov.eg/ (بوابة الفاتورة الإلكترونية).
- خذ: **Client ID** و **Client Secret** من لوحة تحكم ETA.
- البيئة التجريبية (Preprod): `https://api.preprod.invoicing.eta.gov.eg`
- البيئة الحية: `https://api.invoicing.eta.gov.eg`

## 2) شغّل
```php
use RoeiaPay\Services\EtaInvoicing;

$eta = new EtaInvoicing([
    'client_id' => getenv('ETA_CLIENT_ID'),
    'client_secret' => getenv('ETA_CLIENT_SECRET'),
], mock: false, mode: 'sandbox'); // mode: sandbox = Preprod, live = الإنتاج
```

## 3) أنشئ فاتورة وأرسلها
```php
$invoice = EtaInvoicing::buildInvoice([
    'issuer'   => ['name' => 'شركة رؤية', 'id' => '123456789', 'type' => 'B'],
    'receiver' => ['name' => 'أحمد محمد', 'id' => '01000000000', 'type' => 'P'],
    'lines'    => [['description' => 'منتج', 'quantity' => 2, 'unitPrice' => 100, 'itemCode' => 'EG-001']],
    // 'taxRate' => 14, // افتراضي 14%
]);
$result = $eta->submitInvoice($invoice); // ['uuid' => '...', 'status' => 'Submitted']
$status = $eta->getDocumentStatus($result['uuid']);
```

## ملاحظات مهمة
- `buildInvoice()` يتحقق من الحقول ويحسب الصافي والضريبة (14% افتراضياً) والإجمالي — مثال: 2 × 100 = 200 صافي + 28 ضريبة = 228 إجمالي.
- الإرسال الحقيقي يحتاج **توقيعاً إلكترونياً** بشهادة مسجلة في ETA. هذه المكتبة تبني المستند وترسله؛ التوقيع يتم عبر خدمة التوقيع الخاصة بك قبل الإرسال في الإنتاج.
- لا ترسل فواتير حقيقية من وضع Mock — الوضع التجريبي يرجع uuid وهمياً.
- التوثيق الرسمي: https://sdk.invoicing.eta.gov.eg/
