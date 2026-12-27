[English](../en/sipay.md) | Türkçe

# Sipay

## Genel bakış

Sipay banka sanal POS’u değildir; harici ödeme kuruluşudur. SDK adı `sipay`. Banka tablosuna dahil edilmez.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/sipay.php`](../../example/sipay.php).

## Gateway ID

`sipay`; `PaymentClient::sipay()` veya `PaymentClient::make('sipay')`.

## Altyapı

Independent

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`app_id`, `app_secret`, `merchant_key`, `test_mode`, `timeout`, `success_url`, `error_url`. İsteğe bağlı: `allow_non_secure`, `payment_completed_by` (`app` varsayılan, `merchant` ise 3D sonrası complete çağrılır), `api_base_url`, `app_lang`, `bill_email`, `bill_phone`, `bill_address1`, `customer_name`, `customer_surname`, `client_ip`.

`secret_key` `app_secret` yerine kullanılabilir.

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

- Tutar SDK’da minor unit’tir: `10000` = 100.00 TL. Sipay’e ondalık tutar gider. Hash, gönderilen tutar metnini kullanır.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`. Verilmezse `TRY` gider. `TL`, `TRY` sayılır.
- Token `POST /api/token` ile alınır; sonraki isteklerde `Authorization: Bearer` gider. Token 2 saat geçerlidir.
- Hash v2 HMAC-SHA256 + `app_secret` kullanır. Çıktı 64 karakter hex’tir.
- Satış hash sırası: `total|installments_number|currency_code|merchant_key|invoice_id`.
- 3D dönüş hash sırası: `payment_status|total|invoice_id|order_id|currency_code`.
- Satış webhook hash sırası: `status|total|invoice_id|order_id|currency_code`.
- `order.id` `invoice_id` olur. Aynı `invoice_id` ikinci kez kullanılmamalıdır.
- `pay()` kart yoksa `purchase/link` ortak ödeme bağlantısı üretir. Kart varsa ve `allow_non_secure` açıksa `paySmart2D` çağrılır. Aksi halde 3D `paySmart3D` kullanılır.
- `createThreeDForm()` `paySmart3D` çağırır; Sipay 3DS HTML döner. Kart bilgisi tarayıcı formuna konmaz. İstek sunucudan sunucuya gider.
- `verify()` 3D dönüş veya satış webhook hash’ini doğrular. `payment_completed_by=merchant` ise başarılı 3D dönüşten sonra `complete` çağrılır.
- `verifyPaymentForm()` callback hash’ini doğrular, ardından `checkstatus` okur.
- `query()` `checkstatus` okur. `invoice_id` `order.id` veya `referenceTransactionId` olmalıdır.
- `refund()` / `partialRefund()` `refund` ucunu kullanır. Tutar verilmezse kalan tutar iade edilir.
- `cancel()` önce `checkstatus` okur. Ön provizyon ise `confirmPayment` ile `status=2` gönderir. Satış ise aynı gün iptal için `refund` ucuna `amount=0` gider.
- `preAuth()` `transaction_type=PreAuth` gönderir. `capture()` `confirmPayment` ile `status=1` gönderir.
- `queryInstallments()` `getpos` okur. `vftPay()` taksitli satışı `pay()` ile yapar.

## 3D Secure / ortak ödeme

`createThreeDForm()` / `verify()` desteklenir. `createPaymentForm()` / `verifyPaymentForm()` desteklenir.

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

`refund()` desteklenir. `partialRefund()` desteklenir. `cancel()` desteklenir. 

## İşlem sorgulama

`query()` desteklenir.

## Desteklenen para birimleri

TRY, USD, EUR (`SipayCurrency`). Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

| Ortam | API |
|-------|-----|
| Test | `https://provisioning.sipay.com.tr/ccpayment` |
| Canlı | `https://app.sipay.com.tr/ccpayment` |

Sunucu IP’si Sipay tarafında tanımlı olmalıdır.

`test_mode` açıkken istekler Sipay test ortamına gider. Genel test kartları Sipay dokümanındadır: Visa `4508034508034509`, Mastercard `5406675406675403`, Troy `6501700139082826`. SKT `12/30`, CVV `000`, 3DS şifresi `000000`.

## PHP örnekleri

[`example/sipay.php`](../../example/sipay.php)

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
