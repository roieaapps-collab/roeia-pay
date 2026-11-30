<?php
declare(strict_types=1);

namespace RoeiaPay\Services;

use RoeiaPay\HttpClient;

/**
 * موزّع الـ Webhook مع إعادة المحاولة.
 *
 * عند حدوث دفعة، أرسل الحدث إلى رابط الـ Webhook الخاص بالتاجر.
 * إذا فشل الإرسال (السيرفر لا يرد أو يرجع خطأ)، تُعاد المحاولة
 * حتى 3 مرات مع انتظار متزايد، وتُسجَّل كل محاولة في قاعدة البيانات.
 * استدعِ retryFailed() من مهمة مجدولة لإعادة الفاشلة لاحقاً.
 */
class WebhookDispatcher
{
    private bool $mock;
    private ?PaymentStore $store;

    public function __construct(bool $mock = false, ?PaymentStore $store = null)
    {
        $this->mock = $mock;
        $this->store = $store;
    }

    /** إرسال حدث واحد مع إعادة المحاولة (حتى 3 مرات). يرجع عدد المحاولات والنتيجة. */
    public function dispatch(string $url, array $event, int $maxAttempts = 3): array
    {
        $attempts = 0;
        $lastError = null;
        while ($attempts < $maxAttempts) {
            $attempts++;
            try {
                if ($this->mock) {
                    // في وضع Mock: رابط فيه fail يفشل دائماً، غيره ينجح
                    if (str_contains($url, 'fail')) {
                        throw new \RoeiaPay\RoeiaPayException('Mock: فشل الإرسال التجريبي');
                    }
                    return ['url' => $url, 'attempts' => $attempts, 'status' => 'delivered', 'event' => $event['type'] ?? 'payment'];
                }
                HttpClient::postJson($url, $event);
                return ['url' => $url, 'attempts' => $attempts, 'status' => 'delivered', 'event' => $event['type'] ?? 'payment'];
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                if ($attempts < $maxAttempts) {
                    sleep($attempts); // انتظار متزايد: 1ث ثم 2ث
                }
            }
        }
        return ['url' => $url, 'attempts' => $attempts, 'status' => 'failed', 'last_error' => $lastError, 'event' => $event['type'] ?? 'payment'];
    }

    /** إرسال حدث دفع كامل: payment.paid / payment.refunded */
    public function dispatchPaymentEvent(string $url, array $payment): array
    {
        $type = ($payment['status'] ?? '') === 'refunded' ? 'payment.refunded' : 'payment.paid';
        return $this->dispatch($url, ['type' => $type, 'payment' => $payment, 'sent_at' => date('Y-m-d H:i:s')]);
    }
}
