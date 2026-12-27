[English](../en/isbank-payflex.md) | Türkçe

# İş Bankası PayFlex

## Genel bakış

İş Bankası PayFlex sanal POS’udur. SDK adı `isbank_payflex`. Ortak `PayFlexGateway` sınıfını kullanır. İş Bankası NestPay ayrıdır: [`isbank-nestpay.md`](isbank-nestpay.md).

Kart üye iş yeri formunda alınır. 3D Secure için `createThreeDForm()` / `verify()` kullanılır; ardından `pay()` tamamlanır. Non-secure satış `allow_non_secure` ister.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/isbank_payflex.php`](../../example/isbank_payflex.php).

## Gateway ID

`isbank_payflex`; `PaymentClient::isbankPayflex()` veya `PaymentClient::make('isbank_payflex')`.

## Altyapı

PayFlex

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`merchant_id`, `password`, `terminal_no`, `test_mode`, `timeout`, `allow_non_secure`, `success_url` / `failure_url`, isteğe bağlı `enrollment_url` / `vpos_url` / `search_url`, `merchant_type` ve `sub_merchant_id`.

Banka farklı uç bildirdiyse `enrollment_url`, `vpos_url` ve `search_url` ile ezilir.

`PaymentClient::isbankPayflex()` veya `make('isbank_payflex')` kullanılır.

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
| Tekrarlayan ödeme sorgu (`queryRecurring`) | — |
| Tekrarlayan ödeme güncelleme (`updateRecurring`) | — |
| Mutabakat (`settlement`) | — |
| OTP doğrulama (`verifyOtp`) | — |
| OTP yeniden gönderme (`resendOtp`) | — |
| Webhook imza doğrulama (`verifyWebhook`) | — |
| Webhook `OK` cevabı (`webhookAcknowledgement`) | — |

Tam liste için [uyumluluk matrisi](compatibility.md).

## Ödeme akışı

- Tutar SDK’da minor unit’tir: `1050` = 10.50. Bankaya `10.50` gider.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. `PayFlexCurrency` değerini alır; verilmezse `TRY` gider. `TL`, `TRY` sayılır.
- `pay()` kart ve `clientIp` ister.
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

Ön provizyon, capture, iptal, iade, kısmi iade, teknik iptal, sorgu ve tekrarlayan satış (`createRecurring`) desteklenir. Kart saklama, puan, tarım kart, taksit sorgusu, tekrarlayan ödeme sorgusu / güncellemesi ve UIService mutabakatı bu bankada yoktur; `PaymentClient` bu metotları reddeder.

## Desteklenen para birimleri

TRY, USD, EUR, GBP, JPY (`PayFlexCurrency`). Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

| Servis | Test | Canlı |
|--------|------|-------|
| 3D Enrollment | `https://sanalpos.innova.com.tr/ISBANK/MpiWeb/Enrollment.aspx` | `https://mpi.vpos.isbank.com.tr/Enrollment.aspx` |
| VPOS | `https://sanalpos.innova.com.tr/ISBANK/VposWeb/v3/Vposreq.aspx` | `https://trx.vpos.isbank.com.tr/v3/Vposreq.aspx` |
| Sorgulama | `https://sanalpos.innova.com.tr/ISBANK/UIWebService/Search.aspx` | `https://trx.vpos.isbank.com.tr/UIWebService/Search.aspx` |

`test_mode` açıkken istekler bankanın test ortamına gider, para çekilmez. Üye iş yeri, şifre ve terminal bankadan alınır.

## PHP örnekleri

[`example/isbank_payflex.php`](../../example/isbank_payflex.php)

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
