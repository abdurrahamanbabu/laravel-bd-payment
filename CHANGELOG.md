# Changelog

All notable changes to this project will be documented in this file.

## [1.0.0] - 2026-11-30

### Added

- Initial release of `abdur-rahaman/laravel-bd-payment`
- Unified `PaymentGatewayInterface` with `pay()`, `verify()`, `refund()`
- Normalized `PaymentResponse` class
- Gateways: bKash, Nagad, SSLCommerz, ShurjoPay, AamarPay, PayStation, EPS, PortPos
- Laravel Facades for each gateway + `Payment` manager facade
- Publishable config and `.env.example`
- Callback / IPN controller with idempotency
- Events: PaymentInitiated, PaymentSuccessful, PaymentFailed, PaymentCancelled, PaymentVerified, PaymentRefunded
- Exception hierarchy and UnsupportedOperationException for missing refunds
- MIT license, README, SECURITY, CONTRIBUTING
