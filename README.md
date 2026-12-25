# omnipayment/php

**omnipayment**, PHP uygulamalarının yerli ve yabancı kart ödemelerini tek bir istemci üzerinden alması için yazılmış public bir SDK’dır.

Uygulama kodu bankaya özel XML, hash veya uç adresleriyle uğraşmaz. `PaymentClient` üzerinden satış, 3D Secure, iptal, iade, sorgu ve bankanın desteklediği ek işlemler çağrılır. Her banka aynı sözleşme ile eklenir; yeni bir banka geldiğinde uygulama tarafındaki çağrı yüzeyi değişmez.

Bu paket bağımsızdır. Başka bir ürün veya SDK’ya bağlı değildir.

İlk uygulanan banka **Vakıfbank** (PayFlex / VPOS 7/24). Yemek kartı olarak **Setcard** ve **Multinet** eklendi. Sanal POS olarak **Akbank** (yeni JSON) ile NestPay bankaları vardır: Akbank NestPay, İş Bankası, Halkbank, Ziraat, TEB, QNB, ING, Şekerbank, Anadolubank. NestPay bankaları ortak `NestPayGateway` sınıfını kullanır.

Kullanım örnekleri ve örnek cevaplar: [`example/`](example/).

## Ne sağlar

- Tek `PaymentClient` ile banka / yemek kartı seçimi (`vakifbank`, `setcard`, `multinet`, `akbank`, `akbank_nestpay`, `isbank_nestpay`, `halkbank_nestpay`, `ziraat_nestpay`, `teb_nestpay`, `qnb_nestpay`, `ingbank_nestpay`, `sekerbank_nestpay`, `anadolubank_nestpay`)
- Tutarların minor unit tutulması (`1050` = 10.50)
- 3D Secure, non-secure satış, ön provizyon, iptal, iade, sorgu
- Bankaya özel yetenekler: taksit, kart saklama, puan, tarım kart, recurring, mutabakat
- Setcard QR tahsilat, sipariş sorgu, iade, teknik iptal ve Web 1.2 form
- Multinet 3D form tahsilat, işlem sorgu, iptal, iade ve teknik iptal
- Akbank 3D Pay Hosting form tahsilat, sipariş dökümü, iptal ve iade
- NestPay 3D Pay Hosting form, ORDERSTATUS sorgu, iptal, iade, ön provizyon ve capture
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

Yeni banka eklendiğinde bu tabloya bir sütun eklenir. `Evet` ilgili bankanın o metodu desteklediğini gösterir.

| Metot | Vakıfbank | Setcard | Multinet | Akbank | NestPay bankaları |
|-------|-----------|---------|----------|--------|-------------------|
| `pay` | Evet | Evet | Evet | Evet | Evet |
| `createThreeDForm` | Evet | — | — | — | — |
| `verify` | Evet | — | — | — | — |
| `createPaymentForm` | — | Evet | Evet | Evet | Evet |
| `verifyPaymentForm` | — | Evet | Evet | Evet | Evet |
| `preAuth` | Evet | — | — | — | Evet |
| `capture` | Evet | — | — | — | Evet |
| `cancel` | Evet | — | — | Evet | Evet |
| `refund` | Evet | Evet | Evet | Evet | Evet |
| `partialRefund` | Evet | Evet | Evet | Evet | Evet |
| `reversal` | Evet | Evet | Evet | — | — |
| `query` | Evet | Evet | Evet | Evet | Evet |
| `queryDetailed` | — | Evet | — | — | — |
| `queryInstallments` | Evet | — | — | — | — |
| `vftPay` | Evet | — | — | — | — |
| `createCustomer` | Evet | — | — | — | — |
| `updateCustomer` | Evet | — | — | — | — |
| `tokenize` | Evet | — | — | — | — |
| `updateCard` | Evet | — | — | — | — |
| `listCards` | Evet | — | — | — | — |
| `deleteCard` | Evet | — | — | — | — |
| `verifyCard` | Evet | — | — | — | — |
| `queryCampaigns` | Evet | — | — | — | — |
| `queryPoints` | Evet | — | — | — | — |
| `payWithPoints` | Evet | — | — | — | — |
| `agricultureSale` | Evet | — | — | — | — |
| `agricultureFlexSale` | Evet | — | — | — | — |
| `agricultureLimit` | Evet | — | — | — | — |
| `agriculturePlan` | Evet | — | — | — | — |
| `agricultureFlexRefund` | Evet | — | — | — | — |
| `createRecurring` | Evet | — | — | — | — |
| `queryRecurring` | Evet | — | — | — | — |
| `updateRecurring` | Evet | — | — | — | — |
| `settlement` | Evet | — | — | — | — |
| `settlementDetail` | Evet | — | — | — | — |
| `openBatch` | Evet | — | — | — | — |

