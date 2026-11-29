<?php

declare(strict_types=1);

namespace Abdurrahaman\PaymentGateway\Services;

use Abdurrahaman\PaymentGateway\Contracts\PaymentGatewayInterface;
use Abdurrahaman\PaymentGateway\Exceptions\GatewayException;
use Abdurrahaman\PaymentGateway\Gateways\AamarPay\AamarPayGateway;
use Abdurrahaman\PaymentGateway\Gateways\Bkash\BkashGateway;
use Abdurrahaman\PaymentGateway\Gateways\EPS\EPSGateway;
use Abdurrahaman\PaymentGateway\Gateways\Nagad\NagadGateway;
use Abdurrahaman\PaymentGateway\Gateways\PayStation\PayStationGateway;
use Abdurrahaman\PaymentGateway\Gateways\PortPos\PortPosGateway;
use Abdurrahaman\PaymentGateway\Gateways\ShurjoPay\ShurjoPayGateway;
use Abdurrahaman\PaymentGateway\Gateways\SSLCommerz\SSLCommerzGateway;
use Illuminate\Contracts\Container\Container;

class PaymentManager
{
    /**
     * @var array<string, class-string<PaymentGatewayInterface>>
     */
    protected array $gateways = [
        'bkash' => BkashGateway::class,
        'nagad' => NagadGateway::class,
        'sslcommerz' => SSLCommerzGateway::class,
        'shurjopay' => ShurjoPayGateway::class,
        'aamarpay' => AamarPayGateway::class,
        'paystation' => PayStationGateway::class,
        'eps' => EPSGateway::class,
        'portpos' => PortPosGateway::class,
    ];

    /**
     * @var array<string, PaymentGatewayInterface>
     */
    protected array $resolved = [];

    public function __construct(
        protected Container $container,
    ) {}

    public function gateway(?string $name = null): PaymentGatewayInterface
    {
        $name = strtolower($name ?? (string) config('payment-gateway.default', 'bkash'));

        if (isset($this->resolved[$name])) {
            return $this->resolved[$name];
        }

        if (! isset($this->gateways[$name])) {
            throw new GatewayException("Payment gateway [{$name}] is not supported.");
        }

        $config = config("payment-gateway.gateways.{$name}", []);

        if (empty($config['enabled']) && array_key_exists('enabled', $config) && $config['enabled'] === false) {
            throw new GatewayException("Payment gateway [{$name}] is disabled in configuration.");
        }

        $environment = config('payment-gateway.environment', 'sandbox');
        $config['environment'] = $environment;

        $gateway = $this->container->make($this->gateways[$name], ['config' => $config]);

        $this->resolved[$name] = $gateway;

        return $gateway;
    }

    /**
     * @param  class-string<PaymentGatewayInterface>  $class
     */
    public function extend(string $name, string $class): void
    {
        $this->gateways[strtolower($name)] = $class;
        unset($this->resolved[strtolower($name)]);
    }

    /**
     * @return array<int, string>
     */
    public function available(): array
    {
        return array_keys($this->gateways);
    }
}
