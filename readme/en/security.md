English | [Türkçe](../tr/security.md)

# Security

This document describes security behavior that exists in the current SDK source. It does not claim PCI DSS certification or full PCI DSS compliance.

Report suspected vulnerabilities privately through the repository [security policy](../../SECURITY.md). Do not open a public Issue or Pull Request for a security report. This page describes current SDK behavior; it is not the disclosure policy.

## SDK responsibilities

### SensitiveDataSanitizer

`OmniPayment\Support\SensitiveDataSanitizer` redacts or drops sensitive values in structured data and text:

- CVV keys such as `cvv`, `cvc`, `cv2` are removed
- PAN-like keys and 13–19 digit sequences are replaced with `[redacted]`
- Passwords, store keys, API keys, secrets, and tokens listed in the sanitizer are redacted
- JSON, XML, and form bodies are sanitized when they can be parsed
- XML containing `<!DOCTYPE` or `<!ENTITY` is rejected

Sanitization is applied to exception context and HTTP error bodies. It is not a general application logger.

### PAN and CVV

The SDK must receive PAN and CVV when a gateway operation requires a card. Hosted-payment flows keep the card on the provider page when the provider supports that model.

3D form `fields` can contain card data because the merchant must POST those fields to the provider. Do not log `fields`, `html`, or raw callback payloads.

### Exception context sanitization

`GatewayException` stores context through `SensitiveDataSanitizer::context()`. Callers should still avoid putting secrets into exception messages.

### HTTP error body safety

`HttpClient` attaches a sanitized body to HTTP error context. If sanitization cannot produce a safe body, the body is omitted.

### Hash and signature verification

Provider gateways verify callback hashes or signatures where the provider protocol defines them. Examples include NestPay `HASH`, PayFlex enrollment status, PayTR callback `hash`, and iyzico webhook signatures.

A successful hash check is not a substitute for amount, order ID, and query confirmation when the provider document requires those checks.

### TLS certificate verification

The default `HttpClient` Guzzle client sets `verify` to `true`.

### Guzzle dependency versions

