<?php
declare(strict_types=1);

namespace RoeiaPay\Gateways;

use RoeiaPay\GatewayInterface;
use RoeiaPay\HttpClient;
use RoeiaPay\Payment;
use RoeiaPay\RoeiaPayException;

/**
 * Paymob (مصر) — Sandbox:
 * 1) POST /api/auth/tokens {api_key} -> token
 * 2) POST /api/ecommerce/orders {auth_token, amount_cents, currency, items} -> order id
 * 3) POST /api/acceptance/payment_keys {auth_token, amount_cents, order_id, billing_data, integration_id} -> token
 * 4) Redirect: https://accept.paymob.com/api/acceptance/iframes/{iframe_id}?payment_token={token}
 * التوثيق: https://developers.paymob.com/
 */
class PaymobGateway implements GatewayInterface
{
    private string $base = 'https://accept.paymob.com';
    private bool $mock;

    public function __construct(private array $config, bool $mock = false)
    {
        $this->mock = $mock;
    }

    public function name(): string { return 'paymob'; }

    private function requireKeys(): void
    {
        foreach (['api_key', 'integration_id', 'iframe_id'] as $k) {
            if (empty($this->config[$k])) {
                throw new RoeiaPayException("Paymob: الإعداد '$k' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.");
            }
        }
    }

    public function createPayment(array $data): Payment
    {
        if ($this->mock) {
            return new Payment(
                id: 'paymob_mock_' . substr(md5($data['order_id']), 0, 12),
                gateway: 'paymob',
                amount: $data['amount'],
                currency: $data['currency'],
                status: 'pending',
                redirectUrl: 'https://accept.paymob.com/api/acceptance/iframes/' . ($this->config['iframe_id'] ?? '000000') . '?payment_token=mock_token',
                orderId: $data['order_id'],
            );
        }
        $this->requireKeys();
        $cents = (int) round($data['amount'] * 100);
        $auth = HttpClient::postJson($this->base . '/api/auth/tokens', ['api_key' => $this->config['api_key']]);
        $token = $auth['token'] ?? null;
        if (!$token) {
            throw new RoeiaPayException('Paymob: لم يرجع رمز المصادقة');
        }
        $order = HttpClient::postJson($this->base . '/api/ecommerce/orders', [
            'auth_token' => $token,
            'delivery_needed' => false,
            'amount_cents' => $cents,
            'currency' => $data['currency'],
            'items' => [['name' => $data['description'] ?? 'Order ' . $data['order_id'], 'amount_cents' => $cents, 'quantity' => 1]],
        ]);
        $orderId = (string) ($order['id'] ?? '');
        if ($orderId === '') {
            throw new RoeiaPayException('Paymob: لم يرجع رقم الطلب');
        }
        $key = HttpClient::postJson($this->base . '/api/acceptance/payment_keys', [
            'auth_token' => $token,
            'amount_cents' => $cents,
            'expiration' => 3600,
            'order_id' => $orderId,
            'billing_data' => [
                'first_name' => $data['customer']['name'] ?? 'Customer',
                'last_name' => ' ',
                'email' => $data['customer']['email'] ?? 'customer@example.com',
                'phone_number' => $data['customer']['phone'] ?? '01000000000',
                'apartment' => 'NA', 'floor' => 'NA', 'street' => 'NA',
                'building' => 'NA', 'shipping_method' => 'NA',
                'postal_code' => 'NA', 'city' => 'Cairo',
                'country' => 'EG', 'state' => 'Cairo',
            ],
            'currency' => $data['currency'],
            'integration_id' => (int) $this->config['integration_id'],
        ]);
        $payToken = $key['token'] ?? null;
        if (!$payToken) {
            throw new RoeiaPayException('Paymob: لم يرجع رمز الدفع');
        }
        return new Payment(
            id: 'paymob_' . $orderId,
            gateway: 'paymob',
            amount: $data['amount'],
            currency: $data['currency'],
            status: 'pending',
            redirectUrl: $this->base . '/api/acceptance/iframes/' . $this->config['iframe_id'] . '?payment_token=' . $payToken,
            orderId: $data['order_id'],
            raw: $order,
        );
    }

    public function verifyPayment(string $paymentId): Payment
    {
        // Paymob لا يوفر استعلاماً مباشراً برقم الدفع؛ الحالة الحقيقية تأتي من الـ Callback / Webhook.
        // هنا نرجع الحالة المخزنة في وضع Mock، وفي الوضع الحي نطلب من المطور الاعتماد على الـ Webhook.
        if ($this->mock) {
            return new Payment(id: $paymentId, gateway: 'paymob', amount: 0, currency: 'EGP', status: 'paid');
        }
        throw new RoeiaPayException('Paymob: تحقق من الحالة عبر الـ Callback/Webhook (راجع docs/paymob.md)');
    }

    public function refund(string $paymentId, ?float $amount = null): Payment
    {
        if ($this->mock) {
            return new Payment(id: $paymentId, gateway: 'paymob', amount: $amount ?? 0, currency: 'EGP', status: 'refunded');
        }
        $this->requireKeys();
        // Paymob Refund: POST /api/acceptance/void_refund/refund — يحتاج transaction_id من الـ Callback.
        throw new RoeiaPayException('Paymob: الاسترداد يحتاج transaction_id من الـ Callback — راجع docs/paymob.md');
    }

    public function verifyWebhook(array $payload, ?string $signature): bool
    {
        // Paymob يرسل HMAC في الـ Transaction Processed Callback. بدون hmac_secret لا يمكن التحقق.
        $secret = $this->config['hmac_secret'] ?? null;
        if (!$secret || !$signature) {
            return false;
        }
        $obj = $payload['obj'] ?? $payload;
        $fields = [
            'amount_cents', 'created_at', 'currency', 'error_occured',
            'has_parent_transaction', 'id', 'integration_id', 'is_3d_secure',
            'is_auth', 'is_capture', 'is_refunded', 'is_standalone_payment',
            'is_voided', 'order.id', 'owner', 'pending', 'source_data.pan',
            'source_data.sub_type', 'source_data.type', 'success',
        ];
        $parts = [];
        foreach ($fields as $f) {
            $parts[] = $this->nested($obj, $f);
        }
        $concatenated = implode('', array_map(fn ($v) => (string) $v, $parts));
        $hmac = hash_hmac('sha512', $concatenated, (string) $secret);
        return hash_equals($hmac, (string) $signature);
    }

    private function nested(array $arr, string $path): mixed
    {
        $cur = $arr;
        foreach (explode('.', $path) as $seg) {
            if (!is_array($cur) || !array_key_exists($seg, $cur)) {
                return '';
            }
            $cur = $cur[$seg];
        }
        if (is_bool($cur)) {
            return $cur ? 'true' : 'false';
        }
        return $cur;
    }
}
