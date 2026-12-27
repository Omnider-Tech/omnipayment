English | [Türkçe](CHANGELOG.tr.md)

# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Dates are the Git annotated tag dates in `YYYY-MM-DD`. GitHub Releases currently exist for `0.6.2`, `0.6.1`, and `0.1.0`. Versions `0.2.0` through `0.6.0` are Git tags and Packagist releases without a GitHub Release.

## [Unreleased]

Changes on `main` after tag `v0.6.2` (`b4977e7`). These changes are not part of a published release.

### Added

- PHPStan level 8 analysis for `src/`, with `composer analyse`.
- Expanded PHPUnit coverage for payment amounts, HTTP transport failures, callback security, response handling, and sensitive-data sanitization.
- `SensitiveDataSanitizer` for exception context and HTTP error bodies.
- GitHub Actions Dependabot updates for Composer and GitHub Actions.
- Codecov coverage upload from a PHP 8.2 Coverage job, with a README coverage badge.
- Bilingual English and Turkish documentation under `readme/en/` and `readme/tr/`.
- `SECURITY.md` and `SECURITY.tr.md` vulnerability disclosure policy, using GitHub Private Vulnerability Reporting.
- Free Gitleaks CLI secret scanning in `.github/workflows/gitleaks.yml`, using pinned Gitleaks `8.30.1` without Gitleaks Action or a license secret. The workflow has separate **Gitleaks Current** and **Gitleaks History** jobs. GitHub Actions verification found **Gitleaks Current** successful. **Gitleaks History** still fails on three open historical findings.
- Narrow Gitleaks fingerprint exceptions for the iyzico hash-test UUID fixture and Akbank’s publicly published sandbox secret.
- OmniPayment Gitleaks credential rules for banking and payment fields, including `store_key`, `merchant_secret`, `client_secret`, and `access_token`.
- Rule-specific Gitleaks AND allowlists for verified dummy credentials already present in listed test files.
- iyzico BKM initialize and retrieve methods: `initializeBkm()` and `retrieveBkm()`.
- iyzico blacklist methods: `addBlacklistedCard()`, `retrieveBlacklistedCard()`, and `removeBlacklistedCard()`.
- iyzico loyalty inquiry: `inquireLoyalty()`.
- OpenSSF Scorecard scanning in `.github/workflows/scorecard.yml`, using official Scorecard Action `v2.6.0` pinned to a full commit SHA. The workflow publishes results, writes SARIF, and uploads the report to GitHub Code Scanning.
- OpenSSF Scorecard badge on `README.md` and `README.tr.md` after the first successful publication was verified.
- Bilingual provider verification matrix in `readme/en/provider-verification.md` and `readme/tr/provider-verification.md`, with a machine-readable record in `metadata/provider-verification.json`. Sandbox and production status remain Not Verified unless evidence is recorded.
- Packagist automatic updates for `omnipayment/php` through the official GitHub repository webhook. After a push to `main`, Packagist `dev-main` follows the GitHub `main` commit. Stable versions still come from approved `vX.Y.Z` tags.

### Changed

