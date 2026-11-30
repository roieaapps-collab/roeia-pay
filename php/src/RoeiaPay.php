<?php
declare(strict_types=1);

namespace RoeiaPay;

use RoeiaPay\Gateways\FawryGateway;
use RoeiaPay\Gateways\HyperpayGateway;
use RoeiaPay\Gateways\MoyasarGateway;
use RoeiaPay\Gateways\PaymobGateway;
use RoeiaPay\Gateways\CheckoutGateway;
use RoeiaPay\Gateways\MyfatoorahGateway;
use RoeiaPay\Gateways\PaytabsGateway;
use RoeiaPay\Gateways\StripeGateway;
use RoeiaPay\Gateways\TapGateway;

/**
 * رؤية باي — واجهة دفع موحدة.
 *
 * $pay = new RoeiaPay([
 *   'gateway' => 'paymob',          // paymob | fawry | moyasar | hyperpay | tap | paytabs | stripe | myfatoorah | checkout
 *   'mode'    => 'sandbox',         // sandbox | live
 *   'mock'    => true,              // true = محاكاة من غير مفاتيح حقيقية
 *   'paymob'  => ['api_key' => '...', 'integration_id' => 123, 'iframe_id' => 456],
 *   'fawry'   => ['merchant_code' => '...', 'security_key' => '...'],
 *   'moyasar' => ['secret_key' => 'sk_test_...', 'publishable_key' => 'pk_test_...'],
 * ]);
 *
 * $payment = $pay->create(250.00, 'EGP', [
 *   'order_id' => 'ORD-1001',
 *   'description' => 'طلب متجر',
 *   'customer' => ['name' => 'أحمد', 'email' => 'a@example.com', 'phone' => '01000000000'],
 *   'return_url' => 'https://mystore.com/thank-you',
 * ]);
 * // $payment->redirectUrl — وجّه العميل إليه
 * // $pay->verify($payment->id) — تحقق من الحالة
 * // $pay->refund($payment->id, 100) — استرداد
 */
class RoeiaPay
{
    private GatewayInterface $gateway;
    private bool $mock;
    private string $mode;

    public function __construct(private array $config)
    {
        $gatewayName = strtolower((string) ($config['gateway'] ?? 'paymob'));
        $this->mode = strtolower((string) ($config['mode'] ?? 'sandbox'));
        // الوضع الحي ممنوع من غير مفاتيح حقيقية.
        $this->mock = (bool) ($config['mock'] ?? ($this->mode === 'sandbox' && $this->hasNoKeys($gatewayName)));
        $gatewayConfig = $config[$gatewayName] ?? [];
        $this->gateway = match ($gatewayName) {
            'paymob' => new PaymobGateway($gatewayConfig, $this->mock),
            'fawry' => new FawryGateway($gatewayConfig, $this->mock),
            'moyasar' => new MoyasarGateway($gatewayConfig, $this->mock),
            'hyperpay' => new HyperpayGateway($gatewayConfig, $this->mock, $this->mode),
            'tap' => new TapGateway($gatewayConfig, $this->mock),
            'paytabs' => new PaytabsGateway($gatewayConfig, $this->mock),
            'stripe' => new StripeGateway($gatewayConfig, $this->mock),
            'myfatoorah' => new MyfatoorahGateway($gatewayConfig, $this->mock, $this->mode),
            'checkout' => new CheckoutGateway($gatewayConfig, $this->mock, $this->mode),
            default => throw new RoeiaPayException("بوابة غير مدعومة: $gatewayName — المدعوم: paymob, fawry, moyasar, hyperpay, tap, paytabs, stripe, myfatoorah, checkout"),
        };
    }

    private function hasNoKeys(string $gateway): bool
    {
        $c = $this->config[$gateway] ?? [];
        return empty($c);
    }

    public function gatewayName(): string { return $this->gateway->name(); }
    public function isMock(): bool { return $this->mock; }
    public function mode(): string { return $this->mode; }

    /** بدّل البوابة من غير ما تعيد بناء الكائن. */
    public function useGateway(string $name): self
    {
        $this->config['gateway'] = $name;
        $gatewayConfig = $this->config[$name] ?? [];
        $this->gateway = match (strtolower($name)) {
            'paymob' => new PaymobGateway($gatewayConfig, $this->mock),
            'fawry' => new FawryGateway($gatewayConfig, $this->mock),
            'moyasar' => new MoyasarGateway($gatewayConfig, $this->mock),
            'hyperpay' => new HyperpayGateway($gatewayConfig, $this->mock, $this->mode),
            'tap' => new TapGateway($gatewayConfig, $this->mock),
            'paytabs' => new PaytabsGateway($gatewayConfig, $this->mock),
            'stripe' => new StripeGateway($gatewayConfig, $this->mock),
            'myfatoorah' => new MyfatoorahGateway($gatewayConfig, $this->mock, $this->mode),
            'checkout' => new CheckoutGateway($gatewayConfig, $this->mock, $this->mode),
            default => throw new RoeiaPayException("بوابة غير مدعومة: $name"),
        };
        return $this;
    }

    /**
     * @param float $amount المبلغ (مثال: 250.00)
     * @param string $currency EGP | SAR | USD | KWD | AED | QAR | BHD
     * @param array $options order_id, description, customer[name,email,phone], return_url, callback_url
     */
    public function create(float $amount, string $currency, array $options = []): Payment
    {
        if ($amount <= 0) {
            throw new RoeiaPayException('المبلغ يجب أن يكون أكبر من صفر');
        }
        $currency = strtoupper($currency);
        if (!in_array($currency, ['EGP', 'SAR', 'USD', 'KWD', 'AED', 'QAR', 'BHD'], true)) {
            throw new RoeiaPayException("عملة غير مدعومة: $currency — المدعوم: EGP, SAR, USD, KWD, AED, QAR, BHD");
        }
        $data = [
            'amount' => $amount,
            'currency' => $currency,
            'order_id' => $options['order_id'] ?? ('ORD-' . date('YmdHis')),
            'description' => $options['description'] ?? null,
            'customer' => $options['customer'] ?? [],
            'return_url' => $options['return_url'] ?? null,
            'callback_url' => $options['callback_url'] ?? null,
            'payment_method' => $options['payment_method'] ?? null,
        ];
        return $this->gateway->createPayment($data);
    }

    public function verify(string $paymentId): Payment
    {
        if ($paymentId === '') {
            throw new RoeiaPayException('رقم الدفع فارغ');
        }
        return $this->gateway->verifyPayment($paymentId);
    }

    public function refund(string $paymentId, ?float $amount = null): Payment
    {
        if ($amount !== null && $amount <= 0) {
            throw new RoeiaPayException('مبلغ الاسترداد يجب أن يكون أكبر من صفر');
        }
        return $this->gateway->refund($paymentId, $amount);
    }

    public function verifyWebhook(array $payload, ?string $signature = null): bool
    {
        return $this->gateway->verifyWebhook($payload, $signature);
    }
}
