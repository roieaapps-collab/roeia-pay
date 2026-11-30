<?php
declare(strict_types=1);

namespace RoeiaPay\Gateways;

use RoeiaPay\GatewayInterface;
use RoeiaPay\HttpClient;
use RoeiaPay\Payment;
use RoeiaPay\RoeiaPayException;

/**
 * HyperPay (السعودية والخليج) — OPPWA API:
 * Test: https://eu-test.oppwa.com/v1/checkouts
 * Live: https://eu-prod.oppwa.com/v1/checkouts
 * 1) POST /v1/checkouts {entityId, amount, currency, paymentType: DB} -> id (checkoutId)
 * 2) Redirect: {base}/v1/paymentWidgets.js?checkoutId={id}  (أو صفحة الدفع)
 * 3) Verify: GET /v1/checkouts/{id}/payment?entityId=... -> result.code 000.100.110 = نجاح
 * Refund: POST /v1/payments/{paymentId} {entityId, amount, currency, paymentType: RF}
 * Apple Pay / mada: paymentBrand = APPLEPAY / MADA في خيار payment_method.
 * التوثيق: https://www.hyperpay.com/documentation/
 */
class HyperpayGateway implements GatewayInterface
{
    private bool $mock;
    private string $mode;

    public function __construct(private array $config, bool $mock = false, string $mode = 'sandbox')
    {
        $this->mock = $mock;
        $this->mode = $mode;
    }

    public function name(): string { return 'hyperpay'; }

    private function base(): string
    {
        return $this->mode === 'live'
            ? 'https://eu-prod.oppwa.com'
            : 'https://eu-test.oppwa.com';
    }

    private function requireKeys(): void
    {
        foreach (['entity_id', 'access_token'] as $k) {
            if (empty($this->config[$k])) {
                throw new RoeiaPayException("HyperPay: الإعداد '$k' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.");
            }
        }
    }

    private function auth(): array
    {
        return ['Authorization: Bearer ' . $this->config['access_token']];
    }

    public function createPayment(array $data): Payment
    {
        if ($this->mock) {
            $brand = $data['payment_method'] ?? 'card';
            return new Payment(
                id: 'hyperpay_mock_' . substr(md5($data['order_id']), 0, 12),
                gateway: 'hyperpay',
                amount: $data['amount'],
                currency: $data['currency'],
                status: 'pending',
                redirectUrl: $this->base() . '/v1/paymentWidgets.js?checkoutId=mock_checkout&brand=' . urlencode((string) $brand),
                orderId: $data['order_id'],
            );
        }
        $this->requireKeys();
        $brand = strtoupper((string) ($data['payment_method'] ?? 'VISA'));
        $brand = match ($brand) {
            'APPLEPAY', 'APPLE_PAY' => 'APPLEPAY',
            'MADA' => 'MADA',
            'STCPAY' => 'STCPAY',
            default => 'VISA',
        };
        $res = HttpClient::postJson($this->base() . '/v1/checkouts', [
            'entityId' => $this->config['entity_id'],
            'amount' => number_format($data['amount'], 2, '.', ''),
            'currency' => $data['currency'],
            'paymentType' => 'DB',
            'merchantTransactionId' => $data['order_id'],
            'customer.email' => $data['customer']['email'] ?? 'customer@example.com',
            'billing.street1' => 'NA',
            'billing.city' => 'Riyadh',
            'billing.state' => 'Riyadh',
            'billing.country' => $data['currency'] === 'SAR' ? 'SA' : 'EG',
            'billing.postcode' => '11564',
            'paymentBrand' => $brand,
        ], $this->auth());
        $checkoutId = (string) ($res['id'] ?? '');
        if ($checkoutId === '') {
            throw new RoeiaPayException('HyperPay: لم يرجع رقم الـ Checkout');
        }
        return new Payment(
            id: 'hyperpay_' . $checkoutId,
            gateway: 'hyperpay',
            amount: $data['amount'],
            currency: $data['currency'],
            status: 'pending',
            redirectUrl: $this->base() . '/v1/paymentWidgets.js?checkoutId=' . $checkoutId,
            orderId: $data['order_id'],
            raw: $res,
        );
    }

    public function verifyPayment(string $paymentId): Payment
    {
        if ($this->mock) {
            return new Payment(id: $paymentId, gateway: 'hyperpay', amount: 0, currency: 'SAR', status: 'paid');
        }
        $this->requireKeys();
        $id = str_replace('hyperpay_', '', $paymentId);
        $res = HttpClient::getJson($this->base() . '/v1/checkouts/' . urlencode($id) . '/payment?entityId=' . urlencode((string) $this->config['entity_id']), $this->auth());
        $code = (string) ($res['result']['code'] ?? '');
        $ok = str_starts_with($code, '000.100') || str_starts_with($code, '000.000');
        return new Payment(
            id: $paymentId, gateway: 'hyperpay',
            amount: (float) ($res['amount'] ?? 0),
            currency: (string) ($res['currency'] ?? 'SAR'),
            status: $ok ? 'paid' : 'pending',
            raw: $res,
        );
    }

    public function refund(string $paymentId, ?float $amount = null): Payment
    {
        if ($this->mock) {
            return new Payment(id: $paymentId, gateway: 'hyperpay', amount: $amount ?? 0, currency: 'SAR', status: 'refunded');
        }
        $this->requireKeys();
        $id = str_replace('hyperpay_', '', $paymentId);
        $body = [
            'entityId' => $this->config['entity_id'],
            'amount' => number_format($amount ?? 0, 2, '.', ''),
            'currency' => 'SAR',
            'paymentType' => 'RF',
        ];
        $res = HttpClient::postJson($this->base() . '/v1/payments/' . urlencode($id), $body, $this->auth());
        $code = (string) ($res['result']['code'] ?? '');
        $ok = str_starts_with($code, '000.100') || str_starts_with($code, '000.000');
        return new Payment(id: $paymentId, gateway: 'hyperpay', amount: $amount ?? 0, currency: 'SAR', status: $ok ? 'refunded' : 'pending', raw: $res);
    }

    public function verifyWebhook(array $payload, ?string $signature): bool
    {
        // HyperPay يرسل نتيجة الدفع عبر الـ Shopper Result URL وليس Webhook موقّعاً افتراضياً؛
        // التحقق الحقيقي يكون باستدعاء verifyPayment() برقم الـ Checkout.
        return isset($payload['id']) && $signature !== null && $signature !== '';
    }
}
