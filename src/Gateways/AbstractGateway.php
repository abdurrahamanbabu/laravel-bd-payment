<?php

declare(strict_types=1);

namespace Abdurrahaman\PaymentGateway\Gateways;

use Abdurrahaman\PaymentGateway\Contracts\PaymentGatewayInterface;
use Abdurrahaman\PaymentGateway\Exceptions\GatewayException;
use Abdurrahaman\PaymentGateway\Exceptions\UnsupportedOperationException;
use Abdurrahaman\PaymentGateway\Responses\PaymentResponse;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

abstract class AbstractGateway implements PaymentGatewayInterface
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        protected array $config = [],
    ) {}

    abstract public function getName(): string;

    /**
     * @param  array<string, mixed>  $data
     */
    abstract public function pay(array $data): PaymentResponse;

    /**
     * @param  array<string, mixed>  $data
     */
    abstract public function verify(array $data): PaymentResponse;

    /**
     * @param  array<string, mixed>  $data
     */
    public function refund(array $data): PaymentResponse
    {
        throw new UnsupportedOperationException(
            sprintf('Refund is not supported by the %s gateway via this package, or is not available through the official API.', $this->getName())
        );
    }

    protected function isSandbox(): bool
    {
        $env = $this->config['environment']
            ?? config('payment-gateway.environment', 'sandbox');

        return in_array(strtolower((string) $env), ['sandbox', 'test', 'development'], true);
    }

    protected function getConfig(string $key, mixed $default = null): mixed
    {
        return $this->config[$key] ?? $default;
    }

    protected function http(): PendingRequest
    {
        return Http::timeout((int) ($this->config['timeout'] ?? 60))
            ->connectTimeout((int) ($this->config['connect_timeout'] ?? 15))
            ->acceptJson()
            ->withOptions([
                'verify' => ! $this->isSandbox() || ($this->config['verify_ssl'] ?? true),
            ]);
    }

    /**
     * Validate required payment fields.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $required
     *
     * @throws GatewayException
     */
    protected function validateRequired(array $data, array $required): void
    {
        $missing = [];

        foreach ($required as $field) {
            if (! isset($data[$field]) || $data[$field] === '' || $data[$field] === null) {
                $missing[] = $field;
            }
        }

        if ($missing !== []) {
            throw new GatewayException(
                sprintf('Missing required fields for %s: %s', $this->getName(), implode(', ', $missing))
            );
        }
    }

    /**
     * Safe log without sensitive data.
     *
     * @param  array<string, mixed>  $context
     */
    protected function log(string $level, string $message, array $context = []): void
    {
        $sensitive = ['password', 'secret', 'private_key', 'app_secret', 'token', 'authorization', 'signature_key', 'hash_key'];

        foreach ($sensitive as $key) {
            if (isset($context[$key])) {
                $context[$key] = '***REDACTED***';
            }
        }

        Log::log($level, sprintf('[%s] %s', $this->getName(), $message), $context);
    }

    /**
     * Map provider status string to normalized status.
     */
    protected function normalizeStatus(string $status): string
    {
        $status = strtolower(trim($status));

        return match (true) {
            in_array($status, ['success', 'successful', 'completed', 'paid', 'valid', '000', 'approved'], true) => PaymentResponse::STATUS_SUCCESSFUL,
            in_array($status, ['pending', 'initiated', 'created', 'processing', 'inprogress'], true) => PaymentResponse::STATUS_PENDING,
            in_array($status, ['failed', 'failure', 'error', 'declined', 'invalid'], true) => PaymentResponse::STATUS_FAILED,
            in_array($status, ['cancelled', 'canceled', 'abort'], true) => PaymentResponse::STATUS_CANCELLED,
            in_array($status, ['refunded', 'refund'], true) => PaymentResponse::STATUS_REFUNDED,
            in_array($status, ['expired', 'timeout'], true) => PaymentResponse::STATUS_EXPIRED,
            default => PaymentResponse::STATUS_PENDING,
        };
    }
}
