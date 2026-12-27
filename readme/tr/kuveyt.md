[English](../en/kuveyt.md) | Türkçe

# Kuveyt Türk

## Genel bakış

Kuveyt POS sanal POS’udur. SDK adı `kuveyt`. 3D Model kullanır: `createThreeDForm()` kart ister; banka HTML döner.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/kuveyt.php`](../../example/kuveyt.php).

## Gateway ID

`kuveyt`; `PaymentClient::kuveyt()` veya `PaymentClient::make('kuveyt')`.

## Altyapı

Independent

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`merchant_id`, `customer_id`, `username`, `password`, `test_mode`, `timeout`, `client_ip`, isteğe bağlı fatura / e-posta / telefon alanları, `allow_non_secure`, `payment_url`, `query_url`.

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
| OTP doğrulama (`verifyOtp`) | — |
| OTP yeniden gönderme (`resendOtp`) | — |
| Webhook imza doğrulama (`verifyWebhook`) | — |
| Webhook `OK` cevabı (`webhookAcknowledgement`) | — |

Tam liste için [uyumluluk matrisi](compatibility.md).

## Ödeme akışı

- Tutar SDK’da minor unit’tir: `14990`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`. `KuveytCurrency` değerini alır; verilmezse `TRY` gider. `TL`, `TRY` sayılır. Bankaya 4 haneli kod gider: `0949`, `0840`, `0978`.
- Hash SHA-1 + Base64’tür; `password` XML’e konmaz.
- `createThreeDForm()` bankanın HTML’ini döner.
- Callback `AuthenticationResponse` altındadır.
- `verify()` `AuthenticationResponse` hash’ini doğrular ve MD döner.
- Tahsilat `pay()` ile `mpiTransactionId` üzerinden tamamlanır.
- Non-secure satış `allow_non_secure` ister.
- İade, iptal ve sorgu SOAP kullanır.

## 3D Secure / ortak ödeme

`createThreeDForm()` / `verify()` desteklenir. 

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

`refund()` desteklenir. `partialRefund()` desteklenir. `cancel()` desteklenir. 

## İşlem sorgulama

`query()` desteklenir.

## Desteklenen para birimleri

TRY, USD, EUR (`KuveytCurrency`). Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

| Ortam | Ödeme | SOAP |
|-------|-------|------|
| Test | `https://boatest.kuveytturk.com.tr/boa.virtualpos.services/Home` | `https://boatest.kuveytturk.com.tr/BOA.Integration.WCFService/BOA.Integration.VirtualPos/VirtualPosService.svc/Basic` |
| Canlı | `https://sanalpos.kuveytturk.com.tr/ServiceGateWay/Home` | `https://boa.kuveytturk.com.tr/BOA.Integration.WCFService/BOA.Integration.VirtualPos/VirtualPosService.svc/Basic` |

`test_mode` açıkken istekler Kuveyt Türk’ün test ortamına gider, para çekilmez. Kart üye iş yeri 3D formunda girilir.

| Alan | Değer |
|------|--------|
| Mağaza no (`merchant_id`) | `496` |
| Müşteri no (`customer_id`) | `400235` |
| API kullanıcısı (`username`) | `apitest` |
| API şifresi (`password`) | `api123` |
| Test kartı | `5188 9619 3919 2544`, son kullanma `06/25`, CVV `929`, 3D şifresi `123456` |

## PHP örnekleri

[`example/kuveyt.php`](../../example/kuveyt.php)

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
