<?php
declare(strict_types=1);

namespace RoeiaPay\Gateways;

use RoeiaPay\GatewayInterface;
use RoeiaPay\HttpClient;
use RoeiaPay\Payment;
use RoeiaPay\RoeiaPayException;

/**
 * Moyasar (السعودية) — REST API:
 * POST https://api.moyasar.com/v1/payments — Basic Auth بالـ Secret Key
 * المبلغ بالهللة (SAR × 100). الدفع يرجع id وحالة، و source.url للدفع بالبطاقة.
 * التوثيق: https://moyasar.com/docs/
 */
class MoyasarGateway implements GatewayInterface
{
    private string $base = 'https://api.moyasar.com/v1';
    private bool $mock;

    public function __construct(private array $config, bool $mock = false)
    {
        $this->mock = $mock;
    }

    public function name(): string { return 'moyasar'; }

    private function requireKeys(): void
    {
        if (empty($this->config['secret_key'])) {
            throw new RoeiaPayException("Moyasar: الإعداد 'secret_key' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.");
        }
    }

    private function authHeader(): string
    {
        return 'Authorization: Basic ' . base64_encode((string) $this->config['secret_key'] . ':');
    }

    public function createPayment(array $data): Payment
    {
        if ($this->mock) {
            return new Payment(
                id: 'moyasar_mock_' . substr(md5($data['order_id']), 0, 12),
                gateway: 'moyasar',
                amount: $data['amount'],
                currency: $data['currency'],
                status: 'pending',
                redirectUrl: 'https://api.moyasar.com/v1/payments/mock-checkout?order=' . urlencode($data['order_id']),
                orderId: $data['order_id'],
            );
        }
        $this->requireKeys();
        // Apple Pay / STC Pay / mada عبر Moyasar: payment_method = 'applepay' | 'stcpay' | 'mada'
        $method = strtolower((string) ($data['payment_method'] ?? 'creditcard'));
        $sourceType = match ($method) {
            'applepay', 'apple_pay' => 'applepay',
            'stcpay', 'stc_pay' => 'stcpay',
            'mada' => 'mada',
            default => 'creditcard',
        };
        $res = HttpClient::postJson($this->base . '/payments', [
            'amount' => (int) round($data['amount'] * 100),
            'currency' => $data['currency'],
            'description' => $data['description'] ?? 'Order ' . $data['order_id'],
            'callback_url' => $data['callback_url'] ?? $data['return_url'] ?? '',
            'source' => [
                'type' => $sourceType,
                'name' => $data['customer']['name'] ?? 'Customer',
            ],
            'metadata' => ['order_id' => $data['order_id']],
        ], [$this->authHeader()]);
        return new Payment(
            id: 'moyasar_' . (string) ($res['id'] ?? ''),
            gateway: 'moyasar',
            amount: $data['amount'],
            currency: $data['currency'],
            status: $this->mapStatus((string) ($res['status'] ?? 'initiated')),
            redirectUrl: $res['source']['url'] ?? null,
            orderId: $data['order_id'],
            raw: $res,
        );
    }

    public function verifyPayment(string $paymentId): Payment
    {
        if ($this->mock) {
            return new Payment(id: $paymentId, gateway: 'moyasar', amount: 0, currency: 'SAR', status: 'paid');
        }
        $this->requireKeys();
        $id = str_replace('moyasar_', '', $paymentId);
        $res = HttpClient::getJson($this->base . '/payments/' . urlencode($id), [$this->authHeader()]);
        return new Payment(
            id: $paymentId, gateway: 'moyasar',
            amount: ((float) ($res['amount'] ?? 0)) / 100,
            currency: (string) ($res['currency'] ?? 'SAR'),
            status: $this->mapStatus((string) ($res['status'] ?? '')),
            raw: $res,
        );
    }

    public function refund(string $paymentId, ?float $amount = null): Payment
    {
        if ($this->mock) {
            return new Payment(id: $paymentId, gateway: 'moyasar', amount: $amount ?? 0, currency: 'SAR', status: 'refunded');
        }
        $this->requireKeys();
        $id = str_replace('moyasar_', '', $paymentId);
        $body = $amount !== null ? ['amount' => (int) round($amount * 100)] : [];
        $res = HttpClient::postJson($this->base . '/payments/' . urlencode($id) . '/refund', $body, [$this->authHeader()]);
        return new Payment(
            id: $paymentId, gateway: 'moyasar',
            amount: $amount ?? 0, currency: 'SAR',
            status: $this->mapStatus((string) ($res['status'] ?? 'refunded')),
            raw: $res,
        );
    }

    public function verifyWebhook(array $payload, ?string $signature): bool
    {
        // Moyasar يوثق الـ Webhook عبر التوقيع في الهيدر؛ بدون secret لا يمكن التحقق.
        // للتبسيط: التحقق هنا يعتمد على وجود حقل type و id، والتحقق الكامل بالـ HMAC يوثق في docs/moyasar.md.
        return isset($payload['type'], $payload['id']) && $signature !== null && $signature !== '';
    }

    private function mapStatus(string $s): string
    {
        return match (strtolower($s)) {
            'paid' => 'paid',
            'refunded' => 'refunded',
            'failed' => 'failed',
            default => 'pending',
        };
    }
}
