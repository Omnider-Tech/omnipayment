[English](../en/paycell.md) | Türkçe

# Paycell

## Genel bakış

Paycell banka sanal POS’u değildir; Turkcell ödeme kuruluşudur. SDK adı `paycell`. Banka tablosuna dahil edilmez.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/paycell.php`](../../example/paycell.php).

## Gateway ID

`paycell`; `PaymentClient::paycell()` veya `PaymentClient::make('paycell')`.

## Altyapı

Independent

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`application_name`, `application_pwd`, `secure_code`, `merchant_code`, `msisdn`, `test_mode`, `timeout`, `success_url`, `error_url`. İsteğe bağlı: `allow_non_secure`, `client_ip`, `reference_prefix`, `api_base_url`, `token_base_url`, `gateway_3d_url`.

`username` `application_name`, `password` `application_pwd`, `secret_key` `secure_code`, `merchant_id` `merchant_code`, `phone` `msisdn` yerine kullanılabilir. `PaymentClient::paycell()` veya `make('paycell')` kullanılır.

## Kimlik doğrulama

Kimlik doğrulama, Konfigürasyon bölümündeki sağlayıcı alanlarıyla yapılır. Mevcut gateway uygulaması buna uyuyorsa secret değerler ortak ödeme formuna konmaz.

## Desteklenen işlemler

| İşlem | Destek |
| --- | --- |
| Satış (`pay`) | Evet |
| 3D Secure formu (`createThreeDForm`) | Evet |
| 3D Secure doğrulama (`verify`) | Evet |
| Ortak ödeme formu (`createPaymentForm`) | — |
| Ortak ödeme doğrulama (`verifyPaymentForm`) | — |
| Ön provizyon (`preAuth`) | Evet |
| Capture (`capture`) | Evet |
| İptal (`cancel`) | Evet |
| İade (`refund`) | Evet |
| Kısmi iade (`partialRefund`) | Evet |
| Teknik iptal (`reversal`) | — |
| Sorgu (`query`) | Evet |
| Detaylı sorgu (`queryDetailed`) | — |
| BIN sorgu (`queryBin`) | — |
| Taksit sorgu (`queryInstallments`) | — |
| Taksitli satış (`vftPay`) | — |
| Müşteri oluşturma (`createCustomer`) | Evet |
| Müşteri güncelleme (`updateCustomer`) | Evet |
| Kart saklama (`tokenize`) | Evet |
| Kart güncelleme (`updateCard`) | Evet |
| Kart listeleme (`listCards`) | — |
| Kart silme (`deleteCard`) | — |
| Kart doğrulama (`verifyCard`) | — |
| Kampanya sorgu (`queryCampaigns`) | — |
| Puan sorgu (`queryPoints`) | — |
| Puan ile satış (`payWithPoints`) | — |
| Tarım kart satışı (`agricultureSale`) | — |
| Tekrarlayan ödeme (`createRecurring`) | — |
| Tekrarlayan ödeme sorgu (`queryRecurring`) | — |
| Tekrarlayan ödeme güncelleme (`updateRecurring`) | — |
| Mutabakat (`settlement`) | — |
| OTP doğrulama (`verifyOtp`) | — |
| OTP yeniden gönderme (`resendOtp`) | — |
| Webhook imza doğrulama (`verifyWebhook`) | — |
| Webhook `OK` cevabı (`webhookAcknowledgement`) | — |

Tam liste için [uyumluluk matrisi](compatibility.md).

## Ödeme akışı

- Tutar SDK’da minor unit’tir ve Paycell’e kuruş string gider: `14990`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`. Verilmezse `TRY` gider. `TL` ve `99`, `TRY` sayılır.
- `order.id` 20 haneli `referenceNumber` olur. Tire ve benzeri karakterler atılır.
- `msisdn` zorunludur. `90` veya baştaki `0` atılır.
- Kart önce `getCardTokenSecure` ile tokenlanır. PAN ve CVV token isteğinde gider; sonraki provizyonda `cardToken` kullanılır.
- `pay()` kart ister. `allow_non_secure` açıksa token sonrası `provisionAll` `SALE` çağrılır. Aksi halde 3D kullanılır.
- `createThreeDForm()` token alır, `getThreeDSession` çağırır ve `threeDSecure` formunu üretir. `threeDSessionId` `verifyEnrollmentRequestId`, `cardToken` `md` alanındadır. İkisi de saklanmalıdır.
- `verify()` `getThreeDSessionResult` okur. `mdStatus=1` ise `provisionAll` tamamlanır ve `inquireAll` ile teyit edilir. Payload `cardToken`, `orderId` ve `threeDSessionId` içermelidir.
- Ön provizyon 3D oturumunda `transactionType=PREAUTH` gider. Kapama `POSTAUTH` kullanır.
- İptal `reverse`, iade `refundAll`, sorgu `inquireAll` kullanır. İptal ve tutarsız iade önce sorgudan tutar okur.
- `tokenize()` `getCardTokenSecure` çağırır. `createCustomer()` ve `updateCustomer()` yerel `msisdn` kaydıdır.
- Hash iki aşamalıdır: `SHA256(applicationPwd + applicationName)` Base64, ardından `SHA256(applicationName + transactionId + transactionDateTime + secureCode + UPPER(securityData))` Base64. Değerler büyük harfe çevrilir.
- `successUrl` HTTPS olmalıdır.

