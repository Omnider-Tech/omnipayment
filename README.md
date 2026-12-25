# omnipayment/php

**omnipayment**, PHP uygulamalarının yerli ve yabancı kart ödemelerini tek bir istemci üzerinden alması için yazılmış public bir SDK’dır.

Uygulama kodu bankaya özel XML, hash veya uç adresleriyle uğraşmaz. `PaymentClient` üzerinden satış, 3D Secure, iptal, iade, sorgu ve bankanın desteklediği ek işlemler çağrılır. Her banka aynı sözleşme ile eklenir; yeni bir banka geldiğinde uygulama tarafındaki çağrı yüzeyi değişmez.

Bu paket bağımsızdır. Başka bir ürün veya SDK’ya bağlı değildir.

İlk uygulanan banka **Vakıfbank** (PayFlex / VPOS 7/24). Yemek kartı olarak **Setcard** ve **Multinet** eklendi. Sanal POS olarak **Akbank** (yeni JSON), **Garanti BBVA** (Garanti Virtual POS), **Kuveyt Türk** (Kuveyt POS) ve **Vakıf Katılım** ile NestPay bankaları vardır: Akbank NestPay, İş Bankası, Halkbank, Ziraat, TEB, QNB, ING, Şekerbank, Anadolubank. NestPay bankaları ortak `NestPayGateway` sınıfını kullanır. PayFor bankaları ortak `PayForGateway` sınıfını kullanır: QNB PayFor, Enpara, Ziraat Katılım. Eski QNB NestPay hesabı `qnb_nestpay` olarak kalır. Harici ödeme kuruluşu olarak **iyzico** vardır; banka tablosuna dahil değildir.

Kullanım örnekleri ve örnek cevaplar: [`example/`](example/).

## Ne sağlar

- Tek `PaymentClient` ile banka / yemek kartı / ödeme kuruluşu seçimi (`vakifbank`, `setcard`, `multinet`, `akbank`, `garanti`, `kuveyt`, `vakif_katilim`, `akbank_nestpay`, `isbank_nestpay`, `halkbank_nestpay`, `ziraat_nestpay`, `teb_nestpay`, `qnb_nestpay`, `finansbank_nestpay`, `ingbank_nestpay`, `sekerbank_nestpay`, `anadolubank_nestpay`, `qnb_payfor`, `finansbank_payfor`, `enpara_payfor`, `ziraat_katilim_payfor`, `iyzico`)
- Tutarların minor unit tutulması (`1050` = 10.50)
- 3D Secure, non-secure satış, ön provizyon, iptal, iade, sorgu
- Bankaya özel yetenekler: taksit, kart saklama, puan, tarım kart, recurring, mutabakat
- Setcard QR tahsilat, sipariş sorgu, iade, teknik iptal ve Web 1.2 form
- Multinet 3D form tahsilat, işlem sorgu, iptal, iade ve teknik iptal
- Akbank 3D Pay Hosting form tahsilat, sipariş dökümü, iptal ve iade
- NestPay 3D Pay Hosting form, ORDERSTATUS sorgu, iptal, iade, ön provizyon ve capture
- PayFor 3DHost form, OrderInquiry sorgu, Void iptal, Refund iade, PreAuth ve PostAuth
- Garanti 3D Ortak Ödeme form, `orderinq` sorgu, `void` iptal, `refund` iade, `preauth` ve `postauth`
- Kuveyt Türk 3D Model form, SOAP sorgu, iptal ve iade
- Vakıf Katılım ortak ödeme form, sipariş sorgu, iptal, iade ve capture
- iyzico Checkout Form, Non3D, 3D, taksit, BIN, kart saklama, Pay with iyzico, Link, pazaryeri, raporlama, abonelik, PayPos ve health check
- Mock HTTP testleri; gerçek merchant şifresi, PAN ve CVV repoya girmez

## Gereksinimler

- PHP **8.2+**
- Composer 2
- ext-json, ext-simplexml, ext-mbstring

## Kurulum

```bash
composer require omnipayment/php
```

Paket Packagist’te yayınlanana kadar yerel path ile kurulabilir.

## Desteklenen bankalar ve metotlar

Yeni banka eklendiğinde bu tabloya bir sütun eklenir. İlk sütun işlemin ne yaptığını, parantez içi `PaymentClient` metodunu gösterir. `Evet` ilgili bankanın o işlemi desteklediğini gösterir.

