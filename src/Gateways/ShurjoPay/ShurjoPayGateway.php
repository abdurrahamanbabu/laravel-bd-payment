<?php

declare(strict_types=1);

namespace Abdurrahaman\PaymentGateway\Gateways\ShurjoPay;

use Abdurrahaman\PaymentGateway\Events\PaymentInitiated;
use Abdurrahaman\PaymentGateway\Events\PaymentVerified;
use Abdurrahaman\PaymentGateway\Exceptions\GatewayException;
use Abdurrahaman\PaymentGateway\Exceptions\VerificationException;
use Abdurrahaman\PaymentGateway\Gateways\AbstractGateway;
use Abdurrahaman\PaymentGateway\Responses\PaymentResponse;
use Illuminate\Support\Facades\Cache;

/**
 * ShurjoPay REST API integration.
 *
 * Official: https://shurjopay.com.bd/frontend-developers/direct-integration-with-api
 *
 * Flow: get_token → checkout → verification
 */
class ShurjoPayGateway extends AbstractGateway
{
    public function getName(): string
    {
        return 'shurjopay';
    }

    protected function baseUrl(): string
    {
        return $this->isSandbox()
            ? rtrim((string) $this->getConfig('sandbox_base_url', 'https://sandbox.shurjopayment.com/api'), '/')
            : rtrim((string) $this->getConfig('production_base_url', 'https://engine.shurjopayment.com/api'), '/');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function pay(array $data): PaymentResponse
    {
        $this->validateRequired($data, ['amount', 'order_id']);

        $tokenData = $this->getToken();
        $token = $tokenData['token'];
        $storeId = $tokenData['store_id'] ?? null;

        $prefix = $this->getConfig('prefix', 'SP');
        $orderId = str_starts_with((string) $data['order_id'], (string) $prefix)
            ? (string) $data['order_id']
            : $prefix.(string) $data['order_id'];

        $payload = [
            'prefix' => $prefix,
            'token' => $token,
            'return_url' => $data['return_url'] ?? $this->getConfig('return_url'),
            'cancel_url' => $data['cancel_url'] ?? $this->getConfig('cancel_url'),
            'store_id' => $storeId,
            'amount' => $data['amount'],
            'order_id' => $orderId,
            'currency' => $data['currency'] ?? 'BDT',
            'customer_name' => $data['customer_name'] ?? 'Customer',
            'customer_address' => $data['customer_address'] ?? 'Dhaka',
            'customer_phone' => $data['customer_phone'] ?? '01700000000',
            'customer_city' => $data['customer_city'] ?? 'Dhaka',
            'customer_post_code' => $data['customer_postcode'] ?? '1212',
            'client_ip' => $data['client_ip'] ?? request()?->ip() ?? '127.0.0.1',
        ];

        if (! empty($data['customer_email'])) {
            $payload['customer_email'] = $data['customer_email'];
        }

        // Optional customer / shipping fields
        foreach ([
            'customer_state',
            'customer_country',
            'shipping_address',
            'shipping_city',
            'shipping_country',
            'received_person_name',
            'shipping_phone_number',
            'discount_amount',
            'disc_percent',
        ] as $optional) {
            if (array_key_exists($optional, $data) && $data[$optional] !== null && $data[$optional] !== '') {
                $payload[$optional] = $data[$optional];
            }
        }

        // Custom merchant values (returned on verification as value1..value4)
        foreach (['value1', 'value2', 'value3', 'value4'] as $customKey) {
            if (array_key_exists($customKey, $data) && $data[$customKey] !== null) {
                $value = $data[$customKey];
                // ShurjoPay expects strings; encode arrays/objects as JSON
                $payload[$customKey] = is_scalar($value) ? (string) $value : json_encode($value);
            }
        }

        // Also accept nested "extra" / "custom" map → value1..value4 or arbitrary keys
        $extra = $data['extra'] ?? $data['custom'] ?? [];
        if (is_array($extra)) {
            foreach ($extra as $key => $value) {
                if (in_array($key, ['value1', 'value2', 'value3', 'value4'], true) || str_starts_with((string) $key, 'value')) {
                    $payload[$key] = is_scalar($value) ? (string) $value : json_encode($value);
                }
            }
            // If extra is a plain list of up to 4 values without keys
            if (array_is_list($extra) && $extra !== []) {
                foreach (array_slice($extra, 0, 4) as $i => $value) {
                    $payload['value'.($i + 1)] = is_scalar($value) ? (string) $value : json_encode($value);
                }
            }
        }

        $response = $this->http()
            ->withToken($token)
            ->asForm()
            ->post($this->baseUrl().'/secret-pay', $payload);

        // Some environments use /checkout
        if (! $response->successful()) {
            $response = $this->http()
                ->withToken($token)
                ->post($this->baseUrl().'/checkout', $payload);
        }

        $body = $response->json() ?? [];

        if (! $response->successful() || empty($body['checkout_url'] ?? $body['payment_url'] ?? null)) {
            $this->log('error', 'ShurjoPay initiate failed', ['status' => $response->status()]);

            return PaymentResponse::failure(
                gateway: $this->getName(),
                message: $body['message'] ?? $body['sp_message'] ?? 'Failed to initiate ShurjoPay payment',
                orderId: $orderId,
                data: $body,
            );
        }

        $paymentUrl = $body['checkout_url'] ?? $body['payment_url'] ?? null;

        $paymentResponse = PaymentResponse::success(
            gateway: $this->getName(),
            status: PaymentResponse::STATUS_PENDING,
            transactionId: $body['sp_order_id'] ?? $body['order_id'] ?? null,
            orderId: $orderId,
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
     * @param  array<string, mixed>  $data  order_id (sp_order_id) required
     */
    public function verify(array $data): PaymentResponse
    {
        $orderId = $data['order_id'] ?? $data['sp_order_id'] ?? $data['transaction_id'] ?? null;

        if (! $orderId) {
            throw new VerificationException('order_id or sp_order_id is required for ShurjoPay verification');
        }

        $tokenData = $this->getToken();
        $token = $tokenData['token'];

        $response = $this->http()
            ->withToken($token)
            ->post($this->baseUrl().'/verification', [
                'order_id' => $orderId,
            ]);

        $body = $response->json();

        // API sometimes returns a list
        if (is_array($body) && isset($body[0]) && is_array($body[0])) {
            $body = $body[0];
        }

        $body = is_array($body) ? $body : [];

        if (! $response->successful()) {
            throw new VerificationException(
                $body['sp_message'] ?? $body['message'] ?? 'ShurjoPay verification failed',
                context: $body,
            );
        }

        $spCode = (string) ($body['sp_code'] ?? $body['bank_status'] ?? '');
        $status = $this->normalizeStatus(
            $spCode === '1000' ? 'successful' : ($body['bank_status'] ?? $body['sp_message'] ?? 'failed')
        );

        if ($status === PaymentResponse::STATUS_SUCCESSFUL) {
            $verified = PaymentResponse::success(
                gateway: $this->getName(),
                status: $status,
                transactionId: $body['bank_trx_id'] ?? $body['order_id'] ?? $orderId,
                orderId: $body['customer_order_id'] ?? $body['order_id'] ?? $orderId,
                amount: isset($body['amount']) ? (float) $body['amount'] : null,
                currency: $body['currency'] ?? 'BDT',
                message: $body['sp_message'] ?? 'Payment verified successfully',
                data: $body,
            );
        } else {
            $verified = PaymentResponse::failure(
                gateway: $this->getName(),
                message: $body['sp_message'] ?? 'Payment not successful',
                status: $status,
                transactionId: $body['bank_trx_id'] ?? $orderId,
                orderId: $body['customer_order_id'] ?? $orderId,
                data: $body,
            );
        }

        event(new PaymentVerified($verified, $this->getName()));

        return $verified;
    }

    /**
     * @return array{token: string, store_id?: mixed, token_type?: string, expires_in?: mixed}
     */
    protected function getToken(): array
    {
        $cacheKey = 'shurjopay_token_'.md5((string) $this->getConfig('username'));

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && ! empty($cached['token'])) {
            return $cached;
        }

        $response = $this->http()->post($this->baseUrl().'/get_token', [
            'username' => $this->getConfig('username'),
            'password' => $this->getConfig('password'),
        ]);

        if (! $response->successful()) {
            throw new GatewayException('Unable to obtain ShurjoPay token. Check credentials.');
        }

        $body = $response->json() ?? [];
        $token = $body['token'] ?? null;

        if (! $token) {
            throw new GatewayException('ShurjoPay token response missing token.');
        }

        $data = [
            'token' => $token,
            'store_id' => $body['store_id'] ?? null,
            'token_type' => $body['token_type'] ?? 'Bearer',
            'expires_in' => $body['expires_in'] ?? 900,
        ];

        // Token valid ~15 minutes
        Cache::put($cacheKey, $data, now()->addMinutes(12));

        return $data;
    }
}
