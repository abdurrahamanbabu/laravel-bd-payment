<?php

declare(strict_types=1);

namespace Abdurrahaman\PaymentGateway\Contracts;

use Abdurrahaman\PaymentGateway\Responses\PaymentResponse;

interface PaymentGatewayInterface
{
    /**
     * Initiate a payment.
     *
     * @param  array<string, mixed>  $data
     */
    public function pay(array $data): PaymentResponse;

    /**
     * Verify a payment with the provider.
     *
     * @param  array<string, mixed>  $data
     */
    public function verify(array $data): PaymentResponse;

    /**
     * Refund a payment (if supported by the gateway).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws \Abdurrahaman\PaymentGateway\Exceptions\UnsupportedOperationException
     */
    public function refund(array $data): PaymentResponse;

    /**
     * Get the gateway identifier.
     */
    public function getName(): string;
}
