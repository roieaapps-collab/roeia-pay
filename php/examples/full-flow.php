<?php
// مثال كامل: دفع → فاتورة إلكترونية → إشعار واتساب — PHP (وضع Mock)
// شغّل: php examples/full-flow.php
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
require __DIR__ . '/../src/Services/EtaInvoicing.php';
require __DIR__ . '/../src/Services/WhatsAppNotifier.php';

use RoeiaPay\RoeiaPay;
use RoeiaPay\Services\EtaInvoicing;
use RoeiaPay\Services\WhatsAppNotifier;

// 1) الدفع
$pay = new RoeiaPay(['gateway' => 'paymob', 'mode' => 'sandbox', 'mock' => true]);
$payment = $pay->create(250.00, 'EGP', [
    'order_id' => 'ORD-1001',
    'customer' => ['name' => 'أحمد محمد', 'email' => 'ahmed@example.com', 'phone' => '01000000000'],
]);
echo "الدفع: {$payment->id} — {$payment->status}\n";

// 2) بعد التأكد من الدفع (verify)، أصدر فاتورة إلكترونية
$paid = $pay->verify($payment->id);
if ($paid->isPaid()) {
    $eta = new EtaInvoicing([], true);
    $invoice = EtaInvoicing::buildInvoice([
        'issuer' => ['name' => 'شركة رؤية', 'id' => '123456789', 'type' => 'B'],
        'receiver' => ['name' => 'أحمد محمد', 'id' => '01000000000', 'type' => 'P'],
        'lines' => [['description' => 'طلب متجر', 'quantity' => 1, 'unitPrice' => 250, 'itemCode' => 'EG-001']],
    ]);
    $sub = $eta->submitInvoice($invoice);
    echo "الفاتورة: {$sub['uuid']} — {$sub['status']}\n";

    // 3) أبلغ العميل واتساب
    $wa = new WhatsAppNotifier([], true);
    $msg = $wa->sendPaymentNotification('201000000000', 'ORD-1001', $payment->toArray());
    echo "واتساب: {$msg['message_id']} — {$msg['status']}\n";
}
