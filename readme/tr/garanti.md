[English](../en/garanti.md) | Türkçe

# Garanti BBVA

## Genel bakış

Garanti Virtual POS sanal POS’udur. SDK adı `garanti`. Varsayılan model `3D_OOS_PAY` ortak ödeme sayfasıdır; kart ve 3D Secure Garanti sayfasında alınır. Klasik 3D (`3D`), 3D Pay (`3D_PAY`) ve Non3D de desteklenir.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/garanti.php`](../../example/garanti.php).

## Gateway ID

`garanti`; `PaymentClient::garanti()` veya `PaymentClient::make('garanti')`.

## Altyapı

Independent

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`merchant_id`, `terminal_id`, `password` (veya `prov_password`), `store_key`, isteğe bağlı `refund_password`, `prov_user` (varsayılan `PROVAUT`), `refund_user` (varsayılan `PROVRFN`), `user_id` (varsayılan `GARANTI`), `company_name`, `test_mode`, `timeout`, `lang`, `client_ip`, `success_url` / `error_url` (`pay()` için gerekli), isteğe bağlı `payment_url` / `api_base_url`, `secure_type`, `allow_non_secure`, `sub_merchant_id`, `sub_merchant_id_path`.

`secure_type` varsayılanı `3D_OOS_PAY`’dir. `3D` klasik 3D, `3D_PAY` 3D Pay seçer. Bayi terminalinde `sub_merchant_id` gerekir; XML’de varsayılan yer `Terminal.SubMerchantID`, 3D formda `submerchantid` hash’ten sonra eklenir.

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

- Tutar SDK’da minor unit’tir: `14990` = 149.90 TL. Garanti’ye `14990` gider.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`. `GarantiCurrency` değerini alır; verilmezse `TRY` gider. `TL`, `TRY` sayılır. RUB bankaya `810` gider.
- `createPaymentForm()` kart istemez. `createThreeDForm()` kart ister; `secure_type` `3D_PAY` ise form `3D_PAY` gider, aksi halde klasik `3D` gider. Kart son kullanma `MMYY` gider.
- Klasik 3D dönüşünde `verify()` `mdstatus=1` ise `CardholderPresentCode=13` ve `Secure3D` ile provizyon yapar. 3D Pay dönüşünde banka tahsilatı tamamlar; `verify()` hash ve `orderinq` ile teyit eder.
- Kartlı `pay()` varsayılan olarak 3D form döner. Non3D satış `allow_non_secure` ister; hash kart numarasını içerir.
- Aynı `order.id` ikinci kez kullanılmamalıdır.
- Form SHA-512 ile imzalanır; `password` ve `store_key` forma konmaz.
- `verifyPaymentForm()` `hash` / `hashparams` doğrular; ardından `orderinq` ile teyit eder. Callback yoksa boş `payload` ile aynı sorguya düşer.
- `queryDetailed()` `orderhistoryinq` sipariş dökümünü döner. `queryBin()` `bininq` ile BIN sorgular.
- Tekrarlayan ödeme `allow_non_secure` ister. `createRecurring()` `Order.Recurring` bloğu gönderir. `queryRecurring()` sipariş dökümünü okur. `updateRecurring()` yalnızca `status=cancel` ile `recurringvoid` yapar; bu işlem `PROVAUT` kullanır.
- İade, iptal, sorgu ve capture XML API şifresi ister. İptal ve iade `PROVRFN`, satış / sorgu / capture / BIN / döküm / recurringvoid `PROVAUT` kullanır.
- İptal, iade ve capture önce sorgu yapıp `RetrefNum` alır.

## 3D Secure / ortak ödeme

`createThreeDForm()` / `verify()` desteklenir. `createPaymentForm()` / `verifyPaymentForm()` desteklenir.

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

`refund()` desteklenir. `partialRefund()` desteklenir. `cancel()` desteklenir. 

## İşlem sorgulama

`query()` desteklenir. `queryDetailed()` de desteklenir.

## Desteklenen para birimleri

TRY, USD, EUR, GBP, JPY, RUB (`GarantiCurrency`). Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

Klasik 3D, 3D Pay, ortak ödeme, Non3D, BIN, sipariş dökümü ve tekrarlayan ödeme aynı uçları kullanır.

| Ortam | Tahsilat | API |
|-------|----------|-----|
| Test | `https://sanalposprovtest.garantibbva.com.tr/servlet/gt3dengine` | `https://sanalposprovtest.garantibbva.com.tr/VPServlet` |
| Canlı | `https://sanalposprov.garanti.com.tr/servlet/gt3dengine` | `https://sanalposprov.garanti.com.tr/VPServlet` |

`test_mode` açıkken istekler Garanti’nin test ortamına gider, para çekilmez. Hosting modelinde kart ortak ödeme sayfasında girilir; klasik 3D, 3D Pay ve Non3D kartı istekte alır.

| Alan | Değer |
|------|--------|
| Üye iş yeri (`merchant_id`) | `7000679` |
| Terminal (`terminal_id`) | `30691297` |
| Provizyon şifresi (`password`) | `123qweASD/` |
| Store key (`store_key`) | `12345678` |
| Test kartı | `4282 2090 0434 8015`, son kullanma `08/27`, CVV `123`, 3D şifresi `147852` |

## PHP örnekleri

[`example/garanti.php`](../../example/garanti.php)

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
