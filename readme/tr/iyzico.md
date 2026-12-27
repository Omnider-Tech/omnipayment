[English](../en/iyzico.md) | Türkçe

# iyzico

## Genel bakış

iyzico banka sanal POS’u değildir; harici ödeme kuruluşudur. SDK adı `iyzico`. Banka tablosuna dahil edilmez.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/iyzico.php`](../../example/iyzico.php).

## Gateway ID

`iyzico`; `PaymentClient::iyzico()` veya `PaymentClient::make('iyzico')`.

## Altyapı

Independent

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`api_key`, `secret_key`, `test_mode`, `timeout`, `locale` (`tr` / `en`), `client_ip`, `success_url` (`pay()` için gerekli), isteğe bağlı `error_url`, `api_base_url`, `buyer`, `billing_address`, `shipping_address`, `basket_items`, `enabled_installments`, `allow_non_secure`, `card_user_key`, `register_card`, `pricing_plan_reference_code`, `paypos_secret_key`, `paypos_base_url`, `merchant_id`.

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
| Teknik iptal (`reversal`) | Evet |
| Sorgu (`query`) | Evet |
| Detaylı sorgu (`queryDetailed`) | Evet |
| BIN sorgu (`queryBin`) | Evet |
| Taksit sorgu (`queryInstallments`) | Evet |
| Taksitli satış (`vftPay`) | Evet |
| Müşteri oluşturma (`createCustomer`) | Evet |
| Müşteri güncelleme (`updateCustomer`) | Evet |
| Kart saklama (`tokenize`) | Evet |
| Kart güncelleme (`updateCard`) | — |
| Kart listeleme (`listCards`) | Evet |
| Kart silme (`deleteCard`) | Evet |
| Kart doğrulama (`verifyCard`) | — |
| Kampanya sorgu (`queryCampaigns`) | — |
| Puan sorgu (`queryPoints`) | — |
| Puan ile satış (`payWithPoints`) | — |
| Tarım kart satışı (`agricultureSale`) | — |
| Tekrarlayan ödeme (`createRecurring`) | Evet |
| Tekrarlayan ödeme sorgu (`queryRecurring`) | Evet |
| Tekrarlayan ödeme güncelleme (`updateRecurring`) | Evet |
| Mutabakat (`settlement`) | Evet |
| OTP doğrulama (`verifyOtp`) | — |
| OTP yeniden gönderme (`resendOtp`) | — |
| Webhook imza doğrulama (`verifyWebhook`) | Evet |
| Webhook `OK` cevabı (`webhookAcknowledgement`) | — |

Tam liste için [uyumluluk matrisi](compatibility.md).

## Ödeme akışı

- Tutar SDK’da minor unit’tir. iyzico’ya ondalık gider: `14990` → `"149.90"`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `CHF`, `NOK`, `RUB`. Verilmezse `TRY` gider. `TL`, `TRY` sayılır.
- `pay()` kart yoksa Checkout Form açar. Kart veya saklı kart token’ı varsa Non3D satış yapılır; bunun için `allow_non_secure` gerekir.
- 3D için `createThreeDForm()` / `verify()` kullanılır, ardından `pay()` `mpiTransactionId` ile tamamlanır.
- `buyer` zorunludur; istekte veya config içinde verilir.
- Aynı `order.id` ikinci kez kullanılmamalıdır.
- İade, iptal, sorgu ve capture `paymentId` ister. Kalem iadesi `transactionId` olarak `paymentTransactionId` alır.
- `verifyPaymentForm()` callback `token` ile Checkout Form sonucunu alır; callback yoksa boş `payload` ile `payment/detail` sorgusuna düşer.
- Taksitte müşteri iyzico sayfasında vade farkı öder. Sepet tutarı `price` ile kayıtlı tutara eşit olmalıdır; tahsil edilen `paidPrice` sepetten büyük olabilir. Fark `surchargeAmount`, taksitli toplam `vftAmount` olarak döner.

## 3D Secure / ortak ödeme

`createThreeDForm()` / `verify()` desteklenir. `createPaymentForm()` / `verifyPaymentForm()` desteklenir.

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

`refund()` desteklenir. `partialRefund()` desteklenir. `cancel()` desteklenir. `reversal()` desteklenir.

## İşlem sorgulama

`query()` desteklenir. `queryDetailed()` de desteklenir.

## Sağlayıcıya özel işlemler

Kart saklama `tokenize()` / `listCards()` / `deleteCard()` ile `/cardstorage` uçlarına gider. Taksit `queryInstallments()`, BIN `queryBin()` ile sorgulanır. Pay with iyzico `createPayWithIyzicoForm()`, Link / pazaryeri / raporlama / abonelik / PayPos / health check `PaymentClient` üzerindeki iyzico metotlarıyla çağrılır. PayPos, iyzico koleksiyonundaki Paynet SoftPOS uçlarıdır ve ayrı `paypos_secret_key` ister. `updateCard` desteklenmez.

İstekler `IYZWSv2` HMAC-SHA256 ile imzalanır; `secret_key` forma konmaz. Initialize cevabı `conversationId:token`, retrieve cevabı `paymentStatus:paymentId:currency:basketId:conversationId:paidPrice:price:token`, 3D callback `conversationData:conversationId:mdStatus:paymentId:status` ile doğrulanır.

Webhook `X-IYZ-SIGNATURE-V3` başlığı `verifyWebhook()` ile doğrulanır. Direct format `secretKey + iyziEventType + paymentId + paymentConversationId + status`, HPP format `secretKey + iyziEventType + iyziPaymentId + token + paymentConversationId + status`, abonelik `merchantId + secretKey + iyziEventType + subscriptionReferenceCode + orderReferenceCode + customerReferenceCode` kullanır. Abonelik bildiriminde `merchantId` yoksa config `merchant_id` gerekir. İmza özelliği iyzico hesabında açık olmalıdır. İptal ayrı `/payment/cancel` ucudur.

## Desteklenen para birimleri

TRY, USD, EUR, GBP, CHF, NOK, RUB (`IyzicoCurrency`). Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

`test_mode` açıkken istekler iyzico sandbox ortamına gider, para çekilmez. API anahtarları sandbox panelinden alınır; herkese açık ortak anahtar yoktur. Checkout Form’da kart sayfada girilir. Non3D ve 3D API satışında test kartı istekte verilir.

| Alan | Değer |
|------|--------|
| API (`api_base_url`) | `https://sandbox-api.iyzipay.com` |
| Sandbox paneli | `https://sandbox-merchant.iyzipay.com` |
| Test kartı | `5528 7900 0000 0008`, son kullanma ileri bir tarih, CVV `123`, 3D şifresi `283126` |

Canlı API: `https://api.iyzipay.com`.

## PHP örnekleri

[`example/iyzico.php`](../../example/iyzico.php)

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
