<?php
declare(strict_types=1);

namespace RoeiaPay\Gateways;

use RoeiaPay\GatewayInterface;
use RoeiaPay\HttpClient;
use RoeiaPay\Payment;
use RoeiaPay\RoeiaPayException;

/**
 * Tap (الكويت / السعودية / الخليج) — API v2:
 * POST https://api.tap.company/v2/charges — Bearer sk_test_... / sk_live_...
 * {amount, currency, customer, source: {id: 'src_all'}, redirect: {url}, post: {url}}
 * يرجع: id (chg_...), status INITIATED, transaction.url (رابط الدفع).
 * Verify: GET /v2/charges/{id} — status CAPTURED = مدفوع.
 * Refund: POST /v2/refunds {charge_id, amount, currency, reason}
 * التوثيق: https://developers.tap.company/
 */
class TapGateway implements GatewayInterface
{
    private string $base = 'https://api.tap.company/v2';
    private bool $mock;

    public function __construct(private array $config, bool $mock = false)
    {
        $this->mock = $mock;
    }

    public function name(): string { return 'tap'; }

    private function requireKeys(): void
    {
        if (empty($this->config['secret_key'])) {
            throw new RoeiaPayException("Tap: الإعداد 'secret_key' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.");
        }
    }

    private function auth(): array
    {
        return ['Authorization: Bearer ' . $this->config['secret_key']];
    }

    public function createPayment(array $data): Payment
    {
        if ($this->mock) {
            return new Payment(
                id: 'tap_mock_' . substr(md5($data['order_id']), 0, 12),
                gateway: 'tap',
                amount: $data['amount'],
                currency: $data['currency'],
                status: 'pending',
                redirectUrl: 'https://api.tap.company/v2/charges/mock-checkout?order=' . urlencode($data['order_id']),
                orderId: $data['order_id'],
            );
        }
        $this->requireKeys();
        $res = HttpClient::postJson($this->base . '/charges', [
            'amount' => $data['amount'],
            'currency' => $data['currency'],
            'threeDSecure' => true,
            'save_card' => false,
            'description' => $data['description'] ?? 'Order ' . $data['order_id'],
            'statement_descriptor' => 'ROEIA',
            'metadata' => ['order_id' => $data['order_id']],
            'reference' => ['transaction' => $data['order_id'], 'order' => $data['order_id']],
            'receipt' => ['email' => (bool) ($data['customer']['email'] ?? false), 'sms' => true],
            'customer' => [
                'first_name' => $data['customer']['name'] ?? 'Customer',
                'email' => $data['customer']['email'] ?? 'customer@example.com',
                'phone' => ['country_code' => '966', 'number' => $data['customer']['phone'] ?? '500000000'],
            ],
            'source' => ['id' => 'src_all'],
            'post' => ['url' => $data['callback_url'] ?? $data['return_url'] ?? ''],
            'redirect' => ['url' => $data['return_url'] ?? ''],
        ], $this->auth());
        $id = (string) ($res['id'] ?? '');
        if ($id === '') {
            throw new RoeiaPayException('Tap: لم يرجع رقم العملية');
        }
        return new Payment(
            id: 'tap_' . $id,
            gateway: 'tap',
            amount: $data['amount'],
            currency: $data['currency'],
            status: 'pending',
            redirectUrl: $res['transaction']['url'] ?? null,
            orderId: $data['order_id'],
            raw: $res,
        );
    }

    public function verifyPayment(string $paymentId): Payment
    {
        if ($this->mock) {
            return new Payment(id: $paymentId, gateway: 'tap', amount: 0, currency: 'SAR', status: 'paid');
        }
        $this->requireKeys();
        $id = str_replace('tap_', '', $paymentId);
        $res = HttpClient::getJson($this->base . '/charges/' . urlencode($id), $this->auth());
        $status = strtoupper((string) ($res['status'] ?? ''));
        return new Payment(
            id: $paymentId, gateway: 'tap',
            amount: (float) ($res['amount'] ?? 0),
            currency: (string) ($res['currency'] ?? 'SAR'),
            status: $status === 'CAPTURED' ? 'paid' : ($status === 'FAILED' ? 'failed' : 'pending'),
            raw: $res,
        );
    }

    public function refund(string $paymentId, ?float $amount = null): Payment
    {
        if ($this->mock) {
            return new Payment(id: $paymentId, gateway: 'tap', amount: $amount ?? 0, currency: 'SAR', status: 'refunded');
        }
        $this->requireKeys();
        $id = str_replace('tap_', '', $paymentId);
        $res = HttpClient::postJson($this->base . '/refunds', [
            'charge_id' => $id,
            'amount' => $amount ?? 0,
            'currency' => 'SAR',
            'reason' => 'Customer request',
        ], $this->auth());
        return new Payment(
            id: $paymentId, gateway: 'tap', amount: $amount ?? 0, currency: 'SAR',
            status: isset($res['id']) ? 'refunded' : 'pending', raw: $res,
        );
    }

    public function verifyWebhook(array $payload, ?string $signature): bool
    {
        // Tap يرسل Webhook بحقل id و status؛ التحقق الكامل يكون عبر verifyPayment().
        return isset($payload['id'], $payload['status']);
    }
}
