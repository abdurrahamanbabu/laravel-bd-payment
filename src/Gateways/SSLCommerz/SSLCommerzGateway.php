<?php

declare(strict_types=1);

namespace Abdurrahaman\PaymentGateway\Gateways\SSLCommerz;

use Abdurrahaman\PaymentGateway\Events\PaymentInitiated;
use Abdurrahaman\PaymentGateway\Events\PaymentVerified;
use Abdurrahaman\PaymentGateway\Exceptions\VerificationException;
use Abdurrahaman\PaymentGateway\Gateways\AbstractGateway;
use Abdurrahaman\PaymentGateway\Responses\PaymentResponse;

/**
 * SSLCommerz API v4 integration.
 *
 * Official: https://developer.sslcommerz.com/
 *
 * Flow: Create Session → redirect to GatewayPageURL → IPN / Order Validation
 */
class SSLCommerzGateway extends AbstractGateway
{
    public function getName(): string
    {
        return 'sslcommerz';
    }

    protected function baseUrl(): string
    {
        return $this->isSandbox()
            ? rtrim((string) $this->getConfig('sandbox_base_url', 'https://sandbox.sslcommerz.com'), '/')
            : rtrim((string) $this->getConfig('production_base_url', 'https://securepay.sslcommerz.com'), '/');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function pay(array $data): PaymentResponse
    {
        $this->validateRequired($data, ['amount', 'order_id']);

        $payload = [
            'store_id' => $this->getConfig('store_id'),
            'store_passwd' => $this->getConfig('store_password'),
            'total_amount' => $data['amount'],
            'currency' => $data['currency'] ?? 'BDT',
            'tran_id' => (string) $data['order_id'],
            'success_url' => $data['return_url'] ?? $data['success_url'] ?? $this->getConfig('success_url'),
            'fail_url' => $data['fail_url'] ?? $this->getConfig('fail_url'),
            'cancel_url' => $data['cancel_url'] ?? $this->getConfig('cancel_url'),
            'ipn_url' => $data['ipn_url'] ?? $this->getConfig('ipn_url'),
            'cus_name' => $data['customer_name'] ?? $data['cus_name'] ?? 'Customer',
            'cus_email' => $data['customer_email'] ?? $data['cus_email'] ?? 'customer@example.com',
            'cus_phone' => $data['customer_phone'] ?? $data['cus_phone'] ?? '01700000000',
            'cus_add1' => $data['customer_address'] ?? $data['cus_add1'] ?? 'Dhaka',
            'cus_city' => $data['customer_city'] ?? $data['cus_city'] ?? 'Dhaka',
            'cus_country' => $data['customer_country'] ?? 'Bangladesh',
            'shipping_method' => $data['shipping_method'] ?? 'NO',
            'product_name' => $data['description'] ?? $data['product_name'] ?? 'Product',
            'product_category' => $data['product_category'] ?? 'general',
            'product_profile' => $data['product_profile'] ?? 'general',
        ];

        $response = $this->http()
            ->asForm()
            ->post($this->baseUrl().'/gwprocess/v4/api.php', $payload);

        $body = $response->json() ?? [];

        if (($body['status'] ?? '') !== 'SUCCESS' || empty($body['GatewayPageURL'])) {
            $this->log('error', 'SSLCommerz session create failed', ['status' => $body['status'] ?? null]);

            return PaymentResponse::failure(
                gateway: $this->getName(),
                message: $body['failedreason'] ?? 'Failed to create SSLCommerz session',
                orderId: (string) $data['order_id'],
                data: $body,
            );
        }

        $paymentResponse = PaymentResponse::success(
            gateway: $this->getName(),
            status: PaymentResponse::STATUS_PENDING,
            transactionId: $body['sessionkey'] ?? null,
            orderId: (string) $data['order_id'],
            amount: (float) $data['amount'],
            currency: $data['currency'] ?? 'BDT',
            paymentUrl: $body['GatewayPageURL'],
            message: 'Payment session created successfully',
            data: $body,
        );

        event(new PaymentInitiated($paymentResponse, $this->getName()));

        return $paymentResponse;
    }

    /**
     * Verify via Order Validation API. Never trust redirect params alone.
     *
     * @param  array<string, mixed>  $data  val_id or tran_id + amount recommended
     */
    public function verify(array $data): PaymentResponse
    {
        $valId = $data['val_id'] ?? null;
        $tranId = $data['order_id'] ?? $data['tran_id'] ?? null;

        if (! $valId && ! $tranId) {
            throw new VerificationException('val_id or tran_id is required for SSLCommerz verification');
        }

        $query = [
            'val_id' => $valId,
            'store_id' => $this->getConfig('store_id'),
            'store_passwd' => $this->getConfig('store_password'),
            'format' => 'json',
        ];

        if ($valId) {
            $response = $this->http()->get($this->baseUrl().'/validator/api/validationserverAPI.php', $query);
        } else {
            // Alternative: transaction query by tran_id if supported
            $query['tran_id'] = $tranId;
            $response = $this->http()->get($this->baseUrl().'/validator/api/merchantTransIDvalidationAPI.php', [
                'tran_id' => $tranId,
                'store_id' => $this->getConfig('store_id'),
                'store_passwd' => $this->getConfig('store_password'),
                'format' => 'json',
            ]);
        }

        $body = $response->json() ?? [];

        $statusCode = strtoupper((string) ($body['status'] ?? ''));
        $normalized = $this->normalizeStatus($statusCode === 'VALID' || $statusCode === 'VALIDATED' ? 'successful' : $statusCode);

        // Amount validation when provided
        if (isset($data['amount']) && isset($body['amount']) && (float) $body['amount'] != (float) $data['amount']) {
            throw new VerificationException('Amount mismatch during SSLCommerz verification');
        }

        if ($normalized === PaymentResponse::STATUS_SUCCESSFUL) {
            $verified = PaymentResponse::success(
                gateway: $this->getName(),
                status: $normalized,
                transactionId: $body['bank_tran_id'] ?? $body['val_id'] ?? null,
                orderId: $body['tran_id'] ?? $tranId,
                amount: isset($body['amount']) ? (float) $body['amount'] : null,
                currency: $body['currency'] ?? 'BDT',
                message: 'Payment verified successfully',
                data: $body,
            );
        } else {
            $verified = PaymentResponse::failure(
                gateway: $this->getName(),
                message: $body['error'] ?? 'Payment validation failed',
                status: $normalized,
                transactionId: $body['bank_tran_id'] ?? null,
                orderId: $body['tran_id'] ?? $tranId,
                data: $body,
            );
        }

        event(new PaymentVerified($verified, $this->getName()));

        return $verified;
    }
}