### NestPay bankaları

Bu bankalar ortak `NestPayGateway` sınıfını kullanır. `Evet` ilgili bankanın o metodu desteklediğini gösterir. `finansbank_nestpay`, QNB ile aynı gateway’dir.

| Metot | Akbank NestPay | İş Bankası | Halkbank | Ziraat | TEB | QNB | ING | Şekerbank | Anadolubank |
|-------|----------------|------------|----------|--------|-----|-----|-----|-----------|-------------|
| `pay` | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| `createThreeDForm` | — | — | — | — | — | — | — | — | — |
| `verify` | — | — | — | — | — | — | — | — | — |
| `createPaymentForm` | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| `verifyPaymentForm` | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| `preAuth` | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| `capture` | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| `cancel` | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| `refund` | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| `partialRefund` | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| `reversal` | — | — | — | — | — | — | — | — | — |
| `query` | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| `queryDetailed` | — | — | — | — | — | — | — | — | — |
| `queryInstallments` | — | — | — | — | — | — | — | — | — |
| `vftPay` | — | — | — | — | — | — | — | — | — |
| `createCustomer` | — | — | — | — | — | — | — | — | — |
| `updateCustomer` | — | — | — | — | — | — | — | — | — |
| `tokenize` | — | — | — | — | — | — | — | — | — |
| `updateCard` | — | — | — | — | — | — | — | — | — |
| `listCards` | — | — | — | — | — | — | — | — | — |
| `deleteCard` | — | — | — | — | — | — | — | — | — |
| `verifyCard` | — | — | — | — | — | — | — | — | — |
| `queryCampaigns` | — | — | — | — | — | — | — | — | — |
| `queryPoints` | — | — | — | — | — | — | — | — | — |
| `payWithPoints` | — | — | — | — | — | — | — | — | — |
| `agricultureSale` | — | — | — | — | — | — | — | — | — |
| `agricultureFlexSale` | — | — | — | — | — | — | — | — | — |
| `agricultureLimit` | — | — | — | — | — | — | — | — | — |
| `agriculturePlan` | — | — | — | — | — | — | — | — | — |
| `agricultureFlexRefund` | — | — | — | — | — | — | — | — | — |
| `createRecurring` | — | — | — | — | — | — | — | — | — |
| `queryRecurring` | — | — | — | — | — | — | — | — | — |
| `updateRecurring` | — | — | — | — | — | — | — | — | — |
| `settlement` | — | — | — | — | — | — | — | — | — |
| `settlementDetail` | — | — | — | — | — | — | — | — | — |
| `openBatch` | — | — | — | — | — | — | — | — | — |

Vakıfbank alt bayi işlemleri ayrı bir metot değildir; config içindeki `merchant_type` ve `sub_merchant_id` ile açılır.

Surcharge satış `pay()` üzerinden `surchargeAmount` ile yapılır. Half secure kapalıdır; 3D yalnızca full secure (`Status=Y`, `MdStatus=1`, ECI `02|05`) kabul edilir.

Setcard `pay()` kart istemez; `order.id` zorunludur. Cevap `status=pending` döner, QR `qrCode` alanındadır. Tahsilat `query()` ile kesinleşir; `orderId` ve `amount` gerekir. `PAY00001` pending sayılır. İade `refund()` / `partialRefund()` ile yapılır; `referenceTransactionId` OrderQuery `transactionid`, ayrıca `orderId` gerekir. Kısmi iade tutarı iade edilecek tutardır. Teknik iptal `reversal()` ile aynı referans ve `orderId` ister. `queryDetailed()` satış, iade ve net tutarı minor unit olarak döner; `orderId` yeterlidir. Web 1.2 için `createPaymentForm()` HTML form üretir; `verifyPaymentForm()` callback hash’ini doğrular ve `OrderQuery` ile teyit eder.

