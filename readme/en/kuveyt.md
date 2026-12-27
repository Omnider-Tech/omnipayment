English | [Türkçe](../tr/kuveyt.md)

# Kuveyt Türk

## Overview

Kuveyt POS is a virtual POS. SDK name is `kuveyt`. It uses 3D Model: `createThreeDForm()` requires a card; the bank returns HTML.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/kuveyt.php`](../../example/kuveyt.php).

## Gateway ID

`kuveyt` via `PaymentClient::kuveyt()` or `PaymentClient::make('kuveyt')`.

## Infrastructure

Independent

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`merchant_id`, `customer_id`, `username`, `password`, `test_mode`, `timeout`, `client_ip`, optional invoice / email / phone fields, `allow_non_secure`, `payment_url`, `query_url`.

## Authentication

Authentication uses the provider fields listed in Configuration. When the current gateway implementation follows that rule, secrets are not placed on hosted forms.

## Supported Operations

| Operation | Supported |
| --- | --- |
| Sale (`pay`) | Yes |
| 3D Secure form (`createThreeDForm`) | Yes |
| 3D Secure verify (`verify`) | Yes |
| Hosted payment form (`createPaymentForm`) | — |
| Hosted payment verify (`verifyPaymentForm`) | — |
| Pre-auth (`preAuth`) | — |
| Capture (`capture`) | — |
| Cancel (`cancel`) | Yes |
| Refund (`refund`) | Yes |
| Partial refund (`partialRefund`) | Yes |
| Reversal (`reversal`) | — |
| Query (`query`) | Yes |
| Detailed query (`queryDetailed`) | — |
| BIN query (`queryBin`) | — |
| Installment query (`queryInstallments`) | — |
| Installment sale (`vftPay`) | — |
| Create customer (`createCustomer`) | — |
| Update customer (`updateCustomer`) | — |
| Tokenize (`tokenize`) | — |
| Update card (`updateCard`) | — |
| List cards (`listCards`) | — |
| Delete card (`deleteCard`) | — |
| Verify card (`verifyCard`) | — |
| Campaign query (`queryCampaigns`) | — |
| Points query (`queryPoints`) | — |
| Pay with points (`payWithPoints`) | — |
| Agriculture sale (`agricultureSale`) | — |
| Create recurring (`createRecurring`) | — |
| Query recurring (`queryRecurring`) | — |
| Update recurring (`updateRecurring`) | — |
| Settlement (`settlement`) | — |
| Verify OTP (`verifyOtp`) | — |
| Resend OTP (`resendOtp`) | — |
| Webhook signature verification (`verifyWebhook`) | — |
| Webhook acknowledgement (`webhookAcknowledgement`) | — |

See the full [compatibility matrix](compatibility.md).

## Payment Flow

- The amount is in minor units in the SDK: `14990`.
- Currency is provided in the request with `currency`: `TRY`, `USD`, `EUR`. It takes the `KuveytCurrency` value; if omitted, `TRY` is sent. `TL` is treated as `TRY`. A 4-digit code is sent to the bank: `0949`, `0840`, `0978`.
- The hash is SHA-1 + Base64; `password` is not placed in the XML.
- `createThreeDForm()` returns the bank’s HTML.
- The callback is under `AuthenticationResponse`.
- `verify()` validates the `AuthenticationResponse` hash and returns MD.
- Collection is completed with `pay()` using `mpiTransactionId`.
- A non-secure sale requires `allow_non_secure`.
- Refund, void, and query use SOAP.

## 3D Secure / Hosted Payment

`createThreeDForm()` / `verify()` are supported. 

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `cancel()` is supported. 

## Transaction Query

`query()` is supported.

## Supported Currencies

TRY, USD, EUR (`KuveytCurrency`). See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

| Environment | Payment | SOAP |
|-------|-------|------|
| Test | `https://boatest.kuveytturk.com.tr/boa.virtualpos.services/Home` | `https://boatest.kuveytturk.com.tr/BOA.Integration.WCFService/BOA.Integration.VirtualPos/VirtualPosService.svc/Basic` |
| Live | `https://sanalpos.kuveytturk.com.tr/ServiceGateWay/Home` | `https://boa.kuveytturk.com.tr/BOA.Integration.WCFService/BOA.Integration.VirtualPos/VirtualPosService.svc/Basic` |

When `test_mode` is on, requests go to Kuveyt Türk’s test environment and no funds are charged. The card is entered on the merchant 3D form.

| Field | Value |
|------|--------|
| Merchant no (`merchant_id`) | `496` |
| Customer no (`customer_id`) | `400235` |
| API user (`username`) | `apitest` |
| API password (`password`) | `api123` |
| Test card | `5188 9619 3919 2544`, expiry `06/25`, CVV `929`, 3D password `123456` |

## PHP Examples

[`example/kuveyt.php`](../../example/kuveyt.php)

## Testing and Verification Status

| Status | Value |
| --- | --- |
| Implemented | Yes |
| Mock Tested | Yes |
| Sandbox Verified | Not Verified |
| Production Verified | Not Verified |

Mock HTTP tests do not prove sandbox or production verification.

## Official API Documentation

This repository does not currently record a verified official documentation URL for this provider. Use the provider’s own merchant documentation. Endpoint URLs above come from the current gateway configuration and existing provider notes.

## Known Limitations

- Capability support is limited to the table above.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
