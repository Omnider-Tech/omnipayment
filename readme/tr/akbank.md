[English](../en/akbank.md) | Türkçe

# Akbank JSON POS

## Genel bakış

Yeni Akbank JSON sanal POS’udur. SDK adı `akbank`. Eski `sanalakpos.com` hesabı ayrıdır: [`akbank-nestpay.md`](akbank-nestpay.md).

Kart ve 3D Secure Akbank ortak ödeme sayfasında alınır. `pay()` ve `createPaymentForm()` kart istemez.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/akbank.php`](../../example/akbank.php).

## Gateway ID

`akbank`; `PaymentClient::akbank()` veya `PaymentClient::make('akbank')`.

## Altyapı

Independent

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`merchant_safe_id` ve `terminal_safe_id` (32 karakter), `secret_key`, isteğe bağlı `sub_merchant_id`, `test_mode`, `timeout`, `lang`, `success_url` / `error_url` (`pay()` için gerekli), isteğe bağlı `payment_url` / `api_base_url`.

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

- Tutar SDK’da minor unit’tir: `14990` = 149.90 TL. Akbank’a `"149.90"` gider.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. `TL`, `TRY` sayılır.
- Aynı `order.id` ikinci kez kullanılmamalıdır.
- İade, iptal ve sorgu `rrn` ile değil `orderId` ile yapılır.
- `createPaymentForm()` HTML form döner; `secret_key` forma konmaz.
- `pay()` aynı formu üretir; cevap `status=pending` olur.
- `verifyPaymentForm()` `hash` / `hashParams` doğrular; ardından `1010` dökümü ile teyit eder. Callback yoksa boş `payload` ile aynı sorguya düşer.
- `cancel()` gün sonundan önce `1003` gönderir.
- `refund()` tutar yoksa dökümden kalan tutarı hesaplar.

## 3D Secure / ortak ödeme

`createPaymentForm()` / `verifyPaymentForm()` desteklenir.

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

`refund()` desteklenir. `partialRefund()` desteklenir. `cancel()` desteklenir. 

## İşlem sorgulama

`query()` desteklenir.

## Desteklenen para birimleri

TRY, USD, EUR, GBP, JPY (`AkbankCurrency`). Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

| Ortam | Tahsilat | API |
|-------|----------|-----|
| Test | `https://virtualpospaymentgatewaypre.akbank.com/payhosting` | `https://apipre.akbank.com/api/v1/payment/virtualpos` |
| Canlı | `https://virtualpospaymentgateway.akbank.com/payhosting` | `https://api.akbank.com/api/v1/payment/virtualpos` |

`test_mode` açıkken istekler Akbank’ın test ortamına gider, para çekilmez. Aşağıdaki üye iş yeri, terminal ve gizli anahtar Akbank’ın herkese açık test bilgileridir. Kart ve 3D Secure ortak ödeme sayfasında girilir.

| Alan | Değer |
|------|--------|
| Merchant Safe ID (`merchant_safe_id`) | `2023090417500272654BD9A49CF07574` |
| Terminal Safe ID (`terminal_safe_id`) | `2023090417500284633D137A249DBBEB` |
| Gizli anahtar (`secret_key`) | `3230323330393034313735303032363031353172675f357637355f3273387373745f7233725f73323333383737335f323272383774767276327672323531355f` |
| Test kartı | `4355 0930 0031 5232`, son kullanma `01/28`, CVV `264`, 3D şifresi `123456` |

Test ortamının ödeme sayfası açılır ve dönüşler imzalıdır. 3D Secure adımı zaman zaman `BKM 3DS Server Doğrulama Yapılamadı` ile sonuçlanabilir. İade, iptal ve sorgu API’si üye iş yerinin IP adresine açılır.

## PHP örnekleri

[`example/akbank.php`](../../example/akbank.php)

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
