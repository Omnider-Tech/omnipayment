[English](../en/qnb-payfor.md) | Türkçe

# QNB PayFor

## Genel bakış

QNB PayFor sanal POS’udur. SDK adı `qnb_payfor`. Yeni QNB PayFor hesabı içindir. Eski QNB NestPay ayrıdır: [`qnb-nestpay.md`](qnb-nestpay.md). `make('finansbank_payfor')` aynı gateway’dir.

Varsayılan model `3DHost` ortak ödeme sayfasıdır; `createPaymentForm()` kart istemez. Klasik 3D (`3DModel`), 3D Pay (`3DPay`) ve Non3D de desteklenir.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/qnb_payfor.php`](../../example/qnb_payfor.php).

## Gateway ID

`qnb_payfor`; `PaymentClient::qnbPayfor()` veya `PaymentClient::make('qnb_payfor')`. `finansbank_payfor` alias’ı aynı gateway’e çözülür.

## Altyapı

PayFor

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`merchant_id`, `user_code`, iade / iptal / sorgu / capture / Non3D / klasik 3D provizyon için `user_pass`, `merchant_pass`, `mbr_id` (varsayılan `5`), `test_mode`, `timeout`, `lang`, `success_url` / `error_url`, isteğe bağlı `payment_url` / `gateway_3d_url` / `api_base_url`, `secure_type`, `allow_non_secure`.

`PaymentClient::qnbPayfor()` veya `make('qnb_payfor')` kullanılır.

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

- Tutar SDK’da minor unit’tir. PayFor’a kırpılmış ondalık gider: `14990` → `149.9`, `100` → `1`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`. `TL`, `TRY` sayılır. Verilmezse `TRY` gider.
- Form SHA-1 + Base64 ile imzalanır; `merchant_pass` ve `user_pass` forma konmaz.
- `verifyPaymentForm()` `ResponseHash`, `MerchantID`, `OrderId` ve tutar doğrular; ardından `OrderInquiry` ile teyit eder. Callback yoksa boş `payload` ile aynı sorguya düşer.
- `createThreeDForm()` kart ister. `secure_type` `3DPay` ise form `3DPay` gider; aksi halde klasik `3DModel` gider. Kart son kullanma `MMYY` gider.
- Klasik 3D dönüşünde `verify()` `3DStatus=1` ise `3DModelPayment` ile `RequestGuid` üzerinden provizyon yapar. 3D Pay dönüşünde banka tahsilatı tamamlar; `verify()` hash ve `OrderInquiry` ile teyit eder.
- Kartlı `pay()` varsayılan olarak 3D form döner. Non3D satış `allow_non_secure` ister.
- `queryDetailed()` `Report` / `TxnHistory` hareket dökümünü döner.
- Ön provizyon, capture, iptal, iade ve sorgu desteklenir. İade, iptal, sorgu, capture, Non3D ve klasik 3D provizyon `user_pass` ister.

## 3D Secure / ortak ödeme

`createThreeDForm()` / `verify()` desteklenir. `createPaymentForm()` / `verifyPaymentForm()` desteklenir.

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

`refund()` desteklenir. `partialRefund()` desteklenir. `cancel()` desteklenir. 

## İşlem sorgulama

`query()` desteklenir. `queryDetailed()` de desteklenir.

## Desteklenen para birimleri

TRY, USD, EUR, GBP, JPY, RUB (`PayForCurrency`). Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

| Ortam | 3DHost | 3D / 3D Pay | API |
|-------|--------|-------------|-----|
| Test | `https://vpostest.qnb.com.tr/Gateway/3DHost.aspx` | `https://vpostest.qnb.com.tr/Gateway/Default.aspx` | `https://vpostest.qnb.com.tr/Gateway/XMLGate.aspx` |
| Canlı | `https://vpos.qnb.com.tr/Gateway/3DHost.aspx` | `https://vpos.qnb.com.tr/Gateway/Default.aspx` | `https://vpos.qnb.com.tr/Gateway/XMLGate.aspx` |

`test_mode` açıkken istekler bankanın test ortamına gider, para çekilmez. Hosting modelinde kart ortak ödeme sayfasında girilir; klasik 3D, 3D Pay ve Non3D kartı istekte alır.

| Alan | Değer |
|------|--------|
| Üye iş yeri (`merchant_id`) | `085300000009704` |
| API kullanıcısı (`user_code`) | `QNB_API_KULLANICI_3DPAY` |
| API şifresi (`user_pass`) | `UcBN0` |
| 3D anahtarı (`merchant_pass`) | `12345678` |
| Kurum kodu (`mbr_id`) | `5` |
| Test kartı | `4155 6501 0041 6111`, son kullanma `01/28`, CVV `123` |

## PHP örnekleri

[`example/qnb_payfor.php`](../../example/qnb_payfor.php)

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
