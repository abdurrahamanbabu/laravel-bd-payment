<?php

declare(strict_types=1);

namespace Abdurrahaman\PaymentGateway\Gateways\Bkash;

use Abdurrahaman\PaymentGateway\Events\PaymentInitiated;
use Abdurrahaman\PaymentGateway\Events\PaymentVerified;
use Abdurrahaman\PaymentGateway\Exceptions\GatewayException;
use Abdurrahaman\PaymentGateway\Exceptions\VerificationException;
use Abdurrahaman\PaymentGateway\Gateways\AbstractGateway;
use Abdurrahaman\PaymentGateway\Responses\PaymentResponse;
use Illuminate\Support\Facades\Cache;

/**
 * bKash Tokenized Checkout integration.
 *
 * Official docs: https://developer.bka.sh/
 *
 * Flow: Grant Token → Create Payment → (customer pays) → Execute Payment → Query/Verify
 */
class BkashGateway extends AbstractGateway
{
    protected ?string $idToken = null;

    public function getName(): string
    {
        return 'bkash';
    }

    protected function baseUrl(): string
    {
        return $this->isSandbox()
            ? rtrim((string) $this->getConfig('sandbox_base_url', 'https://tokenized.sandbox.bka.sh/v1.2.0-beta'), '/')
            : rtrim((string) $this->getConfig('production_base_url', 'https://tokenized.pay.bka.sh/v1.2.0-beta'), '/');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function pay(array $data): PaymentResponse
    {
        $this->validateRequired($data, ['amount', 'order_id']);

        $token = $this->grantToken();

        $payload = [
            'mode' => '0011',
            'payerReference' => $data['customer_phone'] ?? $data['payer_reference'] ?? ' ',
            'callbackURL' => $data['return_url'] ?? $data['callback_url'] ?? $this->getConfig('callback_url'),
            'amount' => (string) $data['amount'],
            'currency' => $data['currency'] ?? 'BDT',
            'intent' => $data['intent'] ?? 'sale',
            'merchantInvoiceNumber' => (string) $data['order_id'],
        ];

        if (! empty($data['merchant_association_info'])) {
            $payload['merchantAssociationInfo'] = $data['merchant_association_info'];
        }

        $response = $this->http()
            ->withHeaders([
                'Authorization' => $token,
                'X-APP-Key' => $this->getConfig('app_key'),
            ])
            ->post($this->baseUrl().'/tokenized/checkout/create', $payload);

        if (! $response->successful()) {
            $this->log('error', 'Create payment failed', ['body' => $response->json()]);

            return PaymentResponse::failure(
                gateway: $this->getName(),
                message: $response->json('statusMessage') ?? $response->json('message') ?? 'Failed to create bKash payment',
                data: $response->json() ?? [],
            );
        }

        $body = $response->json();

        $paymentResponse = PaymentResponse::success(
            gateway: $this->getName(),
            status: PaymentResponse::STATUS_PENDING,
            transactionId: $body['paymentID'] ?? null,
            orderId: (string) $data['order_id'],
            amount: (float) $data['amount'],
            currency: $data['currency'] ?? 'BDT',
            paymentUrl: $body['bkashURL'] ?? null,
            message: 'Payment initiated successfully',
            data: $body,
        );

        event(new PaymentInitiated($paymentResponse, $this->getName()));

        return $paymentResponse;
    }

    /**
     * Execute payment after customer verification (required for tokenized checkout).
     *
     * @param  array<string, mixed>  $data  Must contain payment_id
     */
    public function execute(array $data): PaymentResponse
    {
        $this->validateRequired($data, ['payment_id']);

        $token = $this->grantToken();

        $response = $this->http()
            ->withHeaders([
                'Authorization' => $token,
                'X-APP-Key' => $this->getConfig('app_key'),
            ])
            ->post($this->baseUrl().'/tokenized/checkout/execute', [
                'paymentID' => $data['payment_id'],
            ]);

        $body = $response->json() ?? [];

        if (! $response->successful() || ($body['transactionStatus'] ?? '') !== 'Completed') {
            return PaymentResponse::failure(
                gateway: $this->getName(),
                message: $body['statusMessage'] ?? 'Payment execution failed',
                transactionId: $data['payment_id'],
                data: $body,
            );
        }

        return PaymentResponse::success(
            gateway: $this->getName(),
            status: PaymentResponse::STATUS_SUCCESSFUL,
            transactionId: $body['trxID'] ?? $body['paymentID'] ?? $data['payment_id'],
            orderId: $body['merchantInvoiceNumber'] ?? null,
            amount: isset($body['amount']) ? (float) $body['amount'] : null,
            currency: $body['currency'] ?? 'BDT',
            message: 'Payment completed successfully',
            data: $body,
        );
    }

    /**
     * @param  array<string, mixed>  $data  payment_id required
     */
    public function verify(array $data): PaymentResponse
    {
        $this->validateRequired($data, ['payment_id']);

        $token = $this->grantToken();

        $response = $this->http()
            ->withHeaders([
                'Authorization' => $token,
                'X-APP-Key' => $this->getConfig('app_key'),
            ])
            ->post($this->baseUrl().'/tokenized/checkout/payment/status', [
                'paymentID' => $data['payment_id'],
            ]);

        // Fallback to query endpoint if status endpoint differs by API version
        if (! $response->successful()) {
            $response = $this->http()
                ->withHeaders([
                    'Authorization' => $token,
                    'X-APP-Key' => $this->getConfig('app_key'),
                ])
                ->get($this->baseUrl().'/tokenized/checkout/payment/status/'.$data['payment_id']);
        }

        $body = $response->json() ?? [];

        if (! $response->successful()) {
            throw new VerificationException(
                $body['statusMessage'] ?? 'Unable to verify bKash payment',
                context: $body,
            );
        }

        $status = $this->normalizeStatus($body['transactionStatus'] ?? $body['status'] ?? 'pending');

        $verified = PaymentResponse::success(
            gateway: $this->getName(),
            status: $status,
            transactionId: $body['trxID'] ?? $body['paymentID'] ?? $data['payment_id'],
            orderId: $body['merchantInvoiceNumber'] ?? $data['order_id'] ?? null,
            amount: isset($body['amount']) ? (float) $body['amount'] : null,
            currency: $body['currency'] ?? 'BDT',
            message: $body['statusMessage'] ?? 'Payment verified',
            data: $body,
        );

        // Only mark success when provider confirms Completed
        if ($status !== PaymentResponse::STATUS_SUCCESSFUL) {
            $verified = PaymentResponse::failure(
                gateway: $this->getName(),
                message: $body['statusMessage'] ?? 'Payment not successful',
                status: $status,
                transactionId: $body['trxID'] ?? $data['payment_id'],
                orderId: $body['merchantInvoiceNumber'] ?? null,
                data: $body,
            );
        }

        event(new PaymentVerified($verified, $this->getName()));

        return $verified;
    }

    /**
     * @param  array<string, mixed>  $data  payment_id, trx_id, amount required
     */
    public function refund(array $data): PaymentResponse
    {
        $this->validateRequired($data, ['payment_id', 'trx_id', 'amount']);

        $token = $this->grantToken();

        $response = $this->http()
            ->withHeaders([
                'Authorization' => $token,
                'X-APP-Key' => $this->getConfig('app_key'),
            ])
            ->post($this->baseUrl().'/tokenized/checkout/payment/refund', [
                'paymentID' => $data['payment_id'],
                'trxID' => $data['trx_id'],
                'amount' => (string) $data['amount'],
                'sku' => $data['sku'] ?? 'N/A',
                'reason' => $data['reason'] ?? 'Customer request',
            ]);

        $body = $response->json() ?? [];

        if (! $response->successful()) {
            return PaymentResponse::failure(
                gateway: $this->getName(),
                message: $body['statusMessage'] ?? 'Refund failed',
                data: $body,
            );
        }

        return PaymentResponse::success(
            gateway: $this->getName(),
            status: PaymentResponse::STATUS_REFUNDED,
            transactionId: $body['refundTrxID'] ?? $data['trx_id'],
            amount: (float) $data['amount'],
            message: 'Refund processed successfully',
            data: $body,
        );
    }

    protected function grantToken(): string
    {
        $cacheKey = 'bkash_id_token_'.md5(($this->getConfig('app_key') ?? '').($this->getConfig('username') ?? ''));

        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = $this->http()
            ->withHeaders([
                'username' => $this->getConfig('username'),
                'password' => $this->getConfig('password'),
            ])
            ->post($this->baseUrl().'/tokenized/checkout/token/grant', [
                'app_key' => $this->getConfig('app_key'),
                'app_secret' => $this->getConfig('app_secret'),
            ]);

        if (! $response->successful()) {
            throw new GatewayException(
                'Unable to obtain bKash access token. Check credentials.',
                context: ['status' => $response->status()],
            );
        }

        $token = $response->json('id_token');

        if (! $token) {
            throw new GatewayException('bKash token response missing id_token.');
        }

        // Token typically valid ~1 hour; cache slightly less
        Cache::put($cacheKey, $token, now()->addMinutes(50));

        return $token;
    }
}
