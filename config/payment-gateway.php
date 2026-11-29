<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Payment Gateway
    |--------------------------------------------------------------------------
    */
    'default' => env('PAYMENT_GATEWAY', 'bkash'),

    /*
    |--------------------------------------------------------------------------
    | Environment: sandbox | production
    |--------------------------------------------------------------------------
    */
    'environment' => env('PAYMENT_ENV', 'sandbox'),

    /*
    |--------------------------------------------------------------------------
    | Gateway Configurations
    |--------------------------------------------------------------------------
    | Credentials are gateway-specific. Never hardcode secrets.
    */
    'gateways' => [

        'bkash' => [
            'enabled' => env('BKASH_ENABLED', true),
            'sandbox_base_url' => env('BKASH_SANDBOX_BASE_URL', 'https://tokenized.sandbox.bka.sh/v1.2.0-beta'),
            'production_base_url' => env('BKASH_PRODUCTION_BASE_URL', 'https://tokenized.pay.bka.sh/v1.2.0-beta'),
            'app_key' => env('BKASH_APP_KEY'),
            'app_secret' => env('BKASH_APP_SECRET'),
            'username' => env('BKASH_USERNAME'),
            'password' => env('BKASH_PASSWORD'),
            'callback_url' => env('BKASH_CALLBACK_URL'),
        ],

        'nagad' => [
            'enabled' => env('NAGAD_ENABLED', true),
            'sandbox_base_url' => env('NAGAD_SANDBOX_BASE_URL', 'https://sandboxapi.mynagad.com/api/dfs'),
            'production_base_url' => env('NAGAD_PRODUCTION_BASE_URL', 'https://api.mynagad.com/api/dfs'),
            'merchant_id' => env('NAGAD_MERCHANT_ID'),
            'merchant_number' => env('NAGAD_MERCHANT_NUMBER'),
            'public_key' => env('NAGAD_PUBLIC_KEY'),   // Nagad PG public key
            'private_key' => env('NAGAD_PRIVATE_KEY'), // Merchant private key
        ],

        'sslcommerz' => [
            'enabled' => env('SSLCOMMERZ_ENABLED', true),
            'sandbox_base_url' => env('SSLCOMMERZ_SANDBOX_BASE_URL', 'https://sandbox.sslcommerz.com'),
            'production_base_url' => env('SSLCOMMERZ_PRODUCTION_BASE_URL', 'https://securepay.sslcommerz.com'),
            'store_id' => env('SSLCOMMERZ_STORE_ID'),
            'store_password' => env('SSLCOMMERZ_STORE_PASSWORD'),
            'success_url' => env('SSLCOMMERZ_SUCCESS_URL'),
            'fail_url' => env('SSLCOMMERZ_FAIL_URL'),
            'cancel_url' => env('SSLCOMMERZ_CANCEL_URL'),
            'ipn_url' => env('SSLCOMMERZ_IPN_URL'),
        ],

        'shurjopay' => [
            'enabled' => env('SHURJOPAY_ENABLED', true),
            'sandbox_base_url' => env('SHURJOPAY_SANDBOX_BASE_URL', 'https://sandbox.shurjopayment.com/api'),
            'production_base_url' => env('SHURJOPAY_PRODUCTION_BASE_URL', 'https://engine.shurjopayment.com/api'),
            'username' => env('SHURJOPAY_USERNAME'),
            'password' => env('SHURJOPAY_PASSWORD'),
            'prefix' => env('SHURJOPAY_PREFIX', 'SP'),
            'return_url' => env('SHURJOPAY_RETURN_URL'),
            'cancel_url' => env('SHURJOPAY_CANCEL_URL'),
        ],

        'aamarpay' => [
            'enabled' => env('AAMARPAY_ENABLED', true),
            'sandbox_base_url' => env('AAMARPAY_SANDBOX_BASE_URL', 'https://sandbox.aamarpay.com'),
            'production_base_url' => env('AAMARPAY_PRODUCTION_BASE_URL', 'https://secure.aamarpay.com'),
            'store_id' => env('AAMARPAY_STORE_ID'),
            'signature_key' => env('AAMARPAY_SIGNATURE_KEY'),
            'success_url' => env('AAMARPAY_SUCCESS_URL'),
            'fail_url' => env('AAMARPAY_FAIL_URL'),
            'cancel_url' => env('AAMARPAY_CANCEL_URL'),
        ],

        'paystation' => [
            'enabled' => env('PAYSTATION_ENABLED', true),
            'sandbox_base_url' => env('PAYSTATION_SANDBOX_BASE_URL', 'https://sandbox.paystation.com.bd'),
            'production_base_url' => env('PAYSTATION_PRODUCTION_BASE_URL', 'https://api.paystation.com.bd'),
            'merchant_id' => env('PAYSTATION_MERCHANT_ID'),
            'password' => env('PAYSTATION_PASSWORD'),
            'callback_url' => env('PAYSTATION_CALLBACK_URL'),
        ],

        'eps' => [
            'enabled' => env('EPS_ENABLED', true),
            'sandbox_base_url' => env('EPS_SANDBOX_BASE_URL', 'https://sandboxpgapi.eps.com.bd'),
            'production_base_url' => env('EPS_PRODUCTION_BASE_URL', 'https://pgapi.eps.com.bd'),
            'merchant_id' => env('EPS_MERCHANT_ID'),
            'store_id' => env('EPS_STORE_ID'),
            'username' => env('EPS_USERNAME'),
            'password' => env('EPS_PASSWORD'),
            'hash_key' => env('EPS_HASH_KEY'),
        ],

        'portpos' => [
            'enabled' => env('PORTPOS_ENABLED', true),
            'sandbox_base_url' => env('PORTPOS_SANDBOX_BASE_URL', 'https://api-sandbox.portpos.com'),
            'production_base_url' => env('PORTPOS_PRODUCTION_BASE_URL', 'https://api.portpos.com'),
            'app_key' => env('PORTPOS_APP_KEY'),
            'secret_key' => env('PORTPOS_SECRET_KEY'),
        ],

    ],

];
