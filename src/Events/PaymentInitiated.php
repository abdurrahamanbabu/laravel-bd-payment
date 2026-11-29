<?php

declare(strict_types=1);

namespace Abdurrahaman\PaymentGateway\Events;

use Abdurrahaman\PaymentGateway\Responses\PaymentResponse;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PaymentInitiated
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly PaymentResponse $response,
        public readonly string $gateway,
    ) {}
}
