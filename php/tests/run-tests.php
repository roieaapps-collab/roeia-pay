<?php
// اختبارات رؤية باي — PHP (من غير PHPUnit، تشغيل مباشر)
// شغّل: php tests/run-tests.php
// يجب أن تطبع: 34/34 ناجحة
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

use RoeiaPay\RoeiaPay;
use RoeiaPay\RoeiaPayException;

$passed = 0;
$failed = 0;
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

foreach (['paymob', 'fawry', 'moyasar', 'hyperpay', 'tap', 'paytabs', 'stripe', 'myfatoorah', 'checkout'] as $gw) {
    $pay = new RoeiaPay(['gateway' => $gw, 'mode' => 'sandbox', 'mock' => true]);
    $cur = match ($gw) { 'moyasar', 'hyperpay', 'tap', 'paytabs' => 'SAR', 'myfatoorah' => 'KWD', 'stripe', 'checkout' => 'USD', default => 'EGP' };
    $p = $pay->create(100.00, $cur, ['order_id' => 'ORD-TEST-' . $gw]);
    check("$gw: إنشاء دفعة pending", $p->isPending() && $p->redirectUrl !== null && $p->gateway === $gw);
    check("$gw: التحقق يرجع paid في Mock", $pay->verify($p->id)->isPaid());
    check("$gw: الاسترداد يرجع refunded", $pay->refund($p->id, 50)->status === 'refunded');
}

$pay = new RoeiaPay(['gateway' => 'paymob', 'mode' => 'sandbox', 'mock' => true]);
check('تبديل البوابة بنفس الكائن', $pay->useGateway('fawry')->gatewayName() === 'fawry');
check('وضع Mock مفعّل', $pay->isMock() === true);
expectThrow('مبلغ صفر مرفوض', fn () => $pay->create(0, 'EGP'));
expectThrow('مبلغ سالب مرفوض', fn () => $pay->create(-5, 'EGP'));
expectThrow('عملة غير مدعومة مرفوضة', fn () => $pay->create(10, 'EUR'));
expectThrow('بوابة غير مدعومة مرفوضة', fn () => new RoeiaPay(['gateway' => 'unknown_gateway', 'mock' => true]));
expectThrow('رقم دفع فارغ مرفوض', fn () => $pay->verify(''));

echo "\n$passed/" . ($passed + $failed) . " ناجحة\n";
exit($failed === 0 ? 0 : 1);
