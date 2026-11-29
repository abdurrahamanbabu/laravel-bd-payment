<?php

declare(strict_types=1);

use Abdurrahaman\PaymentGateway\Responses\PaymentResponse;

it('creates a successful response', function () {
    $response = PaymentResponse::success(
        gateway: 'bkash',
        status: PaymentResponse::STATUS_PENDING,
        transactionId: 'TXN-1',
        orderId: 'ORD-1',
        amount: 100.0,
        currency: 'BDT',
        paymentUrl: 'https://example.com/pay',
    );

    expect($response->isSuccessful())->toBeTrue()
        ->and($response->getGateway())->toBe('bkash')
        ->and($response->getTransactionId())->toBe('TXN-1')
        ->and($response->getAmount())->toBe(100.0)
        ->and($response->toArray())->toHaveKeys([
            'success', 'status', 'gateway', 'transaction_id', 'order_id',
            'amount', 'currency', 'payment_url', 'message', 'data',
        ]);
});

it('creates a failure response', function () {
    $response = PaymentResponse::failure(
        gateway: 'nagad',
        message: 'Something went wrong',
    );

    expect($response->isSuccessful())->toBeFalse()
        ->and($response->getStatus())->toBe(PaymentResponse::STATUS_FAILED)
        ->and($response->getMessage())->toBe('Something went wrong');
});
