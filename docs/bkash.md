# bKash Integration

Official documentation: https://developer.bka.sh/

## Credentials

- `BKASH_APP_KEY`
- `BKASH_APP_SECRET`
- `BKASH_USERNAME`
- `BKASH_PASSWORD`

## Flow

1. Grant Token (cached ~50 min)
2. Create Payment → receive `paymentID` + `bkashURL`
3. Customer completes payment on bKash page
4. Execute Payment (optional helper) or Query/Verify by `paymentID`
5. Refund via paymentID + trxID + amount

## Usage

```php
$response = Bkash::pay([
    'amount' => 100,
    'order_id' => 'INV-1',
    'customer_phone' => '017XXXXXXXX',
    'return_url' => route('payment.callback', 'bkash'),
]);

// After callback
$verified = Bkash::verify(['payment_id' => $paymentId]);
```

## Notes

- Prefer Tokenized Checkout.
- Never treat redirect status as final without `verify()`.
