English | [Türkçe](../tr/paytr.md)

# PayTR

## Overview

PayTR is not a bank virtual POS; it is an external payment institution. SDK name is `paytr`. It is not included in the bank table.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/paytr.php`](../../example/paytr.php).

## Gateway ID

`paytr` via `PaymentClient::paytr()` or `PaymentClient::make('paytr')`.

## Infrastructure

Independent

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`merchant_id`, `merchant_key`, `merchant_salt`, `test_mode`, `timeout`, `client_ip`, `success_url` (required for `pay()`), `error_url`, optional `email`, `user_name`, `user_address`, `user_phone`, `lang`, `api_base_url`, `allow_non_secure`, `timeout_limit`, `no_installment`, `max_installment`, `card_type`, `store_card`, `utoken`, `ctoken`, `payment_type`, `non3d_test_failed`, `recurring`, `eft_bank`, `tc_no_last5`, `installment_options`, `single_ratio`, `abroad_ratio`.

`merchant_key` is the HMAC key. `merchant_salt` is appended to the hash text. Neither is placed in the form.

## Authentication

Authentication uses the provider fields listed in Configuration. When the current gateway implementation follows that rule, secrets are not placed on hosted forms.

## Supported Operations

| Operation | Supported |
| --- | --- |
| Sale (`pay`) | Yes |
| 3D Secure form (`createThreeDForm`) | Yes |
| 3D Secure verify (`verify`) | Yes |
| Hosted payment form (`createPaymentForm`) | Yes |
| Hosted payment verify (`verifyPaymentForm`) | Yes |
| Pre-auth (`preAuth`) | — |
| Capture (`capture`) | — |
| Cancel (`cancel`) | — |
| Refund (`refund`) | Yes |
| Partial refund (`partialRefund`) | Yes |
| Reversal (`reversal`) | — |
| Query (`query`) | Yes |
| Detailed query (`queryDetailed`) | Yes |
| BIN query (`queryBin`) | Yes |
| Installment query (`queryInstallments`) | Yes |
| Installment sale (`vftPay`) | Yes |
| Create customer (`createCustomer`) | — |
| Update customer (`updateCustomer`) | — |
| Tokenize (`tokenize`) | — |
| Update card (`updateCard`) | — |
| List cards (`listCards`) | Yes |
| Delete card (`deleteCard`) | Yes |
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
| Webhook acknowledgement (`webhookAcknowledgement`) | Yes |

See the full [compatibility matrix](compatibility.md).

## Payment Flow

- The amount is in minor units in the SDK. iFrame, EFT iFrame, Link, and platform transfer send `payment_amount` / `price` as kuruş: `14990`. Direct API, BKM Express, and refund send a decimal: `"149.90"`.
- Currency is provided in the request with `currency`: `TRY`, `USD`, `EUR`, `GBP`, `RUB`. If omitted, `TRY` is sent. `TL` is treated as `TRY`. TRY is sent to PayTR as `TL`.
- Installment `1` is a single charge and is sent to PayTR as `0`. `2`–`12` is the installment count.
- The iFrame default is `no_installment=0`, `max_installment=0`; allowed installments are shown. For a single charge, config `no_installment=1` is provided.
- The iFrame basket is sent as `base64(json(...))`. The Direct API and BKM basket is sent as `htmlentities(json_encode(...))`.
- If there is no card, `pay()` obtains an iFrame token and returns the hosted payment form. If a card is present, a Non3D sale is made; this requires `allow_non_secure`. `panCode` + `customerNumber` is a stored-card payment (`ctoken` + `utoken`).
- For 3D, `createThreeDForm()` POSTs the card to the PayTR Direct API. Collection is completed on the Notification URL callback; there is no second authorization.
- On a Non3D `sync_mode=1` response, `wait_callback` returns pending; the final result is obtained from the callback or a status query.
- `verify()` validates the callback `hash` value. The hash is produced with `merchant_oid + merchant_salt + status + total_amount`.
- `verifyPaymentForm()` validates the same callback, then performs a status query. If there is no callback, it falls back to the query with an empty `payload`.
- The Notification URL response must be plain-text `OK`. Otherwise PayTR repeats the notification. `webhookAcknowledgement()` produces this response; `webhookAcknowledgementContentType()` returns `text/plain`.
- The same `order.id` (`merchant_oid`) must not be used a second time.
- There is no void API. Refund is performed with `/odeme/iade`; partial refund uses the same endpoint.

iFrame token hash: `merchant_id + user_ip + merchant_oid + email + payment_amount + user_basket + no_installment + max_installment + currency + test_mode`. EFT iFrame hash: `merchant_id + user_ip + merchant_oid + email + payment_amount + payment_type + test_mode`. Direct API hash: `merchant_id + user_ip + merchant_oid + email + payment_amount + payment_type + installment_count + currency + test_mode + non_3d`. BKM Express hash: `merchant_id + user_ip + merchant_oid + email + payment_amount + payment_type + installment_count + test_mode + installment_options`.

## 3D Secure / Hosted Payment

`createThreeDForm()` / `verify()` are supported. `createPaymentForm()` / `verifyPaymentForm()` are supported.

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. 

## Transaction Query

`query()` is supported. `queryDetailed()` is also supported.

## Provider-Specific Operations

- Wire transfer/EFT: `createEftPaymentForm()`. iFrame address `https://www.paytr.com/odeme/api/{token}`.
- BKM Express Direct API: `createBkmForm()`, `payment_type=bex`.
- Card storage: `store_card=1` during payment; list `listCards()` (`customerNumber` = `utoken`); deletion `deleteCard()` (`panCode` = `ctoken`); stored-card 3D `createStoredCardThreeDForm()`.
- BIN: `queryBin()`. Installment rates: `queryInstallments()` or `installmentRates()`.
- Link: `createLink()`, `deleteLink()`, `sendLinkSms()`, `sendLinkEmail()`, `verifyLinkCallback()`. Link callback hash `id + merchant_oid + merchant_salt + status + total_amount`.
- The status-query `returns` list is read with `queryDetailed()`.
- Transaction history: `transactionHistory($startDate, $endDate)`; the range is at most 3 days.
- Platform transfer: `platformTransfer()`, `returnedTransfers()`, `sendReturnedFromAccount()`. Transfer amounts are sent as kuruş.

## Supported Currencies

TRY, USD, EUR, GBP, RUB (`PayTrCurrency`). See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

PayTR test and live use the same host. When `test_mode` is on, `test_mode=1` is sent in the request and no funds are charged. Credentials are obtained from the PayTR store panel.

| Field | Value |
|------|--------|
| API | `https://www.paytr.com` |
| iFrame | `https://www.paytr.com/odeme/guvenli/{token}` |
| EFT iFrame | `https://www.paytr.com/odeme/api/{token}` |
| Direct API | `https://www.paytr.com/odeme` |
| Status query | `https://www.paytr.com/odeme/durum-sorgu` |
| Refund | `https://www.paytr.com/odeme/iade` |
| BIN | `https://www.paytr.com/odeme/api/bin-detail` |
| Installment rates | `https://www.paytr.com/odeme/taksit-oranlari` |
| Card list | `https://www.paytr.com/odeme/capi/list` |
| Card deletion | `https://www.paytr.com/odeme/capi/delete` |
| Link | `https://www.paytr.com/odeme/api/link/create` |
| Transaction history | `https://www.paytr.com/rapor/islem-dokumu` |
| Platform transfer | `https://www.paytr.com/odeme/platform/transfer` |

## PHP Examples

[`example/paytr.php`](../../example/paytr.php)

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
