[English](../en/albaraka.md) | Türkçe

# Albaraka Türk PosNet V1

## Genel bakış

Albaraka Türk PosNet V1 JSON sanal POS’udur. SDK adı `albaraka`. Ortak `PosNetV1Gateway` sınıfını kullanır. Yapı Kredi PosNet XML için [`yapikredi.md`](yapikredi.md).

Varsayılan model 3D’dir. `createThreeDForm()` kart ister. `createPaymentForm()` `UseOOS=1` ile 3D Host ortak ödeme sayfasını açar. Non3D de desteklenir.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/albaraka.php`](../../example/albaraka.php).

## Gateway ID

`albaraka`; `PaymentClient::albaraka()` veya `PaymentClient::make('albaraka')`.

## Altyapı

PosNet V1

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`merchant_id`, `terminal_id`, `posnet_id`, `enc_key`, `test_mode`, `timeout`, `lang`, `success_url`, isteğe bağlı `api_base_url` / `gateway_3d_url`, `allow_non_secure`, `payment_model`.

`secret_key` `enc_key` takma adıdır. `PaymentClient::albaraka()` veya `make('albaraka')` kullanılır.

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

- Tutar SDK’da minor unit’tir ve PosNet V1’e kuruş gider: `14990`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. Bankaya `TL`, `US`, `EU`, `GB`, `JP` gider. `TL`, `TRY` sayılır.
- Sipariş no 20 haneye, sorgu / iptal / iade için 3D işlemlerde `TDS_` önekiyle 24 haneye tamamlanır.
- 3D form MAC SHA-256 + Base64’tür. Kartlı form `MerchantNo + TerminalNo + CardNo + Cvv + ExpiredDate + Amount + enc_key` kullanır. 3D Host `MerchantNo + TerminalNo + Amount + enc_key` kullanır.
- Callback `Mac` / `MacParams` doğrulanır; `MdStatus=1` ise JSON `Sale` 3D verisiyle finansallaştırılır ve `TransactionInquiry` ile teyit edilir.
- Non3D satış `allow_non_secure` ister. Kart son kullanma `YYAA` gider.
- İptal `Reverse`, iade `Return`, sorgu `TransactionInquiry`, capture `Capture` kullanır. İptal, iade ve capture önce sorgudan `ReferenceCode` alır.
- `enc_key` forma ve JSON’a konmaz.

## 3D Secure / ortak ödeme

`createThreeDForm()` / `verify()` desteklenir. `createPaymentForm()` / `verifyPaymentForm()` desteklenir.

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

`refund()` desteklenir. `partialRefund()` desteklenir. `cancel()` desteklenir. 

## İşlem sorgulama

`query()` desteklenir.

## Desteklenen para birimleri

TRY, USD, EUR, GBP, JPY (`PosNetV1Currency`). Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

| Ortam | JSON API | 3D |
|-------|----------|----|
| Test | `https://epostest.albarakaturk.com.tr/ALBMerchantService/MerchantJSONAPI.svc` | `https://epostest.albarakaturk.com.tr/ALBSecurePaymentUI/SecureProcess/SecureVerification.aspx` |
| Canlı | `https://epos.albarakaturk.com.tr/ALBMerchantService/MerchantJSONAPI.svc` | `https://epos.albarakaturk.com.tr/ALBSecurePaymentUI/SecureProcess/SecureVerification.aspx` |

JSON işlem adı API kökünün sonuna eklenir: `/Sale`, `/Auth`, `/Return`, `/Reverse`, `/Capture`, `/TransactionInquiry`.

`test_mode` açıkken istekler Albaraka’nın test ortamına gider, para çekilmez. Test üye işyeri bilgileri bankadan alınır.

## PHP örnekleri

[`example/albaraka.php`](../../example/albaraka.php)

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
