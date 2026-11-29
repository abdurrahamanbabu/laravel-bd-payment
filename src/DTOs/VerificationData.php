<?php

declare(strict_types=1);

namespace Abdurrahaman\PaymentGateway\DTOs;

final class VerificationData
{
    /**
     * @param  array<string, mixed>  $extra
     */
    public function __construct(
        public readonly ?string $transactionId = null,
        public readonly ?string $orderId = null,
        public readonly ?string $paymentId = null,
        public readonly ?float $amount = null,
        public readonly array $extra = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            transactionId: $data['transaction_id'] ?? $data['trx_id'] ?? $data['payment_ref_id'] ?? null,
            orderId: $data['order_id'] ?? $data['invoice'] ?? $data['tran_id'] ?? null,
            paymentId: $data['payment_id'] ?? $data['paymentID'] ?? null,
            amount: isset($data['amount']) ? (float) $data['amount'] : null,
            extra: $data['extra'] ?? [],
        );
    }
}
