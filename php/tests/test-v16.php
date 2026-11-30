<?php
// اختبارات v1.6: مخزن + إيميل + فاتورة + Webhook — PHP
// شغّل: php tests/test-v16.php
// يجب أن تطبع: 10/10 ناجحة
require __DIR__ . '/../src/Core.php';
require __DIR__ . '/../src/HttpClient.php';
require __DIR__ . '/../src/Services/PaymentStore.php';
require __DIR__ . '/../src/Services/EmailNotifier.php';
require __DIR__ . '/../src/Services/InvoiceGenerator.php';
require __DIR__ . '/../src/Services/WebhookDispatcher.php';

use RoeiaPay\Services\PaymentStore;
use RoeiaPay\Services\EmailNotifier;
use RoeiaPay\Services\InvoiceGenerator;
use RoeiaPay\Services\WebhookDispatcher;

$passed = 0; $failed = 0;
function check(string $name, bool $ok): void
{
    global $passed, $failed;
    if ($ok) { $passed++; echo "✓ $name\n"; }
    else { $failed++; echo "✗ $name\n"; }
}

$db = sys_get_temp_dir() . '/roeia-pay-test-' . getmypid() . '.db';
@unlink($db);
$store = new PaymentStore($db);
$store->record(['id' => 'paymob_1', 'gateway' => 'paymob', 'order_id' => 'ORD-1', 'amount' => 250, 'currency' => 'EGP', 'status' => 'paid']);
$store->record(['id' => 'moyasar_2', 'gateway' => 'moyasar', 'order_id' => 'ORD-2', 'amount' => 99, 'currency' => 'SAR', 'status' => 'paid']);
$store->record(['id' => 'tap_3', 'gateway' => 'tap', 'order_id' => 'ORD-3', 'amount' => 120, 'currency' => 'SAR', 'status' => 'refunded']);
check('مخزن: يسجّل ويسترجع 3 مدفوعات', count($store->list()) === 3);
check('مخزن: فلترة حسب البوابة', count($store->list('paymob')) === 1);
$totals = $store->totals();
check('مخزن: إجمالي المدفوع 349 وعدد 2', abs($totals['paid_total'] - 349) < 0.01 && $totals['paid_count'] === 2);
check('مخزن: المسترد 120', abs($totals['refunded_total'] - 120) < 0.01);
check('مخزن: مبيعات حسب البوابة', $store->salesByGateway()['paymob']['total'] === 250.0);
check('مخزن: تصدير CSV فيه 3 صفوف', substr_count($store->exportCsv(), "\n") === 4);

$email = new EmailNotifier([], true);
$sent = $email->sendPaymentEmail('a@example.com', 'ORD-1', ['id' => 'paymob_1', 'amount' => 250, 'currency' => 'EGP', 'gateway' => 'paymob']);
check('إيميل: رسالة تأكيد فيها المبلغ والطلب', str_contains($sent['body'], '250.00 EGP') && str_contains($sent['subject'], 'ORD-1'));

$html = InvoiceGenerator::buildHtml(['id' => 'paymob_1', 'order_id' => 'ORD-1', 'amount' => 250, 'currency' => 'EGP', 'gateway' => 'paymob'], ['name' => 'شركة رؤية'], ['name' => 'أحمد']);
check('فاتورة: HTML فيه المبلغ والطلب', str_contains($html, '250.00 EGP') && str_contains($html, 'ORD-1'));

$wh = new WebhookDispatcher(true);
$ok = $wh->dispatchPaymentEvent('https://example.com/webhook', ['id' => 'paymob_1', 'status' => 'paid']);
check('Webhook: إرسال ناجح من أول محاولة', $ok['status'] === 'delivered' && $ok['attempts'] === 1);
$fail = $wh->dispatchPaymentEvent('https://example.com/fail-webhook', ['id' => 'paymob_1', 'status' => 'paid']);
check('Webhook: فشل بعد 3 محاولات', $fail['status'] === 'failed' && $fail['attempts'] === 3);

@unlink($db);
echo "\n$passed/" . ($passed + $failed) . " ناجحة\n";
exit($failed === 0 ? 0 : 1);
