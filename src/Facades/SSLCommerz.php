<?php

declare(strict_types=1);

namespace Abdurrahaman\PaymentGateway\Facades;

use Abdurrahaman\PaymentGateway\Responses\PaymentResponse;
use Illuminate\Support\Facades\Facade;

/**
 * @method static PaymentResponse pay(array $data)
 * @method static PaymentResponse verify(array $data)
 * @method static PaymentResponse refund(array $data)
 * @method static string getName()
 *
 * @see \Abdurrahaman\PaymentGateway\Gateways\SSLCommerz\SSLCommerzGateway
 */
class SSLCommerz extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'payment.gateway.sslcommerz';
    }
}
