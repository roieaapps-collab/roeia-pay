<?php
/**
 * Plugin Name:       Roeia Pay — رؤية باي
 * Plugin URI:        https://github.com/roieaapps-collab/roeia-pay
 * Description:       بوابات دفع عربية موحدة لووردبريس وووكومرس: Paymob و Fawry و Moyasar و HyperPay و Tap و PayTabs — بواجهة واحدة.
 * Version:           1.2.0
 * Author:            Roeia
 * License:           MIT
 * Text Domain:       roeia-pay
 * WC requires at least: 6.0
 * WC tested up to:   9.0
 * Requires PHP:      8.1
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('plugins_loaded', function () {
    if (!class_exists('WC_Payment_Gateway')) {
        return;
    }

    // تحميل مكتبة رؤية باي (PHP) المضمّنة مع البلجن
    $sdk = __DIR__ . '/includes/roeia-pay-sdk';
    foreach (['Core.php', 'HttpClient.php', 'RoeiaPay.php'] as $f) {
        if (file_exists("$sdk/src/$f")) {
            require_once "$sdk/src/$f";
        }
    }
    foreach (glob("$sdk/src/Gateways/*.php") ?: [] as $f) {
        require_once $f;
    }

    class WC_Gateway_RoeiaPay extends WC_Payment_Gateway
    {
        public function __construct()
        {
            $this->id = 'roeia_pay';
            $this->method_title = 'رؤية باي';
            $this->method_description = 'ادفع عبر Paymob أو Fawry أو Moyasar أو HyperPay أو Tap أو PayTabs — بواجهة واحدة.';
            $this->has_fields = false;
            $this->supports = ['products', 'refunds'];

            $this->init_form_fields();
            $this->init_settings();

            $this->title = $this->get_option('title', 'رؤية باي');
            $this->description = $this->get_option('description', 'ادفع بأمان عبر رؤية باي.');
            $this->enabled = $this->get_option('enabled', 'no');

            add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);
        }

        public function init_form_fields()
        {
            $this->form_fields = [
                'enabled' => ['title' => 'تفعيل', 'type' => 'checkbox', 'label' => 'تفعيل رؤية باي', 'default' => 'no'],
                'title' => ['title' => 'العنوان', 'type' => 'text', 'default' => 'رؤية باي'],
                'description' => ['title' => 'الوصف', 'type' => 'textarea', 'default' => 'ادفع بأمان عبر رؤية باي.'],
                'gateway' => [
                    'title' => 'البوابة', 'type' => 'select', 'default' => 'paymob',
                    'options' => [
                        'paymob' => 'Paymob (مصر)', 'fawry' => 'Fawry (مصر)',
                        'moyasar' => 'Moyasar (السعودية)', 'hyperpay' => 'HyperPay (السعودية والخليج)',
                        'tap' => 'Tap (الخليج)', 'paytabs' => 'PayTabs (السعودية ومصر)',
                    ],
                ],
                'mode' => ['title' => 'الوضع', 'type' => 'select', 'default' => 'sandbox', 'options' => ['sandbox' => 'تجريبي (Sandbox)', 'live' => 'حي (Live)']],
                'mock' => ['title' => 'وضع Mock', 'type' => 'checkbox', 'label' => 'دفع وهمي للتجربة (من غير فلوس حقيقية)', 'default' => 'yes'],
                'paymob_api_key' => ['title' => 'Paymob — API Key', 'type' => 'password'],
                'paymob_integration_id' => ['title' => 'Paymob — Integration ID', 'type' => 'text'],
                'paymob_iframe_id' => ['title' => 'Paymob — iFrame ID', 'type' => 'text'],
                'paymob_hmac_secret' => ['title' => 'Paymob — HMAC Secret', 'type' => 'password'],
                'fawry_merchant_code' => ['title' => 'Fawry — Merchant Code', 'type' => 'text'],
                'fawry_security_key' => ['title' => 'Fawry — Security Key', 'type' => 'password'],
                'moyasar_api_key' => ['title' => 'Moyasar — API Key', 'type' => 'password'],
                'hyperpay_entity_id' => ['title' => 'HyperPay — Entity ID', 'type' => 'text'],
                'hyperpay_access_token' => ['title' => 'HyperPay — Access Token', 'type' => 'password'],
                'tap_secret_key' => ['title' => 'Tap — Secret Key', 'type' => 'password'],
                'paytabs_profile_id' => ['title' => 'PayTabs — Profile ID', 'type' => 'text'],
                'paytabs_server_key' => ['title' => 'PayTabs — Server Key', 'type' => 'password'],
            ];
        }

        public function process_payment($order_id)
        {
            $order = wc_get_order($order_id);
            $pay = new \RoeiaPay\RoeiaPay([
                'gateway' => $this->get_option('gateway', 'paymob'),
                'mode' => $this->get_option('mode', 'sandbox'),
                'mock' => $this->get_option('mock', 'yes') === 'yes',
                'paymob' => [
                    'api_key' => $this->get_option('paymob_api_key'),
                    'integration_id' => $this->get_option('paymob_integration_id'),
                    'iframe_id' => $this->get_option('paymob_iframe_id'),
                    'hmac_secret' => $this->get_option('paymob_hmac_secret'),
                ],
                'fawry' => [
                    'merchant_code' => $this->get_option('fawry_merchant_code'),
                    'security_key' => $this->get_option('fawry_security_key'),
                ],
                'moyasar' => ['api_key' => $this->get_option('moyasar_api_key')],
                'hyperpay' => [
                    'entity_id' => $this->get_option('hyperpay_entity_id'),
                    'access_token' => $this->get_option('hyperpay_access_token'),
                ],
                'tap' => ['secret_key' => $this->get_option('tap_secret_key')],
                'paytabs' => [
                    'profile_id' => $this->get_option('paytabs_profile_id'),
                    'server_key' => $this->get_option('paytabs_server_key'),
                ],
            ]);

            $payment = $pay->create((float) $order->get_total(), $order->get_currency(), [
                'order_id' => (string) $order_id,
                'customer' => ['name' => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(), 'email' => $order->get_billing_email(), 'phone' => $order->get_billing_phone()],
            ]);

            $order->update_meta_data('_roeia_pay_id', $payment->id);
            $order->save();

            return ['result' => 'success', 'redirect' => $payment->redirectUrl ?: $this->get_return_url($order)];
        }

        public function process_refund($order_id, $amount = null, $reason = '')
        {
            $order = wc_get_order($order_id);
            $paymentId = $order->get_meta('_roeia_pay_id');
            if (!$paymentId) {
                return false;
            }
            $pay = new \RoeiaPay\RoeiaPay([
                'gateway' => $this->get_option('gateway', 'paymob'),
                'mode' => $this->get_option('mode', 'sandbox'),
                'mock' => $this->get_option('mock', 'yes') === 'yes',
            ]);
            $refund = $pay->refund($paymentId, $amount !== null ? (float) $amount : null);
            return $refund->status === 'refunded';
        }
    }

    add_filter('woocommerce_payment_gateways', function ($methods) {
        $methods[] = 'WC_Gateway_RoeiaPay';
        return $methods;
    });
});
