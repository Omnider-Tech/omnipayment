English | [Türkçe](../tr/metropol.md)

# Metropol

## Overview

Metropol is meal-card collection. SDK name is `metropol`. The card number is 16 digits; CVV and expiry are not requested. Collection is completed with SMS OTP.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/metropol.php`](../../example/metropol.php).

## Gateway ID

`metropol` via `PaymentClient::metropol()` or `PaymentClient::make('metropol')`.

## Infrastructure

Independent

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`consumer_id`, `consumer_name`, `ref_no`, `access_key`, `salt_key`, `merchant_code`, `terminal_code`, `test_mode`, `timeout` (default `30`), optional `product_id`, `wallet_id`, `branch_name`, `api_base_url`.

## Authentication

Authentication uses the provider fields listed in Configuration. When the current gateway implementation follows that rule, secrets are not placed on hosted forms.

## Supported Operations

| Operation | Supported |
| --- | --- |
| Sale (`pay`) | Yes |
| 3D Secure form (`createThreeDForm`) | — |
| 3D Secure verify (`verify`) | — |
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
| Verify OTP (`verifyOtp`) | Yes |
| Resend OTP (`resendOtp`) | Yes |
| Webhook signature verification (`verifyWebhook`) | — |
| Webhook acknowledgement (`webhookAcknowledgement`) | — |

See the full [compatibility matrix](compatibility.md).

## Payment Flow

- The amount is in minor units in the SDK: `1025` = 10.25 TL. A decimal TL amount is sent to Metropol.
- Currency is `TRY` only.
- `pay()` takes the card number with `paymentCode` or `card.number`. `order.id` becomes `SaleRefCode`.
- `pay()` first reads usable wallets, then calls `SendOtp` and returns `status=pending`. `raw.otpRefCode` must be stored.
- If there is a single wallet, it is selected automatically. If there is more than one wallet, `productId` and `walletId` are required. The same `WalletId` may be returned for more than one product; in that case both fields must be provided together.
- After the OTP arrives, `verifyOtp()` closes collection with `SaleWithOtp`. Unlike TokenFlex, this step completes the sale.
- `resendOtp()` requests a new OTP for the same card and amount.
- Within the same process, `verifyOtp()` / `resendOtp()` after `pay()` may take the card, amount, and `otpRefCode` values from the gateway context. In a separate process these fields must be written to the request.

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `cancel()` is supported. 

## Transaction Query

`query()` is supported.

## Provider-Specific Operations

- `query()` reads `QuerySaleInfo`; `transactionId` must be the Metropol `TransactionId` returned after the sale. `SaleRefCode` is not the query key.
- `refund()` and `partialRefund()` call the `Return` endpoint with `ReturnType=2`. The sale amount is queried first.
- `cancel()` sends `ReturnType=1` for a same-day full void.
- `usableWallets($cardNo)` returns the wallet list.

## Supported Currencies

TRY. See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

| Service | Test | Live |
|--------|------|-------|
| API | `https://testapi.metropolcard.com` | `https://api.metropolcard.com` |
| Token | `POST /auth/v1/generatetoken` | same path |
| Time | `GET /auth/v1/GenerateToken/getdate` | same path |
| Wallet | `POST /vpos/v2/account/usablewalletlist` | same path |
| OTP | `POST /vpos/v3/sale/sendotp` | same path |
| Sale | `POST /vpos/v3/sale/salewithotp` | same path |
| Refund / void | `POST /vpos/v2/sale/return` | same path |
| Query | `POST /vpos/v2/sale/querysaleinfo` | same path |

When the gateway implements the switch, `test_mode` selects the provider test endpoints.

## PHP Examples

[`example/metropol.php`](../../example/metropol.php)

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
