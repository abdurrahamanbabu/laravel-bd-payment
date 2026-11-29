<?php

declare(strict_types=1);

namespace Abdurrahaman\PaymentGateway\Http\Controllers;

use Abdurrahaman\PaymentGateway\Events\PaymentCancelled;
use Abdurrahaman\PaymentGateway\Events\PaymentFailed;
use Abdurrahaman\PaymentGateway\Events\PaymentSuccessful;
use Abdurrahaman\PaymentGateway\Facades\Payment;
use Abdurrahaman\PaymentGateway\Responses\PaymentResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class PaymentCallbackController extends Controller
{
    /**
     * Handle browser redirect callbacks (success / fail / cancel).
     * Always re-verifies with the provider — never trusts query/body alone.
     */
    public function handle(Request $request, string $gateway)
    {
        $gateway = strtolower($gateway);
        $payload = array_merge($request->query(), $request->all());

        $idempotencyKey = 'payment_callback_'.md5($gateway.json_encode($payload));

        if (Cache::has($idempotencyKey)) {
            return response()->json(['message' => 'Duplicate callback ignored'], 200);
        }

        try {
            $manager = Payment::gateway($gateway);
            $verificationData = $this->mapVerificationData($gateway, $payload);
            $result = $manager->verify($verificationData);

            Cache::put($idempotencyKey, true, now()->addHours(24));

            $this->dispatchStatusEvent($result, $gateway);

            return response()->json($result->toArray());
        } catch (\Throwable $e) {
            Log::warning('[PaymentCallback] Verification failed', [
                'gateway' => $gateway,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Callback processing failed',
            ], 400);
        }
    }

    /**
     * Handle server-to-server IPN / webhooks.
     */
    public function ipn(Request $request, string $gateway)
    {
        return $this->handle($request, $gateway);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function mapVerificationData(string $gateway, array $payload): array
    {
        return match ($gateway) {
            'bkash' => [
                'payment_id' => $payload['paymentID'] ?? $payload['payment_id'] ?? null,
                'order_id' => $payload['merchantInvoiceNumber'] ?? $payload['order_id'] ?? null,
            ],
            'nagad' => [
                'payment_id' => $payload['payment_ref_id'] ?? $payload['paymentRefId'] ?? null,
                'order_id' => $payload['order_id'] ?? $payload['orderId'] ?? null,
            ],
            'sslcommerz' => [
                'val_id' => $payload['val_id'] ?? null,
                'tran_id' => $payload['tran_id'] ?? null,
                'order_id' => $payload['tran_id'] ?? null,
                'amount' => $payload['amount'] ?? null,
            ],
            'shurjopay' => [
                'order_id' => $payload['order_id'] ?? $payload['sp_order_id'] ?? null,
            ],
            'aamarpay' => [
                'order_id' => $payload['mer_txnid'] ?? $payload['tran_id'] ?? $payload['order_id'] ?? null,
                'amount' => $payload['amount'] ?? null,
            ],
            'paystation' => [
                'order_id' => $payload['invoice_number'] ?? $payload['order_id'] ?? null,
                'transaction_id' => $payload['trx_id'] ?? null,
            ],
            'eps' => [
                'transaction_id' => $payload['merchantTransactionId'] ?? $payload['transaction_id'] ?? null,
                'order_id' => $payload['CustomerOrderId'] ?? $payload['order_id'] ?? null,
            ],
            'portpos' => [
                'transaction_id' => $payload['invoice'] ?? $payload['invoice_id'] ?? null,
                'amount' => $payload['amount'] ?? null,
            ],
            default => $payload,
        };
    }

    protected function dispatchStatusEvent(PaymentResponse $result, string $gateway): void
    {
        match ($result->getStatus()) {
            PaymentResponse::STATUS_SUCCESSFUL => event(new PaymentSuccessful($result, $gateway)),
            PaymentResponse::STATUS_FAILED => event(new PaymentFailed($result, $gateway)),
            PaymentResponse::STATUS_CANCELLED => event(new PaymentCancelled($result, $gateway)),
            default => null,
        };
    }
}
