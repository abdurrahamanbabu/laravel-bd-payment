<?php

declare(strict_types=1);

namespace Abdurrahaman\PaymentGateway\Facades;

use Abdurrahaman\PaymentGateway\Contracts\PaymentGatewayInterface;
use Abdurrahaman\PaymentGateway\Services\PaymentManager;
use Illuminate\Support\Facades\Facade;

/**
 * @method static PaymentGatewayInterface gateway(?string $name = null)
 * @method static void extend(string $name, string $class)
 * @method static array available()
 *
 * @see \Abdurrahaman\PaymentGateway\Services\PaymentManager
 */
class Payment extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return PaymentManager::class;
    }
}
