# روابط الدفع وصفحة الدفع الجاهزة — دليل الإعداد

## 1) أنشئ رابط دفع
```php
use RoeiaPay\Services\PaymentLinkManager;

$links = new PaymentLinkManager('https://your-store.com/pay');
$link = $links->create(250.00, 'EGP', [
    'order_id' => 'ORD-1001',
    'description' => 'طلب متجر',
    'gateway' => 'paymob',
    'expires_in_hours' => 24, // افتراضي 24 ساعة
    'max_uses' => 1,           // افتراضي استخدام واحد
]);
echo $link['url']; // https://your-store.com/pay/plink_abc123...
// أرسل الرابط للعميل واتساب أو إيميل
```

## 2) صفحة الدفع الجاهزة
- افتح `demo/checkout.html` — صفحة دفع عربية جاهزة باختيار البوابة ونموذج بطاقة.
- تقبل معاملات في الرابط: `checkout.html?amount=250&currency=EGP&order=ORD-1001&desc=طلب متجر&gateway=paymob`
- في مشروعك الحقيقي: وجّه الرابط `https://your-store.com/pay/{token}` إلى هذه الصفحة، واجلب بيانات الرابط بـ `resolve($token)`، ثم بعد الدفع سجّل الاستخدام بـ `markUsed($token, $paymentId)`.

## 3) دورة العمل الكاملة
```php
// عند فتح الرابط:
$link = $links->resolve($token); // يرفض المنتهي أو المستخدم أو الملغى
// اعرض صفحة الدفع بالمبلغ والعملة
// بعد نجاح الدفع عبر رؤية باي:
$links->markUsed($token, $payment->id);
```

## ملاحظات
- الرمز عشوائي لا يمكن تخمينه (24 حرفاً).
- في الإنتاج احفظ الروابط في قاعدة بياناتك — هذه الفئة تحفظها في الذاكرة للتجربة.
- صفحة الدفع التجريبية لا ترسل بيانات بطاقة حقيقية ولا تخصم أي مبلغ.
