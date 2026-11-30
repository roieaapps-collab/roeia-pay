<?php
declare(strict_types=1);

namespace Roeia\Pay;

use Illuminate\Support\ServiceProvider;
use RoeiaPay\RoeiaPay;

class RoeiaPayServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/roeia-pay.php', 'roeia-pay');

        $this->app->singleton(RoeiaPay::class, function ($app) {
            $cfg = $app['config']['roeia-pay'];
            return new RoeiaPay([
                'gateway' => $cfg['gateway'],
                'mode' => $cfg['mode'],
                'mock' => (bool) $cfg['mock'],
                'paymob' => $cfg['paymob'] ?? [],
                'fawry' => $cfg['fawry'] ?? [],
                'moyasar' => $cfg['moyasar'] ?? [],
                'hyperpay' => $cfg['hyperpay'] ?? [],
                'tap' => $cfg['tap'] ?? [],
                'paytabs' => $cfg['paytabs'] ?? [],
            ]);
        });

        $this->app->alias(RoeiaPay::class, 'roeia-pay');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/roeia-pay.php' => config_path('roeia-pay.php'),
            ], 'roeia-pay-config');
        }
    }
}
