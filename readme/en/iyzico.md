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

Classic iyzico API requests are signed with `IYZWSv2` HMAC-SHA256: `HMACSHA256(randomKey + uri.path + request.body, secretKey)`. The `Authorization` header is `IYZWSv2` plus Base64 of `apiKey:...&randomKey:...&signature:...`, and `x-iyzi-rnd` carries the random key. Standard iyzico calls need only `api_key` and `secret_key`. PayPos is optional. PayPos agent calls use `Authorization: Basic` with `paypos_secret_key` and `PaynetMobile: 2`. PayPos sale, check, and reversal calls use the `Session-Key` header. Secrets are not placed on hosted forms.

The official PHP SDK `IyziAuthV2Generator` hashes the URI string that each model passes in. Payment, card storage, blacklist, loyalty, BKM, and refund models pass the path. Link, reporting, subscription, and UCS models pass the full URI; the generator then keeps the `/v2...` path and drops the query string. For those same path, body, random key, and secret inputs, this SDK produces the same `Authorization` value. A non-`/v2` full URI is not interchangeable with the path. Official Checkout Form retrieve signs `/payment/iyzipos/checkoutform/auth/ecom/detail/` with a trailing slash; official Pay with iyzico retrieve, the current docs, and this SDK use the path without that slash. Official Link create signs `/v2/iyzilink/products/` with a trailing slash.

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

Verify the callback with the provider hash or signature before treating a payment as successful. Checkout Form retrieve and the 3D callback require the provider `signature`. Official response-signature documentation lists both values, the official Checkout Form retrieve sample verifies `paymentStatus:paymentId:currency:basketId:conversationId:paidPrice:price:token`, and the official 3D callback sample verifies `conversationData:conversationId:mdStatus:paymentId:status`. The Checkout Form retrieve schema marks `signature` as optional on the response object; this SDK still rejects a missing signature because verification cannot run without it. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `cancel()` is supported. `reversal()` uses the standard iyzico cancel endpoint `POST /payment/cancel` with `paymentId`. PayPos technical reversal stays on `payPos('init_reversal_transaction')` and requires `session_key`.

## Transaction Query

`query()` is supported. `queryDetailed()` is also supported.

## Provider-Specific Operations

Card storage goes to the `/cardstorage` endpoints with `tokenize()` / `listCards()` / `deleteCard()`. Blacklist uses `addBlacklistedCard()`, `retrieveBlacklistedCard()`, and `removeBlacklistedCard()`. Loyalty inquiry uses `inquireLoyalty()`; `queryPoints()` / `payWithPoints()` stay unsupported because the official loyalty service is inquire-only. Installments are queried with `queryInstallments()`, BIN with `queryBin()`. Pay with iyzico uses `createPayWithIyzicoForm()`. BKM uses `initializeBkm()` (`POST /payment/bkm/initialize`) and `retrieveBkm()` (`POST /payment/bkm/auth/detail`). Link / marketplace / reporting / subscription / PayPos / health check are called with the iyzico methods on `PaymentClient`. Link update uses `PUT`, status uses `PATCH /v2/iyzilink/products/{token}/status/{status}`, and delete uses `DELETE /v2/iyzilink/products/{token}`. PayPos uses Paynet App2App endpoints. `get_auth_key` and `logout` require `paypos_secret_key`. Sale, check, and PayPos reversal require `session_key`. `updateCard` is not supported.

Requests are signed with `IYZWSv2` HMAC-SHA256; `secret_key` is not placed in the form. The initialize response is validated with `conversationId:token`, the retrieve response with `paymentStatus:paymentId:currency:basketId:conversationId:paidPrice:price:token`, and the 3D callback with `conversationData:conversationId:mdStatus:paymentId:status`. A missing retrieve or 3D callback signature is rejected.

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

PayPos test API: `https://pts-api.paynet.com.tr`. PayPos live API: `https://api.paynet.com.tr`.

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