## 3D Secure / ortak ödeme

`createThreeDForm()` / `verify()` desteklenir. 

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

`refund()` desteklenir. `partialRefund()` desteklenir. `cancel()` desteklenir. 

## İşlem sorgulama

`query()` desteklenir.

## Desteklenen para birimleri

TRY, USD, EUR, GBP (`PaycellCurrency`). Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

| Ortam | Token / 3D | Provizyon |
|-------|------------|-----------|
| Test | `https://omccstb.turkcell.com.tr/paymentmanagement/rest` | `https://tpay-test.turkcell.com.tr/tpay/provision/services/restful/getCardToken` |
| Canlı | `https://epayment.turkcell.com.tr/paymentmanagement/rest` | `https://tpay.turkcell.com.tr/tpay/provision/services/restful/getCardToken` |

| İşlem | Yol |
|-------|-----|
| Kart token | `POST /paymentmanagement/rest/getCardTokenSecure` |
| 3D oturum | `POST .../getThreeDSession/` |
| 3D form | `POST /paymentmanagement/rest/threeDSecure` |
| 3D sonuç | `POST .../getThreeDSessionResult/` |
| Satış / ön provizyon / kapama | `POST .../provisionAll/` |
| Sorgu | `POST .../inquireAll/` |
| İptal | `POST .../reverse/` |
| İade | `POST .../refundAll/` |

Başarı kodu `responseCode=0`’dır. `transactionId` 20, `transactionDateTime` 17 karakterdir (`YmdHis` + milisaniye).

`test_mode` açıkken istekler Paycell test ortamına gider. Yayınlanmış test değerleri: `PAYCELLTEST` / `PaycellTestPassword` / `PAYCELL12345` / merchant `9998`. Örnek test kartı `5578293000121055`, SKT `11/40`, CVV `238`.

## PHP örnekleri

[`example/paycell.php`](../../example/paycell.php)

## Test ve doğrulama durumu

| Durum | Değer |
| --- | --- |
| Implemented | Yes |
| Mock Tested | Yes |
| Sandbox Verified | Not Verified |
| Production Verified | Not Verified |

Mock HTTP testleri sandbox veya production doğrulaması anlamına gelmez.

## Resmi API dokümantasyonu

Bu depoda bu sağlayıcı için doğrulanmış resmi dokümantasyon URL’si kayıtlı değildir. Sağlayıcının kendi üye iş yeri dokümanını kullanın. Yukarıdaki uç adresleri mevcut gateway yapılandırması ve önceki sağlayıcı notlarından alınmıştır.

## Bilinen sınırlamalar

- Yetenek desteği yukarıdaki tabloyla sınırlıdır.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Not Verified’dır.