| İşlem | Vakıfbank | Setcard | Multinet | Akbank | Garanti | Kuveyt | Vakıf Katılım | NestPay bankaları | PayFor bankaları |
|-------|-----------|---------|----------|--------|---------|--------|---------------|-------------------|------------------|
| Satış (`pay`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| 3D Secure formu oluşturma (`createThreeDForm`) | Evet | — | — | — | — | Evet | — | — | — |
| 3D Secure dönüş doğrulama (`verify`) | Evet | — | — | — | — | Evet | — | — | — |
| Ortak ödeme formu oluşturma (`createPaymentForm`) | — | Evet | Evet | Evet | Evet | — | Evet | Evet | Evet |
| Ortak ödeme formu dönüş doğrulama (`verifyPaymentForm`) | — | Evet | Evet | Evet | Evet | — | Evet | Evet | Evet |
| Ön provizyon (`preAuth`) | Evet | — | — | — | Evet | — | — | Evet | Evet |
| Provizyon kapama (`capture`) | Evet | — | — | — | Evet | — | Evet | Evet | Evet |
| İptal (`cancel`) | Evet | — | — | Evet | Evet | Evet | Evet | Evet | Evet |
| İade (`refund`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Kısmi iade (`partialRefund`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Teknik iptal (`reversal`) | Evet | Evet | Evet | — | — | — | — | — | — |
| İşlem sorgulama (`query`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Detaylı işlem sorgulama (`queryDetailed`) | — | Evet | — | — | — | — | — | — | — |
| Taksit sorgulama (`queryInstallments`) | Evet | — | — | — | — | — | — | — | — |
| Vade farklı taksitli satış (`vftPay`) | Evet | — | — | — | — | — | — | — | — |
| Müşteri oluşturma (`createCustomer`) | Evet | — | — | — | — | — | — | — | — |
| Müşteri güncelleme (`updateCustomer`) | Evet | — | — | — | — | — | — | — | — |
| Kart kaydetme (`tokenize`) | Evet | — | — | — | — | — | — | — | — |
| Kayıtlı kart güncelleme (`updateCard`) | Evet | — | — | — | — | — | — | — | — |
| Kayıtlı kartları listeleme (`listCards`) | Evet | — | — | — | — | — | — | — | — |
| Kayıtlı kart silme (`deleteCard`) | Evet | — | — | — | — | — | — | — | — |
| Kart doğrulama (`verifyCard`) | Evet | — | — | — | — | — | — | — | — |
| Kampanya sorgulama (`queryCampaigns`) | Evet | — | — | — | — | — | — | — | — |
| Puan sorgulama (`queryPoints`) | Evet | — | — | — | — | — | — | — | — |
| Puan ile satış (`payWithPoints`) | Evet | — | — | — | — | — | — | — | — |
| Tarım kart satışı (`agricultureSale`) | Evet | — | — | — | — | — | — | — | — |
| Esnek vadeli tarım kart satışı (`agricultureFlexSale`) | Evet | — | — | — | — | — | — | — | — |
| Tarım kart limit sorgulama (`agricultureLimit`) | Evet | — | — | — | — | — | — | — | — |
| Tarım kart vade planı sorgulama (`agriculturePlan`) | Evet | — | — | — | — | — | — | — | — |
| Esnek vadeli tarım kart iadesi (`agricultureFlexRefund`) | Evet | — | — | — | — | — | — | — | — |
| Tekrarlayan ödeme oluşturma (`createRecurring`) | Evet | — | — | — | — | — | — | — | — |
| Tekrarlayan ödeme sorgulama (`queryRecurring`) | Evet | — | — | — | — | — | — | — | — |
| Tekrarlayan ödeme güncelleme (`updateRecurring`) | Evet | — | — | — | — | — | — | — | — |
| Mutabakat özeti (`settlement`) | Evet | — | — | — | — | — | — | — | — |
| Mutabakat detayı (`settlementDetail`) | Evet | — | — | — | — | — | — | — | — |
| Açık gün sonu sorgulama (`openBatch`) | Evet | — | — | — | — | — | — | — | — |

### NestPay bankaları

Bu bankalar ortak `NestPayGateway` sınıfını kullanır. İlk sütun işlemin ne yaptığını, parantez içi `PaymentClient` metodunu gösterir. `Evet` ilgili bankanın o işlemi desteklediğini gösterir. `finansbank_nestpay`, QNB ile aynı gateway’dir.

| İşlem | Akbank NestPay | İş Bankası | Halkbank | Ziraat | TEB | QNB | ING | Şekerbank | Anadolubank |
|-------|----------------|------------|----------|--------|-----|-----|-----|-----------|-------------|
| Satış (`pay`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| 3D Secure formu oluşturma (`createThreeDForm`) | — | — | — | — | — | — | — | — | — |
| 3D Secure dönüş doğrulama (`verify`) | — | — | — | — | — | — | — | — | — |
| Ortak ödeme formu oluşturma (`createPaymentForm`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Ortak ödeme formu dönüş doğrulama (`verifyPaymentForm`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Ön provizyon (`preAuth`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Provizyon kapama (`capture`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| İptal (`cancel`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| İade (`refund`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Kısmi iade (`partialRefund`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Teknik iptal (`reversal`) | — | — | — | — | — | — | — | — | — |
| İşlem sorgulama (`query`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Detaylı işlem sorgulama (`queryDetailed`) | — | — | — | — | — | — | — | — | — |
| Taksit sorgulama (`queryInstallments`) | — | — | — | — | — | — | — | — | — |
| Vade farklı taksitli satış (`vftPay`) | — | — | — | — | — | — | — | — | — |
| Müşteri oluşturma (`createCustomer`) | — | — | — | — | — | — | — | — | — |
| Müşteri güncelleme (`updateCustomer`) | — | — | — | — | — | — | — | — | — |
| Kart kaydetme (`tokenize`) | — | — | — | — | — | — | — | — | — |
| Kayıtlı kart güncelleme (`updateCard`) | — | — | — | — | — | — | — | — | — |
| Kayıtlı kartları listeleme (`listCards`) | — | — | — | — | — | — | — | — | — |
| Kayıtlı kart silme (`deleteCard`) | — | — | — | — | — | — | — | — | — |
| Kart doğrulama (`verifyCard`) | — | — | — | — | — | — | — | — | — |
| Kampanya sorgulama (`queryCampaigns`) | — | — | — | — | — | — | — | — | — |
| Puan sorgulama (`queryPoints`) | — | — | — | — | — | — | — | — | — |
| Puan ile satış (`payWithPoints`) | — | — | — | — | — | — | — | — | — |
| Tarım kart satışı (`agricultureSale`) | — | — | — | — | — | — | — | — | — |
| Esnek vadeli tarım kart satışı (`agricultureFlexSale`) | — | — | — | — | — | — | — | — | — |
| Tarım kart limit sorgulama (`agricultureLimit`) | — | — | — | — | — | — | — | — | — |
| Tarım kart vade planı sorgulama (`agriculturePlan`) | — | — | — | — | — | — | — | — | — |
| Esnek vadeli tarım kart iadesi (`agricultureFlexRefund`) | — | — | — | — | — | — | — | — | — |
| Tekrarlayan ödeme oluşturma (`createRecurring`) | — | — | — | — | — | — | — | — | — |
| Tekrarlayan ödeme sorgulama (`queryRecurring`) | — | — | — | — | — | — | — | — | — |
| Tekrarlayan ödeme güncelleme (`updateRecurring`) | — | — | — | — | — | — | — | — | — |
| Mutabakat özeti (`settlement`) | — | — | — | — | — | — | — | — | — |
| Mutabakat detayı (`settlementDetail`) | — | — | — | — | — | — | — | — | — |
| Açık gün sonu sorgulama (`openBatch`) | — | — | — | — | — | — | — | — | — |

### PayFor bankaları

Bu bankalar ortak `PayForGateway` sınıfını kullanır. İlk sütun işlemin ne yaptığını, parantez içi `PaymentClient` metodunu gösterir. `Evet` ilgili bankanın o işlemi desteklediğini gösterir. `finansbank_payfor`, QNB PayFor ile aynı gateway’dir. Eski QNB NestPay hesabı `qnb_nestpay` olarak kalır.

| İşlem | QNB PayFor | Enpara | Ziraat Katılım |
|-------|------------|--------|----------------|
| Satış (`pay`) | Evet | Evet | Evet |
| 3D Secure formu oluşturma (`createThreeDForm`) | — | — | — |
| 3D Secure dönüş doğrulama (`verify`) | — | — | — |
| Ortak ödeme formu oluşturma (`createPaymentForm`) | Evet | Evet | Evet |
| Ortak ödeme formu dönüş doğrulama (`verifyPaymentForm`) | Evet | Evet | Evet |
| Ön provizyon (`preAuth`) | Evet | Evet | Evet |
| Provizyon kapama (`capture`) | Evet | Evet | Evet |
| İptal (`cancel`) | Evet | Evet | Evet |
| İade (`refund`) | Evet | Evet | Evet |
| Kısmi iade (`partialRefund`) | Evet | Evet | Evet |
| Teknik iptal (`reversal`) | — | — | — |
| İşlem sorgulama (`query`) | Evet | Evet | Evet |
| Detaylı işlem sorgulama (`queryDetailed`) | — | — | — |
| Taksit sorgulama (`queryInstallments`) | — | — | — |
| Vade farklı taksitli satış (`vftPay`) | — | — | — |
| Müşteri oluşturma (`createCustomer`) | — | — | — |
| Müşteri güncelleme (`updateCustomer`) | — | — | — |
| Kart kaydetme (`tokenize`) | — | — | — |
| Kayıtlı kart güncelleme (`updateCard`) | — | — | — |
| Kayıtlı kartları listeleme (`listCards`) | — | — | — |
| Kayıtlı kart silme (`deleteCard`) | — | — | — |
| Kart doğrulama (`verifyCard`) | — | — | — |
| Kampanya sorgulama (`queryCampaigns`) | — | — | — |
| Puan sorgulama (`queryPoints`) | — | — | — |
| Puan ile satış (`payWithPoints`) | — | — | — |
| Tarım kart satışı (`agricultureSale`) | — | — | — |
| Esnek vadeli tarım kart satışı (`agricultureFlexSale`) | — | — | — |
| Tarım kart limit sorgulama (`agricultureLimit`) | — | — | — |
| Tarım kart vade planı sorgulama (`agriculturePlan`) | — | — | — |
| Esnek vadeli tarım kart iadesi (`agricultureFlexRefund`) | — | — | — |
| Tekrarlayan ödeme oluşturma (`createRecurring`) | — | — | — |
| Tekrarlayan ödeme sorgulama (`queryRecurring`) | — | — | — |
| Tekrarlayan ödeme güncelleme (`updateRecurring`) | — | — | — |
| Mutabakat özeti (`settlement`) | — | — | — |
| Mutabakat detayı (`settlementDetail`) | — | — | — |
| Açık gün sonu sorgulama (`openBatch`) | — | — | — |

Vakıfbank alt bayi işlemleri ayrı bir metot değildir; config içindeki `merchant_type` ve `sub_merchant_id` ile açılır.

Surcharge satış `pay()` üzerinden `surchargeAmount` ile yapılır. Half secure kapalıdır; 3D yalnızca full secure (`Status=Y`, `MdStatus=1`, ECI `02|05`) kabul edilir.

Setcard `pay()` kart istemez; `order.id` zorunludur. Cevap `status=pending` döner, QR `qrCode` alanındadır. Tahsilat `query()` ile kesinleşir; `orderId` ve `amount` gerekir. `PAY00001` pending sayılır. İade `refund()` / `partialRefund()` ile yapılır; `referenceTransactionId` OrderQuery `transactionid`, ayrıca `orderId` gerekir. Kısmi iade tutarı iade edilecek tutardır. Teknik iptal `reversal()` ile aynı referans ve `orderId` ister. `queryDetailed()` satış, iade ve net tutarı minor unit olarak döner; `orderId` yeterlidir. Web 1.2 için `createPaymentForm()` HTML form üretir; `verifyPaymentForm()` callback hash’ini doğrular ve `OrderQuery` ile teyit eder.

Multinet `pay()` ve `createPaymentForm()` kart istemez. Kart, cüzdan ve OTP Multinet 3D sayfasında alınır. Aynı `order.id` / `transferClientRequestRefNo` ikinci kez kullanılmamalıdır.

Akbank `pay()` ve `createPaymentForm()` kart istemez. Kart ve 3D Secure Akbank ortak ödeme sayfasında alınır. Aynı `order.id` ikinci kez kullanılmamalıdır. İade, iptal ve sorgu `rrn` ile değil `orderId` ile yapılır.

Akbank NestPay eski `sanalakpos.com` hesabı içindir. `akbank` ile aynı işyeri değildir. Diğer NestPay bankaları aynı config ve aynı metotları kullanır; yalnızca gateway adı ve canlı uç değişir. `pay()` ve `createPaymentForm()` kart istemez. İade, iptal, sorgu ve capture XML API kullanıcısı ister.

PayFor bankaları aynı config ve aynı metotları kullanır; yalnızca gateway adı, kurum kodu ve uç değişir. `qnb_payfor` yeni QNB PayFor hesabı içindir; `qnb_nestpay` ile aynı işyeri değildir. Enpara, QNB PayFor uçlarını kullanır. Ziraat Katılım kendi PayFor uçlarını kullanır; Ziraat Bankası NestPay hesabı `ziraat_nestpay` olarak kalır. `pay()` ve `createPaymentForm()` kart istemez. Kart ve 3D Secure ortak ödeme sayfasında alınır. İade, iptal, sorgu ve capture `user_pass` ister.

Garanti `pay()` ve `createPaymentForm()` kart istemez. Kart ve 3D Secure Garanti Ortak Ödeme sayfasında alınır. Aynı `order.id` ikinci kez kullanılmamalıdır. İade, iptal, sorgu ve capture XML API şifresi ister. İptal ve iade `PROVRFN`, satış / sorgu / capture `PROVAUT` kullanır.

Kuveyt Türk 3D Model kullanır. `createThreeDForm()` kart ister; banka HTML döner. `verify()` `AuthenticationResponse` hash’ini doğrular ve MD döner. Tahsilat `pay()` ile `mpiTransactionId` üzerinden tamamlanır. Non-secure satış `allow_non_secure` ister. İade, iptal ve sorgu SOAP kullanır.

Vakıf Katılım `pay()` ve `createPaymentForm()` kart istemez. Kart ve 3D Secure ortak ödeme sayfasında alınır. `verifyPaymentForm()` callback’i doğrular; MD varsa provizyon alır, ardından sipariş sorgular. İptal, iade ve capture önce sorgu yapıp `OrderId` alır.

Multinet config alanları: `merchant_id` (kısa ise soldan `0` ile 6 haneye tamamlanır), `terminal_id`, `salt_key`, `merchant_product_id` (varsayılan `142`), `test_mode`, `timeout`, `success_url` / `error_url` (`pay()` için gerekli), hazır `token` veya Login için `app_token` / `email` / `password`, isteğe bağlı `payment_url` / `api_base_url`.

Tutar SDK’da minor unit’tir: `1000` = 10.00 TL. Multinet’e `1000TRY` gider.

`createPaymentForm()` HTML form döner. `fields.requestId` ve `fields.transferClientRequestRefNo` saklanmalıdır. `pay()` aynı formu üretir; cevap `status=pending` olur, HTML `raw['html']`, takip id `raw['requestId']` içindedir. `pay()` için config `success_url` / `error_url` HTTPS olmalıdır.

`verifyPaymentForm()` `hasError`, `resultCode`, `responseSign` ve kayıtlı `requestId` doğrular; ardından `GetValidTransactionInfo` ile teyit eder. Sorgu henüz kayıt bulamazsa cevap `pending` kalır. Callback yoksa boş `payload` ile aynı sorguya düşer. Kullanım: [`example/multinet.php`](example/multinet.php).

Sorgu başarısı `ResultCode=0`, `State=1` ve `Process=1` ister; `amount` verilmişse tutar da eşleşmelidir. `65510` ve `22161` pending sayılır. İade önce sorgu yapar: parçalı `reason=9`, tam tutar ve `Cancelable` ise `reason=2`, yalnızca `IsRefundable` ise `reason=4`. `reason=2` başarısız olur ve satış hâlâ iade edilebilirse `reason=4` bir kez daha denenir. Teknik iptal `reversal()` client referansı ister (`reason=3`).

Akbank config alanları: `merchant_safe_id` ve `terminal_safe_id` (32 karakter), `secret_key`, isteğe bağlı `sub_merchant_id`, `test_mode`, `timeout`, `lang`, `success_url` / `error_url` (`pay()` için gerekli), isteğe bağlı `payment_url` / `api_base_url`.

Tutar SDK’da minor unit’tir: `14990` = 149.90 TL. Akbank’a `"149.90"` gider. `createPaymentForm()` HTML form döner; `secret_key` forma konmaz. `pay()` aynı formu üretir; cevap `status=pending` olur. `verifyPaymentForm()` `hash` / `hashParams` doğrular; ardından `1010` dökümü ile teyit eder. Callback yoksa boş `payload` ile aynı sorguya düşer. `cancel()` gün sonundan önce `1003` gönderir. `refund()` tutar yoksa dökümden kalan tutarı hesaplar. Kullanım: [`example/akbank.php`](example/akbank.php).

### Yeni Akbank test ortamı

`test_mode` açıkken istekler Akbank’ın test ortamına gider, para çekilmez. Aşağıdaki üye iş yeri, terminal ve gizli anahtar Akbank’ın herkese açık test bilgileridir. Kart ve 3D Secure ortak ödeme sayfasında girilir.

| Alan | Değer |
|------|--------|
| Merchant Safe ID (`merchant_safe_id`) | `2023090417500272654BD9A49CF07574` |
| Terminal Safe ID (`terminal_safe_id`) | `2023090417500284633D137A249DBBEB` |
| Gizli anahtar (`secret_key`) | `3230323330393034313735303032363031353172675f357637355f3273387373745f7233725f73323333383737335f323272383774767276327672323531355f` |
| Test kartı | `4355 0930 0031 5232`, son kullanma `01/28`, CVV `264`, 3D şifresi `123456` |

Test ortamının ödeme sayfası açılır ve dönüşler imzalıdır. 3D Secure adımı zaman zaman `BKM 3DS Server Doğrulama Yapılamadı` ile sonuçlanabilir. İade, iptal ve sorgu API’si üye iş yerinin IP adresine açılır.

NestPay config alanları (`akbank_nestpay`, `isbank_nestpay`, `halkbank_nestpay`, `ziraat_nestpay`, `teb_nestpay`, `qnb_nestpay`, `ingbank_nestpay`, `sekerbank_nestpay`, `anadolubank_nestpay`): `client_id`, `store_key`, iade / iptal / sorgu / capture için `username` / `password`, `test_mode`, `timeout`, `lang`, `success_url` / `error_url`, isteğe bağlı `notify_url`, `payment_url`, `api_base_url`.

NestPay tutarı da ondalık gider: `14990` → `149.90`. Form ver3 SHA-512 ile imzalanır; `store_key` forma konmaz. `verifyPaymentForm()` `HASH`, `clientid`, `oid` ve `amount` doğrular; ardından `ORDERSTATUS` ile teyit eder. Callback alan adları olduğu gibi verilmelidir; PHP `$_POST` noktalı adları alt çizgiye çevirebilir.

### NestPay test ortamı

`test_mode` açıkken istekler Payten’in test ortamına gider, para çekilmez. Kart ve 3D Secure ortak ödeme sayfasında girilir.

| Alan | Değer |
|------|--------|
| Mağaza no (`client_id`) | `700655000200` |
| Store key (`store_key`) | `TRPS0200` |
| API kullanıcısı (`username` / `password`) | `ISBANKAPI` / `ISBANK07` |
| Test kartı | `4546 7112 3456 7894`, son kullanma `12/26`, CVV `000` |

PayFor config alanları (`qnb_payfor`, `finansbank_payfor`, `enpara_payfor`, `ziraat_katilim_payfor`): `merchant_id`, `user_code`, iade / iptal / sorgu / capture için `user_pass`, `merchant_pass`, `mbr_id` (QNB / Enpara `5`, Ziraat Katılım `12`), `test_mode`, `timeout`, `lang`, `success_url` / `error_url`, isteğe bağlı `payment_url` / `api_base_url`.

PayFor tutarı ondalık gider; gereksiz sıfırlar kırpılır: `14990` → `149.9`, `100` → `1`. Form SHA-1 + Base64 ile imzalanır; `merchant_pass` ve `user_pass` forma konmaz. `verifyPaymentForm()` `ResponseHash`, `MerchantID`, `OrderId` ve tutar doğrular; ardından `OrderInquiry` ile teyit eder. Callback yoksa boş `payload` ile aynı sorguya düşer.

### PayFor test ortamı

`test_mode` açıkken istekler bankanın test ortamına gider, para çekilmez. Kart ve 3D Secure ortak ödeme sayfasında girilir.

| Alan | Değer |
|------|--------|
| Üye iş yeri (`merchant_id`) | `085300000009704` |
| API kullanıcısı (`user_code`) | `QNB_API_KULLANICI_3DPAY` |
| API şifresi (`user_pass`) | `UcBN0` |
| 3D anahtarı (`merchant_pass`) | `12345678` |
| Kurum kodu (`mbr_id`) | `5` |
| Test kartı | `4155 6501 0041 6111`, son kullanma `01/28`, CVV `123` |

Bu herkese açık test hesabı QNB PayFor içindir. Enpara ve Ziraat Katılım kendi üye iş yeri bilgilerini ister.

Garanti config alanları: `merchant_id`, `terminal_id`, `password` (veya `prov_password`), `store_key`, isteğe bağlı `refund_password`, `prov_user` (varsayılan `PROVAUT`), `refund_user` (varsayılan `PROVRFN`), `user_id` (varsayılan `GARANTI`), `company_name`, `test_mode`, `timeout`, `lang`, `client_ip`, `success_url` / `error_url` (`pay()` için gerekli), isteğe bağlı `payment_url` / `api_base_url`.

Garanti tutarı minor unit gider: `14990` = 149.90 TL. Form SHA-512 ile imzalanır; `password` ve `store_key` forma konmaz. `verifyPaymentForm()` `hash` / `hashparams` doğrular; ardından `orderinq` ile teyit eder. Callback yoksa boş `payload` ile aynı sorguya düşer. İptal, iade ve capture önce sorgu yapıp `RetrefNum` alır.

### Garanti test ortamı

`test_mode` açıkken istekler Garanti’nin test ortamına gider, para çekilmez. Kart ve 3D Secure ortak ödeme sayfasında girilir.

| Alan | Değer |
|------|--------|
| Üye iş yeri (`merchant_id`) | `7000679` |
| Terminal (`terminal_id`) | `30691297` |
| Provizyon şifresi (`password`) | `123qweASD/` |
| Store key (`store_key`) | `12345678` |
| Test kartı | `4282 2090 0434 8015`, son kullanma `08/27`, CVV `123`, 3D şifresi `147852` |

Kuveyt config alanları: `merchant_id`, `customer_id`, `username`, `password`, `test_mode`, `timeout`, `client_ip`, isteğe bağlı fatura / e-posta / telefon alanları, `allow_non_secure`, `payment_url`, `query_url`.

Kuveyt tutarı minor unit gider: `14990`. Hash SHA-1 + Base64’tür; `password` XML’e konmaz. `createThreeDForm()` bankanın HTML’ini döner. Callback `AuthenticationResponse` altındadır. Kullanım: [`example/kuveyt.php`](example/kuveyt.php).

### Kuveyt Türk test ortamı

`test_mode` açıkken istekler Kuveyt Türk’ün test ortamına gider, para çekilmez. Kart üye iş yeri 3D formunda girilir.

| Alan | Değer |
|------|--------|
| Mağaza no (`merchant_id`) | `496` |
| Müşteri no (`customer_id`) | `400235` |
| API kullanıcısı (`username`) | `apitest` |
| API şifresi (`password`) | `api123` |
| Test kartı | `5188 9619 3919 2544`, son kullanma `06/25`, CVV `929`, 3D şifresi `123456` |

Vakıf Katılım config alanları: `merchant_id`, `customer_id`, `username`, `password`, isteğe bağlı `sub_merchant_id`, `test_mode`, `timeout`, `client_ip`, `success_url` / `error_url` (`pay()` için gerekli), isteğe bağlı `payment_url` / `api_base_url`.

Vakıf Katılım tutarı minor unit gider: `14990`. Ortak ödeme formunda `HashPassword` gider; açık `password` konmaz. `verifyPaymentForm()` `MerchantOrderId` ve varsa `HashData` doğrular. Bankanın herkese açık test hesabı yoktur; test mağazası bankadan istenir. Kullanım: [`example/vakif_katilim.php`](example/vakif_katilim.php).

## Harici Ödeme Kuruluşu

iyzico banka sanal POS’u değildir. Aşağıdaki tabloya alınır; banka tablolarına dahil edilmez. İlk sütun işlemin ne yaptığını, parantez içi `PaymentClient` metodunu gösterir. `Evet` ilgili kuruluşun o işlemi desteklediğini gösterir.

| İşlem | iyzico |
|-------|--------|
| Satış (`pay`) | Evet |
| 3D Secure formu oluşturma (`createThreeDForm`) | Evet |
| 3D Secure dönüş doğrulama (`verify`) | Evet |
| Ortak ödeme formu oluşturma (`createPaymentForm`) | Evet |
| Ortak ödeme formu dönüş doğrulama (`verifyPaymentForm`) | Evet |
| Ön provizyon (`preAuth`) | Evet |
| Provizyon kapama (`capture`) | Evet |
| İptal (`cancel`) | Evet |
| İade (`refund`) | Evet |
| Kısmi iade (`partialRefund`) | Evet |
| Teknik iptal (`reversal`) | Evet |
| İşlem sorgulama (`query`) | Evet |
| Detaylı işlem sorgulama (`queryDetailed`) | Evet |
| Taksit sorgulama (`queryInstallments`) | Evet |
| Vade farklı taksitli satış (`vftPay`) | Evet |
| Müşteri oluşturma (`createCustomer`) | Evet |
| Müşteri güncelleme (`updateCustomer`) | Evet |
| Kart kaydetme (`tokenize`) | Evet |
| Kayıtlı kart güncelleme (`updateCard`) | — |
| Kayıtlı kartları listeleme (`listCards`) | Evet |
| Kayıtlı kart silme (`deleteCard`) | Evet |
| Kart doğrulama (`verifyCard`) | — |
| Kampanya sorgulama (`queryCampaigns`) | — |
| Puan sorgulama (`queryPoints`) | — |
| Puan ile satış (`payWithPoints`) | — |
| Tarım kart satışı (`agricultureSale`) | — |
| Esnek vadeli tarım kart satışı (`agricultureFlexSale`) | — |
| Tarım kart limit sorgulama (`agricultureLimit`) | — |
| Tarım kart vade planı sorgulama (`agriculturePlan`) | — |
| Esnek vadeli tarım kart iadesi (`agricultureFlexRefund`) | — |
| Tekrarlayan ödeme oluşturma (`createRecurring`) | Evet |
| Tekrarlayan ödeme sorgulama (`queryRecurring`) | Evet |
| Tekrarlayan ödeme güncelleme (`updateRecurring`) | Evet |
| Mutabakat özeti (`settlement`) | Evet |
| Mutabakat detayı (`settlementDetail`) | Evet |
| Açık gün sonu sorgulama (`openBatch`) | Evet |
| BIN sorgulama (`queryBin`) | Evet |
| Pay with iyzico formu (`createPayWithIyzicoForm`) | Evet |
| 3D ön provizyon formu (`createThreeDPreAuthForm`) | Evet |
| Alt üye işyeri oluşturma (`createSubMerchant`) | Evet |
| Alt üye işyeri güncelleme (`updateSubMerchant`) | Evet |
| Alt üye işyeri sorgulama (`retrieveSubMerchant`) | Evet |
| Pazaryeri kalem onaylama (`approveItem`) | Evet |
| Pazaryeri kalem reddetme (`disapproveItem`) | Evet |
| Pazaryeri kalem güncelleme (`updatePaymentItem`) | Evet |
| iyzico Link oluşturma (`createLink`) | Evet |
| Hızlı iyzico Link oluşturma (`createFastLink`) | Evet |
| iyzico Link güncelleme (`updateLink`) | Evet |
| iyzico Link durumu güncelleme (`updateLinkStatus`) | Evet |
| iyzico Link arama (`searchLinks`) | Evet |
| iyzico Link sorgulama (`retrieveLink`) | Evet |
| iyzico Link silme (`deleteLink`) | Evet |
| Kaydırarak işlem raporu (`reportingScroll`) | Evet |
| Günlük işlem raporu (`reportingTransactions`) | Evet |
| Ödeme detay raporu (`reportingPayment`) | Evet |
| Tamamlanan ödemeler raporu (`payoutCompleted`) | Evet |
| Geri dönen ödemeler raporu (`bouncedPayments`) | Evet |
| Abonelik API isteği (`subscriptionRequest`) | Evet |
| PayPos / SoftPOS işlemi (`payPos`) | Evet |
| Servis sağlık kontrolü (`healthCheck`) | Evet |

iyzico `pay()` kart yoksa Checkout Form açar. Kart veya saklı kart token’ı varsa Non3D satış yapılır; bunun için `allow_non_secure` gerekir. 3D için `createThreeDForm()` / `verify()` kullanılır, ardından `pay()` `mpiTransactionId` ile tamamlanır. `buyer` zorunludur; istekte veya config içinde verilir. Aynı `order.id` ikinci kez kullanılmamalıdır. İade, iptal, sorgu ve capture `paymentId` ister. Kalem iadesi `transactionId` olarak `paymentTransactionId` alır. `verifyPaymentForm()` callback `token` ile Checkout Form sonucunu alır; callback yoksa boş `payload` ile `payment/detail` sorgusuna düşer.

Kart saklama `tokenize()` / `listCards()` / `deleteCard()` ile `/cardstorage` uçlarına gider. Taksit `queryInstallments()`, BIN `queryBin()` ile sorgulanır. Pay with iyzico `createPayWithIyzicoForm()`, Link / pazaryeri / raporlama / abonelik / PayPos / health check `PaymentClient` üzerindeki iyzico metotlarıyla çağrılır. PayPos, iyzico koleksiyonundaki Paynet SoftPOS uçlarıdır ve ayrı `paypos_secret_key` ister.

iyzico config alanları: `api_key`, `secret_key`, `test_mode`, `timeout`, `locale` (`tr` / `en`), `client_ip`, `success_url` (`pay()` için gerekli), isteğe bağlı `error_url`, `api_base_url`, `buyer`, `billing_address`, `shipping_address`, `basket_items`, `enabled_installments`, `allow_non_secure`, `card_user_key`, `register_card`, `pricing_plan_reference_code`, `paypos_secret_key`, `paypos_base_url`.

iyzico tutarı ondalık gider: `14990` → `"149.90"`. İstekler `IYZWSv2` HMAC-SHA256 ile imzalanır; `secret_key` forma konmaz. Initialize cevabı `conversationId:token`, retrieve cevabı `paymentStatus:paymentId:currency:basketId:conversationId:paidPrice:price:token`, 3D callback `conversationData:conversationId:mdStatus:paymentId:status` ile doğrulanır. Kullanım: [`example/iyzico.php`](example/iyzico.php).

### iyzico test ortamı

`test_mode` açıkken istekler iyzico sandbox ortamına gider, para çekilmez. API anahtarları sandbox panelinden alınır; herkese açık ortak anahtar yoktur. Checkout Form’da kart sayfada girilir. Non3D ve 3D API satışında test kartı istekte verilir.

| Alan | Değer |
|------|--------|
| API (`api_base_url`) | `https://sandbox-api.iyzipay.com` |
| Sandbox paneli | `https://sandbox-merchant.iyzipay.com` |
| Test kartı | `5528 7900 0000 0008`, son kullanma ileri bir tarih, CVV `123`, 3D şifresi `283126` |

Para birimleri: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. Setcard, Multinet ve yeni Akbank yalnızca TRY kabul eder. NestPay, PayFor, Garanti ve Vakıf Katılım bu beş para birimini kabul eder. Kuveyt Türk `TRY`, `USD` ve `EUR` kabul eder. iyzico `TRY`, `USD`, `EUR` ve `GBP` kabul eder.

## Örnekler

Kod örnekleri yalnızca `example/` klasöründedir.

| Banka | Dosya |
|-------|--------|
| Vakıfbank | [`example/vakifbank.php`](example/vakifbank.php) |
| Setcard | [`example/setcard.php`](example/setcard.php) |
| Multinet | [`example/multinet.php`](example/multinet.php) |
| Akbank | [`example/akbank.php`](example/akbank.php) |
| Akbank NestPay | [`example/akbank_nestpay.php`](example/akbank_nestpay.php) |
| İş Bankası NestPay | [`example/isbank_nestpay.php`](example/isbank_nestpay.php) |
| Halkbank NestPay | [`example/halkbank_nestpay.php`](example/halkbank_nestpay.php) |
| Ziraat NestPay | [`example/ziraat_nestpay.php`](example/ziraat_nestpay.php) |
| TEB NestPay | [`example/teb_nestpay.php`](example/teb_nestpay.php) |
| QNB NestPay | [`example/qnb_nestpay.php`](example/qnb_nestpay.php) |
| ING NestPay | [`example/ingbank_nestpay.php`](example/ingbank_nestpay.php) |
| Şekerbank NestPay | [`example/sekerbank_nestpay.php`](example/sekerbank_nestpay.php) |
| Anadolubank NestPay | [`example/anadolubank_nestpay.php`](example/anadolubank_nestpay.php) |
| QNB PayFor | [`example/qnb_payfor.php`](example/qnb_payfor.php) |
| Enpara PayFor | [`example/enpara_payfor.php`](example/enpara_payfor.php) |
| Ziraat Katılım PayFor | [`example/ziraat_katilim_payfor.php`](example/ziraat_katilim_payfor.php) |
| Garanti BBVA | [`example/garanti.php`](example/garanti.php) |
| Kuveyt Türk | [`example/kuveyt.php`](example/kuveyt.php) |
| Vakıf Katılım | [`example/vakif_katilim.php`](example/vakif_katilim.php) |
| iyzico | [`example/iyzico.php`](example/iyzico.php) |

## Geliştirme

```bash
composer install
composer test
```

Yerel kimlik bilgileri için `.env.example` dosyasını `.env` olarak kopyalayın. Secret commit etmeyin.

## Paket

| Alan | Değer |
|------|--------|
| Packagist | `omnipayment/php` |
| Namespace | `OmniPayment\` |
| License | MIT |
