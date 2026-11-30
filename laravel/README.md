# رؤية باي للارافيل

تثبيت بخطوة واحدة:

```bash
composer require roeia/roeia-pay-laravel
php artisan vendor:publish --tag=roeia-pay-config
```

ثم ضع مفاتيحك في `.env`:

```env
ROEIA_PAY_GATEWAY=paymob
ROEIA_PAY_MODE=sandbox
ROEIA_PAY_MOCK=true
PAYMOB_API_KEY=...
PAYMOB_INTEGRATION_ID=...
```

## الاستخدام

```php
use Roeia\Pay\Facades\RoeiaPay;

// إنشاء دفعة
$payment = RoeiaPay::create(250.00, 'EGP', ['order_id' => 'ORD-1001']);
return redirect($payment->redirectUrl);

// التحقق بعد عودة العميل
$payment = RoeiaPay::verify($request->input('payment_id'));
if ($payment->isPaid()) {
    // أكّد الطلب
}

// استرداد
RoeiaPay::refund($payment->id, 250.00);

// تغيير البوابة
RoeiaPay::useGateway('moyasar')->create(99, 'SAR', ['order_id' => 'ORD-2002']);
```

## حقن الاعتمادية

```php
public function checkout(RoeiaPay $pay)
{
    return $pay->create(250, 'EGP', ['order_id' => 'ORD-1001']);
}
```
