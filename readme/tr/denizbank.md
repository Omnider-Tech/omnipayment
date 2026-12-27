[English](../en/denizbank.md) | Türkçe

# DenizBank InterPos

## Genel bakış

DenizBank InterPos sanal POS’udur. SDK adı `denizbank`. Varsayılan model `3DHost` ortak ödeme sayfasıdır; `createPaymentForm()` kart istemez. Klasik 3D (`3DModel`), 3D Pay (`3DPay`) ve Non3D de desteklenir.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/denizbank.php`](../../example/denizbank.php).

## Gateway ID

`denizbank`; `PaymentClient::denizbank()` veya `PaymentClient::make('denizbank')`.

## Altyapı

Independent

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`merchant_id` (ShopCode), `user_code`, iade / iptal / sorgu / capture / Non3D / klasik 3D provizyon için `user_pass`, `merchant_pass` (3D store key; forma konmaz), `test_mode`, `timeout`, `lang`, `success_url` / `error_url`, isteğe bağlı `payment_url` / `gateway_3d_url` / `api_base_url`, `secure_type`, `allow_non_secure`.

`shop_code`, `username`, `password` ve `store_key` aynı alanların takma adıdır. `PaymentClient::denizbank()` veya `make('denizbank')` kullanılır.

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

- Tutar SDK’da minor unit’tir: `14990` = 149.90 TL. InterPos’a iki ondalık gider: `14990` → `149.90`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. `DenizbankCurrency` değerini alır; verilmezse `TRY` gider. `TL`, `TRY` sayılır.
- Form SHA-1 + Base64 ile imzalanır: `ShopCode + OrderId + PurchAmount + OkUrl + FailUrl + TxnType + InstallmentCount + Rnd + merchant_pass`. `merchant_pass` ve `user_pass` forma konmaz.
- `verifyPaymentForm()` `HASH` / `HASHPARAMS` doğrular; `HASHPARAMS` `OrderId` içermelidir. 3D Host ve 3D Pay dönüşünde `StatusHistory` ile teyit edilir. Callback yoksa boş `payload` ile aynı sorguya düşer.
- `createThreeDForm()` kart ister. `secure_type` `3DPay` ise form `3DPay` gider; aksi halde klasik `3DModel` gider. Kart son kullanma `MMYY` gider. Peşin taksit `InstallmentCount` boş gider.
- Klasik 3D dönüşünde `verify()` `3DStatus` `1`–`4` ise `NonSecure` `Auth` ile `MD`, `PayerTxnId`, `Eci` ve `PayerAuthenticationCode` üzerinden provizyon yapar. 3D Pay dönüşünde banka tahsilatı tamamlar; `verify()` hash ve `StatusHistory` ile teyit eder.
- Kartlı `pay()` varsayılan olarak 3D form döner. Non3D satış `allow_non_secure` ister.
- Ön provizyon, capture (`PostAuth`), iptal (`Void`), iade (`Refund`) ve sorgu (`StatusHistory`) desteklenir. İade, iptal, sorgu, capture, Non3D ve klasik 3D provizyon `user_pass` ister.
- InterPos sipariş hareket dökümü vermez.

## 3D Secure / ortak ödeme

`createThreeDForm()` / `verify()` desteklenir. `createPaymentForm()` / `verifyPaymentForm()` desteklenir.

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

`refund()` desteklenir. `partialRefund()` desteklenir. `cancel()` desteklenir. 

## İşlem sorgulama

`query()` desteklenir.

## Desteklenen para birimleri

TRY, USD, EUR, GBP, JPY (`DenizbankCurrency`). Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

3D Host, klasik 3D, 3D Pay, Non3D, sorgu, iptal, iade ve capture aynı InterPos uçlarını kullanır. Test ortamı IP kısıtlıdır.

| Ortam | 3DHost | 3D / 3D Pay / API |
|-------|--------|-------------------|
| Test | `https://test.inter-vpos.com.tr/mpi/3DHost.aspx` | `https://test.inter-vpos.com.tr/mpi/Default.aspx` |
| Canlı | `https://inter-vpos.com.tr/mpi/3DHost.aspx` | `https://inter-vpos.com.tr/mpi/Default.aspx` |

`test_mode` açıkken istekler DenizBank’ın test ortamına gider, para çekilmez. Test üye işyeri bilgileri bankadan alınır; genel yayınlanmış test merchant yoktur. Hosting modelinde kart ortak ödeme sayfasında girilir; klasik 3D, 3D Pay ve Non3D kartı istekte alır.

## PHP örnekleri

[`example/denizbank.php`](../../example/denizbank.php)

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
