<?php

declare(strict_types=1);

namespace Abdurrahaman\PaymentGateway\DTOs;

final class PaymentData
{
    /**
     * @param  array<string, mixed>  $extra
     */
    public function __construct(
        public readonly float $amount,
        public readonly string $orderId,
        public readonly string $currency = 'BDT',
        public readonly ?string $customerName = null,
        public readonly ?string $customerEmail = null,
        public readonly ?string $customerPhone = null,
        public readonly ?string $customerAddress = null,
        public readonly ?string $customerCity = null,
        public readonly ?string $customerPostcode = null,
        public readonly ?string $description = null,
        public readonly ?string $returnUrl = null,
        public readonly ?string $cancelUrl = null,
        public readonly ?string $failUrl = null,
        public readonly ?string $ipnUrl = null,
        public readonly array $extra = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            amount: (float) ($data['amount'] ?? 0),
            orderId: (string) ($data['order_id'] ?? $data['invoice'] ?? $data['tran_id'] ?? ''),
            currency: (string) ($data['currency'] ?? 'BDT'),
            customerName: $data['customer_name'] ?? $data['cus_name'] ?? null,
            customerEmail: $data['customer_email'] ?? $data['cus_email'] ?? null,
            customerPhone: $data['customer_phone'] ?? $data['cus_phone'] ?? null,
            customerAddress: $data['customer_address'] ?? $data['cus_add1'] ?? null,
            customerCity: $data['customer_city'] ?? $data['cus_city'] ?? null,
            customerPostcode: $data['customer_postcode'] ?? $data['cus_postcode'] ?? null,
            description: $data['description'] ?? $data['desc'] ?? null,
            returnUrl: $data['return_url'] ?? $data['success_url'] ?? null,
            cancelUrl: $data['cancel_url'] ?? null,
            failUrl: $data['fail_url'] ?? null,
            ipnUrl: $data['ipn_url'] ?? $data['callback_url'] ?? null,
            extra: $data['extra'] ?? [],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'amount' => $this->amount,
            'order_id' => $this->orderId,
            'currency' => $this->currency,
            'customer_name' => $this->customerName,
            'customer_email' => $this->customerEmail,
            'customer_phone' => $this->customerPhone,
            'customer_address' => $this->customerAddress,
            'customer_city' => $this->customerCity,
            'customer_postcode' => $this->customerPostcode,
            'description' => $this->description,
            'return_url' => $this->returnUrl,
            'cancel_url' => $this->cancelUrl,
            'fail_url' => $this->failUrl,
            'ipn_url' => $this->ipnUrl,
            'extra' => $this->extra,
        ], fn ($v) => $v !== null && $v !== []);
    }
}
