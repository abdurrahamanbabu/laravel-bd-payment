<?php

declare(strict_types=1);

namespace Abdurrahaman\PaymentGateway\Gateways\EPS;

use Abdurrahaman\PaymentGateway\Events\PaymentInitiated;
use Abdurrahaman\PaymentGateway\Events\PaymentVerified;
use Abdurrahaman\PaymentGateway\Exceptions\GatewayException;
use Abdurrahaman\PaymentGateway\Exceptions\VerificationException;
use Abdurrahaman\PaymentGateway\Gateways\AbstractGateway;
use Abdurrahaman\PaymentGateway\Responses\PaymentResponse;
use Illuminate\Support\Facades\Cache;

/**
 * EPS (Easy Payment System) integration.
 *
 * Official site: https://www.eps.com.bd/
 * Auth: JWT token + HMAC-SHA512 hash.
 *
 * Flow: GetToken → InitializeEPS → CheckMerchantTransactionStatus
 */
class EPSGateway extends AbstractGateway
{
    public function getName(): string
    {
        return 'eps';
    }

    protected function baseUrl(): string
    {
        return $this->isSandbox()
            ? rtrim((string) $this->getConfig('sandbox_base_url', 'https://sandboxpgapi.eps.com.bd'), '/')
            : rtrim((string) $this->getConfig('production_base_url', 'https://pgapi.eps.com.bd'), '/');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function pay(array $data): PaymentResponse
    {
        $this->validateRequired($data, ['amount', 'order_id']);

        $token = $this->getToken();

        $merchantTransactionId = $data['merchant_transaction_id']
            ?? (string) $data['order_id'].substr((string) time(), -6);

        $hash = $this->generateHash($merchantTransactionId);

        $payload = [
            'merchantId' => $this->getConfig('merchant_id'),
            'storeId' => $this->getConfig('store_id'),
            'CustomerOrderId' => (string) $data['order_id'],
            'merchantTransactionId' => $merchantTransactionId,
            'transactionTypeId' => $data['transaction_type_id'] ?? 1,
            'totalAmount' => (float) $data['amount'],
            'hashValue' => $hash,
            'customerName' => $data['customer_name'] ?? 'Customer',
            'customerEmail' => $data['customer_email'] ?? 'customer@example.com',
            'customerAddress' => $data['customer_address'] ?? 'Dhaka',
            'customerCity' => $data['customer_city'] ?? 'Dhaka',
            'customerState' => $data['customer_state'] ?? 'Dhaka',
            'customerPostcode' => $data['customer_postcode'] ?? '1212',
            'customerCountry' => $data['customer_country'] ?? 'BD',
            'customerPhone' => $data['customer_phone'] ?? '01700000000',
            'redirectUrl' => $data['return_url'] ?? $data['success_url'] ?? '',
            'cancelUrl' => $data['cancel_url'] ?? '',
        ];

        $response = $this->http()
            ->withToken($token)
            ->post($this->baseUrl().'/v1/EPSEngine/InitializeEPS', $payload);

        $body = $response->json() ?? [];

        $paymentUrl = $body['RedirectURL'] ?? $body['redirectUrl'] ?? $body['data']['RedirectURL'] ?? null;

        if (! $response->successful() || ! $paymentUrl) {
            return PaymentResponse::failure(
                gateway: $this->getName(),
                message: $body['ErrorMessage'] ?? $body['message'] ?? 'Failed to initialize EPS payment',
                orderId: (string) $data['order_id'],
                data: $body,
            );
        }

        $paymentResponse = PaymentResponse::success(
            gateway: $this->getName(),
            status: PaymentResponse::STATUS_PENDING,
            transactionId: $merchantTransactionId,
            orderId: (string) $data['order_id'],
            amount: (float) $data['amount'],
            currency: $data['currency'] ?? 'BDT',
            paymentUrl: $paymentUrl,
            message: 'Payment initiated successfully',
            data: $body,
        );

        event(new PaymentInitiated($paymentResponse, $this->getName()));

        return $paymentResponse;
    }

    /**
     * @param  array<string, mixed>  $data  transaction_id (merchantTransactionId) required
     */
    public function verify(array $data): PaymentResponse
    {
        $trxId = $data['transaction_id'] ?? $data['merchant_transaction_id'] ?? $data['order_id'] ?? null;

        if (! $trxId) {
            throw new VerificationException('transaction_id is required for EPS verification');
        }

        $token = $this->getToken();
        $hash = $this->generateHash((string) $trxId);

        $response = $this->http()
            ->withToken($token)
            ->post($this->baseUrl().'/v1/EPSEngine/CheckMerchantTransactionStatus', [
                'merchantId' => $this->getConfig('merchant_id'),
                'storeId' => $this->getConfig('store_id'),
                'merchantTransactionId' => $trxId,
                'hashValue' => $hash,
            ]);

        $body = $response->json() ?? [];

        $statusRaw = $body['TransactionStatus'] ?? $body['status'] ?? $body['Status'] ?? 'pending';
        $status = $this->normalizeStatus((string) $statusRaw);

        if ($status === PaymentResponse::STATUS_SUCCESSFUL) {
            $verified = PaymentResponse::success(
                gateway: $this->getName(),
                status: $status,
                transactionId: $body['EPSTransactionId'] ?? $trxId,
                orderId: $body['CustomerOrderId'] ?? $data['order_id'] ?? null,
                amount: isset($body['TotalAmount']) ? (float) $body['TotalAmount'] : null,
                currency: 'BDT',
                message: 'Payment verified successfully',
                data: $body,
            );
        } else {
            $verified = PaymentResponse::failure(
                gateway: $this->getName(),
                message: $body['ErrorMessage'] ?? 'Payment not successful',
                status: $status,
                transactionId: $trxId,
                data: $body,
            );
        }

        event(new PaymentVerified($verified, $this->getName()));

        return $verified;
    }

    protected function getToken(): string
    {
        $cacheKey = 'eps_token_'.md5((string) $this->getConfig('username'));

        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = $this->http()->post($this->baseUrl().'/v1/Auth/GetToken', [
            'userName' => $this->getConfig('username'),
            'password' => $this->getConfig('password'),
        ]);

        if (! $response->successful()) {
            throw new GatewayException('Unable to obtain EPS token. Check credentials.');
        }

        $token = $response->json('token') ?? $response->json('Token') ?? $response->json('data.token');

        if (! $token) {
            throw new GatewayException('EPS token response missing token.');
        }

        Cache::put($cacheKey, $token, now()->addMinutes(50));

        return $token;
    }

    protected function generateHash(string $merchantTransactionId): string
    {
        $hashKey = (string) $this->getConfig('hash_key');
        $raw = $this->getConfig('merchant_id').$merchantTransactionId.$this->getConfig('store_id');

        return base64_encode(hash_hmac('sha512', $raw, $hashKey, true));
    }
}
