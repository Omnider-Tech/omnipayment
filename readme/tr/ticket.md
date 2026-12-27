[English](../en/ticket.md) | Türkçe

# Ticket (Edenred)

## Genel bakış

Ticket Restaurant (Edenred) yemek kartı tahsilatıdır. SDK adı `ticket`. Kart bilgisi SDK formunda istenmez; müşteri Edenred güvenli ödeme ekranında öder.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/ticket.php`](../../example/ticket.php).

## Gateway ID

`ticket`; `PaymentClient::ticket()` veya `PaymentClient::make('ticket')`.

## Altyapı

Independent

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`merchant_no`, `terminal_no`, `password`, `hash_key`, `test_mode`, `timeout` (varsayılan `30`), `success_url`, `error_url`. İsteğe bağlı: `result_post_url`, `api_base_url`, `service_id` (varsayılan `1000`).

`merchant_code`, `terminal_code`, `hash` ve `base_url` aynı alanların diğer adlarıdır. `failure_url`, `error_url` yerine kullanılabilir.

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
| İade (`refund`) | — |
| Kısmi iade (`partialRefund`) | — |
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

- Tutar SDK’da minor unit’tir: `12345` = 123.45 TL. Ticket’a kuruş gider.
- Para birimi yalnızca `TRY`.
- `order.id` sayısal `ReferenceId` / `SalesReferenceId` olur. Aynı referans ikinci kez kullanılmamalıdır.
- `pay()` ve `createPaymentForm()` `POST api/Sales/Start` çağırır. Kart istenmez.
- Start hash: `MerchantNo+TerminalNo+Password+SalesReferenceId+ReferenceId+ServiceId+TransactionAmount+HashKey`. Girdi ISO-8859-9 byte’larıyla SHA-256 hex alınır. `UserAccountId` hash’e girmez.
- Start başarısı `Success`, `Id` ve HTTPS `VposSalesUrl` ile doğrulanır. Satış URL’si `edenred.com.tr` olmalıdır.
- `pay()` `status=pending` döner. Edenred `Id` `transactionId` ve `raw.Id` içindedir; Inquiry için saklanmalıdır.
- Tarayıcı dönüşü tek başına yeterli değildir. `verifyPaymentForm()` ve `query()` `POST api/Sales/Inquiry` ile teyit eder.
- Inquiry `Status=1` ister. `amount` verilmişse `TransactionAmount` kuruş olarak eşleşmelidir.
- `verifyPaymentForm()` Start `Id` değerini `requestId` ile alır. Callback’teki `Id` kullanılmaz.

## 3D Secure / ortak ödeme

`createPaymentForm()` / `verifyPaymentForm()` desteklenir.

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

Bu sağlayıcıda iade veya iptal metodu yoktur.

## İşlem sorgulama

`query()` desteklenir.

## Sağlayıcıya özel işlemler

Ticket sanal POS canlı kullanımında iade ucu yoktur. `SupportsRefund` açılmaz.

## Desteklenen para birimleri

TRY. Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

| Ortam | API |
|-------|-----|
| Canlı | `https://virtualpos-api.edenred.com.tr` |
| Test | Edenred’in verdiği test kökü; yoksa `api_base_url` |

| İşlem | Yol |
|-------|-----|
| Satış başlat | `POST /api/Sales/Start` |
| Satış teyit | `POST /api/Sales/Inquiry` |

Sunucu IP’si Edenred tarafında tanımlı olmalıdır.

Gateway bu anahtarı uyguluyorsa `test_mode` sağlayıcı test uçlarını seçer.

## PHP örnekleri

[`example/ticket.php`](../../example/ticket.php)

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
