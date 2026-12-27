# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.5.0] - 2026-12-28

### Added

- **ShurjoPay custom fields**: pass `value1`, `value2`, `value3`, `value4` (or nested `extra` / `custom`) on `pay()`; values are returned on `verify()`
- **AamarPay connection handling**: catch `ConnectionException` and return a clear `PaymentResponse` failure instead of an uncaught exception
- Optional ShurjoPay shipping / discount fields: `customer_state`, `customer_country`, `shipping_address`, `shipping_city`, `shipping_country`, `received_person_name`, `shipping_phone_number`, `discount_amount`, `disc_percent`
- Configurable HTTP `connect_timeout` (default 15s) and higher default request timeout (60s)

### Changed

- Default HTTP timeout increased from 30s → 60s for slow gateway networks
- ShurjoPay docs note: prefer `value1`–`value3` for merchant data; ShurjoPay often overwrites `value4` with an internal tracking id

### Fixed

- AamarPay: friendlier error when sandbox/live host is unreachable (`ETIMEDOUT`)
- ShurjoPay: custom metadata no longer silently dropped when using `extra` / top-level `value*` keys

### Notes

- Sandbox tested: ShurjoPay `get_token` → `secret-pay` → `verification` with `value1`–`value3` persistence
- AamarPay initiate still depends on outbound HTTPS access to `sandbox.aamarpay.com` / `secure.aamarpay.com` from the host

## [1.0.1] - 2026-12-XX

### Fixed

- Minor package packaging / docs alignment for public GitHub release

## [1.0.0] - 2026-11-30

### Added

- Initial release of `abdurrahaman/laravel-bd-payment`
- Unified `PaymentGatewayInterface` with `pay()`, `verify()`, `refund()`
- Normalized `PaymentResponse` class
- Gateways: bKash, Nagad, SSLCommerz, ShurjoPay, AamarPay, PayStation, EPS, PortPos
- Laravel Facades for each gateway + `Payment` manager facade
- Publishable config and `.env.example`
- Callback / IPN controller with idempotency
- Events: PaymentInitiated, PaymentSuccessful, PaymentFailed, PaymentCancelled, PaymentVerified, PaymentRefunded
- Exception hierarchy and UnsupportedOperationException for missing refunds
- MIT license, README, SECURITY, CONTRIBUTING
