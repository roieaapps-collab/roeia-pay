<?php
// مثال: إنشاء دفعة — PHP
// شغّل: php examples/create-payment.php
// ملاحظة: هذا المثال في وضع Mock (محاكاة) — لا فلوس حقيقية ولا مفاتيح.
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

$pay = new RoeiaPay([
    'gateway' => 'paymob',
    'mode' => 'sandbox',
    'mock' => true,
]);

$payment = $pay->create(250.00, 'EGP', [
    'order_id' => 'ORD-1001',
    'description' => 'طلب متجر تجريبي',
    'customer' => ['name' => 'أحمد محمد', 'email' => 'ahmed@example.com', 'phone' => '01000000000'],
    'return_url' => 'https://mystore.com/thank-you',
]);

echo "البوابة: " . $pay->gatewayName() . PHP_EOL;
echo "رقم الدفع: " . $payment->id . PHP_EOL;
echo "الحالة: " . $payment->status . PHP_EOL;
echo "رابط الدفع: " . $payment->redirectUrl . PHP_EOL;
echo json_encode($payment->toArray(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;

// جرّب بوابة تانية بنفس الكود:
$pay->useGateway('moyasar');
$p2 = $pay->create(99.00, 'SAR', ['order_id' => 'ORD-1002']);
echo "Moyasar: {$p2->id} — {$p2->redirectUrl}" . PHP_EOL;
