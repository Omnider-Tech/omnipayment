English | [Türkçe](README.tr.md)

# OmniPayment

[![CI](https://github.com/Omnider-Tech/omnipayment/actions/workflows/ci.yml/badge.svg)](https://github.com/Omnider-Tech/omnipayment/actions/workflows/ci.yml)
[![codecov](https://codecov.io/gh/Omnider-Tech/omnipayment/branch/main/graph/badge.svg)](https://app.codecov.io/gh/Omnider-Tech/omnipayment)
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/Omnider-Tech/omnipayment/badge)](https://scorecard.dev/viewer/?uri=github.com/Omnider-Tech/omnipayment)
[![Latest Stable Version](https://img.shields.io/packagist/v/omnipayment/php.svg)](https://packagist.org/packages/omnipayment/php)
[![Packagist Downloads](https://img.shields.io/packagist/dt/omnipayment/php.svg)](https://packagist.org/packages/omnipayment/php)
[![PHP Version](https://img.shields.io/packagist/php-v/omnipayment/php.svg)](https://packagist.org/packages/omnipayment/php)
[![PHPStan Level 8](https://img.shields.io/badge/PHPStan-level%208-brightgreen.svg)](https://phpstan.org/)
[![License: MIT](https://img.shields.io/packagist/l/omnipayment/php.svg)](LICENSE)
[![GitHub Stars](https://img.shields.io/github/stars/Omnider-Tech/omnipayment.svg)](https://github.com/Omnider-Tech/omnipayment)

OmniPayment is an independent, free, MIT-licensed open-source PHP SDK developed by [Omnider](https://omnider.com). It gives PHP applications one client for card, hosted, 3D Secure, refund, and query operations across the providers implemented in this repository.

The package does **not** require an Omnider account, subscription, or Omnider API key. Merchant credentials come from the bank, payment service provider, or meal-card issuer.

- Package: [`omnipayment/php`](https://packagist.org/packages/omnipayment/php)
- Source: [github.com/Omnider-Tech/omnipayment](https://github.com/Omnider-Tech/omnipayment)
- Namespace: `OmniPayment\`

## Contents

- [Project Introduction](#project-introduction)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Quick Start](#quick-start)
- [Supported Providers](#supported-providers)
- [Supported Payment Operations](#supported-payment-operations)
- [Provider Verification](#provider-verification)
- [Documentation](#documentation)
- [Usage Examples](#usage-examples)
- [Security](#security)
- [Testing and Code Quality](#testing-and-code-quality)
- [Contributing](#contributing)
- [License](#license)
- [About Omnider](#about-omnider)

## Project Introduction

Application code talks to `PaymentClient`. Each provider is selected by a gateway ID such as `vakifbank` or `iyzico`. Provider-specific XML, JSON, hashes, and endpoints stay inside the SDK.

Amounts in the public API are integers in minor units (`1050` = `10.50` for two-decimal currencies). Shared conversion currently uses two decimal places for every currency, including JPY. See [currencies](readme/en/currencies.md).

This repository documents the PHP SDK only. Integrations that are not implemented are not listed as supported.

## Features

- One `PaymentClient` for banks, payment service providers, and meal cards
- Sale, 3D Secure, hosted payment, pre-auth, capture, cancel, refund, partial refund, and query where the provider supports them
- Provider-specific operations such as installments, tokenization, points, agriculture cards, recurring payments, settlement, OTP, and webhooks
- Amounts stored as minor-unit integers
- Mock HTTP tests; default CI does not call live bank APIs
- PHPStan level 8 and Composer audit in GitHub Actions

## Requirements

- PHP **8.2+**
- Composer 2
- Extensions: `mbstring`, `openssl`, `simplexml`
- Runtime libraries declared in `composer.json`: Guzzle 7.19.1+ or 8.8.1+, and PSR HTTP packages

## Installation

```bash
composer require omnipayment/php
```

## Quick Start

The snippets below use the current public API. Replace environment placeholders with merchant credentials. Do not commit secrets, PAN, or CVV.

### Create and configure a gateway

```php
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use OmniPayment\PaymentClient;

$client = PaymentClient::vakifbank([
    'merchant_id' => getenv('VAKIFBANK_MERCHANT_ID') ?: '',
    'password' => getenv('VAKIFBANK_PASSWORD') ?: '',
    'terminal_no' => getenv('VAKIFBANK_TERMINAL_NO') ?: '',
    'test_mode' => true,
]);

// Equivalent:
// $client = PaymentClient::make('vakifbank', [...]);
```

### Payment request and result

Non-secure sale requires `allow_non_secure` on gateways that default to 3D Secure.

```php
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\PaymentRequest;

$nonSecure = PaymentClient::vakifbank([
    'merchant_id' => getenv('VAKIFBANK_MERCHANT_ID') ?: '',
    'password' => getenv('VAKIFBANK_PASSWORD') ?: '',
    'terminal_no' => getenv('VAKIFBANK_TERMINAL_NO') ?: '',
    'test_mode' => true,
    'allow_non_secure' => true,
]);

$result = $nonSecure->pay(new PaymentRequest(
    amount: 1050,
    currency: 'TRY',
    card: new Card(
        number: getenv('TEST_CARD_NUMBER') ?: '4111111111111111',
        expireMonth: getenv('TEST_CARD_EXPIRE_MONTH') ?: '12',
        expireYear: getenv('TEST_CARD_EXPIRE_YEAR') ?: '2030',
        cvv: getenv('TEST_CARD_CVV') ?: '000',
        holderName: 'Test User',
    ),
    order: new Order('order-1001'),
    clientIp: '203.0.113.10',
));

if ($result->success) {
    $transactionId = $result->transactionId;
}
```

Use a provider sandbox card from the provider documentation when you run a live sandbox request. The placeholder PAN above is not a live card.

### 3D Secure flow

```php
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\VerifyRequest;

$card = new Card(
    number: getenv('TEST_CARD_NUMBER') ?: '4111111111111111',
    expireMonth: getenv('TEST_CARD_EXPIRE_MONTH') ?: '12',
    expireYear: getenv('TEST_CARD_EXPIRE_YEAR') ?: '2030',
    cvv: getenv('TEST_CARD_CVV') ?: '000',
);

$form = $client->createThreeDForm(new ThreeDFormRequest(
    amount: 1050,
    card: $card,
    successUrl: 'https://merchant.example/ok',
    failureUrl: 'https://merchant.example/fail',
    order: new Order('order-1001'),
    clientIp: '203.0.113.10',
));

echo $form->html;
```

### Callback verification

```php
$verified = $client->verify(new VerifyRequest(
    payload: $_POST,
    verifyEnrollmentRequestId: $form->verifyEnrollmentRequestId,
    amount: 1050,
    currency: 'TRY',
));

if ($verified->success) {
    $payment = $client->pay(new PaymentRequest(
        amount: 1050,
        currency: 'TRY',
        card: $card,
        order: new Order('order-1001'),
        clientIp: '203.0.113.10',
        eci: $verified->eci,
        cavv: $verified->cavv,
        mpiTransactionId: $verified->mpiTransactionId,
    ));
}
```

Hosted-payment providers use `createPaymentForm()` and `verifyPaymentForm()` instead of, or in addition to, the 3D methods. See the provider document.

### Refund

```php
use OmniPayment\Models\Request\RefundRequest;

$refund = $client->refund(new RefundRequest(
    referenceTransactionId: $transactionId,
    amount: 1050,
    currency: 'TRY',
    clientIp: '203.0.113.10',
    orderId: 'order-1001',
));
```

`referenceTransactionId` is the provider transaction identifier returned by the original sale. Some providers also require `orderId`.

## Supported Providers

Country is the market of the current integration. Gateway IDs come from `src/Config/gateways.php`. Aliases `finansbank_nestpay` and `finansbank_payfor` resolve to `qnb_nestpay` and `qnb_payfor` and are not separate providers.

Infrastructure families:

- **NestPay** — shared `NestPayGateway`
- **PayFlex** — shared `PayFlexGateway`
- **PayFor** — shared `PayForGateway`
- **PosNet** — Yapı Kredi XML (`PosNetGateway`)
- **PosNet V1** — Albaraka Türk JSON (`PosNetV1Gateway`)
- **Independent** — provider-specific gateway class

### Banks / Virtual POS

| Provider | Country | Gateway ID | Infrastructure | Documentation | PHP Example |
| --- | --- | --- | --- | --- | --- |
| VakıfBank | TR | `vakifbank` | PayFlex | [EN](readme/en/vakifbank-payflex.md) · [TR](readme/tr/vakifbank-payflex.md) | [example](example/vakifbank_payflex.php) |
| Ziraat Bank | TR | `ziraat_payflex` | PayFlex | [EN](readme/en/ziraat-payflex.md) · [TR](readme/tr/ziraat-payflex.md) | [example](example/ziraat_payflex.php) |
| İş Bank | TR | `isbank_payflex` | PayFlex | [EN](readme/en/isbank-payflex.md) · [TR](readme/tr/isbank-payflex.md) | [example](example/isbank_payflex.php) |
| Akbank | TR | `akbank` | Independent | [EN](readme/en/akbank.md) · [TR](readme/tr/akbank.md) | [example](example/akbank.php) |
| Akbank NestPay | TR | `akbank_nestpay` | NestPay | [EN](readme/en/akbank-nestpay.md) · [TR](readme/tr/akbank-nestpay.md) | [example](example/akbank_nestpay.php) |
| İş Bank NestPay | TR | `isbank_nestpay` | NestPay | [EN](readme/en/isbank-nestpay.md) · [TR](readme/tr/isbank-nestpay.md) | [example](example/isbank_nestpay.php) |
| Halkbank | TR | `halkbank_nestpay` | NestPay | [EN](readme/en/halkbank-nestpay.md) · [TR](readme/tr/halkbank-nestpay.md) | [example](example/halkbank_nestpay.php) |
| Ziraat Bank NestPay | TR | `ziraat_nestpay` | NestPay | [EN](readme/en/ziraat-nestpay.md) · [TR](readme/tr/ziraat-nestpay.md) | [example](example/ziraat_nestpay.php) |
| TEB | TR | `teb_nestpay` | NestPay | [EN](readme/en/teb-nestpay.md) · [TR](readme/tr/teb-nestpay.md) | [example](example/teb_nestpay.php) |
| QNB NestPay | TR | `qnb_nestpay` | NestPay | [EN](readme/en/qnb-nestpay.md) · [TR](readme/tr/qnb-nestpay.md) | [example](example/qnb_nestpay.php) |
| ING | TR | `ingbank_nestpay` | NestPay | [EN](readme/en/ingbank-nestpay.md) · [TR](readme/tr/ingbank-nestpay.md) | [example](example/ingbank_nestpay.php) |
| Şekerbank | TR | `sekerbank_nestpay` | NestPay | [EN](readme/en/sekerbank-nestpay.md) · [TR](readme/tr/sekerbank-nestpay.md) | [example](example/sekerbank_nestpay.php) |
| Anadolubank | TR | `anadolubank_nestpay` | NestPay | [EN](readme/en/anadolubank-nestpay.md) · [TR](readme/tr/anadolubank-nestpay.md) | [example](example/anadolubank_nestpay.php) |
| Alternatif Bank | TR | `alternatifbank_nestpay` | NestPay | [EN](readme/en/alternatifbank-nestpay.md) · [TR](readme/tr/alternatifbank-nestpay.md) | [example](example/alternatifbank_nestpay.php) |
| Türkiye Finans | TR | `turkiyefinans_nestpay` | NestPay | [EN](readme/en/turkiyefinans-nestpay.md) · [TR](readme/tr/turkiyefinans-nestpay.md) | [example](example/turkiyefinans_nestpay.php) |
| QNB PayFor | TR | `qnb_payfor` | PayFor | [EN](readme/en/qnb-payfor.md) · [TR](readme/tr/qnb-payfor.md) | [example](example/qnb_payfor.php) |
| Enpara | TR | `enpara_payfor` | PayFor | [EN](readme/en/enpara-payfor.md) · [TR](readme/tr/enpara-payfor.md) | [example](example/enpara_payfor.php) |
| Ziraat Katılım | TR | `ziraat_katilim_payfor` | PayFor | [EN](readme/en/ziraat-katilim-payfor.md) · [TR](readme/tr/ziraat-katilim-payfor.md) | [example](example/ziraat_katilim_payfor.php) |
| Garanti BBVA | TR | `garanti` | Independent | [EN](readme/en/garanti.md) · [TR](readme/tr/garanti.md) | [example](example/garanti.php) |
| DenizBank | TR | `denizbank` | Independent | [EN](readme/en/denizbank.md) · [TR](readme/tr/denizbank.md) | [example](example/denizbank.php) |
| Yapı Kredi | TR | `yapikredi` | PosNet | [EN](readme/en/yapikredi.md) · [TR](readme/tr/yapikredi.md) | [example](example/yapikredi.php) |
| Albaraka Türk | TR | `albaraka` | PosNet V1 | [EN](readme/en/albaraka.md) · [TR](readme/tr/albaraka.md) | [example](example/albaraka.php) |
| Kuveyt Türk | TR | `kuveyt` | Independent | [EN](readme/en/kuveyt.md) · [TR](readme/tr/kuveyt.md) | [example](example/kuveyt.php) |
| Vakıf Katılım | TR | `vakif_katilim` | Independent | [EN](readme/en/vakif-katilim.md) · [TR](readme/tr/vakif-katilim.md) | [example](example/vakif_katilim.php) |

Ziraat Bank and İş Bank have separate NestPay and PayFlex gateway IDs. QNB has separate NestPay and PayFor gateway IDs. Akbank JSON and Akbank NestPay are separate integrations.

### Payment Service Providers

| Provider | Country | Gateway ID | Infrastructure | Documentation | PHP Example |
| --- | --- | --- | --- | --- | --- |
| iyzico | TR | `iyzico` | Independent | [EN](readme/en/iyzico.md) · [TR](readme/tr/iyzico.md) | [example](example/iyzico.php) |
| PayTR | TR | `paytr` | Independent | [EN](readme/en/paytr.md) · [TR](readme/tr/paytr.md) | [example](example/paytr.php) |
| Param | TR | `param` | Independent | [EN](readme/en/param.md) · [TR](readme/tr/param.md) | [example](example/param.php) |
| Tosla | TR | `tosla` | Independent | [EN](readme/en/tosla.md) · [TR](readme/tr/tosla.md) | [example](example/tosla.php) |
| Sipay | TR | `sipay` | Independent | [EN](readme/en/sipay.md) · [TR](readme/tr/sipay.md) | [example](example/sipay.php) |
| Moka | TR | `moka` | Independent | [EN](readme/en/moka.md) · [TR](readme/tr/moka.md) | [example](example/moka.php) |
| Paratika | TR | `paratika` | Independent | [EN](readme/en/paratika.md) · [TR](readme/tr/paratika.md) | [example](example/paratika.php) |
| Paycell | TR | `paycell` | Independent | [EN](readme/en/paycell.md) · [TR](readme/tr/paycell.md) | [example](example/paycell.php) |

### Meal Cards

| Provider | Country | Gateway ID | Infrastructure | Documentation | PHP Example |
| --- | --- | --- | --- | --- | --- |
| Setcard | TR | `setcard` | Independent | [EN](readme/en/setcard.md) · [TR](readme/tr/setcard.md) | [example](example/setcard.php) |
| Multinet | TR | `multinet` | Independent | [EN](readme/en/multinet.md) · [TR](readme/tr/multinet.md) | [example](example/multinet.php) |
| TokenFlex | TR | `tokenflex` | Independent | [EN](readme/en/tokenflex.md) · [TR](readme/tr/tokenflex.md) | [example](example/tokenflex.php) |
| Metropol | TR | `metropol` | Independent | [EN](readme/en/metropol.md) · [TR](readme/tr/metropol.md) | [example](example/metropol.php) |
| Pluxee | TR | `pluxee` | Independent | [EN](readme/en/pluxee.md) · [TR](readme/tr/pluxee.md) | [example](example/pluxee.php) |
| Ticket (Edenred) | TR | `ticket` | Independent | [EN](readme/en/ticket.md) · [TR](readme/tr/ticket.md) | [example](example/ticket.php) |

## Supported Payment Operations

Support depends on the provider. The full matrices live in:

- [Compatibility matrix](readme/en/compatibility.md)
- [Currency support](readme/en/currencies.md)

Webhook signature verification (`verifyWebhook`) and webhook acknowledgement (`webhookAcknowledgement`) are separate operations. iyzico implements signature verification. PayTR and Moka implement acknowledgement (`OK`).

## Provider Verification

SDK registration and mock HTTP tests do not prove sandbox or production verification. Current sandbox and production status for every unique provider is **Not Verified**. Alias IDs are not counted as separate providers.

- [Provider verification matrix](readme/en/provider-verification.md)
- Machine-readable record: [metadata/provider-verification.json](metadata/provider-verification.json)

## Documentation

| Document | English | Türkçe |
| --- | --- | --- |
| Compatibility matrix | [readme/en/compatibility.md](readme/en/compatibility.md) | [readme/tr/compatibility.md](readme/tr/compatibility.md) |
| Provider verification | [readme/en/provider-verification.md](readme/en/provider-verification.md) | [readme/tr/provider-verification.md](readme/tr/provider-verification.md) |
| Currencies | [readme/en/currencies.md](readme/en/currencies.md) | [readme/tr/currencies.md](readme/tr/currencies.md) |
| Security policy | [SECURITY.md](SECURITY.md) | [SECURITY.tr.md](SECURITY.tr.md) |
| Security | [readme/en/security.md](readme/en/security.md) | [readme/tr/security.md](readme/tr/security.md) |
| Testing | [readme/en/testing.md](readme/en/testing.md) | [readme/tr/testing.md](readme/tr/testing.md) |
| Changelog | [CHANGELOG.md](CHANGELOG.md) | [CHANGELOG.tr.md](CHANGELOG.tr.md) |
| Provider guides | [readme/en/](readme/en/) | [readme/tr/](readme/tr/) |

Previous provider URLs under `readme/*.md` remain as redirects to the bilingual documents.

## Usage Examples

Runnable scripts are in [`example/`](example/). They send live HTTP only when credentials are present and the matching `*_RUN_EXAMPLES=1` flag is set. Copy `.env.example` to `.env` for local values. Do not commit secrets.

Each provider document links to its example file.

## Security

See the [security policy](SECURITY.md) for supported versions and private vulnerability reporting. See [security documentation](readme/en/security.md) for implemented SDK controls and current limitations.

The SDK sanitizes sensitive values in exception and HTTP error context, verifies provider hashes or signatures where implemented, and enables TLS certificate verification by default. The integrating application remains responsible for PCI scope, secret storage, callback replay protection, and idempotency.

Gitleaks CLI scanning is configured in `.github/workflows/gitleaks.yml`. **Gitleaks Current** scans the working tree and new commits on push and pull request. **Gitleaks History** scans reachable Git history on a weekly schedule and on manual dispatch. Historical findings remain open, including an iyzico PayPos `session_key` and NestPay `store_key` / `password` values. Gitleaks does not guarantee that every secret will be found. GitHub Actions verification found **Gitleaks Current** successful. **Gitleaks History** still fails because those three historical findings remain unresolved.

OpenSSF Scorecard scanning is configured in `.github/workflows/scorecard.yml`. The workflow uses the official Scorecard Action, publishes results to the Scorecard API, writes a SARIF report, and uploads that report to GitHub Code Scanning. The first successful publication is available at `https://api.scorecard.dev/projects/github.com/Omnider-Tech/omnipayment`. Results viewer: `https://scorecard.dev/viewer/?uri=github.com/Omnider-Tech/omnipayment`. Scorecard is a supply-chain check. It is not a payment-security certification. PHPStan remains static analysis for `src/` and is not a Scorecard SAST tool.

Report suspected vulnerabilities privately through [GitHub Private Vulnerability Reporting](https://github.com/Omnider-Tech/omnipayment/security/advisories/new). Do not open a public Issue or Pull Request for a security report.

This project does not claim PCI DSS certification.

## Testing and Code Quality

```bash
composer install
composer validate
composer test
composer analyse
composer audit
```

Details: [testing documentation](readme/en/testing.md).

GitHub Actions runs Composer validate, Composer audit, and PHPUnit on PHP 8.2, 8.3, 8.4, and 8.5, for Guzzle `^7.19.1` and `^8.8.1`, with lowest and highest dependency versions. PHPStan level 8 runs on PHP 8.2 for both Guzzle major versions. A separate Coverage job on PHP 8.2 uploads results to Codecov. OpenSSF Scorecard runs on the default branch and on a weekly schedule.

## Contributing

Issues and pull requests are accepted on [GitHub](https://github.com/Omnider-Tech/omnipayment). Keep changes covered by mock tests. Do not add live merchant secrets, PAN, or CVV to the repository.

Report suspected vulnerabilities through the [security policy](SECURITY.md). A dedicated `CONTRIBUTING.md` is not part of this repository yet.

## License

OmniPayment is released under the [MIT License](LICENSE).

## About Omnider

OmniPayment is developed by Omnider.

- Omnider: [https://omnider.com](https://omnider.com)
- GitHub organization: [https://github.com/Omnider-Tech](https://github.com/Omnider-Tech)
