# ShurjoPay Integration

Official: https://shurjopay.com.bd/frontend-developers/direct-integration-with-api

## Credentials

- `SHURJOPAY_USERNAME`
- `SHURJOPAY_PASSWORD`
- `SHURJOPAY_PREFIX` (max 5 chars)

## Flow

1. `get_token` (valid ~15 min, cached)
2. `secret-pay` / checkout → `checkout_url`
3. Customer pays
4. `verification` with `order_id` / `sp_order_id`

## Usage

```php
$response = ShurjoPay::pay([
    'amount' => 500,
    'order_id' => '1001',
    'customer_name' => 'John',
    'customer_phone' => '017XXXXXXXX',
    'return_url' => '...',
    'cancel_url' => '...',
]);

$verified = ShurjoPay::verify(['order_id' => $spOrderId]);
```
