English | [Türkçe](../tr/tokenflex.md)

# TokenFlex

## Overview

TokenFlex is meal-card collection. SDK name is `tokenflex`. Card number, CVV, and expiry are not requested. The customer is identified with the payment code or QR data in the TokenFlex app.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/tokenflex.php`](../../example/tokenflex.php).

## Gateway ID

`tokenflex` via `PaymentClient::tokenflex()` or `PaymentClient::make('tokenflex')`.

## Infrastructure

Independent

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`merchant_no`, `terminal_no`, `username` / `password` (OAS), `ois_username` / `ois_password` (OIS), `service_id` (default `7000`), `test_mode`, `timeout` (OAS, default `45`), `ois_timeout` (default `120`), optional `cashier_info`, `sales_with_confirm`, `oas_base_url`, `ois_base_url`, `status_poll_attempts`, `status_poll_delay_ms`.

Live OAS/OIS roots are provided by TokenFlex. In live, `oas_base_url` and `ois_base_url` must be given as HTTPS.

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
| Capture (`capture`) | Yes |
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
| Settlement (`settlement`) | Yes |
| Verify OTP (`verifyOtp`) | Yes |
| Resend OTP (`resendOtp`) | Yes |
| Webhook signature verification (`verifyWebhook`) | — |
| Webhook acknowledgement (`webhookAcknowledgement`) | — |

See the full [compatibility matrix](compatibility.md).

## Payment Flow

- The amount is in minor units in the SDK: `1025` = 10.25 TL. Kuruş is sent to OAS.
- Currency is `TRY` only.
- `pay()` does not require a card. `paymentCode` is required. `order.id` or `transactionId` must be a numeric `ReferenceId`.
- A 4–8 digit code is treated as `SalesMediaType=3`; any other non-empty value is accepted as QR (`2`). If `salesMediaType` is provided, that is used. Type `6` requires `applicationId`.
- `useStoredCard` is sent if it is defined on the account. `balanceTransferId` is written only to the `SalesWithConfirm` endpoint.
- `pay()` calls `Sales` and returns `status=pending`. If OTP is required, `raw.otpRequired=true`. Collection has not yet occurred.
- If OTP is present, `verifyOtp()` is called, then `capture()` (`Confirm`). If there is no OTP, `capture()` is called directly.
- If `sales_with_confirm=true`, `pay()` uses `SalesWithConfirm` and returns `paid` on success. This endpoint may be disabled on the account; media type is limited to 1–4.
- The same `ReferenceId` must not be used on a second sale.
- If the `Sales` response does not arrive, `GetSaleStatus` is read. Status `0` / `1` is queried again at a short interval. `4` / `5` is treated as a failed sale. If `191`, `Sales` is retried once with the same `ReferenceId`.

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `cancel()` is supported. 

## Transaction Query

`query()` is supported.

## Provider-Specific Operations

- `verifyOtp()` calls `VerifyOtp`. Success is not collection.
- `resendOtp()` may be used at most 3 times. If no response arrives and status is `7`, it is retried once.
- `capture()` first reads `GetSaleStatus`, then closes collection with `Confirm`. The amount cannot be greater than the authorization. If it is already `3`, success is returned.
- `query()` reads `GetSaleStatus`. Status `3` becomes `paid`. `0`, `1`, `2`, `7` remain pending.
- `cancel()` performs `Rollback` before Confirm. It takes the amount from the query. If no response arrives and status is `4`, it is treated as success.
- After Confirm, `refund()` first tries `Void` for the full amount. If `202` / `191` arrives after end of day, it falls back to an OIS spending dispute. A partial amount goes directly to OIS. If the `Void` response does not arrive, `GetSaleStatus` is read first; status `6` is success.
- `partialRefund()` first validates the approved sale, then uses OIS. There is a single dispute right per transaction. On a repeat of the same dispute, the returned “kayıtlı harcama itirazı bulunmaktadır” response is treated as success.
- If OIS returns `401`, the token is deleted, login is renewed, and the request is retried once.
- “transaction kaydı bulunamadı” may mean that end of day has not yet been reflected. Wait at least 5 minutes and retry.
- An OAS request with no response is indeterminate; the first step must be `query()`.

- `openBatch()` reads `GetWaitingBatches`. The first batch is returned as `batchNo`.
- `eod($batchNo)` takes an optional end of day. Normally TokenFlex takes it automatically every day at 06:00.
- `batchSummary($batchNo)` returns the transaction count and net amount.
- `batchTransactions($batchNo)` returns the batch breakdown.
- `settlement()` / `settlementDetail()` use `GetTransactionsByDate` for the same day; this endpoint returns `ReferenceId`. For a date range, `GetAllTransactionsByDateRange` is used; the range is at most 30 days.
- `transactionsByDate()` returns only successful and non-voided application transactions.
- `allTransactionsByDateRange()` returns all statuses; there is no `ReferenceId`.
- `nonApplicationTransactions()` is for non-application terminals. The range is at most 7 days. `filterMerchantNo` is required.
- `healthCheck()` calls OAS `GET /api/home/info` and OIS `GET /hc`.

## Supported Currencies

TRY. See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

| Service | Test | Live |
|--------|------|-------|
| OAS | `https://test-onlineauthapi.tokenflex.com.tr` | Provided by TokenFlex; `oas_base_url` |
| OIS | `https://test-online-integration-service.tokenflex.com.tr/api/v1` | Provided by TokenFlex; `ois_base_url` |
| OAS health | `GET /api/home/info` | same path |
| OIS health | `GET /hc` | same path |

When the gateway implements the switch, `test_mode` selects the provider test endpoints.

## PHP Examples

[`example/tokenflex.php`](../../example/tokenflex.php)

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
