<?php
// اختبارات الاشتراكات v1.3 — PHP
// شغّل: php tests/test-v13.php
// يجب أن تطبع: 8/8 ناجحة
require __DIR__ . '/../src/Core.php';
require __DIR__ . '/../src/HttpClient.php';
require __DIR__ . '/../src/Gateways/PaymobGateway.php';
require __DIR__ . '/../src/Gateways/FawryGateway.php';
require __DIR__ . '/../src/Gateways/MoyasarGateway.php';
require __DIR__ . '/../src/Gateways/HyperpayGateway.php';
require __DIR__ . '/../src/Gateways/TapGateway.php';
require __DIR__ . '/../src/Gateways/PaytabsGateway.php';
require __DIR__ . '/../src/Gateways/StripeGateway.php';
require __DIR__ . '/../src/Gateways/MyfatoorahGateway.php';
require __DIR__ . '/../src/Gateways/CheckoutGateway.php';
require __DIR__ . '/../src/RoeiaPay.php';
require __DIR__ . '/../src/Services/SubscriptionManager.php';

use RoeiaPay\RoeiaPay;
use RoeiaPay\Services\SubscriptionManager;
use RoeiaPay\RoeiaPayException;

$passed = 0; $failed = 0;
function check(string $name, bool $ok): void
{
    global $passed, $failed;
    if ($ok) { $passed++; echo "✓ $name\n"; }
    else { $failed++; echo "✗ $name\n"; }
}
function expectThrow(string $name, callable $fn): void
{
    try { $fn(); check($name, false); }
    catch (RoeiaPayException $e) { check($name, true); }
}

$pay = new RoeiaPay(['gateway' => 'moyasar', 'mode' => 'sandbox', 'mock' => true]);
$subs = new SubscriptionManager($pay);

$sub = $subs->create('CUST-1', 99.00, 'SAR', 'monthly', ['order_id' => 'ORD-SUB-1']);
check('اشتراك: يُنشأ نشطاً شهرياً', $sub['status'] === 'active' && $sub['interval'] === 'monthly' && $sub['amount'] === 99.00);
check('اشتراك: البوابة moyasar', $sub['gateway'] === 'moyasar');
check('اشتراك: يُسترجع بالمعرف', $subs->get($sub['id'])['id'] === $sub['id']);
$payment = $subs->charge($sub['id']);
check('اشتراك: التحصيل ينشئ دفعة pending', $payment->status === 'pending' && $payment->currency === 'SAR');
check('اشتراك: عدّاد التحصيل يزيد', $subs->get($sub['id'])['charges'] === 1);
$cancelled = $subs->cancel($sub['id']);
check('اشتراك: الإلغاء يغيّر الحالة', $cancelled['status'] === 'cancelled');
expectThrow('اشتراك: تحصيل ملغى مرفوض', fn () => $subs->charge($sub['id']));
expectThrow('اشتراك: مبلغ صفر مرفوض', fn () => $subs->create('CUST-2', 0, 'SAR', 'monthly'));

echo "\n$passed/" . ($passed + $failed) . " ناجحة\n";
exit($failed === 0 ? 0 : 1);
