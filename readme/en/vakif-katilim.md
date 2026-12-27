English | [Türkçe](../tr/vakif-katilim.md)

# Vakıf Katılım

## Overview

Vakıf Katılım is a virtual POS. SDK name is `vakif_katilim`. In the 3D Model API the card is collected at the merchant; on the hosted payment page the card is collected on the bank form.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/vakif_katilim.php`](../../example/vakif_katilim.php).

## Gateway ID

`vakif_katilim` via `PaymentClient::vakifKatilim()` or `PaymentClient::make('vakif_katilim')`.

## Infrastructure

Independent

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`merchant_id`, `customer_id`, `username`, `password`, optional `sub_merchant_id`, `test_mode`, `timeout`, `client_ip`, `success_url` / `error_url` (required for 3D Model / hosted payment `pay()` and 3D authorization), optional `payment_url` / `api_base_url`, `allow_non_secure`, `mail_order`, `payment_type` (`1` sale, `2` invoice), `identity_tax_number` (insurance mail order).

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
| Reversal (`reversal`) | — |
| Query (`query`) | Yes |
| Detailed query (`queryDetailed`) | Yes |
| BIN query (`queryBin`) | — |
| Installment query (`queryInstallments`) | — |
| Installment sale (`vftPay`) | — |
| Create customer (`createCustomer`) | — |
| Update customer (`updateCustomer`) | — |
| Tokenize (`tokenize`) | Yes |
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
| Webhook acknowledgement (`webhookAcknowledgement`) | — |

See the full [compatibility matrix](compatibility.md).

## Payment Flow

- The amount is in minor units in the SDK: `14990`.
- Currency is provided in the request with `currency`: `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`. It takes the `VakifKatilimCurrency` value; if omitted, `TRY` is sent. `TL` is treated as `TRY`. A 4-digit code is sent to the bank: `0949`, `0840`, `0978`, `0826`, `0392`, `0810`.
- `createThreeDForm()` requires a card; XML goes to the `ThreeDModelPayGate` address and the bank returns HTML.
- `verify()` validates the 3D return and provides the `MD` value as `mpiTransactionId`. Collection is completed through `ThreeDModelProvisionGate` by sending `mpiTransactionId` with `pay()`.
- If there is no card, `pay()` and `createPaymentForm()` produce the hosted payment form.
- Card `pay()` produces a 3D Model form by default. If `mail_order` is on, open-card `MailOrderSale` (`TransactionSecurity=1`) is used. If `allow_non_secure` is on, `Non3DPayGate` (`TransactionSecurity=5`) is used. If both are on, mail order is selected.
- Insurance mail order: if the card number is in `123456*7890` format, `MailOrderSale` is sent; `identity_tax_number` is written to the `IdentityTaxNumber` field as TCKN/VKN.
- For invoice payment, `payment_type` `2` is sent. On void, `PaymentType` becomes `3`. These endpoints are for authorized merchants.
- On the hosted payment form, `HashPassword`, `HashData`, and `TransactionSecurity=3` are sent; the plain `password` is not placed.
- `verifyPaymentForm()` validates the callback; if MD is present it takes authorization, then queries the order. `MerchantOrderId` and, if present, `HashData` are validated.
- `query()` calls `SelectOrderByMerchantOrderId` with the order number. If `startDate` and `endDate` are provided, `SelectOrder` is used; the range is at most 90 days. `amount` becomes the lower/upper limit, `authCode` becomes `ProvNumber`, `orderId` becomes `OrderNo`. Multiple `OrderContract` records are written to the `transactions` list.
- `queryDetailed()` calls `SelectOrder` with the order number and reads the transaction rows. `LastOrderStatus=5` or `DrawbackAmount` is a refund, `LastOrderStatus=6` is a void.
- The query amount `FirstAmount` arrives as decimal TL; the SDK converts this to minor units.
- `preAuth()` calls `PreAuthorizaten` with a card. If the capture amount equals the authorized amount, `PreAuthorizationClose` is used; if smaller, `PreAuthorizationPartialClose` is used.
- If the query status is `authorized`, `cancel()` calls `PreAuthorizationReversal`, `refund()` calls `PreAuthorizationDrawBack`. Sale void uses `SaleReversal`, refund uses `DrawBack`.
- Void, refund, and capture first query and take `OrderId`.
- Card storage: `tokenize()` obtains `CardGuid` with `CardSave` (`panCode`). `listCards()` uses `CardSelectAll`; if `panCode` is provided, `CardSelect` is called. `deleteCard()` calls `CardDelete`. The bank has no customer creation or card update.
- A stored-card sale is made through `MailOrderSale` when `pay()` is sent with `panCode` (`CardGuid`).

## 3D Secure / Hosted Payment

`createThreeDForm()` / `verify()` are supported. `createPaymentForm()` / `verifyPaymentForm()` are supported.

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `cancel()` is supported. 

## Transaction Query

`query()` is supported. `queryDetailed()` is also supported.

## Supported Currencies

TRY, USD, EUR, GBP, JPY, RUB (`VakifKatilimCurrency`). See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

| Surface | Endpoint |
|-------|-----|
| Hosted payment | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/CommonPaymentPage/CommonPaymentPage` |
| 3D Model | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/ThreeDModelPayGate` |
| 3D authorization | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/ThreeDModelProvisionGate` |
| Non3D sale | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/Non3DPayGate` |
| Mail order | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/MailOrderSale` |
| Pre-authorization | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/PreAuthorizaten` |
| Pre-authorization close | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/PreAuthorizationClose` |
| Pre-authorization partial close | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/PreAuthorizationPartialClose` |
| Pre-authorization reversal | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/PreAuthorizationReversal` |
| Pre-authorization refund | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/PreAuthorizationDrawBack` |
| Sale reversal | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/SaleReversal` |
| Refund | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/DrawBack` |
| Partial refund | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/PartialDrawBack` |
| Date-range order list | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/SelectOrder` |
| Order query | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/SelectOrderByMerchantOrderId` |
| Order transaction history | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/SelectOrder` |
| Card storage | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/CardSave` |
| Card query | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/CardSelect` |
| Card listing | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/CardSelectAll` |
| Card deletion | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/CardDelete` |
| Stored-card sale | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/MailOrderSale` |
| API | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home` |

The bank has no publicly published test account; the test store is requested from the bank.

When the gateway implements the switch, `test_mode` selects the provider test endpoints.

## PHP Examples

[`example/vakif_katilim.php`](../../example/vakif_katilim.php)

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