Official PHP SDK: [https://github.com/iyzico/iyzipay-php](https://github.com/iyzico/iyzipay-php). Official documentation: [https://docs.iyzico.com](https://docs.iyzico.com). The Postman collection is not the sole scope source. A service is added only when the official PHP SDK and the current documentation together show a current, usable payment operation.

## Official PHP SDK Comparison

| Service | Endpoint | HTTP method | Official SDK | OmniPayment | Test status | Reason if not added |
| --- | --- | --- | --- | --- | --- | --- |
| BIN check | `/payment/bin/check` | POST | Yes | Yes | Mock Tested | |
| Installment | `/payment/iyzipos/installment` | POST | Yes | Yes | Mock Tested | |
| Non-3DS payment | `/payment/auth` | POST | Yes | Yes | Mock Tested | |
| Payment detail | `/payment/detail` | POST | Yes | Yes | Mock Tested | |
| 3DS initialize | `/payment/3dsecure/initialize` | POST | Yes | Yes | Mock Tested | |
| 3DS auth | `/payment/3dsecure/auth` | POST | Yes | Yes, complete uses `/payment/v2/3dsecure/auth` | Mock Tested | |
| 3DS v2 auth | `/payment/v2/3dsecure/auth` | POST | Yes | Yes | Mock Tested | |
| Pre-auth | `/payment/preauth` | POST | Yes | Yes | Mock Tested | |
| 3DS pre-auth initialize | `/payment/3dsecure/initialize/preauth` | POST | Yes | Yes | Mock Tested | |
| Post-auth | `/payment/postauth` | POST | Yes | Yes | Mock Tested | |
| Checkout Form initialize | `/payment/iyzipos/checkoutform/initialize/auth/ecom` | POST | Yes | Yes | Mock Tested | |
| Checkout Form pre-auth initialize | `/payment/iyzipos/checkoutform/initialize/preauth/ecom` | POST | Yes | Yes | Mock Tested | |
| Checkout Form retrieve | `/payment/iyzipos/checkoutform/auth/ecom/detail` | POST | Yes | Yes | Mock Tested | |
| Pay with iyzico initialize | `/payment/pay-with-iyzico/initialize` | POST | Yes | Yes | Mock Tested | |
| Cancel | `/payment/cancel` | POST | Yes | Yes | Mock Tested | |
| Item refund | `/payment/refund` | POST | Yes | Yes | Mock Tested | |
| Amount-base refund | `/v2/payment/refund` | POST | Yes | Yes | Mock Tested | |
| Card storage create | `/cardstorage/card` | POST | Yes | Yes | Mock Tested | |
| Card storage list | `/cardstorage/cards` | POST | Yes | Yes | Mock Tested | |
| Card storage delete | `/cardstorage/card` | DELETE | Yes | Yes | Mock Tested | |
| Blacklist add | `/cardstorage/blacklist/card` | POST | Yes | Yes | Mock Tested | |
| Blacklist retrieve | `/cardstorage/blacklist/card/retrieve` | POST | Yes | Yes | Mock Tested | |
| Blacklist remove | `/cardstorage/blacklist/card/inactive` | POST | Yes | Yes | Mock Tested | |
| Loyalty inquiry | `/payment/loyalty/inquire` | POST | Yes | Yes | Mock Tested | |
| BKM initialize | `/payment/bkm/initialize` | POST | Yes | Yes | Mock Tested | |
| BKM retrieve | `/payment/bkm/auth/detail` | POST | Yes | Yes | Mock Tested | |
| Sub-merchant create | `/onboarding/submerchant` | POST | Yes | Yes | Mock Tested | |
| Sub-merchant update | `/onboarding/submerchant` | PUT | Yes | Yes | Mock Tested | |
| Sub-merchant retrieve | `/onboarding/submerchant/detail` | POST | Yes | Yes | Mock Tested | |
| Marketplace approve | `/payment/iyzipos/item/approve` | POST | Yes | Yes | Mock Tested | |
| Marketplace disapprove | `/payment/iyzipos/item/disapprove` | POST | Yes | Yes | Mock Tested | |
| Payment item update | `/payment/item` | PUT | Yes | Yes | Mock Tested | |
| Link create | `/v2/iyzilink/products` | POST | Yes | Yes | Mock Tested | |
| Fast Link create | `/v2/iyzilink/fast-link/products` | POST | Yes | Yes | Mock Tested | |
| Link update | `/v2/iyzilink/products/{token}` | PUT | Yes | Yes | Mock Tested | |
| Link status | `/v2/iyzilink/products/{token}/status/{status}` | PATCH | Yes | Yes | Mock Tested | |
| Link search | `/v2/iyzilink/products` | GET | Yes | Yes | Mock Tested | |
| Link retrieve | `/v2/iyzilink/products/{token}` | GET | Yes | Yes | Mock Tested | |
| Link delete | `/v2/iyzilink/products/{token}` | DELETE | Yes | Yes | Mock Tested | |
| Reporting details | `/v2/reporting/payment/details` | GET | Yes | Yes | Mock Tested | |
| Reporting transactions | `/v2/reporting/payment/transactions` | GET | Yes | Yes | Mock Tested | |
| Reporting scroll | `/v2/reporting/payment/scroll-transactions` | GET | Yes | Yes | Mock Tested | |
| Payout completed | `/reporting/settlement/payoutcompleted` | POST | Yes | Yes | Mock Tested | |
| Bounced payments | `/reporting/settlement/bounced` | POST | Yes | Yes | Mock Tested | |
| Subscription API | `/v2/subscription/...` | GET/POST/PUT/DELETE | Yes | Yes, `subscriptionRequest()` | Mock Tested | |
| Health check | `/payment/test` | GET | Yes | Yes | Mock Tested | |
| Refund to Balance | `/payment/refund-to-balance/init` | POST | Yes | No | Not added | Current docs list `/payment/iyzipos/item/approve`, which is marketplace approve. The SDK endpoint is not confirmed by current docs. |
| Cross booking send | `/crossbooking/send` | POST | Yes | No | Not added | Current docs and limiters do not list this endpoint. |
| Cross booking receive | `/crossbooking/receive` | POST | Yes | No | Not added | Current docs and limiters do not list this endpoint. |
| UCS initialize | `/v2/ucs/init` | POST | Yes | No | Not added | Current docs do not list this endpoint. |
| Basic BKM initialize | `/payment/bkm/initialize/basic` | POST | Yes | No | Not added | Current docs list standard BKM only. |
| Basic BKM retrieve | `/payment/bkm/auth/detail/basic` | POST | Yes | No | Not added | Current docs list standard BKM only. |
| Basic payment | `/payment/auth/basic` | POST | Yes | No | Not added | Connector/basic flow is not in the current payment docs. |
| Basic pre-auth | `/payment/preauth/basic` | POST | Yes | No | Not added | Connector/basic flow is not in the current payment docs. |
| Basic post-auth | `/payment/postauth/basic` | POST | Yes | No | Not added | Connector/basic flow is not in the current payment docs. |
| Basic 3DS initialize | `/payment/3dsecure/initialize/basic` | POST | Yes | No | Not added | Connector/basic flow is not in the current payment docs. |
| Basic 3DS pre-auth initialize | `/payment/3dsecure/initialize/preauth/basic` | POST | Yes | No | Not added | Connector/basic flow is not in the current payment docs. |
| Basic 3DS auth | `/payment/3dsecure/auth/basic` | POST | Yes | No | Not added | Connector/basic flow is not in the current payment docs. |
| APM initialize | `/payment/apm/initialize` | POST | Yes | No | Not added | Not part of the current card/checkout payment surface used by this SDK. |
| APM retrieve | `/payment/apm/retrieve` | POST | Yes | No | Not added | Not part of the current card/checkout payment surface used by this SDK. |
| Merchant-funded refund | `/payment/iyzipos/refund/merchant/charge` | POST | Yes | No | Not added | Marketplace merchant-charge refund is outside the current OmniPayment refund methods. |
| Settlement to balance | `/payment/settlement-to-balance/init` | POST | Yes | No | Not added | Current docs do not list this endpoint. |
| C2C sub-merchant | `/onboarding/settlement-to-balance/submerchant` | POST | Yes | No | Not added | Current docs do not list this endpoint. |
| C2C sub-merchant verify | `/onboarding/settlement-to-balance/submerchant/verify` | POST | Yes | No | Not added | Current docs do not list this endpoint. |
| Plus installment | `/payment/auth` | POST | Yes | No | Not added | Uses the existing auth endpoint with a Plus-specific payload that is not documented as a separate current service. |
| Pay with iyzico widget | `/v1/pay-with-iyzico/widget/init` | POST | Yes | No | Not added | Current docs cover Pay with iyzico initialize, not the widget endpoints. |
| Pay with iyzico widget plan | `/v1/pay-with-iyzico/widget/credit/payment-plan` | POST | Yes | No | Not added | Current docs do not list this endpoint. |
| Iyziup form initialize | `/v1/iyziup/form/initialize` | POST | Yes | No | Not added | Legacy Iyziup flow; current docs use Checkout Form. |
| Iyziup form retrieve | `/v1/iyziup/form/order/retrieve` | POST | Yes | No | Not added | Legacy Iyziup flow; current docs use Checkout Form. |
| Protected overlay script | `/v1/iyziup/protected/shop/detail/overlay-script` | POST | Yes | No | Not added | Legacy protected-shop helper, not a payment operation. |
| Installment HTML | `/payment/iyzipos/installment/html/horizontal` | POST | Yes | No | Not added | HTML helper; installment rates already use `/payment/iyzipos/installment`. |
| Webhook notification update | `/payment/notification/update` | POST | Yes | No | Not added | Account webhook URL update is outside payment execution. |
| Universal Card Storage consumer | consumer endpoints in official SDK | POST | Yes | No | Not added | Current docs do not list UCS/consumer card-storage endpoints. |

## Known Limitations

- Capability support is limited to the table above.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
- Official English Link documentation uses `PATCH` and `DELETE`. Official Turkish Link pages still show older `POST` variants. This SDK follows the English documentation and the official PHP SDK.
- `reversal()` now maps to standard iyzico `POST /payment/cancel`. PayPos technical reversal uses `payPos('init_reversal_transaction')`.
- Official Checkout Form retrieve in the PHP SDK signs a trailing slash on the retrieve path. This SDK follows the current docs path without that slash.
- Refund to Balance, UCS, Cross Booking, and Basic BKM remain unimplemented for the reasons in the comparison table.