Multinet `pay()` ve `createPaymentForm()` kart istemez. Kart, cüzdan ve OTP Multinet 3D sayfasında alınır. Aynı `order.id` / `transferClientRequestRefNo` ikinci kez kullanılmamalıdır.

Akbank `pay()` ve `createPaymentForm()` kart istemez. Kart ve 3D Secure Akbank ortak ödeme sayfasında alınır. Aynı `order.id` ikinci kez kullanılmamalıdır. İade, iptal ve sorgu `rrn` ile değil `orderId` ile yapılır.

Akbank NestPay eski `sanalakpos.com` hesabı içindir. `akbank` ile aynı işyeri değildir. Diğer NestPay bankaları aynı config ve aynı metotları kullanır; yalnızca gateway adı ve canlı uç değişir. `pay()` ve `createPaymentForm()` kart istemez. İade, iptal, sorgu ve capture XML API kullanıcısı ister.

Önerilen config:

```php
PaymentClient::multinet([
    'merchant_id' => '...',          // 6 haneye tamamlanır
    'terminal_id' => '...',
    'salt_key' => '...',
    'merchant_product_id' => 142,    // varsayılan 142
    'test_mode' => true,
    'timeout' => 30,
    'success_url' => 'https://merchant.example/ok',  // pay() için gerekli
    'error_url' => 'https://merchant.example/fail',
    // hazır UserToken varsa Login atlanır
    'token' => null,
    // token yoksa Login gerekir
    'app_token' => '...',
    'email' => '...',
    'password' => '...',
    // isteğe bağlı uç override
    'payment_url' => null,
    'api_base_url' => null,
]);
```

Tutar SDK’da minor unit’tir: `1000` = 10.00 TL. Multinet’e `1000TRY` gider. `merchant_id` kısa ise soldan `0` ile 6 haneye tamamlanır.

`createPaymentForm()` HTML form döner. `fields.requestId` ve `fields.transferClientRequestRefNo` saklanmalıdır. `pay()` aynı formu üretir; cevap `status=pending` olur, HTML `raw['html']`, takip id `raw['requestId']` içindedir. `pay()` için config `success_url` / `error_url` HTTPS olmalıdır.

`verifyPaymentForm()` `hasError`, `resultCode`, `responseSign` ve kayıtlı `requestId` doğrular; ardından `GetValidTransactionInfo` ile teyit eder. Sorgu henüz kayıt bulamazsa cevap `pending` kalır. Callback yoksa boş `payload` ile aynı sorguya düşer:

```php
$client->verifyPaymentForm(new PaymentFormVerifyRequest(
    payload: [],
    orderId: $orderId,
    amount: 1000,
));
```

Sorgu başarısı `ResultCode=0`, `State=1` ve `Process=1` ister; `amount` verilmişse tutar da eşleşmelidir. `65510` ve `22161` pending sayılır. İade önce sorgu yapar: parçalı `reason=9`, tam tutar ve `Cancelable` ise `reason=2`, yalnızca `IsRefundable` ise `reason=4`. `reason=2` başarısız olur ve satış hâlâ iade edilebilirse `reason=4` bir kez daha denenir. Teknik iptal `reversal()` client referansı ister (`reason=3`).

Akbank önerilen config:

```php
PaymentClient::akbank([
    'merchant_safe_id' => '...',     // 32 karakter
    'terminal_safe_id' => '...',     // 32 karakter
    'secret_key' => '...',
    'sub_merchant_id' => null,
    'test_mode' => true,
    'timeout' => 30,
    'lang' => 'TR',
    'success_url' => 'https://merchant.example/ok',  // pay() için gerekli
    'error_url' => 'https://merchant.example/fail',
    'payment_url' => null,
    'api_base_url' => null,
]);
```

Tutar SDK’da minor unit’tir: `14990` = 149.90 TL. Akbank’a `"149.90"` gider. `createPaymentForm()` HTML form döner; `secret_key` forma konmaz. `pay()` aynı formu üretir; cevap `status=pending` olur. `verifyPaymentForm()` `hash` / `hashParams` doğrular; ardından `1010` dökümü ile teyit eder. Callback yoksa boş `payload` ile aynı sorguya düşer. `cancel()` gün sonundan önce `1003` gönderir. `refund()` tutar yoksa dökümden kalan tutarı hesaplar.

