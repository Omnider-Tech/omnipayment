English | [Türkçe](../tr/provider-verification.md)

# Provider Verification Matrix

This matrix is generated from `src/Config/gateways.php`, gateway classes, capability interfaces, PHPUnit mock tests, and the current provider documents. Alias records are not counted as separate providers.

The presence of a gateway in the SDK, or a passing mock test, does not mean the provider was verified in sandbox or production. Without evidence, sandbox and production status is **Not Verified**. Verification dates are not invented; when no date is recorded, the value is `null`.

Machine-readable record: [`metadata/provider-verification.json`](../../metadata/provider-verification.json).

The source table for operation support is the [compatibility matrix](compatibility.md). This document records verification status and does not repeat the compatibility tables.

## Status values

| Value | Meaning |
| --- | --- |
| Verified | The requested evidence exists in the current sources |
| Partially Verified | The provider is registered; mock coverage is limited to wrapper or partial operation tests |
| Not Verified | Evidence is absent |
| Not Available | The requested source is not present in this repository |
| Not Applicable | The field does not apply to this provider |

## Operation statuses

| Value | Meaning |
| --- | --- |
| Implemented and Tested | The gateway method exists and a mock test calls it |
| Implemented, Not Tested | The gateway method exists; no matching mock test was found for this provider |
| Partially Implemented | The capability is incomplete, or some methods throw |
| Not Supported | The compatibility matrix does not support the operation |
| Not Verified | Implementation or test evidence is inconclusive |

Webhook signature verification (`verifyWebhook`) and webhook acknowledgement (`webhookAcknowledgement`) are separate operations. Acknowledgement is not signature verification.

## Inventory

- Unique providers: **38**
- Banks / virtual POS: **24**
- Payment institutions: **8**
- Meal cards: **6**
- Aliases: `finansbank_nestpay` → `qnb_nestpay`, `finansbank_payfor` → `qnb_payfor`

## Banks / Virtual POS

| Provider | Gateway ID | Class | Infrastructure | Protocol | Unit test | Mock HTTP | Sandbox | Production | Official docs |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| VakıfBank | `vakifbank` | `VakifbankPayflexGateway` | PayFlex | XML, Form | Verified | Verified | Not Verified | Not Verified | Not Verified |
| Ziraat Bank PayFlex | `ziraat_payflex` | `ZiraatPayflexGateway` | PayFlex | XML, Form | Partially Verified | Partially Verified | Not Verified | Not Verified | Not Verified |
| İş Bank PayFlex | `isbank_payflex` | `IsbankPayflexGateway` | PayFlex | XML, Form | Partially Verified | Partially Verified | Not Verified | Not Verified | Not Verified |
| Akbank JSON | `akbank` | `AkbankGateway` | Independent | JSON, REST, Form | Verified | Verified | Not Verified | Not Verified | Not Verified |
| Akbank NestPay | `akbank_nestpay` | `AkbankNestpayGateway` | NestPay | XML, Form | Verified | Verified | Not Verified | Not Verified | Not Verified |
| İş Bank NestPay | `isbank_nestpay` | `IsbankNestpayGateway` | NestPay | XML, Form | Partially Verified | Partially Verified | Not Verified | Not Verified | Not Verified |
| Halkbank | `halkbank_nestpay` | `HalkbankNestpayGateway` | NestPay | XML, Form | Partially Verified | Partially Verified | Not Verified | Not Verified | Not Verified |
| Ziraat Bank NestPay | `ziraat_nestpay` | `ZiraatNestpayGateway` | NestPay | XML, Form | Partially Verified | Partially Verified | Not Verified | Not Verified | Not Verified |
| TEB | `teb_nestpay` | `TebNestpayGateway` | NestPay | XML, Form | Partially Verified | Partially Verified | Not Verified | Not Verified | Not Verified |
| QNB NestPay | `qnb_nestpay` | `QnbNestpayGateway` | NestPay | XML, Form | Partially Verified | Partially Verified | Not Verified | Not Verified | Not Verified |
| ING | `ingbank_nestpay` | `IngbankNestpayGateway` | NestPay | XML, Form | Partially Verified | Partially Verified | Not Verified | Not Verified | Not Verified |
| Şekerbank | `sekerbank_nestpay` | `SekerbankNestpayGateway` | NestPay | XML, Form | Partially Verified | Partially Verified | Not Verified | Not Verified | Not Verified |
| Anadolubank | `anadolubank_nestpay` | `AnadolubankNestpayGateway` | NestPay | XML, Form | Partially Verified | Partially Verified | Not Verified | Not Verified | Not Verified |
| Alternatif Bank | `alternatifbank_nestpay` | `AlternatifbankNestpayGateway` | NestPay | XML, Form | Partially Verified | Partially Verified | Not Verified | Not Verified | Not Verified |
| Türkiye Finans | `turkiyefinans_nestpay` | `TurkiyefinansNestpayGateway` | NestPay | XML, Form | Partially Verified | Partially Verified | Not Verified | Not Verified | Not Verified |
| QNB PayFor | `qnb_payfor` | `QnbPayforGateway` | PayFor | XML, Form | Verified | Verified | Not Verified | Not Verified | Not Verified |
| Enpara | `enpara_payfor` | `EnparaPayforGateway` | PayFor | XML, Form | Partially Verified | Partially Verified | Not Verified | Not Verified | Not Verified |
| Ziraat Katılım | `ziraat_katilim_payfor` | `ZiraatKatilimPayforGateway` | PayFor | XML, Form | Partially Verified | Partially Verified | Not Verified | Not Verified | Not Verified |
| Garanti BBVA | `garanti` | `GarantiGateway` | Independent | XML, Form | Verified | Verified | Not Verified | Not Verified | Not Verified |
| DenizBank | `denizbank` | `DenizbankGateway` | Independent | Form, XML | Verified | Verified | Not Verified | Not Verified | Not Verified |
| Yapı Kredi | `yapikredi` | `YapikrediGateway` | PosNet | XML, Form | Verified | Verified | Not Verified | Not Verified | Not Verified |
| Albaraka Türk | `albaraka` | `AlbarakaGateway` | PosNet V1 | JSON, REST, Form | Verified | Verified | Not Verified | Not Verified | Not Verified |
| Kuveyt Türk | `kuveyt` | `KuveytGateway` | Independent | XML, Form | Verified | Verified | Not Verified | Not Verified | Not Verified |
| Vakıf Katılım | `vakif_katilim` | `VakifKatilimGateway` | Independent | XML, Form | Verified | Verified | Not Verified | Not Verified | Not Verified |