- `guzzlehttp/guzzle` now accepts `^7.19.1 || ^8.8.1`. The SDK supports Guzzle 7 and Guzzle 8. Versions below 7.19.1 and 8.8.1 are excluded because they are affected by [GHSA-jxpx-53gf-mvvw](https://github.com/guzzle/guzzle/security/advisories/GHSA-jxpx-53gf-mvvw).
- GitHub Actions CI now tests PHP 8.2–8.5 with Guzzle 7 and 8, lowest and highest dependency versions, and runs PHPStan on both Guzzle major versions.
- Default `HttpClient` now sets Guzzle `verify` to `true` explicitly.
- Invalid JSON responses, including a JSON list where an object is required, are rejected.
- Gateway exception context is sanitized before it is stored.
- PayFlex XML parsing rejects empty bodies and `DOCTYPE`/`ENTITY`, and loads documents with `LIBXML_NONET`.
- Amount checks reject additional non-positive sale and capture values.
- `composer.json` gained the `phpstan/phpstan` development dependency and the `analyse` script.
- `composer.json` no longer contains a `version` field. Package versions now come from Git tags named `vX.Y.Z`.
- `composer.json` now declares `homepage`, `support` (`issues`, `source`, `docs`, `security`), and authors `Omnider Tech` with homepage `https://omnider.com`.
- iyzico Link status updates now use `PATCH`, and Link delete now uses `DELETE /v2/iyzilink/products/{token}`.
- iyzico PayPos agent calls use `PaynetMobile: 2`. Sale, check, and reversal calls use `Session-Key`. Test mode uses `https://pts-api.paynet.com.tr`.
- iyzico checkout retrieve and 3D callback verification now require the provider signature.
- iyzico `reversal()` now calls standard `POST /payment/cancel`. PayPos technical reversal stays on `payPos('init_reversal_transaction')`.

### Fixed

- Nested or incomplete provider payloads are less likely to be treated as a successful payment.
- HTTP error context no longer stores an unsanitized provider body.

### Security

- Sensitive card and credential values are redacted or dropped from exception and HTTP error context.
- Callback and response handling tests cover missing hashes, invalid payloads, and sanitization.
- TLS certificate verification is explicit on the default HTTP client.
- The Guzzle constraint now requires patched releases 7.19.1 or 8.8.1 for [GHSA-jxpx-53gf-mvvw](https://github.com/guzzle/guzzle/security/advisories/GHSA-jxpx-53gf-mvvw).
- Gitleaks is active. **Gitleaks Current** scans the working tree and new commits on push and pull request. **Gitleaks History** scans reachable Git history weekly and on manual dispatch. Both jobs redact findings and fail when a leak is reported.
- Custom Gitleaks rules detect hardcoded payment credentials in PHP arrays, JSON, XML, and ENV assignments without excluding `tests/` or `example/`.
- The iyzico example PayPos `session_key` sample now uses `PAYPOS_SESSION_KEY_PLACEHOLDER`. The historical finding remains unignored. A Postman Collection match does not prove that historical value is safe.
- Historical NestPay `store_key` and `password` findings remain unignored. Those unverified sandbox values were removed from the current English and Turkish NestPay documents and replaced with placeholders. Historical findings are not fully resolved.
- OpenSSF Scorecard is configured as a supply-chain scan. PHPStan is not described as a Scorecard SAST tool. Historical Gitleaks findings are not hidden to change Scorecard results.

These notes describe hardening already present on `main`. They are not a published security advisory.

## [0.6.2] - 2026-12-27

GitHub Release: [v0.6.2](https://github.com/Omnider-Tech/omnipayment/releases/tag/v0.6.2). Packagist: `0.6.2`.

### Added

- GitHub Actions CI for PHP 8.2, 8.3, 8.4, and 8.5. The workflow runs Composer validation, Composer audit, and PHPUnit.
- CI badge on `README.md`.

### Changed

- Package version in `composer.json` updated from `0.6.1` to `0.6.2`.

No gateway source changes are present between `v0.6.1` and `v0.6.2`.

## [0.6.1] - 2026-12-25

GitHub Release: [v0.6.1](https://github.com/Omnider-Tech/omnipayment/releases/tag/v0.6.1). Packagist: `0.6.1`. The GitHub Release was published later on the same UTC date than the Git tag.

### Changed

- Shared PayFlex protocol classes moved from `src/Gateways/Vakifbank/` to `src/Gateways/PayFlex/`.
- VakıfBank wrapper renamed from `OmniPayment\Gateways\Vakifbank\VakifbankGateway` to `OmniPayment\Gateways\VakifbankPayflex\VakifbankPayflexGateway`.
- Gateway ID `vakifbank`, `PaymentClient::vakifbank()`, and `PaymentClient::make('vakifbank')` stayed in place.
- PayFlex currency handling uses `PayFlexCurrency` for `TRY`, `USD`, `EUR`, `GBP`, and `JPY`. `TL` is treated as `TRY`.
- Shared PayFlex error text uses `PayFlex` instead of a single bank name.
- VakıfBank example and document renamed to `example/vakifbank_payflex.php` and `readme/vakifbank-payflex.md`.

### Fixed

- Ziraat Bankası PayFlex and İş Bankası PayFlex no longer expose VakıfBank-only operations. Card storage, points, agriculture, installment query, settlement, and recurring query or update are rejected for those gateway IDs.

### Removed

- `src/Gateways/Vakifbank/VakifbankGateway.php` and the `OmniPayment\Gateways\Vakifbank` gateway class.

This release contains backward-incompatible class and namespace changes. Code that imported `VakifbankGateway` or VakıfBank PayFlex request/response classes from the old namespace must be updated. The public `vakifbank` gateway ID did not change.

## [0.6.0] - 2026-12-25

Packagist: `0.6.0`. Git tag: `v0.6.0`. No GitHub Release exists for this version.

### Added

- PayFlex gateways for Ziraat Bankası (`ziraat_payflex`) and İş Bankası (`isbank_payflex`).
- DenizBank InterPos gateway (`denizbank`).
- Yapı Kredi PosNet XML gateway (`yapikredi`).
- Albaraka Türk PosNet V1 JSON gateway (`albaraka`).
- NestPay gateways for Alternatif Bank (`alternatifbank_nestpay`) and Türkiye Finans (`turkiyefinans_nestpay`).
- Paratika (`paratika`) and Paycell (`paycell`) payment-institution gateways.
- `PaymentClient` methods `verifyWebhook()`, `webhookAcknowledgement()`, and `webhookAcknowledgementContentType()`.
- `PaymentClient::queryBin()` dispatches to `SupportsBinQuery` when the selected gateway implements that interface.
- Recurring request fields `endDate`, `recurringFrequencyType`, `recurringInstallmentCount`, and `recurringTriggerDate`.

### Changed

- Shared PayFlex, NestPay, PayFor, and Garanti flows were expanded, including additional 3D, history, BIN, recurring, and webhook behavior documented in the `v0.6.0` tree.
- VakıfBank gateway code moved more of the shared PayFlex protocol into `PayFlexGateway`.

## [0.5.0] - 2026-12-25

Packagist: `0.5.0`. Git tag: `v0.5.0`. No GitHub Release exists for this version.

### Added

- Moka gateway (`moka`) with 3D, hosted checkout, Non3D, installments, refund, pre-auth, and capture.
- `PaymentClient::moka()`.

## [0.4.0] - 2026-12-25

Packagist: `0.4.0`. Git tag: `v0.4.0`. No GitHub Release exists for this version.

### Added

- Ticket (Edenred) meal-card gateway (`ticket`) with Start redirect and Inquiry confirmation.
- `PaymentClient::ticket()`.

## [0.3.0] - 2026-12-25

Packagist: `0.3.0`. Git tag: `v0.3.0`. No GitHub Release exists for this version.

### Added

- Sipay gateway (`sipay`) with 3D, hosted checkout, Non3D, installments, refund, pre-auth, and capture.
- `PaymentClient::sipay()`.

## [0.2.0] - 2026-12-25

Packagist: `0.2.0`. Git tag: `v0.2.0`. No GitHub Release exists for this version.

### Added

- Pluxee meal-card gateway (`pluxee`) with OTP sale, refund, partial refund, and technical reverse.
- `PaymentClient::pluxee()`.
- Optional `PaymentRequest` fields `phone` and `otpCode`.

## [0.1.0] - 2026-12-25

First published release. GitHub Release: [v0.1.0](https://github.com/Omnider-Tech/omnipayment/releases/tag/v0.1.0). Packagist: `0.1.0`.

### Added

- Framework-independent PHP 8.2+ SDK with `PaymentClient`.
- VakıfBank PayFlex gateway (`vakifbank`).
- Meal-card gateways: Setcard, Multinet, TokenFlex, Metropol.
- Akbank JSON POS and NestPay gateways for Akbank, İş Bankası, Halkbank, Ziraat, TEB, QNB, ING, Şekerbank, and Anadolubank.
- PayFor gateways for QNB, Enpara, and Ziraat Katılım, plus aliases `finansbank_nestpay` and `finansbank_payfor`.
- Garanti, Kuveyt Türk, and Vakıf Katılım gateways.
- Payment-institution gateways: iyzico, PayTR, Param, Tosla.
- Public operations for sale, 3D Secure, hosted payment, pre-auth, capture, cancel, refund, partial refund, query, and provider-specific extras implemented at this tag.
- Mock HTTP tests. Default tests do not call live provider APIs.

[Unreleased]: https://github.com/Omnider-Tech/omnipayment/compare/v0.6.2...HEAD
[0.6.2]: https://github.com/Omnider-Tech/omnipayment/compare/v0.6.1...v0.6.2
[0.6.1]: https://github.com/Omnider-Tech/omnipayment/compare/v0.6.0...v0.6.1
[0.6.0]: https://github.com/Omnider-Tech/omnipayment/compare/v0.5.0...v0.6.0
[0.5.0]: https://github.com/Omnider-Tech/omnipayment/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/Omnider-Tech/omnipayment/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/Omnider-Tech/omnipayment/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/Omnider-Tech/omnipayment/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/Omnider-Tech/omnipayment/releases/tag/v0.1.0
