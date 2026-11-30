<?php
declare(strict_types=1);

namespace RoeiaPay;

/**
 * استثناء موحد لكل أخطاء رؤية باي.
 */
class RoeiaPayException extends \Exception {}

/**
 * نتيجة عملية دفع موحدة — نفس الشكل في كل البوابات.
 */
class Payment
{
    public function __construct(
        public string $id,
        public string $gateway,
        public float $amount,
        public string $currency,
        public string $status, // pending | paid | failed | refunded
        public ?string $redirectUrl = null,
        public ?string $orderId = null,
        public array $raw = [],
    ) {}

    public function isPending(): bool { return $this->status === 'pending'; }
    public function isPaid(): bool { return $this->status === 'paid'; }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'gateway' => $this->gateway,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'status' => $this->status,
            'redirect_url' => $this->redirectUrl,
            'order_id' => $this->orderId,
        ];
    }
}

interface GatewayInterface
{
    public function name(): string;
    public function createPayment(array $data): Payment;
    public function verifyPayment(string $paymentId): Payment;
    public function refund(string $paymentId, ?float $amount = null): Payment;
    /** التحقق من توقيع الـ Webhook. يرجع true لو التوقيع صحيح. */
    public function verifyWebhook(array $payload, ?string $signature): bool;
}
