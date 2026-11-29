<?php

declare(strict_types=1);

namespace Abdurrahaman\PaymentGateway\Gateways\PayStation;

use Abdurrahaman\PaymentGateway\Events\PaymentInitiated;
use Abdurrahaman\PaymentGateway\Events\PaymentVerified;
use Abdurrahaman\PaymentGateway\Exceptions\VerificationException;
use Abdurrahaman\PaymentGateway\Gateways\AbstractGateway;
use Abdurrahaman\PaymentGateway\Responses\PaymentResponse;

/**
 * PayStation (Service Hub Limited) integration.
 *
 * Docs: https://paystation.com.bd/documentation
 *
 * Flow: Initiate → payment_url → status / callback
 */
class PayStationGateway extends AbstractGateway
{
    public function getName(): string
    {
        return 'paystation';
    }

    protected function baseUrl(): string
    {
        return $this->isSandbox()
            ? rtrim((string) $this->getConfig('sandbox_base_url', 'https://sandbox.paystation.com.bd'), '/')
            : rtrim((string) $this->getConfig('production_base_url', 'https://api.paystation.com.bd'), '/');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function pay(array $data): PaymentResponse
    {
        $this->validateRequired($data, ['amount', 'order_id']);

        $payload = [
            'merchantId' => $this->getConfig('merchant_id'),
            'password' => $this->getConfig('password'),
            'invoice_number' => (string) $data['order_id'],
            'currency' => $data['currency'] ?? 'BDT',
            'payment_amount' => $data['amount'],
            'reference' => $data['description'] ?? $data['reference'] ?? (string) $data['order_id'],
            'cust_name' => $data['customer_name'] ?? 'Customer',
            'cust_phone' => $data['customer_phone'] ?? '01700000000',
            'cust_email' => $data['customer_email'] ?? 'customer@example.com',
            'cust_address' => $data['customer_address'] ?? 'Dhaka',
            'callback_url' => $data['return_url'] ?? $data['callback_url'] ?? $this->getConfig('callback_url'),
            'checkout_items' => $data['checkout_items'] ?? $data['description'] ?? 'Order',
        ];

        $response = $this->http()
            ->asForm()
            ->post($this->baseUrl().'/api/payment/initiate', $payload);

        // Alternate path used by some integrations
        if (! $response->successful()) {
            $response = $this->http()
                ->post($this->baseUrl().'/payment/initiate', $payload);
        }

        $body = $response->json() ?? [];

        $paymentUrl = $body['payment_url'] ?? $body['checkout_url'] ?? $body['data']['payment_url'] ?? null;

        if (! $paymentUrl) {
            return PaymentResponse::failure(
                gateway: $this->getName(),
                message: $body['message'] ?? 'Failed to initiate PayStation payment',
                orderId: (string) $data['order_id'],
                data: $body,
            );
        }

        $paymentResponse = PaymentResponse::success(
            gateway: $this->getName(),
            status: PaymentResponse::STATUS_PENDING,
            transactionId: $body['invoice_number'] ?? $data['order_id'],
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
     * @param  array<string, mixed>  $data  order_id (invoice_number) required
     */
    public function verify(array $data): PaymentResponse
    {
        $invoice = $data['order_id'] ?? $data['invoice_number'] ?? null;
        $trxId = $data['transaction_id'] ?? $data['trx_id'] ?? null;

        if (! $invoice && ! $trxId) {
            throw new VerificationException('order_id or transaction_id is required for PayStation verification');
        }

        $payload = [
            'merchantId' => $this->getConfig('merchant_id'),
            'password' => $this->getConfig('password'),
        ];

        if ($invoice) {
            $payload['invoice_number'] = $invoice;
        }
        if ($trxId) {
            $payload['trx_id'] = $trxId;
        }

        $response = $this->http()
            ->asForm()
            ->post($this->baseUrl().'/api/transaction/status', $payload);

        $body = $response->json() ?? [];

        $statusRaw = $body['status'] ?? $body['trx_status'] ?? $body['data']['status'] ?? 'pending';
        $status = $this->normalizeStatus((string) $statusRaw);

        if ($status === PaymentResponse::STATUS_SUCCESSFUL) {
            $verified = PaymentResponse::success(
                gateway: $this->getName(),
                status: $status,
                transactionId: $body['trx_id'] ?? $body['transaction_id'] ?? $trxId,
                orderId: $body['invoice_number'] ?? $invoice,
                amount: isset($body['amount']) ? (float) $body['amount'] : null,
                currency: 'BDT',
                message: 'Payment verified successfully',
                data: $body,
            );
        } else {
            $verified = PaymentResponse::failure(
                gateway: $this->getName(),
                message: $body['message'] ?? 'Payment not successful',
                status: $status,
                transactionId: $body['trx_id'] ?? $trxId,
                orderId: $body['invoice_number'] ?? $invoice,
                data: $body,
            );
        }

        event(new PaymentVerified($verified, $this->getName()));

        return $verified;
    }
}
