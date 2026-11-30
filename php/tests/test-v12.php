<?php
// اختبارات خدمات v1.2 — PHP
// شغّل: php tests/test-v12.php
// يجب أن تطبع: 12/12 ناجحة
require __DIR__ . '/../src/Core.php';
require __DIR__ . '/../src/HttpClient.php';
require __DIR__ . '/../src/Services/EtaInvoicing.php';
require __DIR__ . '/../src/Services/ZidClient.php';
require __DIR__ . '/../src/Services/WhatsAppNotifier.php';

use RoeiaPay\Services\EtaInvoicing;
use RoeiaPay\Services\ZidClient;
use RoeiaPay\Services\WhatsAppNotifier;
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

// ETA: بناء فاتورة والتحقق من الحسابات (100 × 2 = 200 صافي + 28 ضريبة 14% = 228)
$inv = EtaInvoicing::buildInvoice([
    'issuer' => ['name' => 'شركة رؤية', 'id' => '123456789', 'type' => 'B'],
    'receiver' => ['name' => 'أحمد محمد', 'id' => '01000000000', 'type' => 'P'],
    'lines' => [['description' => 'منتج تجريبي', 'quantity' => 2, 'unitPrice' => 100, 'itemCode' => 'EG-001']],
]);
check('ETA: صافي الفاتورة 200', abs($inv['netAmount'] - 200) < 0.01);
check('ETA: إجمالي الفاتورة 228', abs($inv['totalAmount'] - 228) < 0.01);
check('ETA: نوع المستند I', $inv['documentType'] === 'I');
$eta = new EtaInvoicing([], true);
$sub = $eta->submitInvoice($inv);
check('ETA: إرسال تجريبي يرجع uuid وحالة Submitted', str_starts_with($sub['uuid'], 'eta_mock_') && $sub['status'] === 'Submitted');
check('ETA: حالة المستند Valid في Mock', $eta->getDocumentStatus($sub['uuid'])['status'] === 'Valid');
expectThrow('ETA: فاتورة بلا سطور مرفوضة', fn () => EtaInvoicing::buildInvoice(['issuer' => ['name' => 'x'], 'receiver' => ['name' => 'y'], 'lines' => []]));

// Zid
$zid = new ZidClient([], true);
check('Zid: بيانات المتجر التجريبي', $zid->getStore()['currency'] === 'SAR');
check('Zid: قائمة منتجات فيها منتجان', count($zid->listProducts()['products']) === 2);
$order = $zid->createOrder(['customer' => ['name' => 'أحمد'], 'items' => [['product_id' => 1, 'quantity' => 1]], 'total' => 99, 'currency' => 'SAR']);
check('Zid: إنشاء طلب تجريبي', str_starts_with($order['id'], 'zid_mock_'));
check('Zid: تسجيل دفع على الطلب', $zid->markOrderPaid($order['id'], ['id' => 'paymob_1', 'gateway' => 'paymob', 'amount' => 99, 'currency' => 'SAR'])['status'] === 'paid');
expectThrow('Zid: طلب بلا items مرفوض', fn () => $zid->createOrder(['customer' => ['name' => 'أحمد']]));

// WhatsApp
$wa = new WhatsAppNotifier([], true);
$msg = $wa->sendPaymentNotification('201000000000', 'ORD-1001', ['id' => 'paymob_1', 'amount' => 250, 'currency' => 'EGP']);
check('WhatsApp: إشعار دفع تجريبي', str_starts_with($msg['message_id'], 'wamid_mock_') && $msg['status'] === 'sent');

echo "\n$passed/" . ($passed + $failed) . " ناجحة\n";
exit($failed === 0 ? 0 : 1);
