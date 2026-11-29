<?php

declare(strict_types=1);

namespace Abdurrahaman\PaymentGateway;

use Abdurrahaman\PaymentGateway\Services\PaymentManager;
use Illuminate\Support\ServiceProvider;

class PaymentGatewayServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/../config/payment-gateway.php',
            'payment-gateway'
        );

        $this->app->singleton(PaymentManager::class, function ($app) {
            return new PaymentManager($app);
        });

        $this->app->alias(PaymentManager::class, 'payment-gateway');

        // Bind individual gateways for facades
        $gateways = [
            'bkash' => \Abdurrahaman\PaymentGateway\Gateways\Bkash\BkashGateway::class,
            'nagad' => \Abdurrahaman\PaymentGateway\Gateways\Nagad\NagadGateway::class,
            'sslcommerz' => \Abdurrahaman\PaymentGateway\Gateways\SSLCommerz\SSLCommerzGateway::class,
            'shurjopay' => \Abdurrahaman\PaymentGateway\Gateways\ShurjoPay\ShurjoPayGateway::class,
            'aamarpay' => \Abdurrahaman\PaymentGateway\Gateways\AamarPay\AamarPayGateway::class,
            'paystation' => \Abdurrahaman\PaymentGateway\Gateways\PayStation\PayStationGateway::class,
            'eps' => \Abdurrahaman\PaymentGateway\Gateways\EPS\EPSGateway::class,
            'portpos' => \Abdurrahaman\PaymentGateway\Gateways\PortPos\PortPosGateway::class,
        ];

        foreach ($gateways as $name => $class) {
            $this->app->bind("payment.gateway.{$name}", function ($app) use ($name, $class) {
                $config = config("payment-gateway.gateways.{$name}", []);
                $config['environment'] = config('payment-gateway.environment', 'sandbox');

                return $app->make($class, ['config' => $config]);
            });
        }
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/payment-gateway.php' => config_path('payment-gateway.php'),
            ], 'payment-gateway-config');
        }

        $this->loadRoutesFrom(__DIR__.'/../routes/payment.php');
    }
}
