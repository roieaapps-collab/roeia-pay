# زد (Zid) — دليل الإعداد

## 1) أنشئ تطبيقاً في زد
- من لوحة تحكم زد: التطبيقات → أنشئ تطبيقاً جديداً.
- خذ: **Client ID** و **Client Secret**.
- اربط التطبيق بمتجرك واعتمد الأذونات (المنتجات والطلبات).

## 2) شغّل
```php
use RoeiaPay\Services\ZidClient;

$zid = new ZidClient([
    'client_id' => getenv('ZID_CLIENT_ID'),
    'client_secret' => getenv('ZID_CLIENT_SECRET'),
], mock: false);
```

## 3) الاستخدام
```php
$store    = $zid->getStore();              // بيانات المتجر
$products = $zid->listProducts();          // قائمة المنتجات
$order    = $zid->createOrder([
    'customer' => ['name' => 'أحمد', 'email' => 'a@example.com', 'phone' => '0500000000'],
    'items'    => [['product_id' => 1, 'quantity' => 2]],
    'total'    => 198, 'currency' => 'SAR',
]);

// بعد نجاح الدفع عبر رؤية باي:
$zid->markOrderPaid($order['id'], $payment->toArray());
```

## ملاحظات
- المصادقة OAuth2: `POST https://oauth.zid.sa/oauth/token` ثم `https://api.zid.sa/v1/...`.
- استخدام الـ API يحتاج تطبيقاً معتمداً من زد وربطه بالمتجر.
- في وضع Mock تُرجع بيانات تجريبية من غير اتصال حقيقي.
- التوثيق الرسمي: https://developers.zid.sa/
