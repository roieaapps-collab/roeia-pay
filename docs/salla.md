# سلة (Salla) — دليل الإعداد

## 1) أنشئ تطبيقاً في سلة
- من لوحة تحكم سلة: التطبيقات → أنشئ تطبيقاً جديداً.
- خذ: **Client ID** و **Client Secret**.
- اربط التطبيق بمتجرك واعتمد الأذونات (المنتجات والطلبات).

## 2) شغّل
```php
use RoeiaPay\Services\SallaClient;

$salla = new SallaClient([
    'client_id' => getenv('SALLA_CLIENT_ID'),
    'client_secret' => getenv('SALLA_CLIENT_SECRET'),
], mock: false);
```

## 3) الاستخدام
```php
$store    = $salla->getStore();
$products = $salla->listProducts();
$order    = $salla->createOrder([
    'customer' => ['name' => 'سارة', 'email' => 's@example.com', 'phone' => '0500000000'],
    'items'    => [['product_id' => 1, 'quantity' => 2]],
    'total'    => 198, 'currency' => 'SAR',
]);

// بعد نجاح الدفع عبر رؤية باي:
$salla->markOrderPaid($order['id'], $payment->toArray());
```

## ملاحظات
- المصادقة OAuth2: `POST https://accounts.salla.sa/oauth2/token` ثم `https://api.salla.dev/admin/v2/...`.
- استخدام الـ API يحتاج تطبيقاً معتمداً من سلة وربطه بالمتجر.
- التوثيق الرسمي: https://docs.salla.dev/
