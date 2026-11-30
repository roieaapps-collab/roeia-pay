<?php
declare(strict_types=1);

namespace Roeia\Pay\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \RoeiaPay\Payment create(float $amount, string $currency, array $options = [])
 * @method static \RoeiaPay\Payment verify(string $paymentId)
 * @method static \RoeiaPay\Payment refund(string $paymentId, ?float $amount = null)
 * @method static bool verifyWebhook(array $payload, ?string $signature = null)
 * @method static static useGateway(string $name)
 */
class RoeiaPay extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'roeia-pay';
    }
}
