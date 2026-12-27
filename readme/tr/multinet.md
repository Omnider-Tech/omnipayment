[English](../en/multinet.md) | Türkçe

# Multinet

## Genel bakış

Multinet yemek kartı 3D tahsilatıdır. SDK adı `multinet`. Kart, cüzdan ve OTP Multinet 3D sayfasında alınır.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/multinet.php`](../../example/multinet.php).

## Gateway ID

`multinet`; `PaymentClient::multinet()` veya `PaymentClient::make('multinet')`.

## Altyapı

Independent

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`merchant_id` (kısa ise soldan `0` ile 6 haneye tamamlanır), `terminal_id`, `salt_key`, `merchant_product_id` (varsayılan `142`), `test_mode`, `timeout`, `success_url` / `error_url` (`pay()` için gerekli), hazır `token` veya Login için `app_token` / `email` / `password`, isteğe bağlı `payment_url` / `api_base_url`.

## Kimlik doğrulama

Kimlik doğrulama, Konfigürasyon bölümündeki sağlayıcı alanlarıyla yapılır. Mevcut gateway uygulaması buna uyuyorsa secret değerler ortak ödeme formuna konmaz.

## Desteklenen işlemler

| İşlem | Destek |
| --- | --- |
| Satış (`pay`) | Evet |
| 3D Secure formu (`createThreeDForm`) | — |
| 3D Secure doğrulama (`verify`) | — |
| Ortak ödeme formu (`createPaymentForm`) | Evet |
| Ortak ödeme doğrulama (`verifyPaymentForm`) | Evet |
| Ön provizyon (`preAuth`) | — |
| Capture (`capture`) | — |
| İptal (`cancel`) | — |
| İade (`refund`) | Evet |
| Kısmi iade (`partialRefund`) | Evet |
| Teknik iptal (`reversal`) | Evet |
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

- Tutar SDK’da minor unit’tir: `1000` = 10.00 TL. Multinet’e `1000TRY` gider.
- Para birimi yalnızca `TRY`.
- `pay()` ve `createPaymentForm()` kart istemez.
- Aynı `order.id` / `transferClientRequestRefNo` ikinci kez kullanılmamalıdır.
- `createPaymentForm()` HTML form döner. `fields.requestId` ve `fields.transferClientRequestRefNo` saklanmalıdır.
- `pay()` aynı formu üretir; cevap `status=pending` olur, HTML `raw['html']`, takip id `raw['requestId']` içindedir.
- `pay()` için config `success_url` / `error_url` HTTPS olmalıdır.

## 3D Secure / ortak ödeme

`createPaymentForm()` / `verifyPaymentForm()` desteklenir.

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

`refund()` desteklenir. `partialRefund()` desteklenir. `reversal()` desteklenir.

## İşlem sorgulama

`query()` desteklenir.

## Sağlayıcıya özel işlemler

- `verifyPaymentForm()` `hasError`, `resultCode`, `responseSign` ve kayıtlı `requestId` doğrular; ardından `GetValidTransactionInfo` ile teyit eder.
- Sorgu henüz kayıt bulamazsa cevap `pending` kalır. Callback yoksa boş `payload` ile aynı sorguya düşer.
- Sorgu başarısı `ResultCode=0`, `State=1` ve `Process=1` ister; `amount` verilmişse tutar da eşleşmelidir. `65510` ve `22161` pending sayılır.
- İade önce sorgu yapar: parçalı `reason=9`, tam tutar ve `Cancelable` ise `reason=2`, yalnızca `IsRefundable` ise `reason=4`. `reason=2` başarısız olur ve satış hâlâ iade edilebilirse `reason=4` bir kez daha denenir.
- Teknik iptal `reversal()` client referansı ister (`reason=3`).

## Desteklenen para birimleri

TRY. Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

| Servis | Test | Canlı |
|--------|------|-------|
| 3D form | `https://test-multinet-webpos-merchant.inventiv.services/ThreeDPayment/ThreeDPayment` | `https://multiwebpos.multinet.com.tr/ThreeDPayment/ThreeDPayment` |
| REST | `https://test-posvent-rest.inventiv.services` | `https://webservices.multinet.com.tr/acquiring.rest` |

Gateway bu anahtarı uyguluyorsa `test_mode` sağlayıcı test uçlarını seçer.

## PHP örnekleri

[`example/multinet.php`](../../example/multinet.php)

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
