English | [Türkçe](../tr/iyzico.md)

# iyzico

## Overview

iyzico is not a bank virtual POS; it is an external payment institution. SDK name is `iyzico`. It is not included in the bank table.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/iyzico.php`](../../example/iyzico.php).

## Gateway ID

`iyzico` via `PaymentClient::iyzico()` or `PaymentClient::make('iyzico')`.

## Infrastructure

Independent

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`api_key`, `secret_key`, `test_mode`, `timeout`, `locale` (`tr` / `en`), `client_ip`, `success_url` (required for `pay()`), optional `error_url`, `api_base_url`, `buyer`, `billing_address`, `shipping_address`, `basket_items`, `enabled_installments`, `allow_non_secure`, `card_user_key`, `register_card`, `pricing_plan_reference_code`, `paypos_secret_key`, `paypos_base_url`, `merchant_id`.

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
| Pre-auth (`preAuth`) | Yes |
| Capture (`capture`) | Yes |
| Cancel (`cancel`) | Yes |
| Refund (`refund`) | Yes |
| Partial refund (`partialRefund`) | Yes |
| Reversal (`reversal`) | Yes |
| Query (`query`) | Yes |
| Detailed query (`queryDetailed`) | Yes |
| BIN query (`queryBin`) | Yes |
| Installment query (`queryInstallments`) | Yes |
| Installment sale (`vftPay`) | Yes |
| Create customer (`createCustomer`) | Yes |
| Update customer (`updateCustomer`) | Yes |
| Tokenize (`tokenize`) | Yes |
| Update card (`updateCard`) | — |
| List cards (`listCards`) | Yes |
| Delete card (`deleteCard`) | Yes |
| Verify card (`verifyCard`) | — |
| Campaign query (`queryCampaigns`) | — |
| Points query (`queryPoints`) | — |
| Pay with points (`payWithPoints`) | — |
| Agriculture sale (`agricultureSale`) | — |
| Create recurring (`createRecurring`) | Yes |
| Query recurring (`queryRecurring`) | Yes |
| Update recurring (`updateRecurring`) | Yes |
| Settlement (`settlement`) | Yes |
| Verify OTP (`verifyOtp`) | — |
| Resend OTP (`resendOtp`) | — |
| Webhook signature verification (`verifyWebhook`) | Yes |
| Webhook acknowledgement (`webhookAcknowledgement`) | — |

See the full [compatibility matrix](compatibility.md).

## Payment Flow

- The amount is in minor units in the SDK. A decimal is sent to iyzico: `14990` → `"149.90"`.
- Currency is provided in the request with `currency`: `TRY`, `USD`, `EUR`, `GBP`, `CHF`, `NOK`, `RUB`. If omitted, `TRY` is sent. `TL` is treated as `TRY`.
- If there is no card, `pay()` opens Checkout Form. If a card or stored-card token is present, a Non3D sale is made; this requires `allow_non_secure`.
- For 3D, `createThreeDForm()` / `verify()` is used, then `pay()` is completed with `mpiTransactionId`.
- `buyer` is required; it is provided in the request or in config.
- The same `order.id` must not be used a second time.
- Refund, void, query, and capture require `paymentId`. An item refund takes `paymentTransactionId` as `transactionId`.
- `verifyPaymentForm()` retrieves the Checkout Form result with the callback `token`; if there is no callback, it falls back to the `payment/detail` query with an empty `payload`.
- On installments, the customer pays the installment surcharge on the iyzico page. The basket amount `price` must equal the recorded amount; the collected `paidPrice` may be greater than the basket. The difference is returned as `surchargeAmount`, and the installment total as `vftAmount`.

## 3D Secure / Hosted Payment

`createThreeDForm()` / `verify()` are supported. `createPaymentForm()` / `verifyPaymentForm()` are supported.

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `cancel()` is supported. `reversal()` is supported.

## Transaction Query

`query()` is supported. `queryDetailed()` is also supported.

## Provider-Specific Operations

Card storage goes to the `/cardstorage` endpoints with `tokenize()` / `listCards()` / `deleteCard()`. Installments are queried with `queryInstallments()`, BIN with `queryBin()`. Pay with iyzico uses `createPayWithIyzicoForm()`; Link / marketplace / reporting / subscription / PayPos / health check are called with the iyzico methods on `PaymentClient`. PayPos is the Paynet SoftPOS endpoints in the iyzico collection and requires a separate `paypos_secret_key`. `updateCard` is not supported.

Requests are signed with `IYZWSv2` HMAC-SHA256; `secret_key` is not placed in the form. The initialize response is validated with `conversationId:token`, the retrieve response with `paymentStatus:paymentId:currency:basketId:conversationId:paidPrice:price:token`, and the 3D callback with `conversationData:conversationId:mdStatus:paymentId:status`.

The webhook `X-IYZ-SIGNATURE-V3` header is validated with `verifyWebhook()`. Direct format uses `secretKey + iyziEventType + paymentId + paymentConversationId + status`, HPP format uses `secretKey + iyziEventType + iyziPaymentId + token + paymentConversationId + status`, and subscription uses `merchantId + secretKey + iyziEventType + subscriptionReferenceCode + orderReferenceCode + customerReferenceCode`. If `merchantId` is missing from a subscription notification, config `merchant_id` is required. The signature feature must be enabled on the iyzico account. Void is the separate `/payment/cancel` endpoint.

## Supported Currencies

TRY, USD, EUR, GBP, CHF, NOK, RUB (`IyzicoCurrency`). See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

When `test_mode` is on, requests go to the iyzico sandbox environment and no funds are charged. API keys are obtained from the sandbox panel; there is no publicly published shared key. On Checkout Form the card is entered on the page. For Non3D and 3D API sales the test card is provided in the request.

| Field | Value |
|------|--------|
| API (`api_base_url`) | `https://sandbox-api.iyzipay.com` |
| Sandbox panel | `https://sandbox-merchant.iyzipay.com` |
| Test card | `5528 7900 0000 0008`, expiry a future date, CVV `123`, 3D password `283126` |

Live API: `https://api.iyzipay.com`.

## PHP Examples

[`example/iyzico.php`](../../example/iyzico.php)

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
