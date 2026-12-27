[English](../en/paratika.md) | Türkçe

# Paratika

## Genel bakış

Paratika banka sanal POS’u değildir; Payten ödeme kuruluşudur. SDK adı `paratika`. Banka tablosuna dahil edilmez.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/paratika.php`](../../example/paratika.php).

## Gateway ID

`paratika`; `PaymentClient::paratika()` veya `PaymentClient::make('paratika')`.

## Altyapı

Independent

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`merchant`, `merchant_user`, `merchant_password`, `test_mode`, `timeout`, `success_url`, `error_url`. İsteğe bağlı: `secret_key`, `allow_non_secure`, `payment_model`, `customer`, `customer_email`, `client_ip`, `api_base_url`.

`merchant_id` `merchant`, `username` `merchant_user`, `password` `merchant_password` yerine kullanılabilir. `PaymentClient::paratika()` veya `make('paratika')` kullanılır.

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
| Webhook `OK` cevabı (`webhookAcknowledgement`) | — |

Tam liste için [uyumluluk matrisi](compatibility.md).

## Ödeme akışı

- Tutar SDK’da minor unit’tir: `14990` = 149.90 TL. Paratika’ya ondalık tutar gider.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. Verilmezse `TRY` gider. `TL`, `TRY` sayılır.
- `order.id` `MERCHANTPAYMENTID` olur.
- `RETURNURL` HTTPS olmalıdır.
- `pay()` kart yoksa 3D Host ortak ödeme sayfası üretir. Kart varsa ve `allow_non_secure` açıksa API `SALE` çağrılır. Aksi halde 3D kullanılır.
- Varsayılan 3D modeli klasik 3D’dir: kart `auth3d` adresine gider. `payment_model=3dpay` ise kart `sale3d` adresine gider.
- `createPaymentForm()` `SESSIONTOKEN` alır ve `/payment/{token}` sayfasını açar. Kart Paratika sayfasında alınır.
- `createThreeDForm()` önce `SESSIONTOKEN` alır, sonra kart formunu `auth3d` veya `sale3d` adresine gönderir. `sessionToken` saklanmalıdır.
- `verify()` callback `sdSha512` değerini doğrular. Hash `merchantPaymentId|customerId|sessionToken|responseCode|random|secretKey` SHA-512 hex’tir. `secret_key` yoksa hash atlanır.
- Klasik 3D dönüşünde `auth3DToken` varsa `SALE` veya `PREAUTH` `AUTH3DTOKEN` ile tamamlanır, ardından `QUERYTRANSACTION` okunur.
- 3D Pay dönüşünde ödeme `sale3d` üzerinde tamamlanır; `verify()` sorgu ile teyit eder.
- `verifyPaymentForm()` aynı hash ve sorgu akışını kullanır.
- Non3D satış `allow_non_secure` ister. Kart son kullanma `mm.yyyy` gider.
- İptal `VOID`, iade `REFUND`, sorgu `QUERYTRANSACTION`, ön provizyon `PREAUTH`, kapama `POSTAUTH` kullanır.
- `queryInstallments()` `QUERYINSTALLMENT` okur. BIN kartın ilk 8 hanesidir.
- `queryBin()` `QUERYBIN` okur.
- `queryDetailed()` `QUERYTRANSACTION` listesini okur. `transactionStatus=AP` onay, `VD` iptaldir. `PREAUTH` ön provizyondur.

## 3D Secure / ortak ödeme

`createThreeDForm()` / `verify()` desteklenir. `createPaymentForm()` / `verifyPaymentForm()` desteklenir.

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

`refund()` desteklenir. `partialRefund()` desteklenir. `cancel()` desteklenir. 

## İşlem sorgulama

`query()` desteklenir. `queryDetailed()` de desteklenir.

## Desteklenen para birimleri

TRY, USD, EUR, GBP, JPY (`ParatikaCurrency`). Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

| Ortam | API | Ortak ödeme |
|-------|-----|-------------|
| Test | `https://entegrasyon.paratika.com.tr/paratika/api/v2` | `https://entegrasyon.paratika.com.tr/payment/{token}` |
| Canlı | `https://vpos.paratika.com.tr/paratika/api/v2` | `https://vpos.paratika.com.tr/payment/{token}` |

| İşlem | Yol |
|-------|-----|
| Oturum | `POST /paratika/api/v2` `ACTION=SESSIONTOKEN` |
| 3D Pay | `POST /paratika/api/v2/post/sale3d/{token}` |
| Klasik 3D | `POST /paratika/api/v2/post/auth3d/{token}` |
| Non3D satış | `POST /paratika/api/v2` `ACTION=SALE` |
| Ön provizyon | `POST /paratika/api/v2` `ACTION=PREAUTH` |
| Kapama | `POST /paratika/api/v2` `ACTION=POSTAUTH` |
| İptal | `POST /paratika/api/v2` `ACTION=VOID` |
| İade | `POST /paratika/api/v2` `ACTION=REFUND` |
| Sorgu | `POST /paratika/api/v2` `ACTION=QUERYTRANSACTION` |
| BIN | `POST /paratika/api/v2` `ACTION=QUERYBIN` |
| Taksit | `POST /paratika/api/v2` `ACTION=QUERYINSTALLMENT` |

Başarı kodu `responseCode=00`’dır.

`test_mode` açıkken istekler Paratika entegrasyon ortamına gider. Test üye işyeri bilgileri Paratika’dan alınır. Örnek test kartı `4546711234567894`, SKT `12/2026`, CVV `000`.

## PHP örnekleri

[`example/paratika.php`](../../example/paratika.php)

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
