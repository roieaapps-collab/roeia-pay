<?php
declare(strict_types=1);

namespace RoeiaPay\Services;

use RoeiaPay\HttpClient;

/**
 * إشعارات الإيميل — تأكيد الدفع والفواتير.
 *
 * في وضع Mock لا يُرسل شيء — يرجع محتوى الرسالة للمعاينة.
 * في الوضع الحي يرسل عبر دالة mail() في PHP (فعّل SMTP في السيرفر)،
 * أو عبر API بريد (Resend/SendGrid) بتمرير 'api_key' و 'api_url'.
 */
class EmailNotifier
{
    private bool $mock;

    public function __construct(private array $config = [], bool $mock = false)
    {
        $this->mock = $mock;
    }

    public function name(): string { return 'email'; }

    public function buildPaymentEmail(string $to, string $orderId, array $payment): array
    {
        if ($to === '' || !str_contains($to, '@')) {
            throw new \RoeiaPay\RoeiaPayException('الإيميل غير صالح');
        }
        $amount = number_format((float) ($payment['amount'] ?? 0), 2) . ' ' . ($payment['currency'] ?? '');
        return [
            'to' => $to,
            'subject' => 'تأكيد الدفع — طلب ' . $orderId,
            'body' => "تم استلام دفعتك بنجاح.\n\nرقم الطلب: $orderId\nرقم الدفع: " . ($payment['id'] ?? '') . "\nالمبلغ: $amount\nالبوابة: " . ($payment['gateway'] ?? '') . "\n\nشكراً لتعاملك معنا.",
            'html' => '<div dir="rtl" style="font-family:system-ui"><h2>تم استلام دفعتك بنجاح</h2><p>رقم الطلب: <b>' . htmlspecialchars($orderId) . '</b></p><p>رقم الدفع: <b>' . htmlspecialchars((string) ($payment['id'] ?? '')) . '</b></p><p>المبلغ: <b>' . htmlspecialchars($amount) . '</b></p><p>البوابة: ' . htmlspecialchars((string) ($payment['gateway'] ?? '')) . '</p></div>',
        ];
    }

    public function sendPaymentEmail(string $to, string $orderId, array $payment): array
    {
        $email = $this->buildPaymentEmail($to, $orderId, $payment);
        if ($this->mock) {
            return array_merge($email, ['status' => 'sent (mock)']);
        }
        if (!empty($this->config['api_key']) && !empty($this->config['api_url'])) {
            HttpClient::postJson($this->config['api_url'], [
                'from' => $this->config['from'] ?? 'noreply@roeia.com',
                'to' => [$to],
                'subject' => $email['subject'],
                'html' => $email['html'],
            ], ['Authorization: Bearer ' . $this->config['api_key']]);
            return array_merge($email, ['status' => 'sent']);
        }
        $sent = mail($to, $email['subject'], $email['body'], [
            'From: ' . ($this->config['from'] ?? 'noreply@roeia.com'),
            'Content-Type: text/plain; charset=UTF-8',
        ]);
        return array_merge($email, ['status' => $sent ? 'sent' : 'failed']);
    }
}
