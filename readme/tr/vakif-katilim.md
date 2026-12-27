[English](../en/vakif-katilim.md) | Türkçe

# Vakıf Katılım

## Genel bakış

Vakıf Katılım sanal POS’udur. SDK adı `vakif_katilim`. 3D Model API’de kart üye işyerinde alınır; ortak ödeme sayfasında kart banka formunda alınır.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/vakif_katilim.php`](../../example/vakif_katilim.php).

## Gateway ID

`vakif_katilim`; `PaymentClient::vakifKatilim()` veya `PaymentClient::make('vakif_katilim')`.

## Altyapı

Independent

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`merchant_id`, `customer_id`, `username`, `password`, isteğe bağlı `sub_merchant_id`, `test_mode`, `timeout`, `client_ip`, `success_url` / `error_url` (3D Model / ortak ödeme `pay()` ve 3D provizyon için gerekli), isteğe bağlı `payment_url` / `api_base_url`, `allow_non_secure`, `mail_order`, `payment_type` (`1` satış, `2` fatura), `identity_tax_number` (sigorta mail order).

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
| Kart saklama (`tokenize`) | Evet |
| Kart güncelleme (`updateCard`) | — |
| Kart listeleme (`listCards`) | Evet |
| Kart silme (`deleteCard`) | Evet |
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
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`. `VakifKatilimCurrency` değerini alır; verilmezse `TRY` gider. `TL`, `TRY` sayılır. Bankaya 4 haneli kod gider: `0949`, `0840`, `0978`, `0826`, `0392`, `0810`.
- `createThreeDForm()` kart ister; XML `ThreeDModelPayGate` adresine gider ve banka HTML döner.
- `verify()` 3D dönüşünü doğrular ve `MD` değerini `mpiTransactionId` olarak verir. Tahsilat `pay()` ile `mpiTransactionId` gönderilerek `ThreeDModelProvisionGate` üzerinden tamamlanır.
- Kart yoksa `pay()` ve `createPaymentForm()` ortak ödeme formunu üretir.
- Kart ile `pay()` varsayılan olarak 3D Model form üretir. `mail_order` açıksa açık kart `MailOrderSale` (`TransactionSecurity=1`) kullanılır. `allow_non_secure` açıksa `Non3DPayGate` (`TransactionSecurity=5`) kullanılır. İkisi birden açıksa mail order seçilir.
- Sigorta mail order: kart numarası `123456*7890` biçimindeyse `MailOrderSale` gider; `identity_tax_number` TCKN/VKN olarak `IdentityTaxNumber` alanına yazılır.
- Fatura ödemesi için `payment_type` `2` gönderilir. İptalde `PaymentType` `3` olur. Bu uçlar yetkili üye işyerleri içindir.
- Ortak ödeme formunda `HashPassword`, `HashData` ve `TransactionSecurity=3` gider; açık `password` konmaz.
- `verifyPaymentForm()` callback’i doğrular; MD varsa provizyon alır, ardından sipariş sorgular. `MerchantOrderId` ve varsa `HashData` doğrulanır.
- `query()` sipariş numarasıyla `SelectOrderByMerchantOrderId` çağırır. `startDate` ve `endDate` verilirse `SelectOrder` kullanılır; aralık en fazla 90 gündür. `amount` alt/üst limit, `authCode` `ProvNumber`, `orderId` `OrderNo` olur. Birden fazla `OrderContract` `transactions` listesine yazılır.
- `queryDetailed()` sipariş numarasıyla `SelectOrder` çağırır ve hareket satırlarını okur. `LastOrderStatus=5` veya `DrawbackAmount` iade, `LastOrderStatus=6` iptaldir.
- Sorgu tutarı `FirstAmount` ondalık TL gelir; SDK bunu minor unit’e çevirir.
- `preAuth()` kart ile `PreAuthorizaten` çağırır. Capture tutarı yetkili tutara eşitse `PreAuthorizationClose`, küçükse `PreAuthorizationPartialClose` kullanır.
- Sorgu durumu `authorized` ise `cancel()` `PreAuthorizationReversal`, `refund()` `PreAuthorizationDrawBack` çağırır. Satış iptali `SaleReversal`, iade `DrawBack` kullanır.
- İptal, iade ve capture önce sorgu yapıp `OrderId` alır.
- Kart saklama: `tokenize()` `CardSave` ile `CardGuid` alır (`panCode`). `listCards()` `CardSelectAll` kullanır; `panCode` verilirse `CardSelect` çağrılır. `deleteCard()` `CardDelete` çağırır. Bankada müşteri oluşturma ve kart güncelleme yoktur.
- Kayıtlı kart satışı `pay()` ile `panCode` (`CardGuid`) gönderilince `MailOrderSale` üzerinden yapılır.

## 3D Secure / ortak ödeme

`createThreeDForm()` / `verify()` desteklenir. `createPaymentForm()` / `verifyPaymentForm()` desteklenir.

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

`refund()` desteklenir. `partialRefund()` desteklenir. `cancel()` desteklenir. 

## İşlem sorgulama

`query()` desteklenir. `queryDetailed()` de desteklenir.

## Desteklenen para birimleri

TRY, USD, EUR, GBP, JPY, RUB (`VakifKatilimCurrency`). Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

| Yüzey | Uç |
|-------|-----|
| Ortak ödeme | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/CommonPaymentPage/CommonPaymentPage` |
| 3D Model | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/ThreeDModelPayGate` |
| 3D provizyon | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/ThreeDModelProvisionGate` |
| Non3D satış | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/Non3DPayGate` |
| Mail order | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/MailOrderSale` |
| Ön provizyon | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/PreAuthorizaten` |
| Ön provizyon kapama | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/PreAuthorizationClose` |
| Ön provizyon kısmi kapama | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/PreAuthorizationPartialClose` |
| Ön provizyon iptali | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/PreAuthorizationReversal` |
| Ön provizyon iadesi | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/PreAuthorizationDrawBack` |
| Satış iptali | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/SaleReversal` |
| İade | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/DrawBack` |
| Kısmi iade | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/PartialDrawBack` |
| Tarih aralıklı sipariş listesi | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/SelectOrder` |
| Sipariş sorgu | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/SelectOrderByMerchantOrderId` |
| Sipariş hareket dökümü | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/SelectOrder` |
| Kart saklama | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/CardSave` |
| Kart sorgulama | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/CardSelect` |
| Kart listeleme | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/CardSelectAll` |
| Kart silme | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/CardDelete` |
| Kayıtlı kart satış | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/MailOrderSale` |
| API | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home` |

Bankanın herkese açık test hesabı yoktur; test mağazası bankadan istenir.

Gateway bu anahtarı uyguluyorsa `test_mode` sağlayıcı test uçlarını seçer.

## PHP örnekleri

[`example/vakif_katilim.php`](../../example/vakif_katilim.php)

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
