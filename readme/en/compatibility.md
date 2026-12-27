English | [Türkçe](../tr/compatibility.md)

# Compatibility Matrix

This matrix is generated from the current gateway classes, capability interfaces, and method-level restrictions. `Yes` means the public `PaymentClient` method is usable for that provider. `—` means the operation is not supported.

Aliases `finansbank_nestpay` and `finansbank_payfor` are the same gateways as `qnb_nestpay` and `qnb_payfor`.

Webhook signature verification and webhook acknowledgement are listed as separate rows.

This matrix records operation support. Verification status, including mock, sandbox, and production evidence, is recorded in the [provider verification matrix](provider-verification.md).

Ziraat PayFlex and İş Bank PayFlex implement `SupportsRecurring`, but `queryRecurring()` and `updateRecurring()` are VakıfBank-only and throw on those banks.

Vakıf Katılım `createCustomer()`, `updateCustomer()`, and `updateCard()` throw. iyzico and Param `updateCard()` throw.

Paycell `createCustomer()` and `updateCustomer()` return local success because Paycell identifies the customer by `msisdn`. Param `createCustomer()` and `updateCustomer()` also return local success.

Capture `amount=0` is a full-capture sentinel on iyzico, NestPay, Garanti, PosNet, PosNet V1, DenizBank, and PayFor. PayFlex capture requires a positive amount.

## Banks / Virtual POS

Independent and family gateways are split so the tables stay readable. VakıfBank appears in the PayFlex table.

### Independent integrations, PosNet, and PosNet V1

