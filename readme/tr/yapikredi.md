[English](../en/yapikredi.md) | Türkçe

# Yapı Kredi PosNet

## Genel bakış

Yapı Kredi PosNet XML sanal POS’udur. SDK adı `yapikredi`. Ortak `PosNetGateway` sınıfını kullanır. Albaraka Türk PosNet V1 JSON için [`albaraka.md`](albaraka.md).

Varsayılan model 3D’dir. `createThreeDForm()` kart ister; kart yoksa `createPaymentForm()` ortak ödeme sayfasını açar. Non3D de desteklenir.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/yapikredi.php`](../../example/yapikredi.php).

## Gateway ID

`yapikredi`; `PaymentClient::yapikredi()` veya `PaymentClient::make('yapikredi')`.

## Altyapı

PosNet

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`merchant_id`, `terminal_id`, `posnet_id`, `enc_key`, `test_mode`, `timeout`, `lang`, `success_url` / `error_url`, isteğe bağlı `api_base_url` / `gateway_3d_url`, `allow_non_secure`, `payment_model`.

`secret_key` `enc_key` takma adıdır. `PaymentClient::yapikredi()` veya `make('yapikredi')` kullanılır.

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
| Detaylı sorgu (`queryDetailed`) | — |
| BIN sorgu (`queryBin`) | — |
| Taksit sorgu (`queryInstallments`) | — |
| Taksitli satış (`vftPay`) | — |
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

- Tutar SDK’da minor unit’tir ve PosNet’e kuruş gider: `14990`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. Bankaya `TL`, `US`, `EU`, `GB`, `JP` gider. `TL`, `TRY` sayılır.
- Sipariş no 20 haneye, sorgu / iptal / iade için 3D işlemlerde `TDSC` önekiyle 24 haneye tamamlanır. Tire gibi karakterler ayıklanır.
- 3D form `oosRequestData` ile şifrelenir. Kart yoksa `posnetData2` boş kalır ve ortak ödeme sayfası açılır.
- Callback `MerchantPacket`, `BankPacket`, `Sign` taşır. `verify()` `oosResolveMerchantData` MAC’ini doğrular; `mdStatus=1` ise `oosTranData` ile finansallaştırır ve `agreement` ile teyit eder.
- Non3D satış `allow_non_secure` ister. Kart son kullanma `YYAA` gider.
- İptal `reverse`, iade `return`, sorgu `agreement`, capture `capt` kullanır. İptal, iade ve capture önce sorgudan `hostLogKey` alır.
- MAC SHA-256 + Base64’tür; `enc_key` forma ve XML’e konmaz.

## 3D Secure / ortak ödeme

`createThreeDForm()` / `verify()` desteklenir. `createPaymentForm()` / `verifyPaymentForm()` desteklenir.

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

`refund()` desteklenir. `partialRefund()` desteklenir. `cancel()` desteklenir. 

## İşlem sorgulama

`query()` desteklenir.

## Desteklenen para birimleri

TRY, USD, EUR, GBP, JPY (`PosNetCurrency`). Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

| Ortam | XML API | 3D |
|-------|---------|----|
| Test | `https://setmpos.ykb.com/PosnetWebService/XML` | `https://setmpos.ykb.com/3DSWebService/YKBPaymentService` |
| Canlı | `https://posnet.yapikredi.com.tr/PosnetWebService/XML` | `https://posnet.yapikredi.com.tr/3DSWebService/YKBPaymentService` |

`test_mode` açıkken istekler Yapı Kredi’nin test ortamına gider, para çekilmez. Banka statik IP ister.

| Alan | Değer |
|------|--------|
| Üye iş yeri (`merchant_id`) | `6706598320` |
| Terminal (`terminal_id`) | `67005551` |
| PosNet no (`posnet_id`) | `9644` |
| Enc key (`enc_key`) | `10,10,10,10,10,10,10,10` |
| Örnek kart | `5400 6375 0000 5263`, son kullanma `12/30`, CVV `111` |

## PHP örnekleri

[`example/yapikredi.php`](../../example/yapikredi.php)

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
