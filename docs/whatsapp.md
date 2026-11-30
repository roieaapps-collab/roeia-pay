# واتساب — دليل الإعداد

## 1) جهّز WhatsApp Business
- من Meta Developers: أنشئ تطبيقاً وأضف منتج WhatsApp.
- خذ: **Phone Number ID** و **Access Token** (من قسم API Setup).
- أنشئ قالباً (Template) واعتمده من Meta، مثال: `payment_confirmation` بنص:
  "تم استلام دفعتك لطلب رقم {{1}} بمبلغ {{2}} — رقم الدفع {{3}}"

## 2) شغّل
```php
use RoeiaPay\Services\WhatsAppNotifier;

$wa = new WhatsAppNotifier([
    'access_token' => getenv('WA_ACCESS_TOKEN'),
    'phone_number_id' => getenv('WA_PHONE_NUMBER_ID'),
], mock: false);
```

## 3) الاستخدام
```php
// إشعار جاهز بعد الدفع:
$wa->sendPaymentNotification('201000000000', 'ORD-1001', $payment->toArray());

// أو قالب مخصص:
$wa->sendTemplate('201000000000', 'order_shipped', ['ORD-1001', 'شركة الشحن']);
```

## ملاحظات مهمة
- الرقم بالصيغة الدولية من غير `+`، مثال: `201000000000` لمصر، `966500000000` للسعودية.
- أول رسالة لعميل جديد يجب أن تكون **قالباً معتمداً** — لا رسالة حرة.
- الإرسال الحي يحتاج رقم واتساب أعمال مفعّل وقالب معتمد؛ في وضع Mock لا يُرسل شيء.
- التوثيق الرسمي: https://developers.facebook.com/docs/whatsapp/cloud-api/