### Operation verification

| Provider | Payment | 3D Secure | Pre-Authorization | Capture | Refund | Partial Refund | Cancel | Transaction Query | Installment Query | BIN Query | Recurring Payment | Card Tokenization | Stored Card Payment | Payment Link | Webhook / Callback Verification | Loyalty / Points |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `vakifbank` | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Not Supported | Implemented and Tested | Implemented and Tested | Implemented and Tested | Not Supported | Implemented and Tested | Implemented and Tested |
| `ziraat_payflex` | Implemented and Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Not Supported | Not Supported | Partially Implemented | Not Supported | Not Supported | Not Supported | Implemented, Not Tested | Not Supported |
| `isbank_payflex` | Implemented and Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented and Tested | Not Supported | Not Supported | Partially Implemented | Not Supported | Not Supported | Not Supported | Implemented, Not Tested | Not Supported |
| `akbank` | Implemented and Tested | Not Supported | Not Supported | Not Supported | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Implemented and Tested | Not Supported |
| `akbank_nestpay` | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Not Supported | Not Supported | Implemented and Tested | Not Supported | Not Supported | Not Supported | Implemented and Tested | Not Supported |
| `isbank_nestpay` | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Not Supported | Not Supported | Implemented, Not Tested | Not Supported | Not Supported | Not Supported | Implemented, Not Tested | Not Supported |
| `halkbank_nestpay` | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Not Supported | Not Supported | Implemented, Not Tested | Not Supported | Not Supported | Not Supported | Implemented, Not Tested | Not Supported |
| `ziraat_nestpay` | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Not Supported | Not Supported | Implemented, Not Tested | Not Supported | Not Supported | Not Supported | Implemented, Not Tested | Not Supported |
| `teb_nestpay` | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Not Supported | Not Supported | Implemented, Not Tested | Not Supported | Not Supported | Not Supported | Implemented, Not Tested | Not Supported |
| `qnb_nestpay` | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Not Supported | Not Supported | Implemented, Not Tested | Not Supported | Not Supported | Not Supported | Implemented, Not Tested | Not Supported |
| `ingbank_nestpay` | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Not Supported | Not Supported | Implemented, Not Tested | Not Supported | Not Supported | Not Supported | Implemented, Not Tested | Not Supported |
| `sekerbank_nestpay` | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Not Supported | Not Supported | Implemented, Not Tested | Not Supported | Not Supported | Not Supported | Implemented, Not Tested | Not Supported |
| `anadolubank_nestpay` | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Not Supported | Not Supported | Implemented, Not Tested | Not Supported | Not Supported | Not Supported | Implemented, Not Tested | Not Supported |
| `alternatifbank_nestpay` | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Not Supported | Not Supported | Implemented, Not Tested | Not Supported | Not Supported | Not Supported | Implemented, Not Tested | Not Supported |
| `turkiyefinans_nestpay` | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Not Supported | Not Supported | Implemented, Not Tested | Not Supported | Not Supported | Not Supported | Implemented, Not Tested | Not Supported |
| `qnb_payfor` | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Implemented and Tested | Not Supported |
| `enpara_payfor` | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Implemented, Not Tested | Not Supported |
| `ziraat_katilim_payfor` | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Implemented, Not Tested | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Implemented, Not Tested | Not Supported |
| `garanti` | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Not Supported | Implemented and Tested | Implemented and Tested | Not Supported | Not Supported | Not Supported | Implemented and Tested | Not Supported |
| `denizbank` | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Implemented and Tested | Not Supported |
| `yapikredi` | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Implemented and Tested | Not Supported |
| `albaraka` | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Implemented and Tested | Not Supported |
| `kuveyt` | Implemented and Tested | Implemented and Tested | Not Supported | Not Supported | Implemented and Tested | Implemented, Not Tested | Implemented and Tested | Implemented and Tested | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Implemented and Tested | Not Supported |
| `vakif_katilim` | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented, Not Tested | Implemented and Tested | Implemented and Tested | Not Supported | Not Supported | Not Supported | Implemented and Tested | Implemented and Tested | Not Supported | Implemented and Tested | Not Supported |

