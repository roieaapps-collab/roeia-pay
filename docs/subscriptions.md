# الاشتراكات المتكررة — دليل الإعداد

## الاستخدام
```php
use RoeiaPay\RoeiaPay;
use RoeiaPay\Services\SubscriptionManager;

$pay = new RoeiaPay(['gateway' => 'moyasar', 'mode' => 'sandbox', 'mock' => true]);
$subs = new SubscriptionManager($pay);

// إنشاء اشتراك شهري 99 ريال
$sub = $subs->create('CUST-1', 99.00, 'SAR', 'monthly', ['order_id' => 'ORD-SUB-1']);
// أو سنوي:
$sub = $subs->create('CUST-2', 999.00, 'SAR', 'yearly');

// تحصيل دورة الآن
$payment = $subs->charge($sub['id']);

// إلغاء
$subs->cancel($sub['id']);

// قائمة النشطين
$subs->list('active');
```

## التحصيل التلقائي (Cron)
في الإنتاج، احفظ الاشتراكات في قاعدة بياناتك، وشغّل مهمة مجدولة كل يوم:

```php
// cron.php — يُشغَّل يومياً
$due = $subs->chargeDue(); // يحصّل كل اشتراك مستحق الآن
```

## البطاقات المحفوظة (الحي)
- **Moyasar / HyperPay / Tap** تدعم خصم الدورات التالية من البطاقة المحفوظة برمزها (card token) من أول دفعة.
- مرّر `'card_token'` في خيارات `create()` عند إنشاء الاشتراك.
- في وضع Mock لا يُخصم شيء حقيقي — التحصيل ينشئ دفعة تجريبية `pending`.
- راجع توثيق كل بوابة لتفعيل حفظ البطاقات في حساب التاجر.
