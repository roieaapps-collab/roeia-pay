<?php
// اختبارات v1.5: روابط الدفع — PHP
// شغّل: php tests/test-v15.php
// يجب أن تطبع: 8/8 ناجحة
require __DIR__ . '/../src/Core.php';
require __DIR__ . '/../src/Services/PaymentLinkManager.php';

use RoeiaPay\Services\PaymentLinkManager;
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

$links = new PaymentLinkManager('https://demo.roeia.com/pay');
$link = $links->create(250.00, 'EGP', ['order_id' => 'ORD-1001', 'description' => 'طلب متجر']);
check('رابط: يُنشأ نشطاً برابط كامل', $link['status'] === 'active' && str_starts_with($link['url'], 'https://demo.roeia.com/pay/plink_'));
check('رابط: المبلغ والعملة صحيحان', $link['amount'] === 250.00 && $link['currency'] === 'EGP');
check('رابط: يُسترجع بالرمز', $links->resolve($link['token'])['order_id'] === 'ORD-1001');
$used = $links->markUsed($link['token'], 'paymob_mock_123');
check('رابط: بعد الاستخدام يصبح used', $used['status'] === 'used' && $used['uses'] === 1 && $used['payment_id'] === 'paymob_mock_123');
expectThrow('رابط: استخدام رابط مستخدم مرفوض', fn () => $links->resolve($link['token']));
$link2 = $links->create(99, 'SAR', ['max_uses' => 2]);
$links->markUsed($link2['token'], 'p1');
check('رابط: استخدامان مسموحان — الأول يبقيه نشطاً', $links->resolve($link2['token'])['status'] === 'active');
$cancelled = $links->cancel($link2['token']);
check('رابط: الإلغاء يغيّر الحالة', $cancelled['status'] === 'cancelled');
expectThrow('رابط: مبلغ صفر مرفوض', fn () => $links->create(0, 'EGP'));

echo "\n$passed/" . ($passed + $failed) . " ناجحة\n";
exit($failed === 0 ? 0 : 1);