## Payment Service Providers

| Provider | Gateway ID | Class | Infrastructure | Protocol | Unit test | Mock HTTP | Sandbox | Production | Official docs |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| iyzico | `iyzico` | `IyzicoGateway` | Independent | JSON, REST | Verified | Verified | Not Verified | Not Verified | Verified |
| PayTR | `paytr` | `PayTrGateway` | Independent | Form, REST | Verified | Verified | Not Verified | Not Verified | Not Verified |
| Param | `param` | `ParamGateway` | Independent | SOAP, Form | Verified | Verified | Not Verified | Not Verified | Not Verified |
| Tosla | `tosla` | `ToslaGateway` | Independent | JSON, REST | Verified | Verified | Not Verified | Not Verified | Not Verified |
| Sipay | `sipay` | `SipayGateway` | Independent | JSON, REST | Verified | Verified | Not Verified | Not Verified | Not Verified |
| Moka | `moka` | `MokaGateway` | Independent | JSON, REST | Verified | Verified | Not Verified | Not Verified | Not Verified |
| Paratika | `paratika` | `ParatikaGateway` | Independent | JSON, REST, Form | Verified | Verified | Not Verified | Not Verified | Not Verified |
| Paycell | `paycell` | `PaycellGateway` | Independent | JSON, REST | Verified | Verified | Not Verified | Not Verified | Not Verified |

### Operation verification

| Provider | Payment | 3D Secure | Pre-Authorization | Capture | Refund | Partial Refund | Cancel | Transaction Query | Installment Query | BIN Query | Recurring Payment | Card Tokenization | Stored Card Payment | Payment Link | Webhook / Callback Verification | Loyalty / Points |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `iyzico` | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested |
| `paytr` | Implemented and Tested | Implemented and Tested | Not Supported | Not Supported | Implemented and Tested | Implemented and Tested | Not Supported | Implemented and Tested | Implemented and Tested | Implemented and Tested | Not Supported | Not Supported | Implemented and Tested | Implemented and Tested | Implemented and Tested | Not Supported |
| `param` | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Not Supported | Implemented and Tested | Implemented and Tested | Not Supported | Implemented and Tested | Not Supported |
| `tosla` | Implemented and Tested | Implemented and Tested | Implemented, Not Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Implemented and Tested | Not Supported |
| `sipay` | Implemented and Tested | Implemented and Tested | Implemented, Not Tested | Implemented and Tested | Implemented and Tested | Implemented, Not Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Implemented and Tested | Not Supported |
| `moka` | Implemented and Tested | Implemented and Tested | Implemented, Not Tested | Implemented and Tested | Implemented and Tested | Implemented, Not Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Not Supported | Not Supported | Not Supported | Not Supported | Implemented and Tested | Not Supported |
| `paratika` | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented, Not Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Not Supported | Not Supported | Not Supported | Not Supported | Implemented and Tested | Not Supported |
| `paycell` | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented, Not Tested | Implemented and Tested | Implemented and Tested | Not Supported | Not Supported | Not Supported | Implemented and Tested | Not Supported | Not Supported | Implemented and Tested | Not Supported |

