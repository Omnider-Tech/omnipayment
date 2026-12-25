# Türkiye Finans NestPay

Türkiye Finans NestPay sanal POS’udur. SDK adı `turkiyefinans_nestpay`. Ortak NestPay protokolünü kullanır.

Varsayılan model `3d_pay_hosting` ortak ödeme sayfasıdır; `createPaymentForm()` kart istemez. Klasik 3D (`3d`), 3D Pay (`3d_pay`), 3D Host (`3d_host`) ve Non3D de desteklenir.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/turkiyefinans_nestpay.php`](../example/turkiyefinans_nestpay.php).

## Config

`client_id`, `store_key`, iade / iptal / sorgu / capture / Non3D / tekrarlayan ödeme için `username` / `password`, `test_mode`, `timeout`, `lang`, `success_url` / `error_url`, isteğe bağlı `notify_url`, `payment_url`, `api_base_url`, `store_type`, `allow_non_secure`, `client_ip`.

`PaymentClient::turkiyefinansNestpay()` veya `make('turkiyefinans_nestpay')` kullanılır.

## Tahsilat

- Tutar SDK’da minor unit’tir. NestPay’e ondalık gider: `14990` → `149.90`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`. `TL`, `TRY` sayılır. Verilmezse `TRY` gider.
- Form ver3 SHA-512 ile imzalanır; `store_key` forma konmaz.
- `verifyPaymentForm()` `HASH`, `clientid`, `oid` ve `amount` doğrular; ardından `ORDERSTATUS` ile teyit eder.
- `createThreeDForm()` kart ister. `store_type` `3d_pay` ise form `3d_pay` gider; aksi halde klasik `3d` gider.
- Klasik 3D dönüşünde `verify()` `mdStatus=1` ise CC5 Auth/PreAuth provizyonu yapar. 3D Pay dönüşünde banka tahsilatı tamamlar; `verify()` hash ve `ORDERSTATUS` ile teyit eder.
- `store_type` `3d_host` ise kart banka sayfasında alınır; `verifyPaymentForm()` `mdStatus=1` sonrası CC5 provizyonu yapar.
- Kartlı `pay()` varsayılan olarak 3D form döner. Non3D satış `allow_non_secure` ister.
- Callback alan adları olduğu gibi verilmelidir; PHP `$_POST` noktalı adları alt çizgiye çevirebilir.
- `queryDetailed()` `ORDERHISTORY` hareket dökümünü döner.
- Tekrarlayan ödeme `PbOrder` ile Auth satışıdır; taksit yoktur. `queryRecurring()` `RECURRINGID` ister. `updateRecurring()` `status=cancel` ile kalan kayıtları iptal eder.
- Ön provizyon, capture, iptal, iade ve sorgu desteklenir. İade, iptal, sorgu, capture, Non3D ve tekrarlayan ödeme XML API kullanıcısı ister.

## Uçlar

| Ortam | Tahsilat | API |
|-------|----------|-----|
| Test | `https://entegrasyon.asseco-see.com.tr/fim/est3Dgate` | `https://entegrasyon.asseco-see.com.tr/fim/api` |
| Canlı | `https://sanalpos.turkiyefinans.com.tr/fim/est3Dgate` | `https://sanalpos.turkiyefinans.com.tr/fim/api` |

## Test ortamı

`test_mode` açıkken istekler Payten’in test ortamına gider, para çekilmez. Hosting modelinde kart ortak ödeme sayfasında girilir; klasik 3D ve Non3D kartı istekte alır.

| Alan | Değer |
|------|--------|
| Mağaza no (`client_id`) | `700655000200` |
| Store key (`store_key`) | `TRPS0200` |
| API kullanıcısı (`username` / `password`) | `ISBANKAPI` / `ISBANK07` |
| Test kartı | `4546 7112 3456 7894`, son kullanma `12/26`, CVV `000` |

Banka test dokümanı 3D mağazası için `280000100` / `TRPS2828` yayımlar. 3D Pay için `store_type=3d_pay`, Hosting için `store_type=3d_pay_hosting` kullanılır.
