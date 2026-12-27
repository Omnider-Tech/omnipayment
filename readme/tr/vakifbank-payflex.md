[English](../en/vakifbank-payflex.md) | Türkçe

# Vakıfbank PayFlex

## Genel bakış

Vakıfbank PayFlex / VPOS 7/24 sanal POS’udur. SDK adı `vakifbank`. Ortak `PayFlexGateway` sınıfını kullanır. Kart üye iş yeri formunda alınır. 3D Secure için `createThreeDForm()` / `verify()` kullanılır; ardından `pay()` tamamlanır. Non-secure satış `allow_non_secure` ister. Ziraat PayFlex ayrıdır: [`ziraat-payflex.md`](ziraat-payflex.md). İş Bankası PayFlex ayrıdır: [`isbank-payflex.md`](isbank-payflex.md).

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/vakifbank_payflex.php`](../../example/vakifbank_payflex.php).

## Gateway ID

`vakifbank`; `PaymentClient::vakifbank()` veya `PaymentClient::make('vakifbank')`.

## Altyapı

PayFlex

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`merchant_id`, `password`, `terminal_no`, `test_mode`, `timeout`, `allow_non_secure`, `success_url` / `failure_url`, isteğe bağlı `merchant_type` ve `sub_merchant_id`.

Alt bayi işlemleri ayrı bir metot değildir; `merchant_type` ve `sub_merchant_id` ile açılır.

## Kimlik doğrulama

Kimlik doğrulama, Konfigürasyon bölümündeki sağlayıcı alanlarıyla yapılır. Mevcut gateway uygulaması buna uyuyorsa secret değerler ortak ödeme formuna konmaz.

## Desteklenen işlemler

| İşlem | Destek |
| --- | --- |
| Satış (`pay`) | Evet |
| 3D Secure formu (`createThreeDForm`) | Evet |
| 3D Secure doğrulama (`verify`) | Evet |
| Ortak ödeme formu (`createPaymentForm`) | — |
| Ortak ödeme doğrulama (`verifyPaymentForm`) | — |
| Ön provizyon (`preAuth`) | Evet |
| Capture (`capture`) | Evet |
| İptal (`cancel`) | Evet |
| İade (`refund`) | Evet |
| Kısmi iade (`partialRefund`) | Evet |
| Teknik iptal (`reversal`) | Evet |
| Sorgu (`query`) | Evet |
| Detaylı sorgu (`queryDetailed`) | — |
| BIN sorgu (`queryBin`) | — |
| Taksit sorgu (`queryInstallments`) | Evet |
| Taksitli satış (`vftPay`) | Evet |
| Müşteri oluşturma (`createCustomer`) | Evet |
| Müşteri güncelleme (`updateCustomer`) | Evet |
| Kart saklama (`tokenize`) | Evet |
| Kart güncelleme (`updateCard`) | Evet |
| Kart listeleme (`listCards`) | Evet |
| Kart silme (`deleteCard`) | Evet |
| Kart doğrulama (`verifyCard`) | Evet |
| Kampanya sorgu (`queryCampaigns`) | Evet |
| Puan sorgu (`queryPoints`) | Evet |
| Puan ile satış (`payWithPoints`) | Evet |
| Tarım kart satışı (`agricultureSale`) | Evet |
| Tekrarlayan ödeme (`createRecurring`) | Evet |
| Tekrarlayan ödeme sorgu (`queryRecurring`) | Evet |
| Tekrarlayan ödeme güncelleme (`updateRecurring`) | Evet |
| Mutabakat (`settlement`) | Evet |
| OTP doğrulama (`verifyOtp`) | — |
| OTP yeniden gönderme (`resendOtp`) | — |
| Webhook imza doğrulama (`verifyWebhook`) | — |
| Webhook `OK` cevabı (`webhookAcknowledgement`) | — |

Tam liste için [uyumluluk matrisi](compatibility.md).

## Ödeme akışı

- Tutar SDK’da minor unit’tir: `1050` = 10.50. Bankaya `10.50` gider.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. `PayFlexCurrency` değerini alır; verilmezse `TRY` gider. `TL`, `TRY` sayılır.
- `pay()` kart ve `clientIp` ister.
- Surcharge satış `pay()` üzerinden `surchargeAmount` ile yapılır.
- Half secure kapalıdır; 3D yalnızca full secure (`Status=Y`, `MdStatus=1`, ECI `02|05`) kabul edilir.
- Cevaptaki `TransactionId` saklanır; iptal, iade, capture ve sorgu bununla yapılır.

## 3D Secure / ortak ödeme

`createThreeDForm()` / `verify()` desteklenir. 

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

`refund()` desteklenir. `partialRefund()` desteklenir. `cancel()` desteklenir. `reversal()` desteklenir.

## İşlem sorgulama

`query()` desteklenir.

## Sağlayıcıya özel işlemler

Ön provizyon, capture, iptal, iade, kısmi iade, teknik iptal, sorgu, taksit, müşteri / kart saklama, puan, kampanya, tarım kart, tekrarlayan ödeme ve mutabakat desteklenir. Desteklenen metotlar ana README tablosundadır.

Tekrarlayan ödeme `createRecurring()` ile `RecurringFrequencyType` (`Day` / `Month` / `Year`), `RecurringFrequency`, `TriggerDate` ve `RecurringInstallmentCount` gönderir. İsteğe bağlı `endDate` `RecurringEndDate` olur. 3D enrollment için `createThreeDForm()` `isRecurring` açıkken aynı frekans tipini, bitiş tarihini ve varsa taksit sayısı ile `TriggerDate` alanını MPI’a bildirir.

## Desteklenen para birimleri

TRY, USD, EUR, GBP, JPY (`PayFlexCurrency`). Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

| Servis | Test | Canlı |
|--------|------|-------|
| 3D Enrollment | `https://3dsecuretest.vakifbank.com.tr:4443/MPIAPI/MPI_Enrollment.aspx` | `https://3dsecure.vakifbank.com.tr:4443/MPIAPI/MPI_Enrollment.aspx` |
| VPOS | `https://onlineodemetest.vakifbank.com.tr:4443/VposService/v3/Vposreq.aspx` | `https://onlineodeme.vakifbank.com.tr:4443/VposService/v3/Vposreq.aspx` |
| UIService | `https://onlineodemetest.vakifbank.com.tr:4443/UIService/` | `https://onlineodeme.vakifbank.com.tr:4443/UIService/` |

Gateway bu anahtarı uyguluyorsa `test_mode` sağlayıcı test uçlarını seçer.

## PHP örnekleri

[`example/vakifbank_payflex.php`](../../example/vakifbank_payflex.php)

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