## Meal Cards

| Provider | Gateway ID | Class | Infrastructure | Protocol | Unit test | Mock HTTP | Sandbox | Production | Official docs |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Setcard | `setcard` | `SetcardGateway` | Independent | REST, Form | Verified | Verified | Not Verified | Not Verified | Not Verified |
| Multinet | `multinet` | `MultinetGateway` | Independent | REST, Form | Verified | Verified | Not Verified | Not Verified | Not Verified |
| TokenFlex | `tokenflex` | `TokenFlexGateway` | Independent | JSON, REST | Verified | Verified | Not Verified | Not Verified | Not Verified |
| Metropol | `metropol` | `MetropolGateway` | Independent | JSON, REST | Verified | Verified | Not Verified | Not Verified | Not Verified |
| Pluxee | `pluxee` | `PluxeeGateway` | Independent | SOAP | Verified | Verified | Not Verified | Not Verified | Not Verified |
| Ticket (Edenred) | `ticket` | `TicketGateway` | Independent | JSON, REST, Form | Verified | Verified | Not Verified | Not Verified | Not Verified |

### Operation verification

| Provider | Payment | 3D Secure | Pre-Authorization | Capture | Refund | Partial Refund | Cancel | Transaction Query | Installment Query | BIN Query | Recurring Payment | Card Tokenization | Stored Card Payment | Payment Link | Webhook / Callback Verification | Loyalty / Points |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `setcard` | Implemented and Tested | Not Supported | Not Supported | Not Supported | Implemented and Tested | Implemented and Tested | Not Supported | Implemented and Tested | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Implemented and Tested | Not Supported |
| `multinet` | Implemented and Tested | Not Supported | Not Supported | Not Supported | Implemented and Tested | Implemented and Tested | Not Supported | Implemented and Tested | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Implemented and Tested | Not Supported |
| `tokenflex` | Implemented and Tested | Not Supported | Not Supported | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported |
| `metropol` | Implemented and Tested | Not Supported | Not Supported | Not Supported | Implemented and Tested | Implemented and Tested | Implemented and Tested | Implemented and Tested | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported |
| `pluxee` | Implemented and Tested | Not Supported | Not Supported | Not Supported | Implemented and Tested | Implemented and Tested | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported |
| `ticket` | Implemented and Tested | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Implemented and Tested | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Not Supported | Implemented and Tested | Not Supported |

## Provider notes

### VakıfBank (`vakifbank`)

- Gateway class: `OmniPayment\Gateways\VakifbankPayflex\VakifbankPayflexGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/VakifbankPayflex/VakifbankPayflexGatewayTest.php`, `tests/PayFlex/PayFlexBanksTest.php`
- Provider document: [readme/en/vakifbank-payflex.md](vakifbank-payflex.md)
- 3D callback verification is implemented and mock-tested. Webhook signature verification is not supported.
- PayFlex capture requires a positive amount.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Ziraat Bank PayFlex (`ziraat_payflex`)

- Gateway class: `OmniPayment\Gateways\ZiraatPayflex\ZiraatPayflexGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/PayFlex/PayFlexBanksTest.php`
- Provider document: [readme/en/ziraat-payflex.md](ziraat-payflex.md)
- 3D callback verification is implemented on the shared PayFlex gateway. Ziraat-specific verify() mock coverage was not found.
- queryRecurring() and updateRecurring() throw; only createRecurring() is available.
- Bank-specific mock tests currently cover sale, 3D form creation, and unsupported VakıfBank-only operations. Ziraat-specific verify() mock coverage was not found.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### İş Bank PayFlex (`isbank_payflex`)

- Gateway class: `OmniPayment\Gateways\IsbankPayflex\IsbankPayflexGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/PayFlex/PayFlexBanksTest.php`
- Provider document: [readme/en/isbank-payflex.md](isbank-payflex.md)
- 3D callback verification is implemented on the shared PayFlex gateway. İş Bank-specific verify() mock coverage was not found.
- queryRecurring() and updateRecurring() throw; only createRecurring() is available.
- Bank-specific mock tests currently cover sale, query, and unsupported installment query.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Akbank JSON (`akbank`)

