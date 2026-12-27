[English](../en/pluxee.md) | Türkçe

# Pluxee

## Genel bakış

Pluxee (eski adıyla Sodexo) yemek kartı tahsilatıdır. SDK adı `pluxee`. Kart numarası istenmez. Müşteri Pluxee mobil uygulamasına kayıtlı GSM ve mobil ödeme kodu ile öder.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/pluxee.php`](../../example/pluxee.php).

## Gateway ID

`pluxee`; `PaymentClient::pluxee()` veya `PaymentClient::make('pluxee')`.

## Altyapı

Independent

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`username`, `password`, `merchant_no`, `terminal_no`, `payment_key`, `test_mode`, `timeout` (varsayılan `30`). İsteğe bağlı: `payment_exponent` (varsayılan `AQAB`), `hmac_key`, `login_url`, `payment_url`.

`user_name`, `merchant_code` ve `terminal_code` aynı alanların diğer adlarıdır.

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
| İptal (`cancel`) | — |
| İade (`refund`) | Evet |
| Kısmi iade (`partialRefund`) | Evet |
| Teknik iptal (`reversal`) | Evet |
| Sorgu (`query`) | — |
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

- Tutar SDK’da minor unit’tir: `2500` = 25.00 TL. Pluxee’ye ondalık TL gider.
- Para birimi yalnızca `TRY`.
- `pay()` GSM’i `phone` veya `customerNumber` ile, OTP’yi `otpCode` veya `paymentCode` ile alır.
- GSM 10 hanedir ve `5` ile başlar. `0555…` ve `90 555…` normalize edilir.
- OTP Pluxee mobil uygulamasında üretilir. SDK OTP göndermez.
- OTP, Pluxee `payment_key` ile RSA-OAEP şifrelenir.
- `order.id` `ExternalRrn` olur. Yoksa `transactionId` kullanılır.
- Login/action token `5` veya `6`, ödeme token `33` veya `34` dönerse token yenilenir.
- `MakePayment` yanıt vermezse aynı `ExternalRrn` ile teknik iptal denenir.

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

`refund()` desteklenir. `partialRefund()` desteklenir. `reversal()` desteklenir.

## Sağlayıcıya özel işlemler

- `refund()` ve `partialRefund()` `MakeRefund` çağırır. `referenceTransactionId` satış sonrası dönen Pluxee `Rrn` olmalıdır. Tutar zorunludur. Parçalı iade yapılabilir.
- `reversal()` `TxnStatus=R` gönderir. Aynı process’teki son satış bağlamı gerekir; `referenceTransactionId` o satışın `ExternalRrn` değeridir.
- Void (`TxnStatus=V`) kullanılmaz.
- v5.3 dokümanında işlem sorgusu yoktur.

## Desteklenen para birimleri

TRY. Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

| Servis | Test | Canlı |
|--------|------|-------|
| LoginWS | `https://payment.partners.uat.pluxee.com.tr/LoginWS.svc` | `https://payment.partners.pluxee.com.tr/LoginWS.svc` |
| PaymentWS | `https://payment.partners.uat.pluxee.com.tr/PaymentWS.svc` | `https://payment.partners.pluxee.com.tr/PaymentWS.svc` |

Servisler IP kısıtlıdır. Entegrasyon için sunucu IP’si Pluxee’ye iletilmelidir.

Gateway bu anahtarı uyguluyorsa `test_mode` sağlayıcı test uçlarını seçer.

## PHP örnekleri

[`example/pluxee.php`](../../example/pluxee.php)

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
