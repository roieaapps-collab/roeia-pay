<?php
// اختبارات v1.4: سلة + تقسيط — PHP
// شغّل: php tests/test-v14.php
// يجب أن تطبع: 10/10 ناجحة
require __DIR__ . '/../src/Core.php';
require __DIR__ . '/../src/HttpClient.php';
require __DIR__ . '/../src/Services/SallaClient.php';
require __DIR__ . '/../src/Services/InstallmentPlan.php';

use RoeiaPay\Services\SallaClient;
use RoeiaPay\Services\InstallmentPlan;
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

$salla = new SallaClient([], true);
check('Salla: بيانات المتجر التجريبي', $salla->getStore()['domain'] === 'demo.salla.sa');
check('Salla: قائمة منتجات فيها منتجان', count($salla->listProducts()['products']) === 2);
$order = $salla->createOrder(['customer' => ['name' => 'سارة'], 'items' => [['product_id' => 1, 'quantity' => 1]], 'total' => 99, 'currency' => 'SAR']);
check('Salla: إنشاء طلب تجريبي', str_starts_with($order['id'], 'salla_mock_'));
check('Salla: تسجيل دفع على الطلب', $salla->markOrderPaid($order['id'], ['id' => 'moyasar_1', 'gateway' => 'moyasar'])['status'] === 'paid');

// تقسيط: 1200 جنيه على 12 شهراً بدون فوائد = 100/شهر
$plan = InstallmentPlan::calculate(1200, 12, 'valu', 0);
check('تقسيط: قسط شهري 100 بدون فوائد', abs($plan['monthly_amount'] - 100) < 0.01 && abs($plan['total_amount'] - 1200) < 0.01);
// 1200 على 12 شهراً بفائدة 10% سنوية: فائدة 120، إجمالي 1320، قسط 110
$plan2 = InstallmentPlan::calculate(1200, 12, 'contact', 10);
check('تقسيط: قسط 110 بفائدة 10%', abs($plan2['monthly_amount'] - 110) < 0.01 && abs($plan2['total_interest'] - 120) < 0.01);
check('تقسيط: خطط ڤاليو 5 خطط', count(InstallmentPlan::plansFor(1200, 'valu')) === 5);
check('تقسيط: تابي 4 أشهر فقط', InstallmentPlan::calculate(1000, 4, 'tabby')['months'] === 4);
expectThrow('تقسيط: شركة غير مدعومة مرفوضة', fn () => InstallmentPlan::calculate(1000, 12, 'unknown'));
expectThrow('تقسيط: أشهر غير مدعومة مرفوضة', fn () => InstallmentPlan::calculate(1000, 5, 'valu'));

echo "\n$passed/" . ($passed + $failed) . " ناجحة\n";
exit($failed === 0 ? 0 : 1);
