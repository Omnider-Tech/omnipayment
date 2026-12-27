English | [Türkçe](SECURITY.tr.md)

# Security Policy

This document is the vulnerability disclosure policy for the OmniPayment PHP SDK (`omnipayment/php`).

Technical security behavior in the current source is documented in [readme/en/security.md](readme/en/security.md). This policy covers supported versions, private reporting, disclosure, scope, implemented practices, known limitations, merchant responsibilities, and security updates.

OmniPayment does not claim PCI DSS certification or PCI DSS compliance.

## Supported Versions

Checked on 27 December 2026 against GitHub Releases, Git tags, Packagist, and `composer.json`.

| Version | GitHub Release | Packagist | Security updates |
| --- | --- | --- | --- |
| 0.6.2 | [v0.6.2](https://github.com/Omnider-Tech/omnipayment/releases/tag/v0.6.2) | [0.6.2](https://packagist.org/packages/omnipayment/php#0.6.2) | Yes |
| 0.6.1 | [v0.6.1](https://github.com/Omnider-Tech/omnipayment/releases/tag/v0.6.1) | Published | No |
| 0.6.0 | Tag only | Published | No |
| 0.5.0 | Tag only | Published | No |
| 0.4.0 | Tag only | Published | No |
| 0.3.0 | Tag only | Published | No |
| 0.2.0 | Tag only | Published | No |
| 0.1.0 | [v0.1.0](https://github.com/Omnider-Tech/omnipayment/releases/tag/v0.1.0) | Published | No |

Security updates are provided for the latest published stable release only. The currently supported version is **0.6.2**.

`0.2.0` through `0.6.0` exist as Git tags and Packagist versions. They do not currently have GitHub Releases.

Unreleased commits on `main`, `dev-main`, and any version that is not published on Packagist are outside this support table.

This project does not currently define a long-term support window, maintenance branch, or backport guarantee for older releases. Upgrade to the latest published version to receive security fixes.

## Reporting a Vulnerability

Report suspected vulnerabilities privately through GitHub Private Vulnerability Reporting:

[https://github.com/Omnider-Tech/omnipayment/security/advisories/new](https://github.com/Omnider-Tech/omnipayment/security/advisories/new)

GitHub requires a signed-in account to open that form. After sign-in, the report stays private to the reporter and the repository maintainers.

Do not open a public GitHub Issue or Pull Request for a suspected vulnerability. Do not post exploit details, proof-of-concept code, or payment credentials in public channels.

Include as much of the following as you can:

- Affected SDK version
- Affected gateway or component
- Description of the vulnerability
- Reproduction steps
- Potential impact
- Safe sample code, if available

Use sandbox values, placeholders, or redacted data. Do not include a real card number, CVV, merchant identifier, API key, store key, password, access token, or production credential.

If a report accidentally contains a secret, say so in the same private advisory so the maintainers can treat that value as compromised.

## Responsible Disclosure

Please give the maintainers a private opportunity to investigate and prepare a fix before any public discussion.

Helpful reports stay within the affected SDK version and a minimal reproduction. Testing against live merchant accounts, real cards, or third-party production systems is outside this policy.

The maintainers will review private reports, ask for missing details when needed, and coordinate disclosure after a fix or mitigation is available. Credit can be given in a GitHub Security Advisory when the reporter wants it.

This policy does not offer a bug bounty, payment, reward program, or guaranteed response or fix timeline. No security contact email is published.

## Vulnerability Scope

### In scope

Reports are in scope when they affect this repository’s SDK code, default HTTP client behavior, hash or signature verification, sanitization, XML or JSON handling, amount validation, or documented security controls.

Examples:

- Sensitive card or credential data exposed by the SDK in logs, exceptions, or responses beyond the documented limitations
- TLS certificate verification disabled or bypassed by the default SDK HTTP client
- Hash or signature verification that accepts a forged callback on a path the SDK claims to verify
- XML external entity handling in SDK parsers
- A payment, refund, or capture path that treats an invalid provider response as success
- Amount validation that accepts a value the current gateway is documented to reject

### Out of scope

- Vulnerabilities in a bank, payment service provider, meal-card issuer, or other third-party system
- Merchant application bugs, hosting configuration, or PCI DSS scope of the integrating application
- Missing controls that this policy and [readme/en/security.md](readme/en/security.md) already list as current limitations
- Reports that require real production credentials, real cardholder data, or access to another merchant’s account
- Social engineering, physical attacks, or denial of service against third-party providers
- Best-practice suggestions without a demonstrated security impact

Provider protocol issues should be reported to the provider. SDK mapping or verification bugs that mishandle a provider response remain in scope for this repository.

## Security Practices

Only controls that exist in the current repository are listed here. Implementation detail lives in [readme/en/security.md](readme/en/security.md).

- **SensitiveDataSanitizer.** Redacts or drops PAN, CVV, passwords, tokens, and related secrets from exception context and HTTP error bodies.
- **TLS certificate verification.** The default `HttpClient` Guzzle client sets `verify` to `true`.
- **Hash and signature verification.** Provider gateways verify callback hashes or signatures where the provider protocol defines them. Comparisons use `hash_equals` in the current hash helpers.
- **XML/XXE protection.** Shared XML parsers used by several gateways reject `DOCTYPE`/`ENTITY` and load documents with `LIBXML_NONET`.
- **JSON response validation.** Invalid JSON, including a JSON list where an object is required, is rejected by `HttpClient::postJson()` and by provider JSON helpers.
- **Amount validation.** Gateway operations reject non-positive sale amounts. Capture `amount=0` remains a documented full-capture sentinel on selected providers.
- **Composer Audit.** `composer audit` runs in GitHub Actions on PHP 8.2, 8.3, 8.4, and 8.5.
- **Dependabot.** Weekly Composer and GitHub Actions version updates are configured. Dependabot security updates are enabled on the repository.
- **PHPUnit security tests.** The suite includes `tests/Security/CallbackSecurityTest.php` and `tests/Security/ResponseSecurityTest.php`, plus amount, hash, and HTTP failure coverage.
- **PHPStan Level 8.** Static analysis runs on `src/` at level 8.
- **GitHub Actions.** CI runs Composer validation, Composer audit, PHPUnit, and PHPStan. Repository secret scanning and push protection are enabled.
- **Codecov.** Coverage results from the PHP 8.2 Coverage job are uploaded to Codecov. Codecov is a coverage reporting service. It is not a security scanner.

These practices reduce risk. They do not make the SDK or an integrating application PCI DSS certified.

## Known Security Limitations

Unresolved issues stay listed until the source changes. Details: [readme/en/security.md](readme/en/security.md).

- **SDK-wide idempotency is missing.** The SDK does not implement idempotency keys, request deduplication, or persistent payment-state storage. Retrying `pay()`, `refund()`, or `capture()` is not guaranteed to be safe.
- **Persistent callback replay protection is missing.** The SDK does not store callback or webhook events for replay detection.
- **Webhook verification is provider-specific.** iyzico implements signature verification. PayTR and Moka return an acknowledgement (`OK`) and do not verify a webhook signature. Other gateways do not expose a shared webhook verification API.
- **Successful raw response sanitization is incomplete.** Successful provider `raw` payloads are not uniformly sanitized. Some gateways strip secrets on selected operations. Others, including iyzico, Akbank, and Kuveyt, return the provider payload as received. NestPay, PayFor, and Garanti sanitize payment `raw`, but several follow-up mappings still keep the unsanitized parsed array.
- **Previous exceptions and exception messages remain a risk.** Exception messages are not sanitized. `HttpClient` attaches the original Guzzle exception as `previous`; that object can still expose the request.
- **3D Secure form fields can contain sensitive card data.** When the provider requires the merchant to POST card fields, 3D form `fields` and HTML can contain PAN and CVV.

Do not treat these limitations as fixed.

## Merchant and Developer Responsibilities

The integrating application remains responsible for its own payment security. OmniPayment is an SDK, not a PCI DSS certified service.

- Determine and meet the applicable **PCI DSS** obligations for the merchant environment, including whether card data may pass through merchant servers.
- **Do not store** PAN, CVV, or other sensitive authentication data unless a separately assessed PCI DSS control set allows it. Prefer provider tokenization or hosted payment when the provider supports that model.
- Keep merchant credentials, API keys, store keys, and passwords in secret storage. Keep them out of source control, client-side code, tickets, and public reports.
- **Verify callbacks and webhooks** with the SDK before fulfilling an order. Confirm amount, order ID, and provider query results when the provider document requires those checks. Protect callback endpoints against replay in the application.
- Implement **duplicate payment protection** in the application, including idempotent order fulfillment.
- **Log safely.** Do not log PAN, CVV, passwords, tokens, raw callback payloads, 3D form `fields`, or unsanitized `raw` responses.
- Serve checkout, callback, and webhook URLs over **HTTPS**.

See [readme/en/security.md](readme/en/security.md) for the current SDK and application split.

## Security Updates

Security fixes are prepared in this repository and published as a new Packagist version when a release is made. GitHub Releases and GitHub Security Advisories are used when the maintainers publish them.

Watch [GitHub Releases](https://github.com/Omnider-Tech/omnipayment/releases), [Packagist](https://packagist.org/packages/omnipayment/php), and [GitHub Security Advisories](https://github.com/Omnider-Tech/omnipayment/security/advisories) for published updates.

This policy does not promise a release date, backport, or support period beyond the latest published version listed above.
