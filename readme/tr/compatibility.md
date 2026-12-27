[English](../en/compatibility.md) | Türkçe

# Uyumluluk Matrisi

Bu matris mevcut gateway sınıfları, yetenek interface’leri ve metot düzeyindeki kısıtlardan üretilmiştir. `Evet`, public `PaymentClient` metodunun o sağlayıcıda kullanılabildiğini gösterir. `—` işlemin desteklenmediğini gösterir.

`finansbank_nestpay` ve `finansbank_payfor` alias’ları `qnb_nestpay` ve `qnb_payfor` ile aynı gateway’dir.

Webhook imza doğrulama ile webhook acknowledgement ayrı satırlardır.

Bu matris işlem desteğini kaydeder. Mock, sandbox ve production kanıtı dahil doğrulama durumu [sağlayıcı doğrulama matrisi](provider-verification.md) belgesindedir.

Ziraat PayFlex ve İş Bankası PayFlex `SupportsRecurring` uygular; ancak `queryRecurring()` ve `updateRecurring()` yalnızca VakıfBank içindir ve bu bankalarda exception fırlatır.

Vakıf Katılım `createCustomer()`, `updateCustomer()` ve `updateCard()` exception fırlatır. iyzico ve Param `updateCard()` exception fırlatır.

Paycell `createCustomer()` ve `updateCustomer()` yerel başarı döner; Paycell müşteriyi `msisdn` ile tanımlar. Param `createCustomer()` ve `updateCustomer()` da yerel başarı döner.

Capture `amount=0`, iyzico, NestPay, Garanti, PosNet, PosNet V1, DenizBank ve PayFor üzerinde tam capture anlamına gelir. PayFlex capture pozitif tutar ister.

## Bankalar / sanal POS

Bağımsız ve aile gateway’leri tabloların okunabilir kalması için ayrılmıştır. VakıfBank, PayFlex tablosunda yer alır.

### Bağımsız entegrasyonlar, PosNet ve PosNet V1

