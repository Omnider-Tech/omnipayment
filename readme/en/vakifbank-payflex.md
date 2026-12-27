English | [Türkçe](../tr/vakifbank-payflex.md)

# VakıfBank PayFlex

## Overview

Vakıfbank PayFlex / VPOS 7/24 is a virtual POS. SDK name is `vakifbank`. It uses the shared `PayFlexGateway` class. The card is collected on the merchant form. 3D Secure uses `createThreeDForm()` / `verify()`; then `pay()` completes the payment. A non-secure sale requires `allow_non_secure`. Ziraat PayFlex is separate: [`ziraat-payflex.md`](ziraat-payflex.md). İş Bankası PayFlex is separate: [`isbank-payflex.md`](isbank-payflex.md).

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/vakifbank_payflex.php`](../../example/vakifbank_payflex.php).

## Gateway ID

`vakifbank` via `PaymentClient::vakifbank()` or `PaymentClient::make('vakifbank')`.

## Infrastructure

PayFlex

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`merchant_id`, `password`, `terminal_no`, `test_mode`, `timeout`, `allow_non_secure`, `success_url` / `failure_url`, optional `merchant_type` and `sub_merchant_id`.

Sub-dealer operations are not a separate method; they are enabled with `merchant_type` and `sub_merchant_id`.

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
| Pre-auth (`preAuth`) | Yes |
| Capture (`capture`) | Yes |
| Cancel (`cancel`) | Yes |
| Refund (`refund`) | Yes |
| Partial refund (`partialRefund`) | Yes |
| Reversal (`reversal`) | Yes |
| Query (`query`) | Yes |
| Detailed query (`queryDetailed`) | — |
| BIN query (`queryBin`) | — |
| Installment query (`queryInstallments`) | Yes |
| Installment sale (`vftPay`) | Yes |
| Create customer (`createCustomer`) | Yes |
| Update customer (`updateCustomer`) | Yes |
| Tokenize (`tokenize`) | Yes |
| Update card (`updateCard`) | Yes |
| List cards (`listCards`) | Yes |
| Delete card (`deleteCard`) | Yes |
| Verify card (`verifyCard`) | Yes |
| Campaign query (`queryCampaigns`) | Yes |
| Points query (`queryPoints`) | Yes |
| Pay with points (`payWithPoints`) | Yes |
| Agriculture sale (`agricultureSale`) | Yes |
| Create recurring (`createRecurring`) | Yes |
| Query recurring (`queryRecurring`) | Yes |
| Update recurring (`updateRecurring`) | Yes |
| Settlement (`settlement`) | Yes |
| Verify OTP (`verifyOtp`) | — |
| Resend OTP (`resendOtp`) | — |
| Webhook signature verification (`verifyWebhook`) | — |
| Webhook acknowledgement (`webhookAcknowledgement`) | — |

See the full [compatibility matrix](compatibility.md).

## Payment Flow

- The amount is in minor units in the SDK: `1050` = 10.50. `10.50` is sent to the bank.
- Currency is provided in the request with `currency`: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. It takes the `PayFlexCurrency` value; if omitted, `TRY` is sent. `TL` is treated as `TRY`.
- `pay()` requires a card and `clientIp`.
- A surcharge sale is made through `pay()` with `surchargeAmount`.
- Half secure is disabled; 3D is accepted only as full secure (`Status=Y`, `MdStatus=1`, ECI `02|05`).
- The `TransactionId` in the response is stored; void, refund, capture, and query are performed with it.

## 3D Secure / Hosted Payment

`createThreeDForm()` / `verify()` are supported. 

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `cancel()` is supported. `reversal()` is supported.

## Transaction Query

`query()` is supported.

## Provider-Specific Operations

Pre-authorization, capture, void, refund, partial refund, technical reversal, query, installment, customer / card storage, points, campaign, agricultural card, recurring payment, and reconciliation are supported. Supported methods are in the main README table.

Recurring payment sends `RecurringFrequencyType` (`Day` / `Month` / `Year`), `RecurringFrequency`, `TriggerDate`, and `RecurringInstallmentCount` with `createRecurring()`. Optional `endDate` becomes `RecurringEndDate`. For 3D enrollment, when `isRecurring` is on, `createThreeDForm()` reports the same frequency type, end date, and, if present, installment count and `TriggerDate` field to the MPI.

## Supported Currencies

TRY, USD, EUR, GBP, JPY (`PayFlexCurrency`). See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

| Service | Test | Live |
|--------|------|-------|
| 3D Enrollment | `https://3dsecuretest.vakifbank.com.tr:4443/MPIAPI/MPI_Enrollment.aspx` | `https://3dsecure.vakifbank.com.tr:4443/MPIAPI/MPI_Enrollment.aspx` |
| VPOS | `https://onlineodemetest.vakifbank.com.tr:4443/VposService/v3/Vposreq.aspx` | `https://onlineodeme.vakifbank.com.tr:4443/VposService/v3/Vposreq.aspx` |
| UIService | `https://onlineodemetest.vakifbank.com.tr:4443/UIService/` | `https://onlineodeme.vakifbank.com.tr:4443/UIService/` |

When the gateway implements the switch, `test_mode` selects the provider test endpoints.

## PHP Examples

[`example/vakifbank_payflex.php`](../../example/vakifbank_payflex.php)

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
