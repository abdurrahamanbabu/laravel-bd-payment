# Security Policy

## Supported Versions

| Version | Supported |
|---------|-----------|
| 1.x     | ✅        |

## Reporting a Vulnerability

Please report security issues privately. Do not open public GitHub issues for vulnerabilities that could expose merchant credentials or allow payment fraud.

Include:

- Package version
- Gateway involved
- Description and impact
- Steps to reproduce (if safe)

## Best practices for users

- Store all credentials in environment variables
- Use sandbox credentials for development only
- Always call `verify()` after any redirect or IPN
- Enable HTTPS in production
- Rotate keys if compromise is suspected
- Keep the package and Laravel up to date
