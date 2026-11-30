<?php
// إعدادات رؤية باي للارافيل — انسخها إلى config/roeia-pay.php أو انشرها بـ:
// php artisan vendor:publish --tag=roeia-pay-config
return [
    // البوابة الافتراضية: paymob | fawry | moyasar | hyperpay | tap | paytabs
    'gateway' => env('ROEIA_PAY_GATEWAY', 'paymob'),

    // sandbox = اختبار، live = إنتاج (بعد وضع المفاتيح الحقيقية)
    'mode' => env('ROEIA_PAY_MODE', 'sandbox'),

    // وضع Mock — true يعني دفع وهمي من غير فلوس حقيقية (للتجربة والتطوير)
    'mock' => env('ROEIA_PAY_MOCK', true),

    'paymob' => [
        'api_key' => env('PAYMOB_API_KEY'),
        'integration_id' => env('PAYMOB_INTEGRATION_ID'),
        'iframe_id' => env('PAYMOB_IFRAME_ID'),
        'hmac_secret' => env('PAYMOB_HMAC_SECRET'),
    ],
    'fawry' => [
        'merchant_code' => env('FAWRY_MERCHANT_CODE'),
        'security_key' => env('FAWRY_SECURITY_KEY'),
    ],
    'moyasar' => [
        'api_key' => env('MOYASAR_API_KEY'),
    ],
    'hyperpay' => [
        'entity_id' => env('HYPERPAY_ENTITY_ID'),
        'access_token' => env('HYPERPAY_ACCESS_TOKEN'),
    ],
    'tap' => [
        'secret_key' => env('TAP_SECRET_KEY'),
        'publishable_key' => env('TAP_PUBLISHABLE_KEY'),
    ],
    'paytabs' => [
        'profile_id' => env('PAYTABS_PROFILE_ID'),
        'server_key' => env('PAYTABS_SERVER_KEY'),
        'client_key' => env('PAYTABS_CLIENT_KEY'),
    ],
    // الفاتورة الإلكترونية المصرية
    'eta' => [
        'client_id' => env('ETA_CLIENT_ID'),
        'client_secret' => env('ETA_CLIENT_SECRET'),
    ],
    // واتساب
    'whatsapp' => [
        'access_token' => env('WA_ACCESS_TOKEN'),
        'phone_number_id' => env('WA_PHONE_NUMBER_ID'),
    ],
    // زد
    'zid' => [
        'client_id' => env('ZID_CLIENT_ID'),
        'client_secret' => env('ZID_CLIENT_SECRET'),
    ],
];
