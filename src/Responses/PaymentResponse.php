<?php

declare(strict_types=1);

namespace Abdurrahaman\PaymentGateway\Responses;

use Abdurrahaman\PaymentGateway\Contracts\PaymentResponseInterface;
use JsonSerializable;

class PaymentResponse implements PaymentResponseInterface, JsonSerializable
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_SUCCESSFUL = 'successful';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REFUNDED = 'refunded';

    public const STATUS_EXPIRED = 'expired';

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        protected bool $success,
        protected string $status,
        protected string $gateway,
        protected ?string $transactionId = null,
        protected ?string $orderId = null,
        protected ?float $amount = null,
        protected ?string $currency = null,
        protected ?string $paymentUrl = null,
        protected ?string $message = null,
        protected array $data = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function success(
        string $gateway,
        string $status = self::STATUS_PENDING,
        ?string $transactionId = null,
        ?string $orderId = null,
        ?float $amount = null,
        ?string $currency = 'BDT',
        ?string $paymentUrl = null,
        ?string $message = null,
        array $data = [],
    ): self {
        return new self(
            success: true,
            status: $status,
            gateway: $gateway,
            transactionId: $transactionId,
            orderId: $orderId,
            amount: $amount,
            currency: $currency,
            paymentUrl: $paymentUrl,
            message: $message ?? 'Payment initiated successfully',
            data: $data,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function failure(
        string $gateway,
        string $message,
        string $status = self::STATUS_FAILED,
        ?string $transactionId = null,
        ?string $orderId = null,
        array $data = [],
    ): self {
        return new self(
            success: false,
            status: $status,
            gateway: $gateway,
            transactionId: $transactionId,
            orderId: $orderId,
            message: $message,
            data: $data,
        );
    }

    public function isSuccessful(): bool
    {
        return $this->success;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getGateway(): string
    {
        return $this->gateway;
    }

    public function getTransactionId(): ?string
    {
        return $this->transactionId;
    }

    public function getOrderId(): ?string
    {
        return $this->orderId;
    }

    public function getAmount(): ?float
    {
        return $this->amount;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    public function getPaymentUrl(): ?string
    {
        return $this->paymentUrl;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        return $this->data;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'success' => $this->success,
            'status' => $this->status,
            'gateway' => $this->gateway,
            'transaction_id' => $this->transactionId,
            'order_id' => $this->orderId,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'payment_url' => $this->paymentUrl,
            'message' => $this->message,
            'data' => $this->data,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