- Gateway class: `OmniPayment\Gateways\Akbank\AkbankGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/Akbank/AkbankGatewayTest.php`, `tests/AkbankHashTest.php`
- Provider document: [readme/en/akbank.md](akbank.md)
- Hosted payment callback verification is implemented and mock-tested. Webhook signature verification is not supported.
- Card collection and 3D Secure run on the Akbank hosted payment page. createThreeDForm() is not supported.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Akbank NestPay (`akbank_nestpay`)

- Gateway class: `OmniPayment\Gateways\AkbankNestpay\AkbankNestpayGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/AkbankNestpay/AkbankNestpayGatewayTest.php`, `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Provider document: [readme/en/akbank-nestpay.md](akbank-nestpay.md)
- 3D and hosted callback verification are implemented. Dedicated mock coverage exists for Akbank NestPay. Other NestPay wrappers currently have hosted-form tests, not full callback verification tests.
- Refund, void, query, capture, Non3D, and recurring payment require an XML API user.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### İş Bank NestPay (`isbank_nestpay`)

- Gateway class: `OmniPayment\Gateways\IsbankNestpay\IsbankNestpayGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Provider document: [readme/en/isbank-nestpay.md](isbank-nestpay.md)
- 3D and hosted callback verification are implemented. Dedicated mock coverage exists for Akbank NestPay. Other NestPay wrappers currently have hosted-form tests, not full callback verification tests.
- This wrapper uses the shared NestPay protocol. Dedicated mock tests currently cover registration, endpoints, and hosted payment form creation.
- Shared NestPay operation tests currently run against Akbank NestPay.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Halkbank (`halkbank_nestpay`)

- Gateway class: `OmniPayment\Gateways\HalkbankNestpay\HalkbankNestpayGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Provider document: [readme/en/halkbank-nestpay.md](halkbank-nestpay.md)
- 3D and hosted callback verification are implemented. Dedicated mock coverage exists for Akbank NestPay. Other NestPay wrappers currently have hosted-form tests, not full callback verification tests.
- This wrapper uses the shared NestPay protocol. Dedicated mock tests currently cover registration, endpoints, and hosted payment form creation.
- Shared NestPay operation tests currently run against Akbank NestPay.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Ziraat Bank NestPay (`ziraat_nestpay`)

- Gateway class: `OmniPayment\Gateways\ZiraatNestpay\ZiraatNestpayGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Provider document: [readme/en/ziraat-nestpay.md](ziraat-nestpay.md)
- 3D and hosted callback verification are implemented. Dedicated mock coverage exists for Akbank NestPay. Other NestPay wrappers currently have hosted-form tests, not full callback verification tests.
- This wrapper uses the shared NestPay protocol. Dedicated mock tests currently cover registration, endpoints, and hosted payment form creation.
- Shared NestPay operation tests currently run against Akbank NestPay.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### TEB (`teb_nestpay`)

- Gateway class: `OmniPayment\Gateways\TebNestpay\TebNestpayGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Provider document: [readme/en/teb-nestpay.md](teb-nestpay.md)
- 3D and hosted callback verification are implemented. Dedicated mock coverage exists for Akbank NestPay. Other NestPay wrappers currently have hosted-form tests, not full callback verification tests.
- This wrapper uses the shared NestPay protocol. Dedicated mock tests currently cover registration, endpoints, and hosted payment form creation.
- Shared NestPay operation tests currently run against Akbank NestPay.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### QNB NestPay (`qnb_nestpay`)

- Gateway class: `OmniPayment\Gateways\QnbNestpay\QnbNestpayGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Provider document: [readme/en/qnb-nestpay.md](qnb-nestpay.md)
- 3D and hosted callback verification are implemented. Dedicated mock coverage exists for Akbank NestPay. Other NestPay wrappers currently have hosted-form tests, not full callback verification tests.
- This wrapper uses the shared NestPay protocol. Dedicated mock tests currently cover registration, endpoints, and hosted payment form creation.
- Shared NestPay operation tests currently run against Akbank NestPay.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.
- Alias: `finansbank_nestpay`

### ING (`ingbank_nestpay`)

