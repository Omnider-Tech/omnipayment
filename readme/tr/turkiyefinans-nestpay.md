[English](../en/turkiyefinans-nestpay.md) | Türkçe

# Türkiye Finans NestPay

## Genel bakış

Türkiye Finans NestPay sanal POS’udur. SDK adı `turkiyefinans_nestpay`. Ortak NestPay protokolünü kullanır.

Varsayılan model `3d_pay_hosting` ortak ödeme sayfasıdır; `createPaymentForm()` kart istemez. Klasik 3D (`3d`), 3D Pay (`3d_pay`), 3D Host (`3d_host`) ve Non3D de desteklenir.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/turkiyefinans_nestpay.php`](../../example/turkiyefinans_nestpay.php).

## Gateway ID

`turkiyefinans_nestpay`; `PaymentClient::turkiyefinansNestpay()` veya `PaymentClient::make('turkiyefinans_nestpay')`.

## Altyapı

NestPay

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`client_id`, `store_key`, iade / iptal / sorgu / capture / Non3D / tekrarlayan ödeme için `username` / `password`, `test_mode`, `timeout`, `lang`, `success_url` / `error_url`, isteğe bağlı `notify_url`, `payment_url`, `api_base_url`, `store_type`, `allow_non_secure`, `client_ip`.

`PaymentClient::turkiyefinansNestpay()` veya `make('turkiyefinans_nestpay')` kullanılır.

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
| Tekrarlayan ödeme (`createRecurring`) | Evet |
| Tekrarlayan ödeme sorgu (`queryRecurring`) | Evet |
| Tekrarlayan ödeme güncelleme (`updateRecurring`) | Evet |
| Mutabakat (`settlement`) | — |
| OTP doğrulama (`verifyOtp`) | — |
| OTP yeniden gönderme (`resendOtp`) | — |
| Webhook imza doğrulama (`verifyWebhook`) | — |
| Webhook `OK` cevabı (`webhookAcknowledgement`) | — |

Tam liste için [uyumluluk matrisi](compatibility.md).

## Ödeme akışı

- Tutar SDK’da minor unit’tir. NestPay’e ondalık gider: `14990` → `149.90`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`. `TL`, `TRY` sayılır. Verilmezse `TRY` gider.
- Form ver3 SHA-512 ile imzalanır; `store_key` forma konmaz.
- `verifyPaymentForm()` `HASH`, `clientid`, `oid` ve `amount` doğrular; ardından `ORDERSTATUS` ile teyit eder.
- `createThreeDForm()` kart ister. `store_type` `3d_pay` ise form `3d_pay` gider; aksi halde klasik `3d` gider.
- Klasik 3D dönüşünde `verify()` `mdStatus=1` ise CC5 Auth/PreAuth provizyonu yapar. 3D Pay dönüşünde banka tahsilatı tamamlar; `verify()` hash ve `ORDERSTATUS` ile teyit eder.
- `store_type` `3d_host` ise kart banka sayfasında alınır; `verifyPaymentForm()` `mdStatus=1` sonrası CC5 provizyonu yapar.
- Kartlı `pay()` varsayılan olarak 3D form döner. Non3D satış `allow_non_secure` ister.
- Callback alan adları olduğu gibi verilmelidir; PHP `$_POST` noktalı adları alt çizgiye çevirebilir.
- `queryDetailed()` `ORDERHISTORY` hareket dökümünü döner.
- Tekrarlayan ödeme `PbOrder` ile Auth satışıdır; taksit yoktur. `queryRecurring()` `RECURRINGID` ister. `updateRecurring()` `status=cancel` ile kalan kayıtları iptal eder.
- Ön provizyon, capture, iptal, iade ve sorgu desteklenir. İade, iptal, sorgu, capture, Non3D ve tekrarlayan ödeme XML API kullanıcısı ister.

## 3D Secure / ortak ödeme

`createThreeDForm()` / `verify()` desteklenir. `createPaymentForm()` / `verifyPaymentForm()` desteklenir.

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

`refund()` desteklenir. `partialRefund()` desteklenir. `cancel()` desteklenir. 

## İşlem sorgulama

`query()` desteklenir. `queryDetailed()` de desteklenir.

## Desteklenen para birimleri

TRY, USD, EUR, GBP, JPY, RUB (`NestPayCurrency`). Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

| Ortam | Tahsilat | API |
|-------|----------|-----|
| Test | `https://entegrasyon.asseco-see.com.tr/fim/est3Dgate` | `https://entegrasyon.asseco-see.com.tr/fim/api` |
| Canlı | `https://sanalpos.turkiyefinans.com.tr/fim/est3Dgate` | `https://sanalpos.turkiyefinans.com.tr/fim/api` |

`test_mode` açıkken istekler Payten’in test ortamına gider, para çekilmez. Hosting modelinde kart ortak ödeme sayfasında girilir; klasik 3D ve Non3D kartı istekte alır.

| Alan | Değer |
|------|--------|
| Mağaza no (`client_id`) | `700655000200` |
| Store key (`store_key`) | `STORE_KEY_PLACEHOLDER` |
| API kullanıcısı (`username` / `password`) | `USERNAME_PLACEHOLDER` / `PASSWORD_PLACEHOLDER` |
| Test kartı | `4546 7112 3456 7894`, son kullanma `12/26`, CVV `000` |

Sandbox `store_key` ve `password` değerlerini bankadan veya Payten’den alın. Bu değerleri depoya yazmayın.

Sandbox kimlik bilgilerini banka test dokümanından alın. 3D Pay için `store_type=3d_pay`, Hosting için `store_type=3d_pay_hosting` kullanılır.

## PHP örnekleri

[`example/turkiyefinans_nestpay.php`](../../example/turkiyefinans_nestpay.php)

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
