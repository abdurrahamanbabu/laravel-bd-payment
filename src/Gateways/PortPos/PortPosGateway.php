<?php

declare(strict_types=1);

namespace Abdurrahaman\PaymentGateway\Gateways\PortPos;

use Abdurrahaman\PaymentGateway\Events\PaymentInitiated;
use Abdurrahaman\PaymentGateway\Events\PaymentVerified;
use Abdurrahaman\PaymentGateway\Exceptions\VerificationException;
use Abdurrahaman\PaymentGateway\Gateways\AbstractGateway;
use Abdurrahaman\PaymentGateway\Responses\PaymentResponse;

/**
 * PortPos (formerly PortWallet) integration.
 *
 * Official: https://developer.portpos.com/documentation.php
 *
 * Auth: app_key + token = md5(secret_key + timestamp)
 * Flow: Create Invoice → payment URL → IPN validate
 */
class PortPosGateway extends AbstractGateway
{
    public function getName(): string
    {
        return 'portpos';
    }

    protected function baseUrl(): string
    {
        return $this->isSandbox()
            ? rtrim((string) $this->getConfig('sandbox_base_url', 'https://api-sandbox.portpos.com'), '/')
            : rtrim((string) $this->getConfig('production_base_url', 'https://api.portpos.com'), '/');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function pay(array $data): PaymentResponse
    {
        $this->validateRequired($data, ['amount', 'order_id']);

        $timestamp = time();
        $token = md5((string) $this->getConfig('secret_key').$timestamp);

        $payload = [
            'order' => [
                'amount' => (float) $data['amount'],
                'currency' => $data['currency'] ?? 'BDT',
                'redirect_url' => $data['return_url'] ?? $data['success_url'] ?? '',
                'reference' => (string) $data['order_id'],
            ],
            'product' => [
                'name' => $data['description'] ?? $data['product_name'] ?? 'Product',
                'description' => $data['description'] ?? 'Payment',
            ],
            'billing' => [
                'customer' => [
                    'name' => $data['customer_name'] ?? 'Customer',
                    'email' => $data['customer_email'] ?? 'customer@example.com',
                    'phone' => $data['customer_phone'] ?? '01700000000',
                    'address' => [
                        'street' => $data['customer_address'] ?? 'Dhaka',
                        'city' => $data['customer_city'] ?? 'Dhaka',
                        'state' => $data['customer_state'] ?? 'Dhaka',
                        'zipcode' => $data['customer_postcode'] ?? '1212',
                        'country' => $data['customer_country'] ?? 'BD',
                    ],
                ],
            ],
        ];

        $response = $this->http()
            ->withHeaders([
                'Authorization' => 'Bearer '.$this->getConfig('app_key').':'.$token,
            ])
            ->post($this->baseUrl().'/payment/v2/invoice', $payload);

        // Fallback older style
        if (! $response->successful()) {
            $response = $this->http()->post($this->baseUrl().'/api/v1/', [
                'app_key' => $this->getConfig('app_key'),
                'timestamp' => $timestamp,
                'token' => $token,
                'call' => 'gen_invoice',
                'amount' => $data['amount'],
                'currency' => $data['currency'] ?? 'BDT',
                'product_name' => $data['description'] ?? 'Product',
                'product_description' => $data['description'] ?? 'Payment',
                'redirect_url' => $data['return_url'] ?? '',
                'reference' => (string) $data['order_id'],
            ]);
        }

        $body = $response->json() ?? [];

        $invoiceId = $body['data']['invoice_id'] ?? $body['invoice_id'] ?? $body['data']['id'] ?? null;
        $paymentUrl = $body['data']['action']['url']
            ?? $body['payment_url']
            ?? ($invoiceId ? $this->paymentPageUrl($invoiceId) : null);

        if (! $paymentUrl) {
            return PaymentResponse::failure(
                gateway: $this->getName(),
                message: $body['message'] ?? 'Failed to create PortPos invoice',
                orderId: (string) $data['order_id'],
                data: $body,
            );
        }

        $paymentResponse = PaymentResponse::success(
            gateway: $this->getName(),
            status: PaymentResponse::STATUS_PENDING,
            transactionId: $invoiceId,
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
     * @param  array<string, mixed>  $data  transaction_id (invoice_id) + amount recommended
     */
    public function verify(array $data): PaymentResponse
    {
        $invoiceId = $data['transaction_id'] ?? $data['invoice_id'] ?? $data['order_id'] ?? null;
        $amount = $data['amount'] ?? null;

        if (! $invoiceId) {
            throw new VerificationException('invoice_id / transaction_id is required for PortPos verification');
        }

        $timestamp = time();
        $token = md5((string) $this->getConfig('secret_key').$timestamp);

        // IPN validate style
        $url = $this->baseUrl()."/payment/v2/invoice/ipn/{$invoiceId}";
        if ($amount !== null) {
            $url .= '/'.$amount;
        }

        $response = $this->http()
            ->withHeaders([
                'Authorization' => 'Bearer '.$this->getConfig('app_key').':'.$token,
            ])
            ->get($url);

        $body = $response->json() ?? [];

        $statusRaw = $body['data']['status'] ?? $body['status'] ?? 'pending';
        $status = $this->normalizeStatus((string) $statusRaw);

        if ($status === PaymentResponse::STATUS_SUCCESSFUL || ($body['data']['is_paid'] ?? false)) {
            $verified = PaymentResponse::success(
                gateway: $this->getName(),
                status: PaymentResponse::STATUS_SUCCESSFUL,
                transactionId: $invoiceId,
                orderId: $body['data']['reference'] ?? $data['order_id'] ?? null,
                amount: isset($body['data']['amount']) ? (float) $body['data']['amount'] : (float) $amount,
                currency: $body['data']['currency'] ?? 'BDT',
                message: 'Payment verified successfully',
                data: $body,
            );
        } else {
            $verified = PaymentResponse::failure(
                gateway: $this->getName(),
                message: $body['message'] ?? 'Payment not successful',
                status: $status,
                transactionId: $invoiceId,
                data: $body,
            );
        }

        event(new PaymentVerified($verified, $this->getName()));

        return $verified;
    }

    protected function paymentPageUrl(string $invoiceId): string
    {
        if ($this->isSandbox()) {
            return "https://payment-sandbox.portpos.com/payment/?invoice={$invoiceId}";
        }

        return "https://payment.portpos.com/payment/?invoice={$invoiceId}";
    }
}