| İşlem | VakıfBank | Akbank | Garanti | DenizBank | Yapı Kredi | Albaraka | Kuveyt | Vakıf Katılım |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Satış (`pay`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| 3D Secure formu (`createThreeDForm`) | Evet | — | Evet | Evet | Evet | Evet | Evet | Evet |
| 3D Secure doğrulama (`verify`) | Evet | — | Evet | Evet | Evet | Evet | Evet | Evet |
| Ortak ödeme formu (`createPaymentForm`) | — | Evet | Evet | Evet | Evet | Evet | — | Evet |
| Ortak ödeme doğrulama (`verifyPaymentForm`) | — | Evet | Evet | Evet | Evet | Evet | — | Evet |
| Ön provizyon (`preAuth`) | Evet | — | Evet | Evet | Evet | Evet | — | Evet |
| Capture (`capture`) | Evet | — | Evet | Evet | Evet | Evet | — | Evet |
| İptal (`cancel`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| İade (`refund`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Kısmi iade (`partialRefund`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Teknik iptal (`reversal`) | Evet | — | — | — | — | — | — | — |
| Sorgu (`query`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Detaylı sorgu (`queryDetailed`) | — | — | Evet | — | — | — | — | Evet |
| BIN sorgu (`queryBin`) | — | — | Evet | — | — | — | — | — |
| Taksit sorgu (`queryInstallments`) | Evet | — | — | — | — | — | — | — |
| Taksitli satış (`vftPay`) | Evet | — | — | — | — | — | — | — |
| Müşteri oluşturma (`createCustomer`) | Evet | — | — | — | — | — | — | — |
| Müşteri güncelleme (`updateCustomer`) | Evet | — | — | — | — | — | — | — |
| Kart saklama (`tokenize`) | Evet | — | — | — | — | — | — | Evet |
| Kart güncelleme (`updateCard`) | Evet | — | — | — | — | — | — | — |
| Kart listeleme (`listCards`) | Evet | — | — | — | — | — | — | Evet |
| Kart silme (`deleteCard`) | Evet | — | — | — | — | — | — | Evet |
| Kart doğrulama (`verifyCard`) | Evet | — | — | — | — | — | — | — |
| Kampanya sorgu (`queryCampaigns`) | Evet | — | — | — | — | — | — | — |
| Puan sorgu (`queryPoints`) | Evet | — | — | — | — | — | — | — |
| Puan ile satış (`payWithPoints`) | Evet | — | — | — | — | — | — | — |
| Tarım kart satışı (`agricultureSale`) | Evet | — | — | — | — | — | — | — |
| Esnek vadeli tarım kart satışı (`agricultureFlexSale`) | Evet | — | — | — | — | — | — | — |
| Tarım kart limit (`agricultureLimit`) | Evet | — | — | — | — | — | — | — |
| Tarım kart vade planı (`agriculturePlan`) | Evet | — | — | — | — | — | — | — |
| Esnek vadeli tarım kart iadesi (`agricultureFlexRefund`) | Evet | — | — | — | — | — | — | — |
| Tekrarlayan ödeme (`createRecurring`) | Evet | — | Evet | — | — | — | — | — |
| Tekrarlayan ödeme sorgu (`queryRecurring`) | Evet | — | Evet | — | — | — | — | — |
| Tekrarlayan ödeme güncelleme (`updateRecurring`) | Evet | — | Evet | — | — | — | — | — |
| Mutabakat (`settlement`) | Evet | — | — | — | — | — | — | — |
| Mutabakat detayı (`settlementDetail`) | Evet | — | — | — | — | — | — | — |
| Açık gün sonu (`openBatch`) | Evet | — | — | — | — | — | — | — |

### NestPay

| İşlem | Akbank NestPay | İş Bank NestPay | Halkbank | Ziraat NestPay | TEB | QNB NestPay | ING | Şekerbank | Anadolubank | Alternatif Bank | Türkiye Finans |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Satış (`pay`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| 3D Secure formu (`createThreeDForm`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| 3D Secure doğrulama (`verify`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Ortak ödeme formu (`createPaymentForm`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Ortak ödeme doğrulama (`verifyPaymentForm`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Ön provizyon (`preAuth`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Capture (`capture`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| İptal (`cancel`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| İade (`refund`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Kısmi iade (`partialRefund`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Sorgu (`query`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Detaylı sorgu (`queryDetailed`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Tekrarlayan ödeme (`createRecurring`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Tekrarlayan ödeme sorgu (`queryRecurring`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Tekrarlayan ödeme güncelleme (`updateRecurring`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |

### PayFor

| İşlem | QNB PayFor | Enpara | Ziraat Katılım |
| --- | --- | --- | --- |
| Satış (`pay`) | Evet | Evet | Evet |
| 3D Secure formu (`createThreeDForm`) | Evet | Evet | Evet |
| 3D Secure doğrulama (`verify`) | Evet | Evet | Evet |
| Ortak ödeme formu (`createPaymentForm`) | Evet | Evet | Evet |
| Ortak ödeme doğrulama (`verifyPaymentForm`) | Evet | Evet | Evet |
| Ön provizyon (`preAuth`) | Evet | Evet | Evet |
| Capture (`capture`) | Evet | Evet | Evet |
| İptal (`cancel`) | Evet | Evet | Evet |
| İade (`refund`) | Evet | Evet | Evet |
| Kısmi iade (`partialRefund`) | Evet | Evet | Evet |
| Sorgu (`query`) | Evet | Evet | Evet |
| Detaylı sorgu (`queryDetailed`) | Evet | Evet | Evet |

### PayFlex

| İşlem | VakıfBank | Ziraat PayFlex | İş Bank PayFlex |
| --- | --- | --- | --- |
| Satış (`pay`) | Evet | Evet | Evet |
| 3D Secure formu (`createThreeDForm`) | Evet | Evet | Evet |
| 3D Secure doğrulama (`verify`) | Evet | Evet | Evet |
| Ön provizyon (`preAuth`) | Evet | Evet | Evet |
| Capture (`capture`) | Evet | Evet | Evet |
| İptal (`cancel`) | Evet | Evet | Evet |
| İade (`refund`) | Evet | Evet | Evet |
| Kısmi iade (`partialRefund`) | Evet | Evet | Evet |
| Teknik iptal (`reversal`) | Evet | Evet | Evet |
| Sorgu (`query`) | Evet | Evet | Evet |
| Taksit sorgu (`queryInstallments`) | Evet | — | — |
| Taksitli satış (`vftPay`) | Evet | — | — |
| Müşteri oluşturma (`createCustomer`) | Evet | — | — |
| Müşteri güncelleme (`updateCustomer`) | Evet | — | — |
| Kart saklama (`tokenize`) | Evet | — | — |
| Kart güncelleme (`updateCard`) | Evet | — | — |
| Kart listeleme (`listCards`) | Evet | — | — |
| Kart silme (`deleteCard`) | Evet | — | — |
| Kart doğrulama (`verifyCard`) | Evet | — | — |
| Kampanya sorgu (`queryCampaigns`) | Evet | — | — |
| Puan sorgu (`queryPoints`) | Evet | — | — |
| Puan ile satış (`payWithPoints`) | Evet | — | — |
| Tarım kart satışı (`agricultureSale`) | Evet | — | — |
| Esnek vadeli tarım kart satışı (`agricultureFlexSale`) | Evet | — | — |
| Tarım kart limit (`agricultureLimit`) | Evet | — | — |
| Tarım kart vade planı (`agriculturePlan`) | Evet | — | — |
| Esnek vadeli tarım kart iadesi (`agricultureFlexRefund`) | Evet | — | — |
| Tekrarlayan ödeme (`createRecurring`) | Evet | Evet | Evet |
| Tekrarlayan ödeme sorgu (`queryRecurring`) | Evet | — | — |
| Tekrarlayan ödeme güncelleme (`updateRecurring`) | Evet | — | — |
| Mutabakat (`settlement`) | Evet | — | — |
| Mutabakat detayı (`settlementDetail`) | Evet | — | — |
| Açık gün sonu (`openBatch`) | Evet | — | — |

## Ödeme kuruluşları

| İşlem | iyzico | PayTR | Param | Tosla | Sipay | Moka | Paratika | Paycell |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Satış (`pay`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| 3D Secure formu (`createThreeDForm`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| 3D Secure doğrulama (`verify`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Ortak ödeme formu (`createPaymentForm`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | — |
| Ortak ödeme doğrulama (`verifyPaymentForm`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | — |
| Ön provizyon (`preAuth`) | Evet | — | Evet | Evet | Evet | Evet | Evet | Evet |
| Capture (`capture`) | Evet | — | Evet | Evet | Evet | Evet | Evet | Evet |
| İptal (`cancel`) | Evet | — | Evet | Evet | Evet | Evet | Evet | Evet |
| İade (`refund`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Kısmi iade (`partialRefund`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Teknik iptal (`reversal`) | Evet | — | — | — | — | — | — | — |
| Sorgu (`query`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Detaylı sorgu (`queryDetailed`) | Evet | Evet | — | Evet | — | Evet | Evet | — |
| BIN sorgu (`queryBin`) | Evet | Evet | Evet | — | — | Evet | Evet | — |
| Taksit sorgu (`queryInstallments`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | — |
| Taksitli satış (`vftPay`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | — |
| Müşteri oluşturma (`createCustomer`) | Evet | — | Evet | — | — | — | — | Evet |
| Müşteri güncelleme (`updateCustomer`) | Evet | — | Evet | — | — | — | — | Evet |
| Kart saklama (`tokenize`) | Evet | — | Evet | — | — | — | — | Evet |
| Kart güncelleme (`updateCard`) | — | — | — | — | — | — | — | Evet |
| Kart listeleme (`listCards`) | Evet | Evet | Evet | — | — | — | — | — |
| Kart silme (`deleteCard`) | Evet | Evet | Evet | — | — | — | — | — |
| Tekrarlayan ödeme (`createRecurring`) | Evet | — | — | — | — | — | — | — |
| Tekrarlayan ödeme sorgu (`queryRecurring`) | Evet | — | — | — | — | — | — | — |
| Tekrarlayan ödeme güncelleme (`updateRecurring`) | Evet | — | — | — | — | — | — | — |
| Mutabakat (`settlement`) | Evet | — | — | — | — | — | — | — |
| Mutabakat detayı (`settlementDetail`) | Evet | — | — | — | — | — | — | — |
| Açık gün sonu (`openBatch`) | Evet | — | — | — | — | — | — | — |
| Webhook imza doğrulama (`verifyWebhook`) | Evet | — | — | — | — | — | — | — |
| Webhook `OK` cevabı (`webhookAcknowledgement`) | — | Evet | — | — | — | Evet | — | — |
| Pay with iyzico formu (`createPayWithIyzicoForm`) | Evet | — | — | — | — | — | — | — |
| BKM başlatma (`initializeBkm`) | Evet | — | — | — | — | — | — | — |
| BKM sorgulama (`retrieveBkm`) | Evet | — | — | — | — | — | — | — |
| Blacklist kart ekleme (`addBlacklistedCard`) | Evet | — | — | — | — | — | — | — |
| Blacklist kart sorgulama (`retrieveBlacklistedCard`) | Evet | — | — | — | — | — | — | — |
| Blacklist kart kaldırma (`removeBlacklistedCard`) | Evet | — | — | — | — | — | — | — |
| Loyalty sorgulama (`inquireLoyalty`) | Evet | — | — | — | — | — | — | — |
| 3D ön provizyon formu (`createThreeDPreAuthForm`) | Evet | — | — | — | — | — | — | — |
| Alt üye işyeri oluşturma (`createSubMerchant`) | Evet | — | — | — | — | — | — | — |
| Alt üye işyeri güncelleme (`updateSubMerchant`) | Evet | — | — | — | — | — | — | — |
| Alt üye işyeri sorgulama (`retrieveSubMerchant`) | Evet | — | — | — | — | — | — | — |
| Pazaryeri kalem onaylama (`approveItem`) | Evet | — | — | — | — | — | — | — |
| Pazaryeri kalem reddetme (`disapproveItem`) | Evet | — | — | — | — | — | — | — |
| Pazaryeri kalem güncelleme (`updatePaymentItem`) | Evet | — | — | — | — | — | — | — |
| Link oluşturma (`createLink`) | Evet | Evet | — | — | — | — | — | — |
| Hızlı iyzico Link oluşturma (`createFastLink`) | Evet | — | — | — | — | — | — | — |
| iyzico Link güncelleme (`updateLink`) | Evet | — | — | — | — | — | — | — |
| iyzico Link durumu güncelleme (`updateLinkStatus`) | Evet | — | — | — | — | — | — | — |
| iyzico Link arama (`searchLinks`) | Evet | — | — | — | — | — | — | — |
| iyzico Link sorgulama (`retrieveLink`) | Evet | — | — | — | — | — | — | — |
| Link silme (`deleteLink`) | Evet | Evet | — | — | — | — | — | — |
| Kaydırarak işlem raporu (`reportingScroll`) | Evet | — | — | — | — | — | — | — |
| Günlük işlem raporu (`reportingTransactions`) | Evet | — | — | — | — | — | — | — |
| Ödeme detay raporu (`reportingPayment`) | Evet | — | — | — | — | — | — | — |
| Tamamlanan ödemeler raporu (`payoutCompleted`) | Evet | — | — | — | — | — | — | — |
| Geri dönen ödemeler raporu (`bouncedPayments`) | Evet | — | — | — | — | — | — | — |
| Abonelik API isteği (`subscriptionRequest`) | Evet | — | — | — | — | — | — | — |
| PayPos / SoftPOS işlemi (`payPos`) | Evet | — | — | — | — | — | — | — |
| Havale/EFT iFrame formu (`createEftPaymentForm`) | — | Evet | — | — | — | — | — | — |
| BKM Express formu (`createBkmForm`) | — | Evet | — | — | — | — | — | — |
| Kayıtlı kart 3D formu (`createStoredCardThreeDForm`) | — | Evet | — | — | — | — | — | — |
| Taksit oranları (`installmentRates`) | — | Evet | Evet | — | — | — | — | — |
| Link SMS gönderme (`sendLinkSms`) | — | Evet | — | — | — | — | — | — |
| Link e-posta gönderme (`sendLinkEmail`) | — | Evet | — | — | — | — | — | — |
| Link callback doğrulama (`verifyLinkCallback`) | — | Evet | — | — | — | — | — | — |
| İşlem dökümü (`transactionHistory`) | — | Evet | Evet | — | — | — | — | — |
| Platform transfer (`platformTransfer`) | — | Evet | — | — | — | — | — | — |
| Geri dönen transfer listesi (`returnedTransfers`) | — | Evet | — | — | — | — | — | — |
| Geri dönen ödemeyi hesaptan gönderme (`sendReturnedFromAccount`) | — | Evet | — | — | — | — | — | — |
| Firma POS oranları (`companyRates`) | — | — | Evet | — | — | — | — | — |
| Özel oran güncelleme (`updateSpecialRates`) | — | — | Evet | — | — | — | — | — |
| Eski satış (`payLegacy`) | — | — | Evet | — | — | — | — | — |
| Pos_Odeme satışı (`payPosOdeme`) | — | — | Evet | — | — | — | — | — |
| WNS satışı (`payWns`) | — | — | Evet | — | — | — | — | — |
| Dekont sorgulama (`queryByReceipt`) | — | — | Evet | — | — | — | — | — |
| Dekont ile iptal (`cancelByReceipt`) | — | — | Evet | — | — | — | — | — |
| Dekont ile kısmi iade (`refundByReceipt`) | — | — | Evet | — | — | — | — | — |
| Dekont e-posta (`sendReceipt`) | — | — | Evet | — | — | — | — | — |
| ETS kontrol (`etsKontrol`) | — | — | Evet | — | — | — | — | — |
| Ortak ödeme ETS formu (`createSharedPaymentForm`) | — | — | Evet | — | — | — | — | — |
| Ortak ödeme listesi (`sharedPaymentList`) | — | — | Evet | — | — | — | — | — |
| Host dekont (`sendHostReceipt`) | — | — | Evet | — | — | — | — | — |
| Talimat önizleme (`instructionPreview`) | — | — | Evet | — | — | — | — | — |
| Talimat kaydetme (`instructionSave`) | — | — | Evet | — | — | — | — | — |
| Talimat listesi (`instructionList`) | — | — | Evet | — | — | — | — | — |
| Talimat detayı (`instructionDetail`) | — | — | Evet | — | — | — | — | — |
| Talimat aktifleştirme (`instructionActivate`) | — | — | Evet | — | — | — | — | — |
| Talimat pasifleştirme (`instructionDeactivate`) | — | — | Evet | — | — | — | — | — |
| Talimat kart şifreleme (`encryptInstructionCard`) | — | — | Evet | — | — | — | — | — |
| Servis sağlık kontrolü (`healthCheck`) | Evet | — | — | — | — | — | — | — |

## Yemek kartları

| İşlem | Setcard | Multinet | TokenFlex | Metropol | Pluxee | Ticket |
| --- | --- | --- | --- | --- | --- | --- |
| Satış (`pay`) | Evet | Evet | Evet | Evet | Evet | Evet |
| Ortak ödeme formu (`createPaymentForm`) | Evet | Evet | — | — | — | Evet |
| Ortak ödeme doğrulama (`verifyPaymentForm`) | Evet | Evet | — | — | — | Evet |
| Capture (`capture`) | — | — | Evet | — | — | — |
| İptal (`cancel`) | — | — | Evet | Evet | — | — |
| İade (`refund`) | Evet | Evet | Evet | Evet | Evet | — |
| Kısmi iade (`partialRefund`) | Evet | Evet | Evet | Evet | Evet | — |
| Teknik iptal (`reversal`) | Evet | Evet | — | — | Evet | — |
| Sorgu (`query`) | Evet | Evet | Evet | Evet | — | Evet |
| Detaylı sorgu (`queryDetailed`) | Evet | — | — | — | — | — |
| Mutabakat (`settlement`) | — | — | Evet | — | — | — |
| Mutabakat detayı (`settlementDetail`) | — | — | Evet | — | — | — |
| Açık gün sonu (`openBatch`) | — | — | Evet | — | — | — |
| OTP doğrulama (`verifyOtp`) | — | — | Evet | Evet | — | — |
| OTP yeniden gönderme (`resendOtp`) | — | — | Evet | Evet | — | — |
| Gün sonu (`eod`) | — | — | Evet | — | — | — |
| Batch özeti (`batchSummary`) | — | — | Evet | — | — | — |
| Batch işlem listesi (`batchTransactions`) | — | — | Evet | — | — | — |
| Günlük işlem listesi (`transactionsByDate`) | — | — | Evet | — | — | — |
| Tarih aralığı işlem listesi (`allTransactionsByDateRange`) | — | — | Evet | — | — | — |
| Application dışı işlem listesi (`nonApplicationTransactions`) | — | — | Evet | — | — | — |
| Servis sağlık kontrolü (`healthCheck`) | — | — | Evet | — | — | — |
| Kullanılabilir cüzdan listesi (`usableWallets`) | — | — | — | Evet | — | — |

Yalnızca `PaymentClient` servis interface’lerinde bulunan sağlayıcıya özel metotlar, tablodaki en az bir sağlayıcı destekliyorsa eklenir. İstek alanları için sağlayıcı dokümanına bakın.