- Gateway class: `OmniPayment\Gateways\IngbankNestpay\IngbankNestpayGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Provider document: [readme/en/ingbank-nestpay.md](ingbank-nestpay.md)
- 3D and hosted callback verification are implemented. Dedicated mock coverage exists for Akbank NestPay. Other NestPay wrappers currently have hosted-form tests, not full callback verification tests.
- This wrapper uses the shared NestPay protocol. Dedicated mock tests currently cover registration, endpoints, and hosted payment form creation.
- Shared NestPay operation tests currently run against Akbank NestPay.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Şekerbank (`sekerbank_nestpay`)

- Gateway class: `OmniPayment\Gateways\SekerbankNestpay\SekerbankNestpayGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Provider document: [readme/en/sekerbank-nestpay.md](sekerbank-nestpay.md)
- 3D and hosted callback verification are implemented. Dedicated mock coverage exists for Akbank NestPay. Other NestPay wrappers currently have hosted-form tests, not full callback verification tests.
- This wrapper uses the shared NestPay protocol. Dedicated mock tests currently cover registration, endpoints, and hosted payment form creation.
- Shared NestPay operation tests currently run against Akbank NestPay.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Anadolubank (`anadolubank_nestpay`)

- Gateway class: `OmniPayment\Gateways\AnadolubankNestpay\AnadolubankNestpayGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Provider document: [readme/en/anadolubank-nestpay.md](anadolubank-nestpay.md)
- 3D and hosted callback verification are implemented. Dedicated mock coverage exists for Akbank NestPay. Other NestPay wrappers currently have hosted-form tests, not full callback verification tests.
- This wrapper uses the shared NestPay protocol. Dedicated mock tests currently cover registration, endpoints, and hosted payment form creation.
- Shared NestPay operation tests currently run against Akbank NestPay.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Alternatif Bank (`alternatifbank_nestpay`)

- Gateway class: `OmniPayment\Gateways\AlternatifbankNestpay\AlternatifbankNestpayGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Provider document: [readme/en/alternatifbank-nestpay.md](alternatifbank-nestpay.md)
- 3D and hosted callback verification are implemented. Dedicated mock coverage exists for Akbank NestPay. Other NestPay wrappers currently have hosted-form tests, not full callback verification tests.
- This wrapper uses the shared NestPay protocol. Dedicated mock tests currently cover registration, endpoints, and hosted payment form creation.
- Shared NestPay operation tests currently run against Akbank NestPay.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Türkiye Finans (`turkiyefinans_nestpay`)

