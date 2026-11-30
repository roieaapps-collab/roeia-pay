<?php
declare(strict_types=1);

namespace RoeiaPay\Services;

use RoeiaPay\HttpClient;
use RoeiaPay\RoeiaPayException;

/**
 * زد (Zid) — ربط المتجر.
 * التوثيق: https://developers.zid.sa/
 *
 * المصادقة: OAuth2 — POST https://oauth.zid.sa/oauth/token
 * {grant_type: client_credentials, client_id, client_secret} -> access_token
 * ثم كل الطلبات على https://api.zid.sa/v1/... بهيدر Authorization: Bearer {token}
 *
 * ملاحظة: استخدام API زد يحتاج تطبيقاً معتمداً من زد (App) وربطه بالمتجر من
 * لوحة تحكم زد. المفاتيح من: زد → التطبيقات → تطبيقك → Client ID / Secret.
 * هذه المكتبة توفر: بيانات المتجر، قائمة المنتجات، إنشاء طلب، وتحديث حالة
 * الدفع للطلب بعد نجاح الدفع عبر رؤية باي.
 */
class ZidClient
{
    private ?string $token = null;
    private bool $mock;

    public function __construct(private array $config, bool $mock = false)
    {
        $this->mock = $mock;
    }

    public function name(): string { return 'zid'; }

    private function requireKeys(): void
    {
        foreach (['client_id', 'client_secret'] as $k) {
            if (empty($this->config[$k])) {
                throw new RoeiaPayException("Zid: الإعداد '$k' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.");
            }
        }
    }

    public function login(): string
    {
        if ($this->mock) {
            $this->token = 'mock_zid_token';
            return $this->token;
        }
        $this->requireKeys();
        $res = HttpClient::postJson('https://oauth.zid.sa/oauth/token', [
            'grant_type' => 'client_credentials',
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
        ]);
        $token = (string) ($res['access_token'] ?? '');
        if ($token === '') {
            throw new RoeiaPayException('Zid: فشل تسجيل الدخول — تحقق من client_id و client_secret');
        }
        $this->token = $token;
        return $token;
    }

    private function auth(): array
    {
        $token = $this->token ?? $this->login();
        return ['Authorization: Bearer ' . $token, 'Accept-Language: ar'];
    }

    public function getStore(): array
    {
        if ($this->mock) {
            return ['id' => 1, 'name' => 'متجر تجريبي', 'domain' => 'demo.zid.store', 'currency' => 'SAR'];
        }
        return HttpClient::getJson('https://api.zid.sa/v1/managers/store/profile', $this->auth());
    }

    public function listProducts(int $page = 1): array
    {
        if ($this->mock) {
            return ['products' => [
                ['id' => 1, 'name' => 'منتج تجريبي 1', 'price' => 99.00, 'currency' => 'SAR'],
                ['id' => 2, 'name' => 'منتج تجريبي 2', 'price' => 149.00, 'currency' => 'SAR'],
            ], 'page' => $page];
        }
        return HttpClient::getJson('https://api.zid.sa/v1/products?page=' . $page, $this->auth());
    }

    /**
     * إنشاء طلب في زد من سلة.
     * $order: customer[name, email, phone], items[{product_id, quantity}], total, currency
     */
    public function createOrder(array $order): array
    {
        if (empty($order['items']) || empty($order['customer'])) {
            throw new RoeiaPayException('Zid: الطلب يحتاج customer و items');
        }
        if ($this->mock) {
            return [
                'id' => 'zid_mock_' . substr(md5(json_encode($order['items'])), 0, 12),
                'status' => 'created',
                'total' => $order['total'] ?? 0,
                'currency' => $order['currency'] ?? 'SAR',
            ];
        }
        return HttpClient::postJson('https://api.zid.sa/v1/orders', [
            'customer' => $order['customer'],
            'items' => $order['items'],
            'total' => $order['total'] ?? 0,
            'currency' => $order['currency'] ?? 'SAR',
        ], $this->auth());
    }

    /**
     * بعد نجاح الدفع عبر رؤية باي، سجّل الدفع على الطلب في زد.
     * $payment: ['id', 'gateway', 'amount', 'currency'] من نتيجة $pay->create()/verify()
     */
    public function markOrderPaid(string $orderId, array $payment): array
    {
        if ($this->mock) {
            return ['order_id' => $orderId, 'status' => 'paid', 'payment_id' => $payment['id'] ?? '', 'gateway' => $payment['gateway'] ?? ''];
        }
        return HttpClient::postJson('https://api.zid.sa/v1/orders/' . urlencode($orderId) . '/pay', [
            'payment_id' => $payment['id'] ?? '',
            'gateway' => $payment['gateway'] ?? '',
            'amount' => $payment['amount'] ?? 0,
            'currency' => $payment['currency'] ?? 'SAR',
        ], $this->auth());
    }
}
