<?php
declare(strict_types=1);

namespace RoeiaPay\Services;

use RoeiaPay\RoeiaPayException;

/**
 * روابط الدفع — رابط جاهز يُرسل للعميل (واتساب / إيميل / رسالة) من غير كود.
 *
 * الفكرة: التاجر ينشئ رابطاً لمبلغ وطلب معين، فيحصل على URL جاهز مثل:
 *   https://your-store.com/pay/plink_abc123
 * العميل يفتح الرابط فيرى صفحة الدفع الجاهزة (demo/checkout.html) ويدفع
 * عبر أي بوابة من بوابات رؤية باي.
 *
 * الأمان: الرابط يحمل رمزاً عشوائياً لا يمكن تخمينه، وله تاريخ انتهاء
 * وعدد مرات استخدام. في الإنتاج، احفظ الروابط في قاعدة بياناتك
 * (هذه الفئة تحفظها في الذاكرة للتجربة) واربط صفحة الدفع بها.
 */
class PaymentLinkManager
{
    /** @var array<string, array> */
    private array $links = [];

    public function __construct(private string $baseUrl = 'https://your-store.com/pay') {}

    /**
     * @param int $expiresInHours ساعات حتى انتهاء الرابط (افتراضي 24)
     * @param int $maxUses عدد مرات الدفع المسموحة (افتراضي 1)
     */
    public function create(float $amount, string $currency, array $options = []): array
    {
        if ($amount <= 0) {
            throw new RoeiaPayException('مبلغ رابط الدفع يجب أن يكون أكبر من صفر');
        }
        $currency = strtoupper($currency);
        if (!in_array($currency, ['EGP', 'SAR', 'USD', 'KWD', 'AED', 'QAR', 'BHD'], true)) {
            throw new RoeiaPayException("عملة غير مدعومة: $currency");
        }
        $token = 'plink_' . bin2hex(random_bytes(12));
        $expiresIn = (int) ($options['expires_in_hours'] ?? 24);
        $link = [
            'token' => $token,
            'url' => rtrim($this->baseUrl, '/') . '/' . $token,
            'amount' => $amount,
            'currency' => $currency,
            'order_id' => $options['order_id'] ?? null,
            'description' => $options['description'] ?? null,
            'gateway' => $options['gateway'] ?? null,
            'status' => 'active',
            'max_uses' => (int) ($options['max_uses'] ?? 1),
            'uses' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'expires_at' => date('Y-m-d H:i:s', time() + $expiresIn * 3600),
            'payment_id' => null,
        ];
        $this->links[$token] = $link;
        return $link;
    }

    /** جلب رابط بالرمز والتحقق من صلاحيته */
    public function resolve(string $token): array
    {
        $link = $this->links[$token] ?? null;
        if ($link === null) {
            throw new RoeiaPayException('رابط دفع غير موجود');
        }
        if ($link['status'] !== 'active') {
            throw new RoeiaPayException('رابط الدفع غير نشط (حالة: ' . $link['status'] . ')');
        }
        if (strtotime($link['expires_at']) < time()) {
            $this->links[$token]['status'] = 'expired';
            throw new RoeiaPayException('رابط الدفع منتهي الصلاحية');
        }
        if ($link['uses'] >= $link['max_uses']) {
            throw new RoeiaPayException('رابط الدفع استُخدم بالكامل');
        }
        return $link;
    }

    /** بعد نجاح الدفع، سجّل الاستخدام على الرابط */
    public function markUsed(string $token, string $paymentId): array
    {
        $link = $this->resolve($token);
        $link['uses']++;
        $link['payment_id'] = $paymentId;
        if ($link['uses'] >= $link['max_uses']) {
            $link['status'] = 'used';
        }
        $this->links[$token] = $link;
        return $link;
    }

    public function cancel(string $token): array
    {
        if (!isset($this->links[$token])) {
            throw new RoeiaPayException('رابط دفع غير موجود');
        }
        $this->links[$token]['status'] = 'cancelled';
        return $this->links[$token];
    }

    /** @return array<int, array> */
    public function list(string $status = 'active'): array
    {
        return array_values(array_filter($this->links, fn ($l) => $l['status'] === $status));
    }
}