### Yeni Akbank test ortamı

`'test_mode' => true` iken istekler Akbank’ın test ortamına gider, para çekilmez. Aşağıdaki üye iş yeri, terminal ve gizli anahtar Akbank’ın herkese açık test bilgileridir. Kart ve 3D Secure ortak ödeme sayfasında girilir.

| Alan | Değer |
|------|--------|
| Merchant Safe ID (`merchant_safe_id`) | `2023090417500272654BD9A49CF07574` |
| Terminal Safe ID (`terminal_safe_id`) | `2023090417500284633D137A249DBBEB` |
| Gizli anahtar (`secret_key`) | `3230323330393034313735303032363031353172675f357637355f3273387373745f7233725f73323333383737335f323272383774767276327672323531355f` |
| Test kartı | `4355 0930 0031 5232`, son kullanma `01/28`, CVV `264`, 3D şifresi `123456` |

```php
PaymentClient::akbank([
    'merchant_safe_id' => '2023090417500272654BD9A49CF07574',
    'terminal_safe_id' => '2023090417500284633D137A249DBBEB',
    'secret_key' => '3230323330393034313735303032363031353172675f357637355f3273387373745f7233725f73323333383737335f323272383774767276327672323531355f',
    'test_mode' => true,
    'success_url' => 'https://merchant.example/ok',
    'error_url' => 'https://merchant.example/fail',
]);
```

Test ortamının ödeme sayfası açılır ve dönüşler imzalıdır. 3D Secure adımı zaman zaman `BKM 3DS Server Doğrulama Yapılamadı` ile sonuçlanabilir. İade, iptal ve sorgu API’si üye iş yerinin IP adresine açılır.

NestPay önerilen config (`akbankNestpay`, `isbankNestpay`, `halkbankNestpay`, `ziraatNestpay`, `tebNestpay`, `qnbNestpay`, `ingbankNestpay`, `sekerbankNestpay`, `anadolubankNestpay`):

```php
PaymentClient::isbankNestpay([
    'client_id' => '...',
    'store_key' => '...',
    'username' => '...',             // iade / iptal / sorgu / capture
    'password' => '...',
    'test_mode' => true,
    'timeout' => 30,
    'lang' => 'tr',
    'success_url' => 'https://merchant.example/ok',
    'error_url' => 'https://merchant.example/fail',
    'notify_url' => null,            // isteğe bağlı callbackUrl
    'payment_url' => null,
    'api_base_url' => null,
]);
```

NestPay tutarı da ondalık gider: `14990` → `149.90`. Form ver3 SHA-512 ile imzalanır; `store_key` forma konmaz. `verifyPaymentForm()` `HASH`, `clientid`, `oid` ve `amount` doğrular; ardından `ORDERSTATUS` ile teyit eder. Callback alan adları olduğu gibi verilmelidir; PHP `$_POST` noktalı adları alt çizgiye çevirebilir.

### NestPay test ortamı

`'test_mode' => true` iken istekler Payten’in test ortamına gider, para çekilmez. Kart ve 3D Secure ortak ödeme sayfasında girilir.

| Alan | Değer |
|------|--------|
| Mağaza no (`client_id`) | `700655000200` |
| Store key (`store_key`) | `TRPS0200` |
| API kullanıcısı (`username` / `password`) | `ISBANKAPI` / `ISBANK07` |
| Test kartı | `4546 7112 3456 7894`, son kullanma `12/26`, CVV `000` |

```php
PaymentClient::isbankNestpay([
    'client_id' => '700655000200',
    'store_key' => 'TRPS0200',
    'username' => 'ISBANKAPI',
    'password' => 'ISBANK07',
    'test_mode' => true,
    'success_url' => 'https://merchant.example/ok',
    'error_url' => 'https://merchant.example/fail',
]);
```

Para birimleri: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. Setcard, Multinet ve yeni Akbank yalnızca TRY kabul eder. NestPay bankaları bu beş para birimini kabul eder.

## Örnekler

Banka bazlı örnekler `example/` klasöründedir.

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
