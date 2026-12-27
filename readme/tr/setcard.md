[English](../en/setcard.md) | Türkçe

# Setcard

## Genel bakış

Setcard yemek kartı tahsilatıdır. SDK adı `setcard`. Kart numarası, CVV ve vade istenmez. Varsayılan tahsilat QR akışıdır; Web 1.2 için `createPaymentForm()` kullanılır.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/setcard.php`](../../example/setcard.php).

## Gateway ID

`setcard`; `PaymentClient::setcard()` veya `PaymentClient::make('setcard')`.

## Altyapı

Independent

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`merchant_id`, `terminal_id`, `store_key`, `test_mode`, `timeout`, `success_url` / `error_url`.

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

- Tutar SDK’da minor unit’tir. Setcard’a ondalık string gider.
- Para birimi yalnızca `TRY`.
- `pay()` kart istemez; `order.id` zorunludur. Cevap `status=pending` döner, QR `qrCode` alanındadır.
- Tahsilat `query()` ile kesinleşir; `orderId` ve `amount` gerekir. `PAY00001` pending sayılır.
- Aynı sipariş no ikinci kez kullanılmamalıdır.

## 3D Secure / ortak ödeme

`createPaymentForm()` / `verifyPaymentForm()` desteklenir.

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

`refund()` desteklenir. `partialRefund()` desteklenir. `reversal()` desteklenir.

## İşlem sorgulama

`query()` desteklenir. `queryDetailed()` de desteklenir.

## Sağlayıcıya özel işlemler

- İade `refund()` / `partialRefund()` ile yapılır; `referenceTransactionId` OrderQuery `transactionid`, ayrıca `orderId` gerekir.
- Kısmi iade tutarı iade edilecek tutardır.
- Teknik iptal `reversal()` aynı referans ve `orderId` ister.
- `queryDetailed()` satış, iade ve net tutarı minor unit olarak döner; `orderId` yeterlidir.
- Web 1.2: `createPaymentForm()` HTML form üretir; `verifyPaymentForm()` callback hash’ini doğrular ve `OrderQuery` ile teyit eder.

## Desteklenen para birimleri

TRY. Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

| Servis | Test | Canlı |
|--------|------|-------|
| QR / ödeme API | `https://apitest.setcard.com.tr/VirtualPaymentServices/Payment/` | `https://api.setcard.com.tr/VirtualPaymentServices/Payment/` |
| Sorgu / iade API | `https://apitest.setcard.com.tr/VirtualPaymentServices/VirtualPayment/` | `https://api.setcard.com.tr/VirtualPaymentServices/VirtualPayment/` |
| Web 1.2 form | `https://setcard.com.tr/qrGate` | `https://setcard.com.tr/qrGate` |

Gateway bu anahtarı uyguluyorsa `test_mode` sağlayıcı test uçlarını seçer.

## PHP örnekleri

[`example/setcard.php`](../../example/setcard.php)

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