`composer.json` requires `guzzlehttp/guzzle` `^7.19.1 || ^8.8.1`. Those minima are the patched releases for [GHSA-jxpx-53gf-mvvw](https://github.com/guzzle/guzzle/security/advisories/GHSA-jxpx-53gf-mvvw). Guzzle 7.0.0 through 7.19.0 and 8.0.0 through 8.8.0 can treat a CLI `Proxy` request header as `HTTP_PROXY`. Composer audit rejects those vulnerable versions. The default HTTP client still leaves proxy selection to Guzzle.

### XML and JSON response validation

Shared XML parsers used by several gateways load documents with `LIBXML_NONET`. Invalid JSON responses are rejected by `HttpClient::postJson()` and by provider JSON helpers.

### Amount validation

Gateway operations reject non-positive sale amounts. Capture `amount=0` is a full-capture sentinel on iyzico, NestPay, Garanti, PosNet, PosNet V1, DenizBank, and PayFor. PayFlex capture requires a positive amount.

### Callback security

`verify()` and `verifyPaymentForm()` validate provider callback fields before a payment is treated as successful. Some gateways then confirm the result with a follow-up query.

Webhook signature verification (`verifyWebhook`) and webhook acknowledgement (`webhookAcknowledgement`) are separate:

- iyzico implements `SupportsWebhookVerification`
- PayTR and Moka implement `SupportsWebhookAcknowledgement` and return `OK`

### Safe error handling

Failed operations throw `GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`. Do not echo raw provider bodies to end users.

### Secret scanning

`.github/workflows/gitleaks.yml` runs the MIT-licensed Gitleaks CLI. It does not use Gitleaks Action, a license key, or a repository secret. The workflow verifies the pinned CLI archive checksum, uses the default rules plus OmniPayment credential rules, redacts findings, and fails when a leak is reported.

**Gitleaks Current** runs on push, pull request, and manual dispatch. It scans the working tree and new commits. A first push of the default branch scans every commit reachable from the new tip. A new branch scans commits that are not on the default branch.

**Gitleaks History** runs on the weekly schedule and on manual dispatch. It scans all reachable Git history with `--log-opts="--all"` and reports historical findings. Historical findings are not hidden.

`.gitleaks.toml` extends the default rules and adds payment-specific detection for hardcoded credentials in PHP arrays, JSON, XML, and ENV files. Custom rules cover `store_key`, `merchant_secret`, `client_secret`, `access_token`, bank and meal-card passwords, provider secrets, salts, merchant keys, PayPos `session_key`, and Param `guid`, including snake_case, camelCase, PascalCase, and ENV prefixes. The rules ignore empty values, environment or PHP variable references, credential field names, DTO properties, getters, setters, and explicit placeholders. Password and store-key detection does not require high entropy.

`.gitleaksignore` contains only approved finding fingerprints:

- `tests/IyzicoHashTest.php` line 120: UUID fixture used only for iyzico webhook HMAC assertions; the historical fingerprint for the same fixture remains at line 57 in commit `d68155e`
- historical `README.md` line 212 in commit `f579421`: Akbank’s publicly published sandbox `secret_key`, for both `generic-api-key` and `omnipayment-provider-secret`

Verified dummy credentials already present in tests are handled with rule-specific allowlists in `.gitleaks.toml`. Each allowlist requires all of the following: the matching Gitleaks rule, the listed test file paths, and an exact dummy value. `tests/` is still scanned. A different secret in the same test file, the same dummy value in `src/` or `example/`, a new test file with an unknown secret, and a low-entropy bank password outside those listed fixtures are still reported. Low-entropy values such as `123456` are not allowlisted for the whole repository.

These exceptions do not exclude `tests/`, `example/`, Akbank gateway files, or Akbank documentation from scanning. Directory scans may skip untracked `vendor/`. Git history scans do not use a general `vendor/` exception.

The historical PayPos `session_key` finding in `example/iyzico.php` has no exception. The current example uses `PAYPOS_SESSION_KEY_PLACEHOLDER`. The historical value matched the iyzico Postman Collection, but that match does not prove the value is safe. Official PayPos documentation describes `session_key` as a token generated by `get_auth_key`, not as a static published sandbox credential. Do not print the historical value.

Historical NestPay `store_key` and `password` findings in `README.md` remain open. Those values also appeared in the current English and Turkish NestPay documents. Official bank or Payten publication of those sandbox values was not verified, so the current NestPay documents now use placeholders. Historical findings stay in Git history and are not ignored.

New tests should use clearly synthetic credential values whenever possible.

GitHub Actions verification: **Gitleaks Current** succeeded. **Gitleaks History** still fails because the three historical findings remain open. Local scans do not replace that check.

Gitleaks is a secret scanner. It does not guarantee that every real secret will be found, and it is not a substitute for GitHub secret scanning, push protection, or private vulnerability reporting.

### OpenSSF Scorecard

`.github/workflows/scorecard.yml` runs the official OpenSSF Scorecard Action on the default branch and on a weekly schedule. The workflow publishes results, writes a SARIF report, and uploads that report to GitHub Code Scanning. It does not use a PAT, API key, or repository secret. `workflow_dispatch` is omitted because Scorecard Action treats that trigger as experimental and published results require the supported workflow restrictions.

The first successful publication is verified at `https://api.scorecard.dev/projects/github.com/Omnider-Tech/omnipayment`. Badge: `https://api.scorecard.dev/projects/github.com/Omnider-Tech/omnipayment/badge`. Results viewer: `https://scorecard.dev/viewer/?uri=github.com/Omnider-Tech/omnipayment`.

Scorecard measures repository supply-chain practices. It is not a payment-security certification and does not replace Gitleaks, Composer audit, or private vulnerability reporting. PHPStan is static analysis for `src/`. It is not a Scorecard SAST tool. Codecov is coverage reporting. Gitleaks is secret scanning. Historical Gitleaks findings remain open and are not hidden to improve a Scorecard result.

## Application responsibilities

The integrating application must:

- Keep merchant secrets out of source control and client-side code
- Serve callback URLs over HTTPS
- Verify callbacks with the SDK before fulfilling an order
- Store only the identifiers required for refund, cancel, and query
- Avoid logging PAN, CVV, passwords, tokens, or raw callback payloads
- Apply authorization so one merchant cannot query another merchant’s payments
- Implement idempotency for order creation and fulfillment
- Protect callback and webhook endpoints against replay

## Current limitations

- The SDK does not provide idempotency keys.
- The SDK does not persist callback or webhook events for replay detection.
- PayTR and Moka acknowledgement helpers return `OK`; they do not verify a webhook signature.
- iyzico webhook verification requires the signature feature to be enabled on the iyzico account.
- Sanitization covers exception and HTTP error context. Exception messages are not sanitized.
- `HttpClient` attaches the original Guzzle exception as `previous`; that object can still expose the request.
- Successful response `raw` arrays are not uniformly sanitized. Some gateways strip secrets on selected operations; others, including iyzico, Akbank, and Kuveyt, return the provider payload as received. NestPay, PayFor, and Garanti sanitize payment `raw`, but several follow-up mappings still keep the unsanitized parsed array.
- 3D form `fields` and HTML can contain PAN/CVV when the merchant must POST them to the provider.
- This project does not claim PCI DSS certification.
