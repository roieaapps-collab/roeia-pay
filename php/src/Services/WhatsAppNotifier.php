<?php
declare(strict_types=1);

namespace RoeiaPay\Services;

use RoeiaPay\HttpClient;
use RoeiaPay\RoeiaPayException;

/**
 * واتساب — إشعارات الدفع عبر WhatsApp Business Cloud API.
 * POST https://graph.facebook.com/v20.0/{phone_number_id}/messages
 * Headers: Authorization: Bearer {access_token}
 *
 * الإعداد من: Meta Developers → تطبيق WhatsApp → رقم الهاتف → Phone Number ID
 * و Access Token. القوالب (Templates) تُنشأ وتُعتمد من لوحة Meta أولاً.
 *
 * في وضع Mock لا يُرسل شيء — يرجع message id تجريبياً.
 * ملاحظة: الإرسال الحي يحتاج رقم واتساب أعمال مفعّل وقالب معتمد؛
 * أول رسالة لعميل جديد يجب أن تكون قالباً معتمداً (لا رسالة حرة).
 */
class WhatsAppNotifier
{
    private bool $mock;

    public function __construct(private array $config, bool $mock = false)
    {
        $this->mock = $mock;
    }

    public function name(): string { return 'whatsapp'; }

    private function requireKeys(): void
    {
        foreach (['access_token', 'phone_number_id'] as $k) {
            if (empty($this->config[$k])) {
                throw new RoeiaPayException("WhatsApp: الإعداد '$k' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.");
            }
        }
    }

    /**
     * إرسال قالب واتساب.
     * $to: رقم العميل بالصيغة الدولية من غير +، مثال: 201000000000
     * $template: اسم القالب المعتمد في Meta، مثال: payment_confirmation
     * $params: مصفوفة نصوص تملأ {{1}}، {{2}}... في القالب
     * $language: افتراضي ar
     */
    public function sendTemplate(string $to, string $template, array $params = [], string $language = 'ar'): array
    {
        $to = preg_replace('/\D/', '', $to);
        if ($to === '' || $template === '') {
            throw new RoeiaPayException('WhatsApp: الرقم واسم القالب مطلوبان');
        }
        if ($this->mock) {
            return ['message_id' => 'wamid_mock_' . substr(md5($to . $template), 0, 12), 'to' => $to, 'template' => $template, 'status' => 'sent'];
        }
        $this->requireKeys();
        $components = [];
        if (!empty($params)) {
            $components[] = [
                'type' => 'body',
                'parameters' => array_map(fn ($p) => ['type' => 'text', 'text' => (string) $p], $params),
            ];
        }
        return HttpClient::postJson(
            'https://graph.facebook.com/v20.0/' . $this->config['phone_number_id'] . '/messages',
            [
                'messaging_product' => 'whatsapp',
                'to' => $to,
                'type' => 'template',
                'template' => ['name' => $template, 'language' => ['code' => $language], 'components' => $components],
            ],
            ['Authorization: Bearer ' . $this->config['access_token']]
        );
    }

    /**
     * إشعار جاهز: تم استلام دفعة.
     * $payment: ['id', 'amount', 'currency'] — و $orderId رقم الطلب.
     * يستخدم قالب 'payment_confirmation' مع: {{1}} = رقم الطلب، {{2}} = المبلغ، {{3}} = رقم الدفع.
     */
    public function sendPaymentNotification(string $to, string $orderId, array $payment, string $template = 'payment_confirmation'): array
    {
        return $this->sendTemplate($to, $template, [
            $orderId,
            number_format((float) ($payment['amount'] ?? 0), 2) . ' ' . ($payment['currency'] ?? ''),
            (string) ($payment['id'] ?? ''),
        ]);
    }
}
