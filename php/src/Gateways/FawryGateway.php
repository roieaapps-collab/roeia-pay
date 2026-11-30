<?php
declare(strict_types=1);

namespace RoeiaPay\Gateways;

use RoeiaPay\GatewayInterface;
use RoeiaPay\HttpClient;
use RoeiaPay\Payment;
use RoeiaPay\RoeiaPayException;

/**
 * Fawry (مصر) — Charge API:
 * POST https://atfawry.com/ECommerceWeb/Fawry/payments/charge
 * التوقيع: SHA256(merchantCode + merchantRefNum + customerProfileId + paymentMethod + amount + securityKey)
 * التوثيق: https://developer.fawry.com/
 */
class FawryGateway implements GatewayInterface
{
    private string $base = 'https://atfawry.com/ECommerceWeb/Fawry/payments';
    private bool $mock;

    public function __construct(private array $config, bool $mock = false)
    {
        $this->mock = $mock;
    }

    public function name(): string { return 'fawry'; }

    private function requireKeys(): void
    {
        foreach (['merchant_code', 'security_key'] as $k) {
            if (empty($this->config[$k])) {
                throw new RoeiaPayException("Fawry: الإعداد '$k' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.");
            }
        }
    }

    public static function signature(string $merchantCode, string $merchantRefNum, string $customerProfileId, string $paymentMethod, string $amount, string $securityKey): string
    {
        return hash('sha256', $merchantCode . $merchantRefNum . $customerProfileId . $paymentMethod . $amount . $securityKey);
    }

    public function createPayment(array $data): Payment
    {
        if ($this->mock) {
            return new Payment(
                id: 'fawry_mock_' . substr(md5($data['order_id']), 0, 12),
                gateway: 'fawry',
                amount: $data['amount'],
                currency: $data['currency'],
                status: 'pending',
                redirectUrl: 'https://atfawry.com/ECommerceWeb/Fawry/payments/mock-checkout?ref=' . urlencode($data['order_id']),
                orderId: $data['order_id'],
            );
        }
        $this->requireKeys();
        $merchantRefNum = $data['order_id'];
        $profileId = $data['customer']['phone'] ?? $data['customer']['email'] ?? 'guest';
        $amountStr = number_format($data['amount'], 2, '.', '');
        $paymentMethod = $data['payment_method'] ?? 'PayAtFawry';
        $signature = self::signature(
            (string) $this->config['merchant_code'], $merchantRefNum, (string) $profileId,
            $paymentMethod, $amountStr, (string) $this->config['security_key']
        );
        $res = HttpClient::postJson($this->base . '/charge', [
            'merchantCode' => $this->config['merchant_code'],
            'merchantRefNum' => $merchantRefNum,
            'customerProfileId' => $profileId,
            'customerName' => $data['customer']['name'] ?? 'Customer',
            'customerMobile' => $data['customer']['phone'] ?? '',
            'customerEmail' => $data['customer']['email'] ?? '',
            'paymentMethod' => $paymentMethod,
            'amount' => (float) $amountStr,
            'currencyCode' => $data['currency'],
            'description' => $data['description'] ?? 'Order ' . $merchantRefNum,
            'chargeItems' => [['itemCode' => $merchantRefNum, 'description' => $data['description'] ?? 'Order', 'price' => (float) $amountStr, 'quantity' => 1]],
            'signature' => $signature,
        ]);
        $ref = (string) ($res['referenceNumber'] ?? $res['merchantRefNumber'] ?? $merchantRefNum);
        return new Payment(
            id: 'fawry_' . $ref,
            gateway: 'fawry',
            amount: $data['amount'],
            currency: $data['currency'],
            status: 'pending',
            redirectUrl: $res['paymentUrl'] ?? null,
            orderId: $data['order_id'],
            raw: $res,
        );
    }

    public function verifyPayment(string $paymentId): Payment
    {
        if ($this->mock) {
            return new Payment(id: $paymentId, gateway: 'fawry', amount: 0, currency: 'EGP', status: 'paid');
        }
        $this->requireKeys();
        $ref = str_replace('fawry_', '', $paymentId);
        $res = HttpClient::getJson($this->base . '/status?merchantCode=' . urlencode((string) $this->config['merchant_code']) . '&merchantRefNumber=' . urlencode($ref) . '&signature=' . hash('sha256', (string) $this->config['merchant_code'] . $ref . (string) $this->config['security_key']));
        $status = strtolower((string) ($res['orderStatus'] ?? ''));
        return new Payment(
            id: $paymentId, gateway: 'fawry',
            amount: (float) ($res['paymentAmount'] ?? 0),
            currency: 'EGP',
            status: $status === 'paid' || $status === 'successful' ? 'paid' : 'pending',
            raw: $res,
        );
    }

    public function refund(string $paymentId, ?float $amount = null): Payment
    {
        if ($this->mock) {
            return new Payment(id: $paymentId, gateway: 'fawry', amount: $amount ?? 0, currency: 'EGP', status: 'refunded');
        }
        throw new RoeiaPayException('Fawry: الاسترداد يتم من لوحة تحكم فوري أو عبر Refund API بحساب تاجر مفعّل — راجع docs/fawry.md');
    }

    public function verifyWebhook(array $payload, ?string $signature): bool
    {
        $key = $this->config['security_key'] ?? null;
        if (!$key || !$signature) {
            return false;
        }
        // فوري يرسل التوقيع على: merchantRefNumber + fawryRefNumber + paymentAmount + orderStatus + securityKey
        $expected = hash('sha256',
            ($payload['merchantRefNumber'] ?? '') .
            ($payload['fawryRefNumber'] ?? '') .
            ($payload['paymentAmount'] ?? '') .
            ($payload['orderStatus'] ?? '') .
            (string) $key
        );
        return hash_equals($expected, (string) $signature);
    }
}
