<?php
declare(strict_types=1);

namespace RoeiaPay\Gateways;

use RoeiaPay\GatewayInterface;
use RoeiaPay\HttpClient;
use RoeiaPay\Payment;
use RoeiaPay\RoeiaPayException;

/**
 * PayTabs (السعودية / مصر / الخليج) — Payment Page API:
 * POST https://secure.paytabs.com/payment/request
 * Headers: Authorization: {server_key}, Content-Type: application/json
 * {profile_id, tran_type: 'sale', tran_class: 'ecom', cart_id, cart_currency, cart_amount, cart_description, return, callback}
 * يرجع: tran_ref, redirect_url, payment_url.
 * Verify: POST /payment/query {profile_id, tran_ref} -> payment_result.response_status: A = موافق.
 * التوثيق: https://site.paytabs.com/en/developers/
 */
class PaytabsGateway implements GatewayInterface
{
    private string $base = 'https://secure.paytabs.com';
    private bool $mock;

    public function __construct(private array $config, bool $mock = false)
    {
        $this->mock = $mock;
    }

    public function name(): string { return 'paytabs'; }

    private function requireKeys(): void
    {
        foreach (['profile_id', 'server_key'] as $k) {
            if (empty($this->config[$k])) {
                throw new RoeiaPayException("PayTabs: الإعداد '$k' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.");
            }
        }
    }

    private function auth(): array
    {
        return ['Authorization: ' . $this->config['server_key']];
    }

    public function createPayment(array $data): Payment
    {
        if ($this->mock) {
            return new Payment(
                id: 'paytabs_mock_' . substr(md5($data['order_id']), 0, 12),
                gateway: 'paytabs',
                amount: $data['amount'],
                currency: $data['currency'],
                status: 'pending',
                redirectUrl: 'https://secure.paytabs.com/payment/mock-checkout?order=' . urlencode($data['order_id']),
                orderId: $data['order_id'],
            );
        }
        $this->requireKeys();
        $res = HttpClient::postJson($this->base . '/payment/request', [
            'profile_id' => (int) $this->config['profile_id'],
            'tran_type' => 'sale',
            'tran_class' => 'ecom',
            'cart_id' => $data['order_id'],
            'cart_currency' => $data['currency'],
            'cart_amount' => $data['amount'],
            'cart_description' => $data['description'] ?? 'Order ' . $data['order_id'],
            'paypage_lang' => 'ar',
            'customer_details' => [
                'name' => $data['customer']['name'] ?? 'Customer',
                'email' => $data['customer']['email'] ?? 'customer@example.com',
                'phone' => $data['customer']['phone'] ?? '',
                'street1' => 'NA', 'city' => 'Riyadh', 'state' => 'Riyadh',
                'country' => $data['currency'] === 'SAR' ? 'SA' : 'EG', 'zip' => '11564',
            ],
            'return' => $data['return_url'] ?? '',
            'callback' => $data['callback_url'] ?? '',
        ], $this->auth());
        $ref = (string) ($res['tran_ref'] ?? '');
        if ($ref === '') {
            throw new RoeiaPayException('PayTabs: لم يرجع رقم العملية');
        }
        return new Payment(
            id: 'paytabs_' . $ref,
            gateway: 'paytabs',
            amount: $data['amount'],
            currency: $data['currency'],
            status: 'pending',
            redirectUrl: $res['redirect_url'] ?? $res['payment_url'] ?? null,
            orderId: $data['order_id'],
            raw: $res,
        );
    }

    public function verifyPayment(string $paymentId): Payment
    {
        if ($this->mock) {
            return new Payment(id: $paymentId, gateway: 'paytabs', amount: 0, currency: 'SAR', status: 'paid');
        }
        $this->requireKeys();
        $ref = str_replace('paytabs_', '', $paymentId);
        $res = HttpClient::postJson($this->base . '/payment/query', [
            'profile_id' => (int) $this->config['profile_id'],
            'tran_ref' => $ref,
        ], $this->auth());
        $status = strtoupper((string) ($res['payment_result']['response_status'] ?? ''));
        return new Payment(
            id: $paymentId, gateway: 'paytabs',
            amount: (float) ($res['cart_amount'] ?? 0),
            currency: (string) ($res['cart_currency'] ?? 'SAR'),
            status: $status === 'A' ? 'paid' : ($status === 'D' ? 'failed' : 'pending'),
            raw: $res,
        );
    }

    public function refund(string $paymentId, ?float $amount = null): Payment
    {
        if ($this->mock) {
            return new Payment(id: $paymentId, gateway: 'paytabs', amount: $amount ?? 0, currency: 'SAR', status: 'refunded');
        }
        $this->requireKeys();
        $ref = str_replace('paytabs_', '', $paymentId);
        $res = HttpClient::postJson($this->base . '/payment/request', [
            'profile_id' => (int) $this->config['profile_id'],
            'tran_type' => 'refund',
            'tran_class' => 'ecom',
            'cart_id' => $ref,
            'cart_currency' => 'SAR',
            'cart_amount' => $amount ?? 0,
            'cart_description' => 'Refund ' . $ref,
            'tran_ref' => $ref,
        ], $this->auth());
        return new Payment(
            id: $paymentId, gateway: 'paytabs', amount: $amount ?? 0, currency: 'SAR',
            status: isset($res['tran_ref']) ? 'refunded' : 'pending', raw: $res,
        );
    }

    public function verifyWebhook(array $payload, ?string $signature): bool
    {
        // PayTabs يرسل الـ Callback بحقل tran_ref و payment_result؛ التحقق الكامل عبر verifyPayment().
        return isset($payload['tran_ref'], $payload['payment_result']);
    }
}
