[English](../en/tosla.md) | Türkçe

# Tosla

## Genel bakış

Tosla (eski AKÖde) banka sanal POS’u değildir; harici ödeme kuruluşudur. SDK adı `tosla`. Banka tablosuna dahil edilmez.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/tosla.php`](../../example/tosla.php).

## Gateway ID

`tosla`; `PaymentClient::tosla()` veya `PaymentClient::make('tosla')`.

## Altyapı

Independent

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`merchant_id` (`clientId`), `username` (`apiUser`), `password` (`apiPass`), `test_mode`, `timeout`, `success_url` (`pay()` için gerekli), isteğe bağlı `error_url`, `api_base_url`, `allow_non_secure`.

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
| BIN sorgu (`queryBin`) | — |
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
| Webhook `OK` cevabı (`webhookAcknowledgement`) | — |

Tam liste için [uyumluluk matrisi](compatibility.md).

## Ödeme akışı

- Tutar SDK’da minor unit’tir ve Tosla’ya kuruş gider: `14990`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`. Verilmezse `TRY` gider. `TL`, `TRY` sayılır. Tosla’ya ISO sayısal kod gider: TRY `949`.
- Taksit `1` tek çekimdir ve Tosla’ya `0` gider. `2`–`12` taksit sayısıdır.
- `pay()` kart yoksa `threeDPayment` oturumu açar ve ortak ödeme sayfasına yönlendirir. Kart varsa Non3D `Payment` çağrılır; bunun için `allow_non_secure` gerekir.
- 3D için `createThreeDForm()` oturum açar ve kartı `ProcessCardForm` adresine POST eder. Tahsilat callback’te tamamlanır; ikinci provizyon yoktur.
- `verify()` callback `Hash` değerini doğrular. Hash, `HashParameters` alanlarının `apiPass` ile SHA-512 + Base64 özetidir. Başarı `MdStatus=1` ve `BankResponseCode=00` ister.
- `verifyPaymentForm()` aynı callback’i doğrular, ardından `inquiry` yapar.
- Aynı `order.id` ikinci kez kullanılmamalıdır.
- İptal `void`, iade `refund`, sorgu `inquiry`, ön provizyon `threeDPreAuth`, kapama `postAuth` kullanır.
- Taksit `queryInstallments()` `GetInstallmentOptions` okur. Tutar kuruş gider; seçilen taksitin `Amount` değeri `vftAmount` olur.
- Sipariş hareket dökümü `queryDetailed()` `history` okur.

İstek hash: SHA-512 + Base64(`apiPass + clientId + apiUser + rnd + timeSpan`). `timeSpan` `YmdHis` biçimindedir.

## 3D Secure / ortak ödeme

`createThreeDForm()` / `verify()` desteklenir. `createPaymentForm()` / `verifyPaymentForm()` desteklenir.

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

`refund()` desteklenir. `partialRefund()` desteklenir. `cancel()` desteklenir. 

## İşlem sorgulama

`query()` desteklenir. `queryDetailed()` de desteklenir.

## Desteklenen para birimleri

TRY, USD, EUR, GBP, JPY, RUB (`ToslaCurrency`). Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

| Ortam | API |
|-------|-----|
| Test | `https://prepentegrasyon.tosla.com/api/Payment` |
| Canlı | `https://entegrasyon.tosla.com/api/Payment` |

3D kart formu `{api}/ProcessCardForm`, ortak ödeme `{api}/threeDSecure/{ThreeDSessionId}` adresine gider.

`test_mode` açıkken istekler Tosla test ortamına gider, para çekilmez. Kimlik bilgileri Tosla panelinden alınır.

## PHP örnekleri

[`example/tosla.php`](../../example/tosla.php)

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
