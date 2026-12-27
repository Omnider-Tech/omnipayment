[English](../en/metropol.md) | Türkçe

# Metropol

## Genel bakış

Metropol yemek kartı tahsilatıdır. SDK adı `metropol`. Kart numarası 16 hanelidir; CVV ve vade istenmez. Tahsilat SMS OTP ile tamamlanır.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/metropol.php`](../../example/metropol.php).

## Gateway ID

`metropol`; `PaymentClient::metropol()` veya `PaymentClient::make('metropol')`.

## Altyapı

Independent

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`consumer_id`, `consumer_name`, `ref_no`, `access_key`, `salt_key`, `merchant_code`, `terminal_code`, `test_mode`, `timeout` (varsayılan `30`), isteğe bağlı `product_id`, `wallet_id`, `branch_name`, `api_base_url`.

## Kimlik doğrulama

Kimlik doğrulama, Konfigürasyon bölümündeki sağlayıcı alanlarıyla yapılır. Mevcut gateway uygulaması buna uyuyorsa secret değerler ortak ödeme formuna konmaz.

## Desteklenen işlemler

| İşlem | Destek |
| --- | --- |
| Satış (`pay`) | Evet |
| 3D Secure formu (`createThreeDForm`) | — |
| 3D Secure doğrulama (`verify`) | — |
| Ortak ödeme formu (`createPaymentForm`) | — |
| Ortak ödeme doğrulama (`verifyPaymentForm`) | — |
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
| OTP doğrulama (`verifyOtp`) | Evet |
| OTP yeniden gönderme (`resendOtp`) | Evet |
| Webhook imza doğrulama (`verifyWebhook`) | — |
| Webhook `OK` cevabı (`webhookAcknowledgement`) | — |

Tam liste için [uyumluluk matrisi](compatibility.md).

## Ödeme akışı

- Tutar SDK’da minor unit’tir: `1025` = 10.25 TL. Metropol’e ondalık TL gider.
- Para birimi yalnızca `TRY`.
- `pay()` kart numarasını `paymentCode` veya `card.number` ile alır. `order.id` `SaleRefCode` olur.
- `pay()` önce kullanılabilir cüzdanları okur, sonra `SendOtp` çağırır ve `status=pending` döner. `raw.otpRefCode` saklanmalıdır.
- Tek cüzdan varsa otomatik seçilir. Birden fazla cüzdan varsa `productId` ve `walletId` gerekir. Aynı `WalletId` birden fazla üründe dönebilir; bu durumda iki alan birlikte verilmelidir.
- OTP geldikten sonra `verifyOtp()` `SaleWithOtp` ile tahsilatı kapatır. TokenFlex’ten farklı olarak bu adım satışı tamamlar.
- `resendOtp()` aynı kart ve tutar için yeni OTP ister.
- Aynı process içinde `pay()` sonrası `verifyOtp()` / `resendOtp()` kart, tutar ve `otpRefCode` değerlerini gateway bağlamından alabilir. Ayrı process’te bu alanlar request’e yazılmalıdır.

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

`refund()` desteklenir. `partialRefund()` desteklenir. `cancel()` desteklenir. 

## İşlem sorgulama

`query()` desteklenir.

## Sağlayıcıya özel işlemler

- `query()` `QuerySaleInfo` okur; `transactionId` satış sonrası dönen Metropol `TransactionId` olmalıdır. `SaleRefCode` sorgu anahtarı değildir.
- `refund()` ve `partialRefund()` `Return` ucunu `ReturnType=2` ile çağırır. Önce satış tutarı sorgulanır.
- `cancel()` aynı gün tam iptal için `ReturnType=1` gönderir.
- `usableWallets($cardNo)` cüzdan listesini döner.

## Desteklenen para birimleri

TRY. Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

| Servis | Test | Canlı |
|--------|------|-------|
| API | `https://testapi.metropolcard.com` | `https://api.metropolcard.com` |
| Token | `POST /auth/v1/generatetoken` | aynı yol |
| Saat | `GET /auth/v1/GenerateToken/getdate` | aynı yol |
| Cüzdan | `POST /vpos/v2/account/usablewalletlist` | aynı yol |
| OTP | `POST /vpos/v3/sale/sendotp` | aynı yol |
| Satış | `POST /vpos/v3/sale/salewithotp` | aynı yol |
| İade / iptal | `POST /vpos/v2/sale/return` | aynı yol |
| Sorgu | `POST /vpos/v2/sale/querysaleinfo` | aynı yol |

Gateway bu anahtarı uyguluyorsa `test_mode` sağlayıcı test uçlarını seçer.

## PHP örnekleri

[`example/metropol.php`](../../example/metropol.php)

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
