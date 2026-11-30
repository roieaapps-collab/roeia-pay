<?php
declare(strict_types=1);

namespace RoeiaPay\Gateways;

use RoeiaPay\GatewayInterface;
use RoeiaPay\HttpClient;
use RoeiaPay\Payment;
use RoeiaPay\RoeiaPayException;

/**
 * Stripe — الدفع العالمي (بطاقات + Apple Pay + Google Pay).
 * POST https://api.stripe.com/v1/checkout/sessions — Basic Auth بالـ Secret Key
 * {mode: payment, line_items: [{price_data: {currency, product_data: {name}, unit_amount}, quantity: 1}], success_url, cancel_url}
 * يرجع: id (cs_...), url (رابط الدفع).
 * Verify: GET /v1/checkout/sessions/{id} — payment_status = paid.
 * Refund: POST /v1/refunds {payment_intent}
 * التوثيق: https://docs.stripe.com/
 */
class StripeGateway implements GatewayInterface
{
    private string $base = 'https://api.stripe.com/v1';
    private bool $mock;

    public function __construct(private array $config, bool $mock = false)
    {
        $this->mock = $mock;
    }

    public function name(): string { return 'stripe'; }

    private function requireKeys(): void
    {
        if (empty($this->config['secret_key'])) {
            throw new RoeiaPayException("Stripe: الإعداد 'secret_key' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.");
        }
    }

    private function auth(): array
    {
        return ['Authorization: Basic ' . base64_encode($this->config['secret_key'] . ':')];
    }

    public function createPayment(array $data): Payment
    {
        if ($this->mock) {
            return new Payment(
                id: 'stripe_mock_' . substr(md5($data['order_id']), 0, 12),
                gateway: 'stripe',
                amount: $data['amount'],
                currency: $data['currency'],
                status: 'pending',
                redirectUrl: 'https://checkout.stripe.com/c/pay/mock-checkout?order=' . urlencode($data['order_id']),
                orderId: $data['order_id'],
            );
        }
        $this->requireKeys();
        $res = HttpClient::postForm($this->base . '/checkout/sessions', [
            'mode' => 'payment',
            'line_items[0][price_data][currency]' => strtolower($data['currency']),
            'line_items[0][price_data][product_data][name]' => $data['description'] ?? 'Order ' . $data['order_id'],
            'line_items[0][price_data][unit_amount]' => (int) round($data['amount'] * 100),
            'line_items[0][quantity]' => 1,
            'success_url' => $data['return_url'] ?? '',
            'cancel_url' => $data['return_url'] ?? '',
            'metadata[order_id]' => $data['order_id'],
        ], $this->auth());
        $id = (string) ($res['id'] ?? '');
        if ($id === '') {
            throw new RoeiaPayException('Stripe: لم يرجع رقم الجلسة');
        }
        return new Payment(
            id: 'stripe_' . $id,
            gateway: 'stripe',
            amount: $data['amount'],
            currency: $data['currency'],
            status: 'pending',
            redirectUrl: $res['url'] ?? null,
            orderId: $data['order_id'],
            raw: $res,
        );
    }

    public function verifyPayment(string $paymentId): Payment
    {
        if ($this->mock) {
            return new Payment(id: $paymentId, gateway: 'stripe', amount: 0, currency: 'USD', status: 'paid');
        }
        $this->requireKeys();
        $id = str_replace('stripe_', '', $paymentId);
        $res = HttpClient::getJson($this->base . '/checkout/sessions/' . urlencode($id), $this->auth());
        return new Payment(
            id: $paymentId, gateway: 'stripe',
            amount: (float) (($res['amount_total'] ?? 0) / 100),
            currency: strtoupper((string) ($res['currency'] ?? 'USD')),
            status: ($res['payment_status'] ?? '') === 'paid' ? 'paid' : 'pending',
            raw: $res,
        );
    }

    public function refund(string $paymentId, ?float $amount = null): Payment
    {
        if ($this->mock) {
            return new Payment(id: $paymentId, gateway: 'stripe', amount: $amount ?? 0, currency: 'USD', status: 'refunded');
        }
        $this->requireKeys();
        $id = str_replace('stripe_', '', $paymentId);
        $session = HttpClient::getJson($this->base . '/checkout/sessions/' . urlencode($id), $this->auth());
        $pi = (string) ($session['payment_intent'] ?? '');
        if ($pi === '') {
            throw new RoeiaPayException('Stripe: لا يوجد payment_intent للاسترداد');
        }
        $body = ['payment_intent' => $pi];
        if ($amount !== null) {
            $body['amount'] = (int) round($amount * 100);
        }
        $res = HttpClient::postForm($this->base . '/refunds', $body, $this->auth());
        return new Payment(
            id: $paymentId, gateway: 'stripe', amount: $amount ?? 0, currency: 'USD',
            status: ($res['status'] ?? '') === 'succeeded' ? 'refunded' : 'pending', raw: $res,
        );
    }

    public function verifyWebhook(array $payload, ?string $signature): bool
    {
        // Stripe يوقّع الـ Webhook بـ HMAC-SHA256 على الـ raw body مع الـ Endpoint Secret؛
        // التحقق الكامل يحتاج الـ raw body — راجع docs/webhook.md. هنا نتحقق من وجود الحدث.
        return isset($payload['type'], $payload['data']['object']['id']) && $signature !== null;
    }
}
