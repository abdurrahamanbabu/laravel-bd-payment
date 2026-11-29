<?php

declare(strict_types=1);

namespace Abdurrahaman\PaymentGateway\Contracts;

interface PaymentResponseInterface
{
    public function isSuccessful(): bool;

    public function getStatus(): string;

    public function getGateway(): string;

    public function getTransactionId(): ?string;

    public function getOrderId(): ?string;

    public function getAmount(): ?float;

    public function getCurrency(): ?string;

    public function getPaymentUrl(): ?string;

    public function getMessage(): ?string;

    /**
     * @return array<string, mixed>
     */
    public function getData(): array;

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array;
}
