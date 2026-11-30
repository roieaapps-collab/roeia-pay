<?php
// مثال: استقبال Webhook — PHP
// ضع هذا الملف على: https://mystore.com/webhook.php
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

// اقرأ جسم الطلب كما وصل (JSON)
$raw = file_get_contents('php://input');
$payload = json_decode($raw ?: '{}', true) ?: [];
$signature = $_SERVER['HTTP_X_SIGNATURE'] ?? $_GET['hmac'] ?? null;

$pay = new RoeiaPay([
    'gateway' => $_GET['gateway'] ?? 'paymob',
    'mode' => 'sandbox',
    'mock' => true,
    'paymob' => ['hmac_secret' => getenv('PAYMOB_HMAC_SECRET') ?: ''],
]);

if (!$pay->verifyWebhook($payload, $signature)) {
    http_response_code(400);
    echo 'توقيع غير صحيح';
    exit;
}

// هنا حدّث حالة الطلب في قاعدة بياناتك حسب $payload
http_response_code(200);
echo 'OK';
