<?php

declare(strict_types=1);

namespace Abdurrahaman\PaymentGateway\Gateways\Nagad;

use Abdurrahaman\PaymentGateway\Events\PaymentInitiated;
use Abdurrahaman\PaymentGateway\Events\PaymentVerified;
use Abdurrahaman\PaymentGateway\Exceptions\GatewayException;
use Abdurrahaman\PaymentGateway\Exceptions\VerificationException;
use Abdurrahaman\PaymentGateway\Gateways\AbstractGateway;
use Abdurrahaman\PaymentGateway\Responses\PaymentResponse;

/**
 * Nagad Online Payment Gateway (RSA-based).
 *
 * Official flow uses merchant private key + Nagad PG public key.
 * Docs distributed via merchant onboarding (Integration Guide v3.x).
 *
 * Flow: Initialize (encrypted) → Complete → redirect → Verify by paymentRefId
 */
class NagadGateway extends AbstractGateway
{
    public function getName(): string
    {
        return 'nagad';
    }

    protected function baseUrl(): string
    {
        return $this->isSandbox()
            ? rtrim((string) $this->getConfig('sandbox_base_url', 'https://sandboxapi.mynagad.com/api/dfs'), '/')
            : rtrim((string) $this->getConfig('production_base_url', 'https://api.mynagad.com/api/dfs'), '/');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function pay(array $data): PaymentResponse
    {
        $this->validateRequired($data, ['amount', 'order_id']);

        $merchantId = $this->getConfig('merchant_id');
        $orderId = (string) $data['order_id'];
        $datetime = now()->format('YmdHis');
        $challenge = bin2hex(random_bytes(16));

        $sensitiveData = [
            'merchantId' => $merchantId,
            'datetime' => $datetime,
            'orderId' => $orderId,
            'challenge' => $challenge,
        ];

        $encrypted = $this->encrypt(json_encode($sensitiveData, JSON_THROW_ON_ERROR));
        $signature = $this->sign(json_encode($sensitiveData, JSON_THROW_ON_ERROR));

        $initPayload = [
            'datetime' => $datetime,
            'orderId' => $orderId,
            'challenge' => $challenge,
            'accountNumber' => $this->getConfig('merchant_number'),
            'amount' => (string) $data['amount'],
            'currency' => $data['currency'] ?? 'BDT',
            'merchantCallbackURL' => $data['return_url'] ?? $data['callback_url'] ?? '',
        ];

        // Initialize
        $initResponse = $this->http()
            ->withHeaders([
                'X-KM-Api-Version' => 'v-0.2.0',
                'X-KM-IP-V4' => $data['client_ip'] ?? request()?->ip() ?? '127.0.0.1',
                'X-KM-Client-Type' => $data['client_type'] ?? 'PC_WEB',
                'X-KM-Signature' => $signature,
            ])
            ->post($this->baseUrl()."/check-out/initialize/{$merchantId}/{$orderId}", [
                'dateTime' => $datetime,
                'sensitiveData' => $encrypted,
                'signature' => $signature,
            ]);

        $initBody = $initResponse->json() ?? [];

        if (! $initResponse->successful() || empty($initBody['sensitiveData'])) {
            $this->log('error', 'Nagad initialize failed');

            return PaymentResponse::failure(
                gateway: $this->getName(),
                message: $initBody['message'] ?? 'Nagad payment initialization failed',
                orderId: $orderId,
                data: $initBody,
            );
        }

        $decrypted = $this->decrypt($initBody['sensitiveData']);
        $paymentRefId = $decrypted['paymentReferenceId'] ?? $decrypted['paymentRefId'] ?? null;

        if (! $paymentRefId) {
            throw new GatewayException('Nagad initialize response missing paymentReferenceId');
        }

        // Complete
        $completeSensitive = [
            'merchantId' => $merchantId,
            'orderId' => $orderId,
            'currencyCode' => $data['currency'] ?? 'BDT',
            'amount' => (string) $data['amount'],
            'challenge' => $decrypted['challenge'] ?? $challenge,
        ];

        $completeEncrypted = $this->encrypt(json_encode($completeSensitive, JSON_THROW_ON_ERROR));
        $completeSignature = $this->sign(json_encode($completeSensitive, JSON_THROW_ON_ERROR));

        $completeResponse = $this->http()
            ->withHeaders([
                'X-KM-Api-Version' => 'v-0.2.0',
                'X-KM-IP-V4' => $data['client_ip'] ?? request()?->ip() ?? '127.0.0.1',
                'X-KM-Client-Type' => $data['client_type'] ?? 'PC_WEB',
            ])
            ->post($this->baseUrl()."/check-out/complete/{$paymentRefId}", [
                'paymentRefId' => $paymentRefId,
                'sensitiveData' => $completeEncrypted,
                'signature' => $completeSignature,
            ]);

        $completeBody = $completeResponse->json() ?? [];

        $callBackUrl = $completeBody['callBackUrl'] ?? $completeBody['callbackUrl'] ?? null;

        if (! $completeResponse->successful() || ! $callBackUrl) {
            return PaymentResponse::failure(
                gateway: $this->getName(),
                message: $completeBody['message'] ?? 'Nagad payment complete failed',
                orderId: $orderId,
                transactionId: $paymentRefId,
                data: $completeBody,
            );
        }

        $paymentResponse = PaymentResponse::success(
            gateway: $this->getName(),
            status: PaymentResponse::STATUS_PENDING,
            transactionId: $paymentRefId,
            orderId: $orderId,
            amount: (float) $data['amount'],
            currency: $data['currency'] ?? 'BDT',
            paymentUrl: $callBackUrl,
            message: 'Payment initiated successfully',
            data: array_merge($initBody, $completeBody),
        );

        event(new PaymentInitiated($paymentResponse, $this->getName()));

        return $paymentResponse;
    }

    /**
     * @param  array<string, mixed>  $data  payment_id / payment_ref_id required
     */
    public function verify(array $data): PaymentResponse
    {
        $paymentRefId = $data['payment_id'] ?? $data['payment_ref_id'] ?? $data['transaction_id'] ?? null;

        if (! $paymentRefId) {
            throw new VerificationException('payment_id / payment_ref_id is required for Nagad verification');
        }

        $response = $this->http()
            ->get($this->baseUrl()."/verify/payment/{$paymentRefId}");

        $body = $response->json() ?? [];

        if (! $response->successful()) {
            throw new VerificationException(
                $body['message'] ?? 'Nagad verification failed',
                context: $body,
            );
        }

        $status = $this->normalizeStatus($body['status'] ?? $body['statusCode'] ?? 'pending');

        // statusCode 000 = Success
        if (($body['statusCode'] ?? '') === '000') {
            $status = PaymentResponse::STATUS_SUCCESSFUL;
        }

        if ($status === PaymentResponse::STATUS_SUCCESSFUL) {
            $verified = PaymentResponse::success(
                gateway: $this->getName(),
                status: $status,
                transactionId: $body['issuerPaymentRefNo'] ?? $paymentRefId,
                orderId: $body['orderId'] ?? $data['order_id'] ?? null,
                amount: isset($body['amount']) ? (float) $body['amount'] : null,
                currency: 'BDT',
                message: 'Payment verified successfully',
                data: $body,
            );
        } else {
            $verified = PaymentResponse::failure(
                gateway: $this->getName(),
                message: $body['status'] ?? 'Payment not successful',
                status: $status,
                transactionId: $paymentRefId,
                orderId: $body['orderId'] ?? null,
                data: $body,
            );
        }

        event(new PaymentVerified($verified, $this->getName()));

        return $verified;
    }

    protected function encrypt(string $data): string
    {
        $publicKey = $this->normalizeKey((string) $this->getConfig('public_key'), 'PUBLIC');

        $key = openssl_pkey_get_public($publicKey);
        if ($key === false) {
            throw new GatewayException('Invalid Nagad public key');
        }

        $encrypted = '';
        if (! openssl_public_encrypt($data, $encrypted, $key, OPENSSL_PKCS1_PADDING)) {
            throw new GatewayException('Nagad encryption failed');
        }

        return base64_encode($encrypted);
    }

    protected function decrypt(string $encryptedData): array
    {
        $privateKey = $this->normalizeKey((string) $this->getConfig('private_key'), 'PRIVATE');

        $key = openssl_pkey_get_private($privateKey);
        if ($key === false) {
            throw new GatewayException('Invalid Nagad private key');
        }

        $decrypted = '';
        if (! openssl_private_decrypt(base64_decode($encryptedData), $decrypted, $key, OPENSSL_PKCS1_PADDING)) {
            throw new GatewayException('Nagad decryption failed');
        }

        $result = json_decode($decrypted, true);

        return is_array($result) ? $result : [];
    }

    protected function sign(string $data): string
    {
        $privateKey = $this->normalizeKey((string) $this->getConfig('private_key'), 'PRIVATE');

        $key = openssl_pkey_get_private($privateKey);
        if ($key === false) {
            throw new GatewayException('Invalid Nagad private key for signing');
        }

        $signature = '';
        if (! openssl_sign($data, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new GatewayException('Nagad signing failed');
        }

        return base64_encode($signature);
    }

    protected function normalizeKey(string $key, string $type): string
    {
        $key = trim($key);
        if (str_contains($key, 'BEGIN')) {
            return $key;
        }

        $header = $type === 'PUBLIC'
            ? "-----BEGIN PUBLIC KEY-----\n"
            : "-----BEGIN PRIVATE KEY-----\n";
        $footer = $type === 'PUBLIC'
            ? "\n-----END PUBLIC KEY-----"
            : "\n-----END PRIVATE KEY-----";

        return $header.chunk_split($key, 64, "\n").$footer;
    }
}
