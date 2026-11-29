# Contributing

Thank you for contributing to Laravel Bangladesh Payment Gateway.

## Guidelines

1. Follow PSR-12 and the existing architecture.
2. Do not invent API endpoints or credentials. Base changes on official provider documentation.
3. Add or update tests for any behavioural change.
4. Never commit real merchant credentials or private keys.
5. Keep gateway implementations independent — avoid cross-gateway conditionals in core.
6. Document new config keys in `config/payment-gateway.php` and `.env.example`.

## Development setup

```bash
composer install
cp .env.example .env   # for local experimentation only
```

## Pull requests

- Target the `main` branch.
- Describe the provider docs version you followed.
- Include sandbox test evidence where possible (redacted).
