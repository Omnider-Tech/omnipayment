English | [Türkçe](../tr/param.md)

# Param

## Overview

Param (Türk Elektronik Para) is not a bank virtual POS; it is an external payment institution. SDK name is `param`. It is not included in the bank table. The SOAP API and 3D Host are on the same gateway.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/param.php`](../../example/param.php).

## Gateway ID

`param` via `PaymentClient::param()` or `PaymentClient::make('param')`.

## Infrastructure

Independent

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`merchant_id` (`CLIENT_CODE`), `username`, `password`, `guid` (`secret_key`), `test_mode`, `timeout`, `client_ip`, `success_url` (required for `pay()`), `error_url`, `terminal_id` (required for 3D Host), optional `gsm`, `sanalpos_id`, `card_alias`, `merchant_uid`, `talimat_veri`, `api_base_url`, `ks_url`, `talimat_url`, `host_api_url`, `host_url`, `allow_non_secure`.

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
| Detailed query (`queryDetailed`) | — |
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

- The amount is in minor units in the SDK. The sale amount is sent with a comma: `14990` → `"149,90"`. Void and refund are sent with a period: `"149.90"`.
- Currency is provided in the request with `currency`: `TRY`, `USD`, `EUR`, `GBP`. If omitted, `TRY` is sent. `TL` is treated as `TRY`. For a foreign-currency sale, `Doviz_Kodu` is sent: USD `1001`, EUR `1002`, GBP `1003`.
- Installment `1` is a single charge. `2`–`12` is the installment count.
- If there is no card, `pay()` opens the 3D Host form. If a card is present, a Non3D sale is made; this requires `allow_non_secure`. If `panCode` (`KS_GUID`) and `customerNumber` (`KK_Islem_ID`) are provided, collection from a stored card is made with `KS_Tahsilat`.
- Card storage uses `tokenize()` `KS_Kart_Ekle`, list uses `listCards()` `KS_Kart_Liste`, deletion uses `deleteCard()` `KS_Kart_Sil`. Param has no separate customer service; `createCustomer()` and `updateCustomer()` return local success. `updateCard()` is not supported. An installment sale also goes through `pay()` with `vftPay()`.
- BIN uses `queryBin()` `BIN_SanalPos`, installments use `queryInstallments()` / `installmentRates()` `TP_Ozel_Oran_SK_Liste`, company rates use `companyRates()` `TP_Ozel_Oran_Liste`, special-rate update uses `updateSpecialRates()` `TP_Ozel_Oran_SK_Guncelle`.
- Legacy sale endpoints remain as `payLegacy()` `TP_Islem_Odeme`, `payPosOdeme()` `Pos_Odeme`, `payWns()` `TP_Islem_Odeme_WNS`. The default Non3D sale remains `TP_WMD_UCD`.
- Query by receipt uses `queryByReceipt()` `TP_Islem_Sorgulama`, tracking uses `transactionHistory()` `TP_Islem_Izleme`, receipt email uses `sendReceipt()` `TP_Islem_Dekont_Gonder`. Legacy void/refund goes through `Dekont_ID` with `cancelByReceipt()` `TP_Islem_Iptal_Iade` and `refundByReceipt()` `TP_Islem_Iptal_Iade_Kismi`. The default void/refund remains `TP_Islem_Iptal_Iade_Kismi2`.
- ETS uses `etsKontrol()`, the hosted payment form uses `createSharedPaymentForm()` `TO_Pre_Encrypting_OrtakOdeme`, the list uses `sharedPaymentList()`, host receipt uses `sendHostReceipt()` `TO_Dekont_Islem`.
- Standing orders `instructionPreview()`, `instructionSave()`, `instructionList()`, `instructionDetail()`, `instructionActivate()`, `instructionDeactivate()` require `Veri` and `M_UID`. Card encryption `encryptInstructionCard()` calls `Param_Talimat_KartNo_Sifrele`.
- 3D Model `createThreeDForm()` calls `TP_WMD_UCD` and returns `UCD_HTML`. `verify()` validates `mdStatus=1` and `islemHash`. Collection is completed with `pay()` using `mpiTransactionId` (`islemGUID`) and `cavv` (`md`) through `TP_WMD_Pay`.
- The 3D Host callback uses the `TURKPOS_RETVAL_*` fields. `verifyPaymentForm()` validates this hash.
- The same `order.id` (`Siparis_ID`) must not be used a second time.
- Void is called with `Durum=IPTAL`, refund with `Durum=IADE` on `TP_Islem_Iptal_Iade_Kismi2`. Pre-authorization uses `TP_Islem_Odeme_OnProv_WMD`, capture uses `TP_Islem_Odeme_OnProv_Kapa`.

The request hash is SHA-1 + Base64; the text is converted to ISO-8859-9. TRY sale hash: `CLIENT_CODE + GUID + Taksit + Islem_Tutar + Toplam_Tutar + Siparis_ID`.

## 3D Secure / Hosted Payment

`createThreeDForm()` / `verify()` are supported. `createPaymentForm()` / `verifyPaymentForm()` are supported.

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `cancel()` is supported. 

## Transaction Query

`query()` is supported.

## Supported Currencies

TRY, USD, EUR, GBP (`ParamCurrency`). See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

| Environment | SOAP | Card storage | Standing order | 3D Host API | 3D Host page |
|-------|------|--------------|---------|-------------|---------------|
| Test | `https://test-dmz.param.com.tr/turkpos.ws/service_turkpos_test.asmx` | `https://test-dmz.param.com.tr/out.ws/service_ks.asmx` | `https://test-dmz.param.com.tr/param.ws/service_talimat.asmx` | `https://test-pos.param.com.tr/to.ws/Service_Odeme.asmx` | `https://test-pos.param.com.tr/default.aspx` |
| Live | `https://posws.param.com.tr/turkpos.ws/service_turkpos_prod.asmx` | `https://posws.param.com.tr/out.ws/service_ks.asmx` | `https://posws.param.com.tr/param.ws/service_talimat.asmx` | `https://pos.param.com.tr/Tahsilat/to.ws/Service_Odeme.asmx` | `https://pos.param.com.tr/Tahsilat/Default.aspx` |

When `test_mode` is on, requests go to the Param test environment and no funds are charged. Credentials are obtained from the Param panel.

## PHP Examples

[`example/param.php`](../../example/param.php)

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
