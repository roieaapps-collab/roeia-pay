<?php
declare(strict_types=1);

namespace RoeiaPay\Gateways;

use RoeiaPay\GatewayInterface;
use RoeiaPay\HttpClient;
use RoeiaPay\Payment;
use RoeiaPay\RoeiaPayException;

/**
 * MyFatoorah — الكويت / السعودية / الخليج.
 * Test: https://apitest.myfatoorah.com — Live: https://api.myfatoorah.com
 * Auth: Authorization: Bearer {api_key}
 * 1) POST /v2/ExecutePayment {PaymentMethodId: 2, InvoiceValue, CustomerName, CustomerEmail, CallBackUrl, ErrorUrl, Language: ar}
 *    -> Data.PaymentURL, Data.InvoiceId
 * 2) Verify: POST /v2/GetPaymentStatus {Key: InvoiceId, KeyType: InvoiceId} -> Data.InvoiceStatus = Paid
 * 3) Refund: POST /v2/MakeRefund {Key, KeyType: InvoiceId, RefundAmount}
 * التوثيق: https://docs.myfatoorah.com/
 */
class MyfatoorahGateway implements GatewayInterface
{
    private bool $mock;
    private string $mode;

    public function __construct(private array $config, bool $mock = false, string $mode = 'sandbox')
    {
        $this->mock = $mock;
        $this->mode = $mode;
    }

    public function name(): string { return 'myfatoorah'; }

    private function base(): string
    {
        return $this->mode === 'live' ? 'https://api.myfatoorah.com' : 'https://apitest.myfatoorah.com';
    }

    private function requireKeys(): void
    {
        if (empty($this->config['api_key'])) {
            throw new RoeiaPayException("MyFatoorah: الإعداد 'api_key' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.");
        }
    }

    private function auth(): array
    {
        return ['Authorization: Bearer ' . $this->config['api_key']];
    }

    public function createPayment(array $data): Payment
    {
        if ($this->mock) {
            return new Payment(
                id: 'myfatoorah_mock_' . substr(md5($data['order_id']), 0, 12),
                gateway: 'myfatoorah',
                amount: $data['amount'],
                currency: $data['currency'],
                status: 'pending',
                redirectUrl: 'https://apitest.myfatoorah.com/mock-checkout?order=' . urlencode($data['order_id']),
                orderId: $data['order_id'],
            );
        }
        $this->requireKeys();
        $res = HttpClient::postJson($this->base . '/v2/ExecutePayment', [
            'PaymentMethodId' => $data['payment_method_id'] ?? 2,
            'CustomerName' => $data['customer']['name'] ?? 'Customer',
            'DisplayCurrencyIso' => $data['currency'],
            'MobileCountryCode' => $data['customer']['country_code'] ?? '965',
            'CustomerMobile' => $data['customer']['phone'] ?? '50000000',
            'CustomerEmail' => $data['customer']['email'] ?? 'customer@example.com',
            'InvoiceValue' => $data['amount'],
            'CallBackUrl' => $data['callback_url'] ?? $data['return_url'] ?? '',
            'ErrorUrl' => $data['return_url'] ?? '',
            'Language' => 'ar',
            'CustomerReference' => $data['order_id'],
        ], $this->auth());
        $invoiceId = (string) ($res['Data']['InvoiceId'] ?? '');
        if ($invoiceId === '') {
            throw new RoeiaPayException('MyFatoorah: لم يرجع رقم الفاتورة');
        }
        return new Payment(
            id: 'myfatoorah_' . $invoiceId,
            gateway: 'myfatoorah',
            amount: $data['amount'],
            currency: $data['currency'],
            status: 'pending',
            redirectUrl: $res['Data']['PaymentURL'] ?? null,
            orderId: $data['order_id'],
            raw: $res,
        );
    }

    public function verifyPayment(string $paymentId): Payment
    {
        if ($this->mock) {
            return new Payment(id: $paymentId, gateway: 'myfatoorah', amount: 0, currency: 'KWD', status: 'paid');
        }
        $this->requireKeys();
        $id = str_replace('myfatoorah_', '', $paymentId);
        $res = HttpClient::postJson($this->base . '/v2/GetPaymentStatus', [
            'Key' => $id, 'KeyType' => 'InvoiceId',
        ], $this->auth());
        $status = (string) ($res['Data']['InvoiceStatus'] ?? '');
        return new Payment(
            id: $paymentId, gateway: 'myfatoorah',
            amount: (float) ($res['Data']['InvoiceValue'] ?? 0),
            currency: (string) ($res['Data']['InvoiceDisplayCurrency'] ?? 'KWD'),
            status: $status === 'Paid' ? 'paid' : ($status === 'Failed' ? 'failed' : 'pending'),
            raw: $res,
        );
    }

    public function refund(string $paymentId, ?float $amount = null): Payment
    {
        if ($this->mock) {
            return new Payment(id: $paymentId, gateway: 'myfatoorah', amount: $amount ?? 0, currency: 'KWD', status: 'refunded');
        }
        $this->requireKeys();
        $id = str_replace('myfatoorah_', '', $paymentId);
        $res = HttpClient::postJson($this->base . '/v2/MakeRefund', [
            'Key' => $id, 'KeyType' => 'InvoiceId',
            'RefundAmount' => $amount ?? 0,
            'Comment' => 'Refund via Roeia Pay',
        ], $this->auth());
        return new Payment(
            id: $paymentId, gateway: 'myfatoorah', amount: $amount ?? 0, currency: 'KWD',
            status: isset($res['Data']['RefundId']) ? 'refunded' : 'pending', raw: $res,
        );
    }

    public function verifyWebhook(array $payload, ?string $signature): bool
    {
        // MyFatoorah يرسل Webhook بحقل Data.InvoiceId و InvoiceStatus؛ التحقق الكامل عبر verifyPayment().
        return isset($payload['Data']['InvoiceId'], $payload['Data']['InvoiceStatus']);
    }
}
