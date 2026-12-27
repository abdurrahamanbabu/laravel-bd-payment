# ShurjoPay Integration

Official: https://shurjopay.com.bd/frontend-developers/direct-integration-with-api

## Credentials

| Env key | Description |
|---------|-------------|
| `SHURJOPAY_USERNAME` | Merchant username |
| `SHURJOPAY_PASSWORD` | Merchant password |
| `SHURJOPAY_PREFIX` | Transaction prefix (max ~5 chars, e.g. `NOK`) |

Sandbox (public test):

- Username: `sp_sandbox`
- Password: `pyyk97hu&6u6`
- Prefix: `NOK`

## Flow

1. `POST /api/get_token` (token cached ~15 min)
2. `POST /api/secret-pay` → `checkout_url`
3. Customer completes payment on ShurjoPay
4. `POST /api/verification` with `order_id` / `sp_order_id`

## Usage

```php
use Abdurrahaman\PaymentGateway\Facades\ShurjoPay;

$response = ShurjoPay::pay([
    'amount' => 500,
    'order_id' => '1001', // package prefixes with SHURJOPAY_PREFIX if missing
    'customer_name' => 'John Doe',
    'customer_phone' => '017XXXXXXXX',
    'customer_email' => 'john@example.com',
    'customer_address' => 'Dhaka',
    'customer_city' => 'Dhaka',
    'return_url' => route('payment.callback', ['gateway' => 'shurjopay']),
    'cancel_url' => route('payment.callback', ['gateway' => 'shurjopay']),

    // Custom values returned on verify (prefer value1–value3)
    'value1' => 'vendor-subscription',
    'value2' => '42',
    'value3' => 'user-15',
]);

if ($response->isSuccessful()) {
    return redirect()->away($response->getPaymentUrl());
}
```

### Custom values via `extra`

```php
$response = ShurjoPay::pay([
    'amount' => 500,
    'order_id' => '1001',
    'customer_name' => 'John',
    'customer_phone' => '017XXXXXXXX',
    'return_url' => '...',
    'cancel_url' => '...',
    'extra' => [
        'value1' => 'vendor-subscription',
        'value2' => (string) $subscriptionId,
        'value3' => (string) $userId,
    ],
]);
```

**Important:** ShurjoPay often overwrites `value4` with an internal tracking id. Use `value1`, `value2`, and `value3` for your own data.

### Verification

```php
$verified = ShurjoPay::verify([
    'order_id' => $spOrderId, // sp_order_id from initiate or callback
]);

if ($verified->getStatus() === 'successful') {
    $data = $verified->getData();
    // $data['value1'], $data['value2'], $data['value3']
}
```

## Optional fields

You may also pass: `customer_state`, `customer_country`, `customer_postcode`, `shipping_address`, `shipping_city`, `shipping_country`, `received_person_name`, `shipping_phone_number`, `discount_amount`, `disc_percent`, `client_ip`.
