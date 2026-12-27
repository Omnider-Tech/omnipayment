[English](../en/moka.md) | Türkçe

# Moka

## Genel bakış

Moka United banka sanal POS’u değildir; harici ödeme kuruluşudur. SDK adı `moka`. Banka tablosuna dahil edilmez.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/moka.php`](../../example/moka.php).

## Gateway ID

`moka`; `PaymentClient::moka()` veya `PaymentClient::make('moka')`.

## Altyapı

Independent

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`dealer_code`, `username`, `password`, `test_mode`, `timeout`, `success_url`, `error_url`. İsteğe bağlı: `allow_non_secure`, `client_ip`, `software`, `api_base_url`, `webpos_base_url`.

`dealerCode` ve `merchant_id`, `dealer_code` yerine kullanılabilir.

## Kimlik doğrulama

Kimlik doğrulama, Konfigürasyon bölümündeki sağlayıcı alanlarıyla yapılır. Mevcut gateway uygulaması buna uyuyorsa secret değerler ortak ödeme formuna konmaz.

## Desteklenen işlemler

| İşlem | Destek |
| --- | --- |
| Satış (`pay`) | Evet |
| 3D Secure formu (`createThreeDForm`) | Evet |
| 3D Secure doğrulama (`verify`) | Evet |
| Ortak ödeme formu (`createPaymentForm`) | Evet |
| Ortak ödeme doğrulama (`verifyPaymentForm`) | Evet |
| Ön provizyon (`preAuth`) | Evet |
| Capture (`capture`) | Evet |
| İptal (`cancel`) | Evet |
| İade (`refund`) | Evet |
| Kısmi iade (`partialRefund`) | Evet |
| Teknik iptal (`reversal`) | — |
| Sorgu (`query`) | Evet |
| Detaylı sorgu (`queryDetailed`) | Evet |
| BIN sorgu (`queryBin`) | Evet |
| Taksit sorgu (`queryInstallments`) | Evet |
| Taksitli satış (`vftPay`) | Evet |
| Müşteri oluşturma (`createCustomer`) | — |
| Müşteri güncelleme (`updateCustomer`) | — |
| Kart saklama (`tokenize`) | — |
| Kart güncelleme (`updateCard`) | — |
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
| Webhook `OK` cevabı (`webhookAcknowledgement`) | Evet |

Tam liste için [uyumluluk matrisi](compatibility.md).

## Ödeme akışı

- Tutar SDK’da minor unit’tir: `2750` = 27.50 TL. Moka’ya ondalık tutar gider.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`. Verilmezse `TRY` gider. `TL`, `TRY` sayılır. Moka’ya `TL` gider.
- CheckKey: `DealerCode + "MK" + Username + "PD" + Password` SHA-256 hex.
- `order.id` `OtherTrxCode` olur. Aynı kod ikinci kez kullanılmamalıdır.
- `ClientIP` zorunludur; istek `clientIp` veya config `client_ip` ile verilir.
- `pay()` kart yoksa ortak ödeme sayfası üretir. Kart varsa ve `allow_non_secure` açıksa `DoDirectPayment` çağrılır. Aksi halde 3D `DoDirectPaymentThreeD` kullanılır.
- `createThreeDForm()` kartı sunucudan Moka’ya gönderir; dönen `Url` adresine yönlendirilir. `CodeForHash` saklanmalıdır.
- `verify()` callback `hashValue` değerini doğrular. `SHA256(CodeForHash + "T")` başarı, `SHA256(CodeForHash + "F")` başarısızlıktır. `CodeForHash` büyük harf olmalıdır. `verifyEnrollmentRequestId` bu değerdir.
- `createPaymentForm()` `CreateWebPosRequest` ile ortak ödeme sayfası açar. Kart Moka sayfasında alınır.
- `verifyPaymentForm()` callback hash’ini doğrular, ardından `GetDealerPaymentTrxDetailList` okur.
- `query()` `OtherTrxCode` veya `PaymentId` ile detay listesi okur. `PaymentStatus=2` ve `TrxStatus=1` tahsilattır.
- İptal `DoVoid`, iade `DoCreateRefundRequest`, ön provizyon `IsPreAuth=1`, kapama `DoCapture` kullanır. İptal, iade ve kapama `trxCode` / `VirtualPosOrderId` veya `OtherTrxCode` ister.
- `queryInstallments()` `DoCalcPaymentAmount` okur. BIN kartın ilk 8 hanesidir.
- `queryBin()` `GetBankCardInformation` okur. İstek `BankCardInformationRequest` içindedir; BIN ilk 8 hanedir.
- `queryDetailed()` aynı detay listesini okur. `TrxType=4` ve `TrxStatus=1` iade, `TrxType=3` ve `TrxStatus=1` iptaldir.
- Bildirim URL’si düz metin `OK` bekler. `webhookAcknowledgement()` bu cevabı üretir.

## 3D Secure / ortak ödeme

`createThreeDForm()` / `verify()` desteklenir. `createPaymentForm()` / `verifyPaymentForm()` desteklenir.

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

`refund()` desteklenir. `partialRefund()` desteklenir. `cancel()` desteklenir. 

## İşlem sorgulama

`query()` desteklenir. `queryDetailed()` de desteklenir.

## Desteklenen para birimleri

TRY, USD, EUR, GBP (`MokaCurrency`). Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

| Ortam | API | Ortak ödeme |
|-------|-----|-------------|
| Test | `https://service.refmokaunited.com` | `https://clientwebpos.refmokaunited.com` |
| Canlı | `https://service.mokaunited.com` | `https://clientwebpos.mokaunited.com` |

| İşlem | Yol |
|-------|-----|
| Non3D satış | `POST /PaymentDealer/DoDirectPayment` |
| 3D satış | `POST /PaymentDealer/DoDirectPaymentThreeD` |
| Ortak ödeme | `POST /Api/WebPos/CreateWebPosRequest` |
| Sorgu | `POST /PaymentDealer/GetDealerPaymentTrxDetailList` |
| İptal | `POST /PaymentDealer/DoVoid` |
| İade | `POST /PaymentDealer/DoCreateRefundRequest` |
| Kapama | `POST /PaymentDealer/DoCapture` |
| Taksit | `POST /PaymentDealer/DoCalcPaymentAmount` |
| BIN | `POST /PaymentDealer/GetBankCardInformation` |

Sunucu IP’si Moka tarafında tanımlı olmalıdır.

`test_mode` açıkken istekler Moka test ortamına gider. Test kartları Moka dokümanındadır: Akbank Mastercard `5127541122223332`, SKT `12/2030`, CVC `000`.

## PHP örnekleri

[`example/moka.php`](../../example/moka.php)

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
