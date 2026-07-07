# Security Policy

## Supported Versions

| Version | Supported |
|---------|-----------|
| 1.x     | ✅ Active support |

## Reporting a Vulnerability

**Please do not report security vulnerabilities through public GitHub issues.**

To report a security vulnerability:

1. Email **security@safeupdateai.com** with the subject line: `[SECURITY] SafeUpdate AI vulnerability`
2. Include a description of the vulnerability, steps to reproduce, and potential impact.
3. Allow up to **90 days** for a fix before public disclosure (coordinated disclosure).

You will receive an acknowledgment within **48 hours** and a detailed response within **7 days**.

## Security Design Decisions

### API Key Storage

- AI provider API keys are encrypted at rest using **AES-256-CBC**
- Encryption uses WordPress `AUTH_KEY` and `SECURE_AUTH_KEY` as key derivation input
- Falls back to base64 encoding on hosts without the OpenSSL PHP extension
- API keys are **never** returned in REST API responses — only a masked placeholder (`•••••••••••••••••`) is shown
- Keys stored in a dedicated database table, not in `wp_options`

### REST API Authentication

- All REST endpoints use WordPress nonce authentication (`X-WP-Nonce` header)
- Permission callbacks use WordPress capability checks (`manage_options`, `update_plugins`, `install_plugins`)
- No unauthenticated endpoints exist

### Input Sanitization

- All user input is sanitized using WordPress sanitization functions (`sanitize_text_field`, `sanitize_key`, `sanitize_email`, etc.)
- REST API parameters are validated and type-cast before use
- SQL queries use `$wpdb->prepare()` or the DatabaseManager abstraction layer

### Data Handling

- No data is ever sent to external servers without explicit user configuration
- AI provider requests are only made when the user has configured a provider and explicitly triggered an explanation
- All data is stored locally in WordPress database tables

### Dependency Security

- PHP dependencies are pinned in `composer.lock`
- Node.js dependencies are pinned in `pnpm-lock.yaml`
- Dependencies are reviewed for known CVEs before each release
- PHPCS, PHPStan, and Vitest run on every PR to catch issues early

## Scope

The following are **in scope** for security reports:

- SQL injection in any REST endpoint or database query
- Authentication/authorization bypass
- Stored XSS via plugin output in admin pages
- Sensitive data exposure (API keys, nonces, etc.)
- CSRF attacks
- Remote code execution
- Insecure direct object references (IDOR) in REST endpoints

The following are **out of scope**:

- Vulnerabilities that require `manage_options` capability (administrator-level access)
- Security issues in WordPress core or third-party plugins
- Theoretical vulnerabilities without proof-of-concept
- Issues that require physical access to the server