- Gateway class: `OmniPayment\Gateways\TurkiyefinansNestpay\TurkiyefinansNestpayGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Provider document: [readme/en/turkiyefinans-nestpay.md](turkiyefinans-nestpay.md)
- 3D and hosted callback verification are implemented. Dedicated mock coverage exists for Akbank NestPay. Other NestPay wrappers currently have hosted-form tests, not full callback verification tests.
- This wrapper uses the shared NestPay protocol. Dedicated mock tests currently cover registration, endpoints, and hosted payment form creation.
- Shared NestPay operation tests currently run against Akbank NestPay.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### QNB PayFor (`qnb_payfor`)

- Gateway class: `OmniPayment\Gateways\QnbPayfor\QnbPayforGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/QnbPayfor/QnbPayforGatewayTest.php`, `tests/PayFor/PayForBanksTest.php`, `tests/PayForHashTest.php`
- Provider document: [readme/en/qnb-payfor.md](qnb-payfor.md)
- 3D and hosted callback verification are implemented. Dedicated mock coverage exists for QNB PayFor.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.
- Alias: `finansbank_payfor`

### Enpara (`enpara_payfor`)

- Gateway class: `OmniPayment\Gateways\EnparaPayfor\EnparaPayforGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/PayFor/PayForBanksTest.php`, `tests/PayForHashTest.php`
- Provider document: [readme/en/enpara-payfor.md](enpara-payfor.md)
- 3D and hosted callback verification are implemented. Dedicated mock coverage exists for QNB PayFor.
- This wrapper uses the shared PayFor protocol. Dedicated mock tests currently cover registration, endpoints, and hosted payment form creation.
- Shared PayFor operation tests currently run against QNB PayFor.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Ziraat Katılım (`ziraat_katilim_payfor`)

- Gateway class: `OmniPayment\Gateways\ZiraatKatilimPayfor\ZiraatKatilimPayforGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/PayFor/PayForBanksTest.php`, `tests/PayForHashTest.php`
- Provider document: [readme/en/ziraat-katilim-payfor.md](ziraat-katilim-payfor.md)
- 3D and hosted callback verification are implemented. Dedicated mock coverage exists for QNB PayFor.
- This wrapper uses the shared PayFor protocol. Dedicated mock tests currently cover registration, endpoints, and hosted payment form creation.
- Shared PayFor operation tests currently run against QNB PayFor.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Garanti BBVA (`garanti`)

- Gateway class: `OmniPayment\Gateways\Garanti\GarantiGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/Garanti/GarantiGatewayTest.php`, `tests/GarantiHashTest.php`
- Provider document: [readme/en/garanti.md](garanti.md)
- 3D and hosted callback verification are implemented and mock-tested. Webhook signature verification is not supported.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### DenizBank (`denizbank`)

- Gateway class: `OmniPayment\Gateways\Denizbank\DenizbankGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/Denizbank/DenizbankGatewayTest.php`, `tests/InterPosHashTest.php`
- Provider document: [readme/en/denizbank.md](denizbank.md)
- 3D and hosted callback verification are implemented and mock-tested. Webhook signature verification is not supported.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Yapı Kredi (`yapikredi`)

- Gateway class: `OmniPayment\Gateways\Yapikredi\YapikrediGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/Yapikredi/YapikrediGatewayTest.php`, `tests/PosNetHashTest.php`
- Provider document: [readme/en/yapikredi.md](yapikredi.md)
- 3D and hosted callback verification are implemented and mock-tested. Webhook signature verification is not supported.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Albaraka Türk (`albaraka`)

- Gateway class: `OmniPayment\Gateways\Albaraka\AlbarakaGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/Albaraka/AlbarakaGatewayTest.php`
- Provider document: [readme/en/albaraka.md](albaraka.md)
- 3D and hosted callback verification are implemented and mock-tested. Webhook signature verification is not supported.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Kuveyt Türk (`kuveyt`)

- Gateway class: `OmniPayment\Gateways\Kuveyt\KuveytGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/Kuveyt/KuveytGatewayTest.php`, `tests/KuveytHashTest.php`
- Provider document: [readme/en/kuveyt.md](kuveyt.md)
- 3D callback verification is implemented and mock-tested. Webhook signature verification is not supported.
- partialRefund() is implemented. A dedicated Kuveyt partial-refund mock test was not found.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Vakıf Katılım (`vakif_katilim`)

- Gateway class: `OmniPayment\Gateways\VakifKatilim\VakifKatilimGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/VakifKatilim/VakifKatilimGatewayTest.php`, `tests/VakifKatilimHashTest.php`
- Provider document: [readme/en/vakif-katilim.md](vakif-katilim.md)
- 3D and hosted callback verification are implemented and mock-tested. Webhook signature verification is not supported.
- createCustomer(), updateCustomer(), and updateCard() throw.
- partialRefund() is implemented. A dedicated Vakıf Katılım partial-refund mock test was not found.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### iyzico (`iyzico`)

- Gateway class: `OmniPayment\Gateways\Iyzico\IyzicoGateway`
- Official documentation URL: https://docs.iyzico.com
- Last verification date: null
- Evidence tests: `tests/Iyzico/IyzicoGatewayTest.php`, `tests/Iyzico/IyzicoServicesTest.php`, `tests/IyzicoHashTest.php`
- Provider document: [readme/en/iyzico.md](iyzico.md)
- verifyWebhook() validates X-IYZ-SIGNATURE-V3 and is mock-tested. 3D and Checkout Form callback signatures are also verified. webhookAcknowledgement() is not supported.
- updateCard() throws.
- Official English Link documentation uses PATCH and DELETE. Official Turkish Link pages still show older POST variants. This SDK follows the English documentation and the official PHP SDK.
- reversal() maps to POST /payment/cancel. PayPos technical reversal uses payPos('init_reversal_transaction').
- Refund to Balance, UCS, Cross Booking, and Basic BKM remain unimplemented.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### PayTR (`paytr`)

- Gateway class: `OmniPayment\Gateways\PayTr\PayTrGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/PayTr/PayTrGatewayTest.php`
- Provider document: [readme/en/paytr.md](paytr.md)
- 3D and hosted callback verification are implemented and mock-tested. webhookAcknowledgement() returns OK. PayTR does not implement verifyWebhook() signature verification.
- webhookAcknowledgement() returns OK and is not webhook signature verification.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Param (`param`)

- Gateway class: `OmniPayment\Gateways\Param\ParamGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/Param/ParamGatewayTest.php`
- Provider document: [readme/en/param.md](param.md)
- 3D and hosted callback verification are implemented and mock-tested. Webhook signature verification is not supported.
- updateCard() throws.
- createCustomer() and updateCustomer() return local success.
- queryBin() is implemented on ParamGateway through SupportsParamServices, not SupportsBinQuery.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Tosla (`tosla`)

- Gateway class: `OmniPayment\Gateways\Tosla\ToslaGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/Tosla/ToslaGatewayTest.php`
- Provider document: [readme/en/tosla.md](tosla.md)
- 3D and hosted callback verification are implemented and mock-tested. Webhook signature verification is not supported.
- preAuth() is implemented. A dedicated Tosla pre-authorization mock test was not found.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Sipay (`sipay`)

- Gateway class: `OmniPayment\Gateways\Sipay\SipayGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/Sipay/SipayGatewayTest.php`
- Provider document: [readme/en/sipay.md](sipay.md)
- 3D callback and sale webhook hash verification are implemented through verify() and mock-tested. verifyWebhook() is not supported.
- preAuth() and partialRefund() are implemented. Dedicated Sipay mock tests for those two operations were not found.
- verify() mock tests also cover a sale webhook hash. This is callback hash verification, not a separate verifyWebhook() API.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Moka (`moka`)

- Gateway class: `OmniPayment\Gateways\Moka\MokaGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/Moka/MokaGatewayTest.php`
- Provider document: [readme/en/moka.md](moka.md)
- 3D callback verification is implemented and mock-tested. webhookAcknowledgement() returns OK. Moka does not implement verifyWebhook() signature verification.
- preAuth() and partialRefund() are implemented. Dedicated Moka mock tests for those two operations were not found.
- verifyPaymentForm() is implemented. A dedicated hosted-form verification mock test was not found.
- webhookAcknowledgement() returns OK and is not webhook signature verification.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Paratika (`paratika`)

- Gateway class: `OmniPayment\Gateways\Paratika\ParatikaGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/Paratika/ParatikaGatewayTest.php`, `tests/ParatikaHashTest.php`
- Provider document: [readme/en/paratika.md](paratika.md)
- 3D callback verification is implemented and mock-tested. Webhook signature verification is not supported.
- partialRefund() is implemented. A dedicated Paratika partial-refund mock test was not found.
- verifyPaymentForm() is implemented. A dedicated hosted-form verification mock test was not found.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Paycell (`paycell`)

- Gateway class: `OmniPayment\Gateways\Paycell\PaycellGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/Paycell/PaycellGatewayTest.php`
- Provider document: [readme/en/paycell.md](paycell.md)
- 3D callback verification is implemented and mock-tested. Webhook signature verification is not supported.
- createCustomer() and updateCustomer() return local success because Paycell identifies the customer by msisdn.
- partialRefund() is implemented. A dedicated Paycell partial-refund mock test was not found.
- tokenize() is implemented. pay() still requires a card PAN; stored-card payment with a previously issued cardToken is not supported.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Setcard (`setcard`)

- Gateway class: `OmniPayment\Gateways\Setcard\SetcardGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/Setcard/SetcardGatewayTest.php`, `tests/SetcardHashTest.php`
- Provider document: [readme/en/setcard.md](setcard.md)
- Hosted payment callback hash verification is implemented and mock-tested. Webhook signature verification is not supported.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Multinet (`multinet`)

- Gateway class: `OmniPayment\Gateways\Multinet\MultinetGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/Multinet/MultinetGatewayTest.php`, `tests/MultinetHashTest.php`
- Provider document: [readme/en/multinet.md](multinet.md)
- Hosted payment callback verification is implemented and mock-tested. Webhook signature verification is not supported.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### TokenFlex (`tokenflex`)

- Gateway class: `OmniPayment\Gateways\TokenFlex\TokenFlexGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/TokenFlex/TokenFlexGatewayTest.php`
- Provider document: [readme/en/tokenflex.md](tokenflex.md)
- Webhook or callback signature verification is not supported.
- cancel() performs Rollback before Confirm.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Metropol (`metropol`)

- Gateway class: `OmniPayment\Gateways\Metropol\MetropolGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/Metropol/MetropolGatewayTest.php`
- Provider document: [readme/en/metropol.md](metropol.md)
- Webhook or callback signature verification is not supported.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Pluxee (`pluxee`)

- Gateway class: `OmniPayment\Gateways\Pluxee\PluxeeGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/Pluxee/PluxeeGatewayTest.php`
- Provider document: [readme/en/pluxee.md](pluxee.md)
- Webhook or callback signature verification is not supported.
- The customer pays with the GSM registered in the Pluxee mobile app and a mobile payment code.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.

### Ticket (Edenred) (`ticket`)

- Gateway class: `OmniPayment\Gateways\Ticket\TicketGateway`
- Official documentation URL: null
- Last verification date: null
- Evidence tests: `tests/Ticket/TicketGatewayTest.php`
- Provider document: [readme/en/ticket.md](ticket.md)
- Hosted payment callback verification is implemented and mock-tested. Webhook signature verification is not supported.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Mock HTTP tests are not sandbox or production verification.