| Operation | VakıfBank | Akbank | Garanti | DenizBank | Yapı Kredi | Albaraka | Kuveyt | Vakıf Katılım |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Sale (`pay`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| 3D Secure form (`createThreeDForm`) | Yes | — | Yes | Yes | Yes | Yes | Yes | Yes |
| 3D Secure verify (`verify`) | Yes | — | Yes | Yes | Yes | Yes | Yes | Yes |
| Hosted payment form (`createPaymentForm`) | — | Yes | Yes | Yes | Yes | Yes | — | Yes |
| Hosted payment verify (`verifyPaymentForm`) | — | Yes | Yes | Yes | Yes | Yes | — | Yes |
| Pre-auth (`preAuth`) | Yes | — | Yes | Yes | Yes | Yes | — | Yes |
| Capture (`capture`) | Yes | — | Yes | Yes | Yes | Yes | — | Yes |
| Cancel (`cancel`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| Refund (`refund`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| Partial refund (`partialRefund`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| Reversal (`reversal`) | Yes | — | — | — | — | — | — | — |
| Query (`query`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| Detailed query (`queryDetailed`) | — | — | Yes | — | — | — | — | Yes |
| BIN query (`queryBin`) | — | — | Yes | — | — | — | — | — |
| Installment query (`queryInstallments`) | Yes | — | — | — | — | — | — | — |
| Installment sale (`vftPay`) | Yes | — | — | — | — | — | — | — |
| Create customer (`createCustomer`) | Yes | — | — | — | — | — | — | — |
| Update customer (`updateCustomer`) | Yes | — | — | — | — | — | — | — |
| Tokenize (`tokenize`) | Yes | — | — | — | — | — | — | Yes |
| Update card (`updateCard`) | Yes | — | — | — | — | — | — | — |
| List cards (`listCards`) | Yes | — | — | — | — | — | — | Yes |
| Delete card (`deleteCard`) | Yes | — | — | — | — | — | — | Yes |
| Verify card (`verifyCard`) | Yes | — | — | — | — | — | — | — |
| Campaign query (`queryCampaigns`) | Yes | — | — | — | — | — | — | — |
| Points query (`queryPoints`) | Yes | — | — | — | — | — | — | — |
| Pay with points (`payWithPoints`) | Yes | — | — | — | — | — | — | — |
| Agriculture sale (`agricultureSale`) | Yes | — | — | — | — | — | — | — |
| Agriculture flex sale (`agricultureFlexSale`) | Yes | — | — | — | — | — | — | — |
| Agriculture limit (`agricultureLimit`) | Yes | — | — | — | — | — | — | — |
| Agriculture plan (`agriculturePlan`) | Yes | — | — | — | — | — | — | — |
| Agriculture flex refund (`agricultureFlexRefund`) | Yes | — | — | — | — | — | — | — |
| Create recurring (`createRecurring`) | Yes | — | Yes | — | — | — | — | — |
| Query recurring (`queryRecurring`) | Yes | — | Yes | — | — | — | — | — |
| Update recurring (`updateRecurring`) | Yes | — | Yes | — | — | — | — | — |
| Settlement (`settlement`) | Yes | — | — | — | — | — | — | — |
| Settlement detail (`settlementDetail`) | Yes | — | — | — | — | — | — | — |
| Open batch (`openBatch`) | Yes | — | — | — | — | — | — | — |

### NestPay

| Operation | Akbank NestPay | İş Bank NestPay | Halkbank | Ziraat NestPay | TEB | QNB NestPay | ING | Şekerbank | Anadolubank | Alternatif Bank | Türkiye Finans |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Sale (`pay`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| 3D Secure form (`createThreeDForm`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| 3D Secure verify (`verify`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| Hosted payment form (`createPaymentForm`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| Hosted payment verify (`verifyPaymentForm`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| Pre-auth (`preAuth`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| Capture (`capture`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| Cancel (`cancel`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| Refund (`refund`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| Partial refund (`partialRefund`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| Query (`query`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| Detailed query (`queryDetailed`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| Create recurring (`createRecurring`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| Query recurring (`queryRecurring`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| Update recurring (`updateRecurring`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |

### PayFor

| Operation | QNB PayFor | Enpara | Ziraat Katılım |
| --- | --- | --- | --- |
| Sale (`pay`) | Yes | Yes | Yes |
| 3D Secure form (`createThreeDForm`) | Yes | Yes | Yes |
| 3D Secure verify (`verify`) | Yes | Yes | Yes |
| Hosted payment form (`createPaymentForm`) | Yes | Yes | Yes |
| Hosted payment verify (`verifyPaymentForm`) | Yes | Yes | Yes |
| Pre-auth (`preAuth`) | Yes | Yes | Yes |
| Capture (`capture`) | Yes | Yes | Yes |
| Cancel (`cancel`) | Yes | Yes | Yes |
| Refund (`refund`) | Yes | Yes | Yes |
| Partial refund (`partialRefund`) | Yes | Yes | Yes |
| Query (`query`) | Yes | Yes | Yes |
| Detailed query (`queryDetailed`) | Yes | Yes | Yes |

### PayFlex

| Operation | VakıfBank | Ziraat PayFlex | İş Bank PayFlex |
| --- | --- | --- | --- |
| Sale (`pay`) | Yes | Yes | Yes |
| 3D Secure form (`createThreeDForm`) | Yes | Yes | Yes |
| 3D Secure verify (`verify`) | Yes | Yes | Yes |
| Pre-auth (`preAuth`) | Yes | Yes | Yes |
| Capture (`capture`) | Yes | Yes | Yes |
| Cancel (`cancel`) | Yes | Yes | Yes |
| Refund (`refund`) | Yes | Yes | Yes |
| Partial refund (`partialRefund`) | Yes | Yes | Yes |
| Reversal (`reversal`) | Yes | Yes | Yes |
| Query (`query`) | Yes | Yes | Yes |
| Installment query (`queryInstallments`) | Yes | — | — |
| Installment sale (`vftPay`) | Yes | — | — |
| Create customer (`createCustomer`) | Yes | — | — |
| Update customer (`updateCustomer`) | Yes | — | — |
| Tokenize (`tokenize`) | Yes | — | — |
| Update card (`updateCard`) | Yes | — | — |
| List cards (`listCards`) | Yes | — | — |
| Delete card (`deleteCard`) | Yes | — | — |
| Verify card (`verifyCard`) | Yes | — | — |
| Campaign query (`queryCampaigns`) | Yes | — | — |
| Points query (`queryPoints`) | Yes | — | — |
| Pay with points (`payWithPoints`) | Yes | — | — |
| Agriculture sale (`agricultureSale`) | Yes | — | — |
| Agriculture flex sale (`agricultureFlexSale`) | Yes | — | — |
| Agriculture limit (`agricultureLimit`) | Yes | — | — |
| Agriculture plan (`agriculturePlan`) | Yes | — | — |
| Agriculture flex refund (`agricultureFlexRefund`) | Yes | — | — |
| Create recurring (`createRecurring`) | Yes | Yes | Yes |
| Query recurring (`queryRecurring`) | Yes | — | — |
| Update recurring (`updateRecurring`) | Yes | — | — |
| Settlement (`settlement`) | Yes | — | — |
| Settlement detail (`settlementDetail`) | Yes | — | — |
| Open batch (`openBatch`) | Yes | — | — |

## Payment Service Providers

| Operation | iyzico | PayTR | Param | Tosla | Sipay | Moka | Paratika | Paycell |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Sale (`pay`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| 3D Secure form (`createThreeDForm`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| 3D Secure verify (`verify`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| Hosted payment form (`createPaymentForm`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | — |
| Hosted payment verify (`verifyPaymentForm`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | — |
| Pre-auth (`preAuth`) | Yes | — | Yes | Yes | Yes | Yes | Yes | Yes |
| Capture (`capture`) | Yes | — | Yes | Yes | Yes | Yes | Yes | Yes |
| Cancel (`cancel`) | Yes | — | Yes | Yes | Yes | Yes | Yes | Yes |
| Refund (`refund`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| Partial refund (`partialRefund`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| Reversal (`reversal`) | Yes | — | — | — | — | — | — | — |
| Query (`query`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| Detailed query (`queryDetailed`) | Yes | Yes | — | Yes | — | Yes | Yes | — |
| BIN query (`queryBin`) | Yes | Yes | Yes | — | — | Yes | Yes | — |
| Installment query (`queryInstallments`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | — |
| Installment sale (`vftPay`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | — |
| Create customer (`createCustomer`) | Yes | — | Yes | — | — | — | — | Yes |
| Update customer (`updateCustomer`) | Yes | — | Yes | — | — | — | — | Yes |
| Tokenize (`tokenize`) | Yes | — | Yes | — | — | — | — | Yes |
| Update card (`updateCard`) | — | — | — | — | — | — | — | Yes |
| List cards (`listCards`) | Yes | Yes | Yes | — | — | — | — | — |
| Delete card (`deleteCard`) | Yes | Yes | Yes | — | — | — | — | — |
| Create recurring (`createRecurring`) | Yes | — | — | — | — | — | — | — |
| Query recurring (`queryRecurring`) | Yes | — | — | — | — | — | — | — |
| Update recurring (`updateRecurring`) | Yes | — | — | — | — | — | — | — |
| Settlement (`settlement`) | Yes | — | — | — | — | — | — | — |
| Settlement detail (`settlementDetail`) | Yes | — | — | — | — | — | — | — |
| Open batch (`openBatch`) | Yes | — | — | — | — | — | — | — |
| Webhook signature verification (`verifyWebhook`) | Yes | — | — | — | — | — | — | — |
| Webhook acknowledgement (`webhookAcknowledgement`) | — | Yes | — | — | — | Yes | — | — |
| Pay with iyzico form (`createPayWithIyzicoForm`) | Yes | — | — | — | — | — | — | — |
| Initialize BKM (`initializeBkm`) | Yes | — | — | — | — | — | — | — |
| Retrieve BKM (`retrieveBkm`) | Yes | — | — | — | — | — | — | — |
| Add blacklisted card (`addBlacklistedCard`) | Yes | — | — | — | — | — | — | — |
| Retrieve blacklisted card (`retrieveBlacklistedCard`) | Yes | — | — | — | — | — | — | — |
| Remove blacklisted card (`removeBlacklistedCard`) | Yes | — | — | — | — | — | — | — |
| Loyalty inquiry (`inquireLoyalty`) | Yes | — | — | — | — | — | — | — |
| 3D pre-auth form (`createThreeDPreAuthForm`) | Yes | — | — | — | — | — | — | — |
| Create sub-merchant (`createSubMerchant`) | Yes | — | — | — | — | — | — | — |
| Update sub-merchant (`updateSubMerchant`) | Yes | — | — | — | — | — | — | — |
| Retrieve sub-merchant (`retrieveSubMerchant`) | Yes | — | — | — | — | — | — | — |
| Approve marketplace item (`approveItem`) | Yes | — | — | — | — | — | — | — |
| Disapprove marketplace item (`disapproveItem`) | Yes | — | — | — | — | — | — | — |
| Update payment item (`updatePaymentItem`) | Yes | — | — | — | — | — | — | — |
| Create link (`createLink`) | Yes | Yes | — | — | — | — | — | — |
| Create fast iyzico Link (`createFastLink`) | Yes | — | — | — | — | — | — | — |
| Update iyzico Link (`updateLink`) | Yes | — | — | — | — | — | — | — |
| Update iyzico Link status (`updateLinkStatus`) | Yes | — | — | — | — | — | — | — |
| Search iyzico Links (`searchLinks`) | Yes | — | — | — | — | — | — | — |
| Retrieve iyzico Link (`retrieveLink`) | Yes | — | — | — | — | — | — | — |
| Delete link (`deleteLink`) | Yes | Yes | — | — | — | — | — | — |
| Reporting scroll (`reportingScroll`) | Yes | — | — | — | — | — | — | — |
| Daily transaction report (`reportingTransactions`) | Yes | — | — | — | — | — | — | — |
| Payment detail report (`reportingPayment`) | Yes | — | — | — | — | — | — | — |
| Completed payouts report (`payoutCompleted`) | Yes | — | — | — | — | — | — | — |
| Bounced payments report (`bouncedPayments`) | Yes | — | — | — | — | — | — | — |
| Subscription API request (`subscriptionRequest`) | Yes | — | — | — | — | — | — | — |
| PayPos / SoftPOS operation (`payPos`) | Yes | — | — | — | — | — | — | — |
| EFT iFrame form (`createEftPaymentForm`) | — | Yes | — | — | — | — | — | — |
| BKM Express form (`createBkmForm`) | — | Yes | — | — | — | — | — | — |
| Stored-card 3D form (`createStoredCardThreeDForm`) | — | Yes | — | — | — | — | — | — |
| Installment rates (`installmentRates`) | — | Yes | Yes | — | — | — | — | — |
| Send link SMS (`sendLinkSms`) | — | Yes | — | — | — | — | — | — |
| Send link email (`sendLinkEmail`) | — | Yes | — | — | — | — | — | — |
| Verify link callback (`verifyLinkCallback`) | — | Yes | — | — | — | — | — | — |
| Transaction history (`transactionHistory`) | — | Yes | Yes | — | — | — | — | — |
| Platform transfer (`platformTransfer`) | — | Yes | — | — | — | — | — | — |
| Returned transfers (`returnedTransfers`) | — | Yes | — | — | — | — | — | — |
| Send returned payment from account (`sendReturnedFromAccount`) | — | Yes | — | — | — | — | — | — |
| Company POS rates (`companyRates`) | — | — | Yes | — | — | — | — | — |
| Update special rates (`updateSpecialRates`) | — | — | Yes | — | — | — | — | — |
| Legacy sale (`payLegacy`) | — | — | Yes | — | — | — | — | — |
| Pos_Odeme sale (`payPosOdeme`) | — | — | Yes | — | — | — | — | — |
| WNS sale (`payWns`) | — | — | Yes | — | — | — | — | — |
| Query by receipt (`queryByReceipt`) | — | — | Yes | — | — | — | — | — |
| Cancel by receipt (`cancelByReceipt`) | — | — | Yes | — | — | — | — | — |
| Partial refund by receipt (`refundByReceipt`) | — | — | Yes | — | — | — | — | — |
| Email receipt (`sendReceipt`) | — | — | Yes | — | — | — | — | — |
| ETS check (`etsKontrol`) | — | — | Yes | — | — | — | — | — |
| Shared payment ETS form (`createSharedPaymentForm`) | — | — | Yes | — | — | — | — | — |
| Shared payment list (`sharedPaymentList`) | — | — | Yes | — | — | — | — | — |
| Host receipt (`sendHostReceipt`) | — | — | Yes | — | — | — | — | — |
| Instruction preview (`instructionPreview`) | — | — | Yes | — | — | — | — | — |
| Save instruction (`instructionSave`) | — | — | Yes | — | — | — | — | — |
| Instruction list (`instructionList`) | — | — | Yes | — | — | — | — | — |
| Instruction detail (`instructionDetail`) | — | — | Yes | — | — | — | — | — |
| Activate instruction (`instructionActivate`) | — | — | Yes | — | — | — | — | — |
| Deactivate instruction (`instructionDeactivate`) | — | — | Yes | — | — | — | — | — |
| Encrypt instruction card (`encryptInstructionCard`) | — | — | Yes | — | — | — | — | — |
| Health check (`healthCheck`) | Yes | — | — | — | — | — | — | — |

## Meal Cards

| Operation | Setcard | Multinet | TokenFlex | Metropol | Pluxee | Ticket |
| --- | --- | --- | --- | --- | --- | --- |
| Sale (`pay`) | Yes | Yes | Yes | Yes | Yes | Yes |
| Hosted payment form (`createPaymentForm`) | Yes | Yes | — | — | — | Yes |
| Hosted payment verify (`verifyPaymentForm`) | Yes | Yes | — | — | — | Yes |
| Capture (`capture`) | — | — | Yes | — | — | — |
| Cancel (`cancel`) | — | — | Yes | Yes | — | — |
| Refund (`refund`) | Yes | Yes | Yes | Yes | Yes | — |
| Partial refund (`partialRefund`) | Yes | Yes | Yes | Yes | Yes | — |
| Reversal (`reversal`) | Yes | Yes | — | — | Yes | — |
| Query (`query`) | Yes | Yes | Yes | Yes | — | Yes |
| Detailed query (`queryDetailed`) | Yes | — | — | — | — | — |
| Settlement (`settlement`) | — | — | Yes | — | — | — |
| Settlement detail (`settlementDetail`) | — | — | Yes | — | — | — |
| Open batch (`openBatch`) | — | — | Yes | — | — | — |
| Verify OTP (`verifyOtp`) | — | — | Yes | Yes | — | — |
| Resend OTP (`resendOtp`) | — | — | Yes | Yes | — | — |
| End of day (`eod`) | — | — | Yes | — | — | — |
| Batch summary (`batchSummary`) | — | — | Yes | — | — | — |
| Batch transactions (`batchTransactions`) | — | — | Yes | — | — | — |
| Transactions by date (`transactionsByDate`) | — | — | Yes | — | — | — |
| Transactions by date range (`allTransactionsByDateRange`) | — | — | Yes | — | — | — |
| Non-application transactions (`nonApplicationTransactions`) | — | — | Yes | — | — | — |
| Health check (`healthCheck`) | — | — | Yes | — | — | — |
| Usable wallets (`usableWallets`) | — | — | — | Yes | — | — |

Provider-specific methods that exist only on `PaymentClient` service interfaces are included when at least one provider in the table supports them. See the provider documents for request fields.
