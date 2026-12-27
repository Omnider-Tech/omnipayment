# OmniPayment PHP SDK — Agent Guide

This file is the technical development guide for code agents working on this repository. It is not a README or a marketing document. Treat the current source code as the authority when this file and the code disagree, then update this file.

## 1. Project Overview

OmniPayment is a framework-independent PHP SDK for accepting domestic and international card, meal-card, and payment-institution payments through one client surface.

| Item | Value |
| --- | --- |
| GitHub | https://github.com/Omnider-Tech/omnipayment |
| Packagist | `omnipayment/php` |
| Namespace | `OmniPayment\` |
| PHP | 8.2+ (`composer.json`: `^8.2`) |
| License | MIT |
| HTTP | Guzzle 7.19.1+ or 8.8.1+ / PSR-18 |

The package is usable from Laravel, Symfony, WordPress, and plain PHP. It does not require an Omnider account, API key, or subscription. Do not add dependencies on other Omnider SDKs, REST APIs, or `omnider/*` packages. Do not import sibling Omnider projects.

Required runtime extensions: `ext-mbstring`, `ext-openssl`, `ext-simplexml`. Composer also depends on `guzzlehttp/guzzle` (`^7.19.1 || ^8.8.1`), `psr/http-client`, `psr/http-factory`, and `psr/http-message`. The Guzzle minimum versions are the patched releases for [GHSA-jxpx-53gf-mvvw](https://github.com/guzzle/guzzle/security/advisories/GHSA-jxpx-53gf-mvvw). Do not lower the Guzzle constraint to vulnerable 7.x or 8.x releases.

## 2. Architecture

```
src/
  Contracts/            PaymentGatewayInterface and Supports* capability interfaces
  Models/               Card, Order, Customer, Campaign, StoredCard
    Request/            Public request DTOs
    Response/           Public response DTOs and TransactionStatus
  Gateways/             Provider implementations and shared bank families
  Config/gateways.php   Gateway ID registry used by PaymentClient::make()
  Exceptions/           GatewayException and operation-specific subclasses
  Support/
    Http/HttpClient.php
    Hash/               Provider hash helpers
    Currency.php
    Installment.php
    ThreeDFormBuilder.php
    SensitiveDataSanitizer.php
  PaymentClient.php     Public facade
```

Related repository paths:

- `tests/` — PHPUnit suite, MockHandler-based gateway tests
- `example/` — usage scripts; live HTTP only when credentials and `*_RUN_EXAMPLES=1` are set
- `README.md` — English default README
- `README.tr.md` — Turkish README
- `SECURITY.md` — English default vulnerability disclosure policy
- `SECURITY.tr.md` — Turkish vulnerability disclosure policy
- `CHANGELOG.md` — English default changelog
- `CHANGELOG.tr.md` — Turkish changelog
- `readme/en/` — English provider and technical documentation
- `readme/tr/` — Turkish provider and technical documentation
- `readme/en/provider-verification.md` and `readme/tr/provider-verification.md` — bilingual provider verification matrix
- `metadata/provider-verification.json` — machine-readable provider verification record
- `readme/<provider>.md` — redirect stubs that point to the bilingual provider documents
- `.github/workflows/ci.yml` — CI
- `.github/workflows/gitleaks.yml` — Gitleaks CLI secret scan
- `.github/workflows/scorecard.yml` — OpenSSF Scorecard supply-chain scan
- `.gitleaks.toml` — Gitleaks config that extends the default rules with OmniPayment credential rules
- `.gitleaksignore` — fingerprint-only Gitleaks exceptions
- `.github/dependabot.yml` — Dependabot version updates for Composer and GitHub Actions
- `codecov.yml` — Codecov project and patch status configuration
- `phpunit.xml.dist` — PHPUnit configuration; coverage source is `src/`
- `phpstan.neon` — PHPStan Level 8 on `src/`

### Layer responsibilities

**Contracts.** `PaymentGatewayInterface` requires `name()` and `pay()`. Optional operations live on capability interfaces such as `SupportsThreeD`, `SupportsPaymentForm`, `SupportsRefund`, `SupportsCapture`, `SupportsWebhookVerification`, and provider service interfaces (`SupportsIyzicoServices`, `SupportsPayTrServices`, `SupportsParamServices`, `SupportsTokenFlexServices`, `SupportsMetropolServices`). Implement a capability only when the provider actually supports it.

**Models.** Public API input and output are DTOs. Amounts on public DTOs are minor-unit integers. Gateway responses keep the provider payload in `raw`. Do not replace DTOs with unstructured arrays on the shared payment surface.

**Gateways.** Each provider owns its request mapping, hash/signature rules, endpoint selection, and response mapping. Shared families live under `Gateways/NestPay`, `Gateways/PayFlex`, `Gateways/PayFor`, `Gateways/PosNet`, and `Gateways/PosNetV1`. Bank-specific folders are thin wrappers that pass bank key and gateway ID into the shared class.

**Requests and Responses.** Provider folders contain protocol mappers (`Requests/`, `Responses/`, `Support/`, `Config/endpoints.php`). These are not the public DTO layer.

**Config.** `src/Config/gateways.php` maps gateway IDs and aliases to gateway classes. `PaymentClient::make()` loads this registry. Named factory methods on `PaymentClient` construct the same classes.

**Exceptions.** `GatewayException` is the base type and sanitizes constructor context through `SensitiveDataSanitizer`. Operation failures use subclasses such as `PaymentException`, `VerificationException`, `RefundException`, and `CaptureException`.

**Support.** Shared HTTP, hash, currency, installment, 3D form HTML, and sanitizer helpers. Provider hash classes implement the official protocol for that provider.

**HTTP Client.** `HttpClient` defaults to timeout 30 seconds, `http_errors = false`, and `verify = true`. Tests inject a Guzzle client through the `guzzle` option. Non-2xx responses and invalid JSON objects become `GatewayException`.

**Hash helpers.** `src/Support/Hash/` contains provider-specific generators and verifiers. Comparison uses `hash_equals` where the helper implements verification.

**Currency.** Public amounts stay integers. `Currency::toDecimal()` and `Currency::toMinor()` currently convert with two decimal places (`1050` = `10.50`). Provider currency enums map ISO codes to the bank’s expected code.

**SensitiveDataSanitizer.** Redacts or drops PAN, CVV, passwords, tokens, and related secrets from exception and HTTP error context. It must not be applied to outbound payment payloads, hash input, or callback verification input.

**PaymentClient.** Resolves a gateway, checks capabilities, and forwards calls. Do not put provider-specific payment rules, hash logic, or endpoint behavior in `PaymentClient`. Existing provider service methods on `PaymentClient` only dispatch to capability interfaces; keep new provider behavior inside the gateway.

**Registry and aliases.** Current IDs include bank, meal-card, and payment-institution keys such as `vakifbank`, `ziraat_payflex`, `isbank_payflex`, `akbank_nestpay`, `qnb_nestpay`, `finansbank_nestpay`, `qnb_payfor`, `finansbank_payfor`, `iyzico`, and `paytr`. Aliases that share a class today: `finansbank_nestpay` → `qnb_nestpay`, `finansbank_payfor` → `qnb_payfor`. `PaymentClient::finansbankNestpay()` and `finansbankPayfor()` follow the same aliases.

## 3. Gateway Development Rules

When adding a bank, payment institution, or meal-card provider:

1. Read the official API documentation first. Unofficial sources are secondary only.
2. Do not invent endpoints, hash algorithms, field names, success codes, or amount formats.
3. Reuse an existing shared family when the provider uses that protocol.
4. Keep provider-specific business rules inside the gateway.
5. Implement `PaymentGatewayInterface` and only the `Supports*` interfaces the provider supports.
6. Do not advertise unsupported operations as implemented.
7. Check gateway ID and alias collisions before registering.
8. Register the gateway in `src/Config/gateways.php` and add a `PaymentClient` factory when the public client exposes one.
9. Keep public request/response DTOs unchanged unless a public API change is approved.
10. Add MockHandler tests for success, failure, invalid payloads, and callback/hash verification.
11. Add both `readme/en/<provider>.md` and `readme/tr/<provider>.md`, plus `example/<provider>.php`. Do not add a provider with only one language document.
12. Keep a redirect stub at `readme/<provider>.md` that links to the English and Turkish documents.
13. Update `README.md`, `README.tr.md`, `readme/en/compatibility.md`, and `readme/tr/compatibility.md` together when the public surface or supported operations change.
14. When adding a provider or changing an existing provider, also update `readme/en/provider-verification.md`, `readme/tr/provider-verification.md`, and `metadata/provider-verification.json`. Do not mark sandbox or production verification without recorded evidence. Do not invent verification dates or official documentation URLs.

### Shared families in current code

**NestPay.** `NestPayGateway` implements the shared CC5/NestPay XML protocol, hash, 3D/hosting store types, query, cancel, refund, pre-auth, capture, and recurring. Thin wrappers: Akbank NestPay, İş Bankası, Halkbank, Ziraat NestPay, TEB, QNB NestPay, ING, Şekerbank, Anadolubank, Alternatif Bank, Türkiye Finans. Wrapper constructor arguments are bank catalog key and gateway ID, for example `akbank` / `akbank_nestpay`.

**PayFlex.** `PayFlexBase` parses VPOS/search XML, rejects empty bodies and `DOCTYPE`/`ENTITY`, and strips PAN, CVV, and password fields from parsed responses. `PayFlexGateway` implements the shared PayFlex payment surface. Wrappers: `VakifbankPayflexGateway` (`vakifbank`), `ZiraatPayflexGateway` (`ziraat_payflex`), `IsbankPayflexGateway` (`isbank_payflex`). VakıfBank additionally implements tokenization, settlement, points, agriculture, card verification, and campaign query.

**PayFor.** `PayForGateway` is the shared PayFor protocol. Wrappers: QNB PayFor, Enpara PayFor, Ziraat Katılım PayFor. `finansbank_payfor` is an alias of QNB PayFor.

**PosNet.** `PosNetGateway` is the shared PosNet XML protocol. `YapikrediGateway` is the Yapı Kredi wrapper.

**PosNet V1.** `PosNetV1Gateway` is the shared PosNet JSON protocol. `AlbarakaGateway` is the Albaraka Türk wrapper.

**Independent gateways.** Akbank JSON, Garanti, DenizBank InterPos, Kuveyt Türk, Vakıf Katılım, iyzico, PayTR, Param, Tosla, Sipay, Moka, Paratika, Paycell, Setcard, Multinet, TokenFlex, Metropol, Pluxee, and Ticket each have their own gateway implementation.

Do not create an empty gateway folder. Add `Requests/`, `Responses/`, `Support/`, and `Config/` only when the provider needs them.

## 4. Payment Standards

Public request amounts are minor-unit integers. Do not use floats for stored or compared payment amounts. Convert to the provider’s decimal, kuruş, or hashed amount format only at the gateway boundary.

ISO 4217 codes are used on the public API. Shared `Currency` currently maps `TRY`, `USD`, `EUR`, `GBP`, and `JPY`. Some providers accept a different set, including `RUB`, `CHF`, or `NOK`. Meal-card gateways are TRY-only unless the provider code says otherwise. `TL` is treated as `TRY` by several gateways.

**JPY limitation.** ISO 4217 JPY has a minor unit of 0. This SDK’s shared converter still uses two decimal places for every currency, including JPY. `CurrencyTest` documents that `1050` formats as `10.50` even when the currency code is JPY. Do not hide this limitation. Do not change JPY conversion without explicit approval.

Positive-amount checks exist on payment, form, refund, and many capture paths. Reject zero and negative amounts on operations where a positive amount is required. Some capture flows treat `amount = 0` as a full-capture sentinel because `CaptureRequest::$amount` is a required `int`:

- iyzico looks up the sale amount
- NestPay omits `Total` and lets the bank capture the authorized amount
- Garanti, PosNet, PosNet V1, DenizBank, and PayFor look up the sale amount

Negative capture amounts are rejected on those paths. PayFlex capture requires a positive amount. Do not send `0` or a negative amount to a bank as a charge amount.

Feature availability is provider-specific. Use a capability only when the selected gateway implements the matching `Supports*` interface. `PaymentClient` throws `GatewayException` when the capability is missing.

Current capability areas, each implemented only by supporting providers:

- Sale, 3D Secure form and verify
- Hosted payment form and verify
- Pre-auth and capture
- Cancel, refund, partial refund, reversal
- Query and detailed query
- Installment and BIN query
- Recurring payments
- Tokenization, card list, card delete, card verification
- Settlement, points, agriculture, campaigns
- OTP for meal-card flows
- Webhook verification or acknowledgement

**3D Secure.** Create a form, let the merchant post it, then verify the callback. Do not treat callback fields as trusted until the provider’s hash/signature, amount, order ID, and status checks pass.

**Callbacks and webhooks.** Callback verification is implemented per provider. There is no SDK-wide callback store.

**Idempotency.** The SDK does not implement idempotency keys, request deduplication, or persistent payment-state storage. Callers must not assume retrying `pay()`, `refund()`, or `capture()` is safe.

**Hosted payment, recurring, tokenization, BIN, installments.** These exist only on gateways that implement the corresponding interfaces. Check `README.md`, `README.tr.md`, the compatibility matrices, and the provider documents under `readme/en/` and `readme/tr/` before documenting support.

## 5. Security Rules

These rules are mandatory.

- Do not commit or log PAN, CVV, CVC, CV2, API keys, passwords, access tokens, store keys, or other secrets.
- Do not store sensitive values in exception context. `GatewayException` sanitizes context; still avoid putting secrets in messages.
- Use `SensitiveDataSanitizer` for exception and HTTP error context.
- Do not persist CVV.
- Do not log raw HTTP requests or responses without sanitizing secrets.
- Sanitization must not mutate the original payment payload, hash input, or callback verification input.
- Verify hashes and signatures with the provider’s official protocol. Use `hash_equals` for comparisons.
- Do not disable TLS certificate verification. Default `HttpClient` sets `verify = true`.
- Prevent XXE: reject `DOCTYPE`/`ENTITY` and parse with `LIBXML_NONET` where the current XML helpers do so. Apply the same protections to new XML parsers.
- Validate JSON and XML response types. A JSON list is not a successful object response.
- Do not treat an invalid, empty, nested, or incomplete provider response as a successful payment.
- Do not retry failed payment requests automatically.
- Reject zero and negative amounts on operations where they are invalid.
- Do not trust callback or webhook payloads before verification.
- Do not call real bank APIs without user approval.
- Do not test with real cards or merchant credentials.
- Do not hide security defects by weakening or deleting tests.

### Current security posture

Re-checked against the current source. Do not treat this list as complete if the code later changes.

Implemented now:

- Exception context sanitization through `SensitiveDataSanitizer` in `GatewayException`
- HTTP error and invalid-JSON context sanitization in `HttpClient`
- Explicit TLS verification on the default HTTP client (`verify = true`)
- PayFlex XML hardening (`DOCTYPE`/`ENTITY` rejection, `LIBXML_NONET`) and parsed-response stripping of PAN/CVV/password
- Provider-level raw/callback sanitizers on several families, including NestPay, PayFor, PosNet, PosNet V1, Garanti, DenizBank, Paycell, and TokenFlex
- Provider hash/signature checks on supported callback paths
- Positive-amount validation on many payment paths
- Mock tests for sanitizer, callback security, amount validation, and HTTP failures

Not implemented as SDK-wide features:

- Idempotency keys or retry protection
- Persistent callback replay protection
- A uniform webhook verifier for every provider
- Sanitization of exception messages
- Sanitization of Guzzle `previous` exception objects

Webhook behavior today:

- iyzico implements `SupportsWebhookVerification` and checks the provider signature
- PayTR and Moka implement `SupportsWebhookAcknowledgement` and return `OK`
- Other gateways do not expose a shared webhook verification API

Do not document missing controls as complete. Do not claim PCI DSS compliance or certification.

Report suspected vulnerabilities privately through GitHub Private Vulnerability Reporting at `https://github.com/Omnider-Tech/omnipayment/security/advisories/new`. Do not open a public Issue or Pull Request for a security report. Keep `SECURITY.md` and `SECURITY.tr.md` technically equivalent. Point implementation detail to `readme/en/security.md` and `readme/tr/security.md`. Codecov is coverage reporting; do not describe it as a security scanner.

Known residual risks that must not be papered over:

- 3D form `fields` and HTML must contain PAN/CVV when the provider requires the merchant to POST them
- Outbound bank requests contain card and merchant credentials by protocol
- `HttpClient` still attaches the original Guzzle exception as `previous`; that object can expose the request
- Successful provider `raw` payloads are not uniformly sanitized. PayFlex parsed VPOS XML is stripped, but gateways such as iyzico, Akbank, and Kuveyt still return the provider array as `raw`
- NestPay and PayFor sanitize successful payment `raw`, but refund, cancel, capture, and partial-refund mapping currently keep the unsanitized parsed `$raw`
- Garanti sanitizes successful payment `raw`, but refund, cancel, capture, and partial-refund mapping currently keep the unsanitized parsed `$raw`
- NestPay query responses currently keep the unsanitized parsed `$raw`
- Exception messages are passed through unchanged; only constructor context is sanitized
- PayFlex invalid-XML errors put the raw body into exception context and rely on `GatewayException` sanitization

## 6. Coding Standards

- Keep PHP 8.2 compatibility.
- Follow PSR-4: `OmniPayment\` → `src/`, `OmniPayment\Tests\` → `tests/`.
- Keep existing namespaces and coding style. Use `declare(strict_types=1);`.
- Write type-safe code that remains PHPStan Level 8 clean.
- Preserve public API signatures unless the user approves a break.
- Do not add unused abstractions or Composer dependencies.
- Do not make Laravel or any other framework a requirement.
- Do not require Redis, MongoDB, MySQL, or any other storage.
- Do not rename gateway IDs or aliases without approval.
- Do not change payment behavior without approval.
- Ask before making a backward-incompatible change.

`PaymentClient` factory methods and `make()` IDs are public. Keep wrapper constructors passing the existing bank key and gateway name.

## 7. Testing Standards

- Use PHPUnit. Configuration is `phpunit.xml.dist`; bootstrap is `tests/bootstrap.php`.
- Keep existing tests passing.
- Add regression tests for new behavior and bug fixes.
- Use Guzzle `MockHandler` and fixtures. Default tests must not call banks.
- Prefer clearly synthetic credential values in new tests, such as `test-store-key`, `dummy-password`, or explicit placeholders. Do not add live merchant secrets to tests.
- Cover successful and failed payments, invalid amounts, hash/callback verification, timeouts, HTTP errors, invalid JSON/XML, sensitive-data leakage, and registry/capability checks.
- Keep any future live integration tests separate from the default suite. The current PHPUnit suite has no live bank tests.
- Example scripts may send live requests only when credentials and the provider `*_RUN_EXAMPLES=1` flag are set. `.env` is gitignored; `.env.example` must not contain real secrets.

Do not record a fixed test count in this file. Read the current count from PHPUnit output.

Useful commands:

```bash
composer test
vendor/bin/phpunit --colors=never
```

## 8. Static Analysis

- Keep PHPStan at Level 8 or higher. Current config: `phpstan.neon`, level 8, `phpVersion: 80200`, path `src/`.
- Do not hide PHPStan errors.
- Do not add `ignoreErrors`, a baseline, or `@phpstan-ignore` unless the user explicitly approves a justified exception.
- Do not change payment behavior to reach Level 9 or 10.
- Do not lower the PHPStan level.
- PHPStan is static analysis for type and code-quality checks on `src/`. Do not document PHPStan as a security-focused SAST tool or as the Scorecard SAST check.

`composer.json` defines scripts `test` and `analyse`. `composer validate` and `composer audit` are Composer commands, not package scripts. CI runs all four.

```bash
composer validate
composer test
composer analyse
composer audit
```

Local equivalents used by CI:

```bash
composer validate --no-check-publish --ansi
composer test -- --colors=never
composer analyse -- --memory-limit=1G --no-progress --error-format=github
composer audit --no-interaction --ansi
```

## 9. CI/CD

GitHub Actions workflow: `.github/workflows/ci.yml`.

On push and pull request:

- PHPUnit job matrix: PHP 8.2, 8.3, 8.4, 8.5 × Guzzle `^7.19.1` and `^8.8.1` × lowest and highest dependency versions (16 combinations)
- Each matrix job runs Composer validation, Composer audit, and PHPUnit
- Each matrix job prints the installed Guzzle, PSR-7, and Promises versions and verifies that lowest and highest installs match the targeted Guzzle versions
- Separate PHPStan jobs on PHP 8.2 run `composer analyse` for Guzzle 7 and Guzzle 8
- Separate Coverage job on PHP 8.2 with PCOV writes a Clover XML report for `src/` and uploads it with `codecov/codecov-action`

Do not skip, disable, or weaken failing CI checks. Do not change or weaken the PHP 8.2–8.5 test matrix, the Guzzle 7/8 matrix, or the PHPStan jobs when editing coverage. Do not disable Composer security policies in CI.

Dependabot version updates are configured in `.github/dependabot.yml`:

- Composer and GitHub Actions ecosystems
- Weekly schedule on Monday
- At most 5 open version-update pull requests per ecosystem
- Composer commit prefix `chore(deps)`; GitHub Actions commit prefix `chore(ci)`
- Composer minor and patch updates grouped separately for production and development dependencies
- Composer major updates remain individual pull requests
- Keep PHP 8.2 as the minimum supported version
- Keep GitHub Actions pinned to commit SHAs
- Do not add auto-merge. Dependabot pull requests must pass the existing CI checks and be merged only after manual review

Dependabot version-update configuration takes effect after `.github/dependabot.yml` is on the default branch. `composer.lock` is currently gitignored, so Composer lockfile updates may be incomplete until the lock file is tracked.

Codecov is active for `Omnider-Tech/omnipayment`. The Coverage job uploads Clover XML with OIDC, and `README.md` plus `README.tr.md` show the dynamic coverage badge. PHPUnit line coverage counts executable statements. Codecov reports its own line totals after processing the Clover file, so the two percentages are different metrics.

Coverage rules:

- Coverage job uses PHP 8.2 and PCOV. Xdebug is an acceptable fallback only if PCOV is unavailable.
- PHPUnit coverage includes `src/` and excludes `tests/`, `vendor/`, and `example/`.
- Project and patch Codecov statuses are informational. Do not fail CI on a coverage threshold until a real baseline is recorded.
- Public-repository uploads to `main` need Codecov authentication unless the organization disables token authentication for public repositories.
- GitHub Actions authentication uses OIDC (`use_oidc: true` and `id-token: write`). A repository secret `CODECOV_TOKEN` remains the token fallback. Do not commit tokens or secrets.
- The Codecov GitHub App is installed on `Omnider-Tech` with access to `omnipayment`.

Gitleaks CLI scanning is configured in `.github/workflows/gitleaks.yml`. It uses the MIT-licensed Gitleaks CLI, not Gitleaks Action. Do not add `GITLEAKS_LICENSE`, a Gitleaks subscription, or any other Gitleaks secret. Keep the CLI version and archive SHA-256 pinned. Keep GitHub Actions pinned to commit SHAs. Use minimum `contents: read` permissions, job timeouts, `--redact=100`, and a failing exit code. Do not use `continue-on-error` or `--exit-code 0`. Do not print secret values in logs or reports. Do not exclude `tests/` or `example/` from the scan. Do not add a broad allowlist or baseline.

**Gitleaks Current** runs on push, pull request, and workflow dispatch. It scans the working tree and new commits. On the first push of the default branch, scan every commit reachable from the new tip. On a new branch, scan commits that are not on the default branch. Fail when a new secret is found.

**Gitleaks History** runs on the weekly schedule and on workflow dispatch. It scans all reachable Git history with `--log-opts="--all"`, reports historical findings, and fails when a secret is found. Do not hide historical findings, rewrite Git history, or add an unapproved fingerprint exception.

GitHub Actions verification: **Gitleaks Current** succeeded on `main`. **Gitleaks History** still fails because three historical findings remain open.

OpenSSF Scorecard is configured in `.github/workflows/scorecard.yml`. Use the official `ossf/scorecard-action` and pin every Action to a full commit SHA. Keep workflow-level `permissions: {}`. Grant `security-events: write` and `id-token: write` only on the Scorecard job. Do not add a PAT, API key, or Scorecard secret. Do not add top-level `env` or `defaults`, job-level `env` or `defaults`, containers, or services to the Scorecard workflow. The Scorecard job may use only the approved actions `actions/checkout`, `actions/upload-artifact`, `github/codeql-action/upload-sarif`, `ossf/scorecard-action`, and `step-security/harden-runner`. Keep `publish_results: true`, SARIF output, and GitHub Code Scanning upload. Supported Scorecard Action triggers are default-branch `push` and `schedule`. `workflow_dispatch` and `pull_request` are experimental; do not add them unless publishing restrictions change. The first successful publication is verified. README files may show the Scorecard badge: `https://api.scorecard.dev/projects/github.com/Omnider-Tech/omnipayment/badge`. Do not describe PHPStan, Codecov, or Gitleaks as Scorecard SAST. Do not add CodeQL, fuzzing, an SBOM, a CII badge, branch protection, required reviews, or release signing only to raise the Scorecard score, and do not apply those repository-process changes without approval.

Custom OmniPayment rules detect hardcoded payment credentials in PHP arrays, JSON, XML, and ENV assignments. They cover `store_key`, `merchant_secret`, `client_secret`, `access_token`, bank and meal-card passwords, provider secrets, salts, merchant keys, PayPos `session_key`, and Param `guid`. Field matching includes snake_case, camelCase, PascalCase, and ENV prefixes. PHP and JSON matches require a quoted literal. Empty values, environment references, PHP variable references, credential field names, DTO properties, getters, setters, and explicit placeholders must not create findings. Password and store-key rules have no high entropy floor so short or repetitive bank values can still be found. Do not add a generic `token` or `public_key` rule.

Gitleaks exception rules:

- Keep default rules in `.gitleaks.toml` with `[extend] useDefault = true`.
- Keep the OmniPayment credential rules. Do not disable default rules to silence custom findings.
- Put only approved, finding-specific fingerprints in `.gitleaksignore`.
- Document every exception with the file, rule, fingerprint, and reason.
- Do not ignore a historical finding until the value is confirmed safe.
- Do not add a `tests/` path exception for dummy fixture credentials.
- Manage verified dummy test credentials with rule-specific `[[rules.allowlists]]` entries. Each fixture allowlist must use `condition = "AND"`, `regexTarget = "secret"`, an exact full-value regex, and the listed test file paths that already contain that dummy. A different secret in the same test file, the same dummy in `src/` or `example/`, or an unknown secret in a new test file must still be reported.
- Do not add repository-wide allowlists for low-entropy values such as `123456`. If a test already uses such a dummy, keep the exception limited to that rule, that exact value, and those test files.
- When a test fixture changes, update the matching allowlist. Do not silence a new finding by excluding `tests/` or by adding a fingerprint for every line.
- Directory scans may skip untracked `vendor/`. Git history scans must not use a general `vendor/` exception.
- Current approved fingerprints:
  - `tests/IyzicoHashTest.php` `generic-api-key` UUID fixture used only for webhook HMAC assertions
  - historical `README.md` `generic-api-key` finding for Akbank’s publicly published sandbox `secret_key`
  - historical `README.md` `omnipayment-provider-secret` finding for the same Akbank public sandbox `secret_key`
- Current approved fixture allowlists are the 42 rule-specific AND entries in `.gitleaks.toml`. They cover verified dummy values already present in listed test files.
- The historical PayPos `session_key` finding in `example/iyzico.php` has no exception. The current example uses `PAYPOS_SESSION_KEY_PLACEHOLDER`. The historical value matched the iyzico Postman Collection, but that match does not prove the value is safe. Treat the historical value as unconfirmed and do not print it.
- Historical NestPay `store_key` and `password` findings in `README.md` remain open. Those values also appeared in the current English and Turkish NestPay documents. Official bank or Payten publication was not verified, so the current NestPay documents now use placeholders. Do not ignore the historical findings.

Gitleaks does not guarantee that every real secret will be found. Treat a clean scan as one control, not proof that the repository contains no credentials. GitHub Actions verification of **Gitleaks Current** succeeded. **Gitleaks History** still fails on the three open historical findings.

Local Gitleaks commands, after installing the pinned CLI:

```bash
gitleaks dir --config .gitleaks.toml --redact=100 --no-banner .
gitleaks git --config .gitleaks.toml --redact=100 --no-banner --log-opts="<base>..<head>" .
gitleaks git --config .gitleaks.toml --redact=100 --no-banner --log-opts="--all" .
```

If `vendor/` is present, exclude that untracked tree from the directory scan only.

Packagist automatic updates for `omnipayment/php` use the official GitHub repository webhook documented at `https://packagist.org/about`. The Packagist GitHub App is the preferred Packagist setup; this repository currently uses the official manual webhook fallback.

Keep this webhook configuration:

- Payload URL: `https://packagist.org/api/github?username=omnidertech`
- Content type: `application/json`
- SSL verification enabled
- Events: `push` only
- Secret: the existing Packagist API token for maintainer `omnidertech`

Do not create a new Packagist API token, GitHub secret, or GitHub Actions workflow for Packagist updates. Do not print the webhook secret, Packagist API token, or delivery payloads. After a push to `Omnider-Tech/omnipayment`, confirm that the latest webhook delivery returned HTTP `202` and that `https://packagist.org/packages/omnipayment/php` still says the package is auto-updated. Confirm that Packagist `dev-main` matches the GitHub `main` commit. The latest stable Packagist version changes only after an approved `vX.Y.Z` tag. Do not trigger a manual Packagist Update unless automatic update fails and the user approves that recovery step.

## 10. Documentation Standards

English is the default documentation language. Turkish documents must stay technically equivalent.

`SECURITY.md` is the default vulnerability disclosure policy. `SECURITY.tr.md` must stay technically equivalent. Keep reporting instructions, supported versions, and documented limitations aligned with the current GitHub, Packagist, and source state.

When adding a gateway:

- Create `readme/en/<provider>.md` and `readme/tr/<provider>.md` together. A new provider is incomplete if either language file is missing.
- Keep a redirect stub at `readme/<provider>.md` that points to both language files.
- Add `example/<provider>.php`.
- Update `README.md` and `README.tr.md` provider tables together.
- Update `readme/en/compatibility.md` and `readme/tr/compatibility.md` together.
- Update `readme/en/provider-verification.md`, `readme/tr/provider-verification.md`, and `metadata/provider-verification.json` together.

When changing public behavior, update the same bilingual set:

- `README.md` and `README.tr.md`
- `readme/en/compatibility.md` and `readme/tr/compatibility.md`
- `readme/en/provider-verification.md`, `readme/tr/provider-verification.md`, and `metadata/provider-verification.json` when a provider, capability, test, or verification status changes
- the affected provider documents in both `readme/en/` and `readme/tr/`
- `example/<provider>.php` when the public usage example changes
- supported operations and configuration parameters
- test notes
- known limitations
- `SECURITY.md` and `SECURITY.tr.md` when the disclosure policy, supported versions, or documented security limitations change
- `CHANGELOG.md` and `CHANGELOG.tr.md` for every notable feature and bug fix

Do not update only one language, only one README, only one compatibility matrix, or only one provider verification document.

Changelog rules:

- Update both `CHANGELOG.md` and `CHANGELOG.tr.md` for every notable feature and bug fix.
- Put unpublished changes in the Unreleased section.
- When a version is released, move the Unreleased content into that version section.
- Do not create a new package version without user approval.
- Follow Semantic Versioning.
- Document breaking changes explicitly.
- Do not fill the changelog with noisy commit messages.

Keep a Changelog categories in English are Added, Changed, Deprecated, Removed, Fixed, and Security. Turkish headings are Eklendi, Değiştirildi, Kullanımdan kaldırılacak, Kaldırıldı, Düzeltildi, and Güvenlik.

Include official provider documentation links only when the URL is verified. Do not present MockHandler success as sandbox or production verification.

Keep these states distinct:

- Implemented
- Mock Tested
- Sandbox Verified
- Production Verified

A feature is Sandbox Verified or Production Verified only after a real provider environment check. Default unit tests are Mock Tested.

## 11. Git and Release Rules

- Do not commit without user approval.
- Do not push without user approval.
- Do not create a release without user approval.
- Do not create a version tag without user approval.
- Package versions come from Git tags. `composer.json` must not contain a `version` field. Read the current published version from the latest `vX.Y.Z` Git tag; do not hardcode it in this file.
- Do not force push.
- Do not delete or revert the user’s existing changes.
- Do not edit unrelated files.
- Use Conventional Commits.
- Follow Semantic Versioning.
- Report backward-incompatible changes explicitly.
- Keep `CHANGELOG.md` and `CHANGELOG.tr.md` aligned with the Unreleased and released sections described above.

Release a new package version only after explicit user approval. Use this process:

1. Get user approval for the version, tag, and GitHub Release.
2. Run test and security checks: `composer validate`, `composer validate --strict`, `composer test`, `composer analyse`, and `composer audit`.
3. Update `CHANGELOG.md` and `CHANGELOG.tr.md`. Move the Unreleased content into the new version section. Use the annotated tag date in `YYYY-MM-DD`.
4. Create the release commit with a Conventional Commit message.
5. Create an annotated Git tag named `vX.Y.Z` on that commit.
6. Create the GitHub Release for the same tag, using the changelog notes.
7. Verify Packagist automatic update through the repository webhook. Confirm that the push delivery returned HTTP `202`, that `https://packagist.org/packages/omnipayment/php` still says the package is auto-updated, that the new stable version is listed, and that `dev-main` matches the released default-branch commit. Do not publish a version by editing a `composer.json` `version` field. Do not trigger a manual Packagist Update as part of the normal release path.

Do not create a release or tag without user approval.

## 12. Definition of Done

Work is complete only when:

- The requested change is implemented.
- Existing tests pass.
- Required new tests are added.
- PHPStan Level 8 passes.
- `composer validate` passes.
- No new security risk is introduced.
- Public API compatibility is preserved, or an approved break is documented.
- Required documentation is updated in both English and Turkish, including `README.md`, `README.tr.md`, both compatibility matrices, and the provider verification matrix when the public surface or a provider changes.
- The git diff has been reviewed.
- Remaining risks and limitations are reported to the user.
