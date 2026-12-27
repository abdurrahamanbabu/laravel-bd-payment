<?php

declare(strict_types=1);

namespace Abdurrahaman\PaymentGateway\Gateways\AamarPay;

use Abdurrahaman\PaymentGateway\Events\PaymentInitiated;
use Abdurrahaman\PaymentGateway\Events\PaymentVerified;
use Abdurrahaman\PaymentGateway\Exceptions\VerificationException;
use Abdurrahaman\PaymentGateway\Gateways\AbstractGateway;
use Abdurrahaman\PaymentGateway\Responses\PaymentResponse;

/**
 * AamarPay integration.
 *
 * Official: https://aamarpay.readme.io/
 *
 * Flow: JSON POST initiate → redirect to payment_url → Search Transaction / IPN
 */
class AamarPayGateway extends AbstractGateway
{
    public function getName(): string
    {
        return 'aamarpay';
    }

    protected function baseUrl(): string
    {
        return $this->isSandbox()
            ? rtrim((string) $this->getConfig('sandbox_base_url', 'https://sandbox.aamarpay.com'), '/')
            : rtrim((string) $this->getConfig('production_base_url', 'https://secure.aamarpay.com'), '/');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function pay(array $data): PaymentResponse
    {
        $this->validateRequired($data, ['amount', 'order_id']);

        $payload = [
            'store_id' => $this->getConfig('store_id'),
            'signature_key' => $this->getConfig('signature_key'),
            'tran_id' => (string) $data['order_id'],
            'amount' => (string) $data['amount'],
            'currency' => $data['currency'] ?? 'BDT',
            'success_url' => $data['return_url'] ?? $data['success_url'] ?? $this->getConfig('success_url'),
            'fail_url' => $data['fail_url'] ?? $this->getConfig('fail_url'),
            'cancel_url' => $data['cancel_url'] ?? $this->getConfig('cancel_url'),
            'desc' => $data['description'] ?? $data['desc'] ?? 'Payment',
            'cus_name' => $data['customer_name'] ?? $data['cus_name'] ?? 'Customer',
            'cus_email' => $data['customer_email'] ?? $data['cus_email'] ?? 'customer@example.com',
            'cus_phone' => $data['customer_phone'] ?? $data['cus_phone'] ?? '01700000000',
            'cus_add1' => $data['customer_address'] ?? $data['cus_add1'] ?? 'Dhaka',
            'cus_add2' => $data['cus_add2'] ?? 'Dhaka',
            'cus_city' => $data['customer_city'] ?? $data['cus_city'] ?? 'Dhaka',
            'cus_country' => $data['customer_country'] ?? 'Bangladesh',
            'type' => 'json',
        ];

        try {
            $response = $this->http()
                ->timeout((int) ($this->getConfig('timeout') ?? 60))
                ->asJson()
                ->post($this->baseUrl().'/jsonpost.php', $payload);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            $this->log('error', 'AamarPay connection failed', [
                'url' => $this->baseUrl().'/jsonpost.php',
                'message' => $e->getMessage(),
            ]);

            return PaymentResponse::failure(
                gateway: $this->getName(),
                message: 'Could not connect to AamarPay ('.$this->baseUrl().'). Check server outbound HTTPS access to sandbox.aamarpay.com / secure.aamarpay.com, DNS, and firewall rules. Original: '.$e->getMessage(),
                orderId: (string) $data['order_id'],
                data: ['exception' => 'ConnectionException'],
            );
        }

        $body = $response->json() ?? [];

        // Some responses may come as string JSON
        if (is_string($body)) {
            $decoded = json_decode($body, true);
            $body = is_array($decoded) ? $decoded : [];
        }

        $paymentUrl = $body['payment_url'] ?? null;
        $result = $body['result'] ?? null;

        if (! $paymentUrl || ($result !== true && $result !== 'true')) {
            return PaymentResponse::failure(
                gateway: $this->getName(),
                message: $body['reason'] ?? $body['message'] ?? 'Failed to initiate AamarPay payment',
                orderId: (string) $data['order_id'],
                data: is_array($body) ? $body : [],
            );
        }

        $paymentResponse = PaymentResponse::success(
            gateway: $this->getName(),
            status: PaymentResponse::STATUS_PENDING,
            transactionId: null,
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
     * @param  array<string, mixed>  $data  order_id (request_id / mer_txnid) required
     */
    public function verify(array $data): PaymentResponse
    {
        $requestId = $data['order_id'] ?? $data['request_id'] ?? $data['mer_txnid'] ?? $data['tran_id'] ?? null;

        if (! $requestId) {
            throw new VerificationException('order_id / request_id is required for AamarPay verification');
        }

        $response = $this->http()->get($this->baseUrl().'/api/v1/trxcheck/request.php', [
            'request_id' => $requestId,
            'store_id' => $this->getConfig('store_id'),
            'signature_key' => $this->getConfig('signature_key'),
            'type' => 'json',
        ]);

        $body = $response->json() ?? [];

        $statusCode = (string) ($body['status_code'] ?? $body['pay_status'] ?? '');
        $normalized = $this->normalizeStatus(
            in_array($statusCode, ['2', 'Successful', 'success'], true) ? 'successful' : ($body['pay_status'] ?? $statusCode)
        );

        if (isset($data['amount']) && isset($body['amount']) && (float) $body['amount'] != (float) $data['amount']) {
            throw new VerificationException('Amount mismatch during AamarPay verification');
        }

        if ($normalized === PaymentResponse::STATUS_SUCCESSFUL) {
            $verified = PaymentResponse::success(
                gateway: $this->getName(),
                status: $normalized,
                transactionId: $body['pg_txnid'] ?? $body['bank_trxid'] ?? null,
                orderId: $body['mer_txnid'] ?? $requestId,
                amount: isset($body['amount']) ? (float) $body['amount'] : null,
                currency: $body['currency'] ?? 'BDT',
                message: 'Payment verified successfully',
                data: $body,
            );
        } else {
            $verified = PaymentResponse::failure(
                gateway: $this->getName(),
                message: $body['pay_status'] ?? 'Payment not successful',
                status: $normalized,
                transactionId: $body['pg_txnid'] ?? null,
                orderId: $body['mer_txnid'] ?? $requestId,
                data: $body,
            );
        }

        event(new PaymentVerified($verified, $this->getName()));

        return $verified;
    }
}
