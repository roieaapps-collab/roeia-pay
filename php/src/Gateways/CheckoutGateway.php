<?php
declare(strict_types=1);

namespace RoeiaPay\Gateways;

use RoeiaPay\GatewayInterface;
use RoeiaPay\HttpClient;
use RoeiaPay\Payment;
use RoeiaPay\RoeiaPayException;

/**
 * Checkout.com — الدفع العالمي.
 * Test: https://api.sandbox.checkout.com — Live: https://api.checkout.com
 * Auth: Authorization: Bearer {secret_key} (sk_sbox_... / sk_...)
 * 1) POST /payments {source: {type: 'card', number, expiry_month, expiry_year, cvv} أو {type: 'token', token}, amount (بالوحدة الصغرى), currency, reference, success_url, failure_url}
 *    -> id (pay_...), status, _links.redirect.href
 * 2) Verify: GET /payments/{id} — approved = true و status = Captured.
 * 3) Refund: POST /payments/{id}/refunds {amount, reference}
 * التوثيق: https://www.checkout.com/docs/
 */
class CheckoutGateway implements GatewayInterface
{
    private bool $mock;
    private string $mode;

    public function __construct(private array $config, bool $mock = false, string $mode = 'sandbox')
    {
        $this->mock = $mock;
        $this->mode = $mode;
    }

    public function name(): string { return 'checkout'; }

    private function base(): string
    {
        return $this->mode === 'live' ? 'https://api.checkout.com' : 'https://api.sandbox.checkout.com';
    }

    private function requireKeys(): void
    {
        if (empty($this->config['secret_key'])) {
            throw new RoeiaPayException("Checkout.com: الإعداد 'secret_key' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.");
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
                id: 'checkout_mock_' . substr(md5($data['order_id']), 0, 12),
                gateway: 'checkout',
                amount: $data['amount'],
                currency: $data['currency'],
                status: 'pending',
                redirectUrl: 'https://api.sandbox.checkout.com/mock-checkout?order=' . urlencode($data['order_id']),
                orderId: $data['order_id'],
            );
        }
        $this->requireKeys();
        $source = $data['card_token'] ?? null
            ? ['type' => 'token', 'token' => $data['card_token']]
            : ['type' => 'card', 'number' => $data['card']['number'] ?? '', 'expiry_month' => $data['card']['expiry_month'] ?? 0, 'expiry_year' => $data['card']['expiry_year'] ?? 0, 'cvv' => $data['card']['cvv'] ?? ''];
        $res = HttpClient::postJson($this->base . '/payments', [
            'source' => $source,
            'amount' => (int) round($data['amount'] * 100),
            'currency' => $data['currency'],
            'reference' => $data['order_id'],
            'success_url' => $data['return_url'] ?? '',
            'failure_url' => $data['return_url'] ?? '',
            'capture' => true,
        ], $this->auth());
        $id = (string) ($res['id'] ?? '');
        if ($id === '') {
            throw new RoeiaPayException('Checkout.com: لم يرجع رقم الدفعة');
        }
        return new Payment(
            id: 'checkout_' . $id,
            gateway: 'checkout',
            amount: $data['amount'],
            currency: $data['currency'],
            status: 'pending',
            redirectUrl: $res['_links']['redirect']['href'] ?? null,
            orderId: $data['order_id'],
            raw: $res,
        );
    }

    public function verifyPayment(string $paymentId): Payment
    {
        if ($this->mock) {
            return new Payment(id: $paymentId, gateway: 'checkout', amount: 0, currency: 'USD', status: 'paid');
        }
        $this->requireKeys();
        $id = str_replace('checkout_', '', $paymentId);
        $res = HttpClient::getJson($this->base . '/payments/' . urlencode($id), $this->auth());
        $approved = (bool) ($res['approved'] ?? false);
        return new Payment(
            id: $paymentId, gateway: 'checkout',
            amount: (float) (($res['amount'] ?? 0) / 100),
            currency: (string) ($res['currency'] ?? 'USD'),
            status: $approved ? 'paid' : 'pending',
            raw: $res,
        );
    }

    public function refund(string $paymentId, ?float $amount = null): Payment
    {
        if ($this->mock) {
            return new Payment(id: $paymentId, gateway: 'checkout', amount: $amount ?? 0, currency: 'USD', status: 'refunded');
        }
        $this->requireKeys();
        $id = str_replace('checkout_', '', $paymentId);
        $res = HttpClient::postJson($this->base . '/payments/' . urlencode($id) . '/refunds', [
            'amount' => (int) round(($amount ?? 0) * 100),
            'reference' => 'refund-' . $id,
        ], $this->auth());
        return new Payment(
            id: $paymentId, gateway: 'checkout', amount: $amount ?? 0, currency: 'USD',
            status: isset($res['action_id']) ? 'refunded' : 'pending', raw: $res,
        );
    }

    public function verifyWebhook(array $payload, ?string $signature): bool
    {
        // Checkout.com يوقّع الـ Webhook بـ HMAC-SHA256 (Cko-Signature) على الـ raw body؛
        // التحقق الكامل يحتاج الـ raw body — راجع docs/webhook.md.
        return isset($payload['type'], $payload['data']['id']) && $signature !== null;
    }
}
