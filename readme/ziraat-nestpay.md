# Ziraat NestPay

Ziraat NestPay sanal POS’udur. SDK adı `ziraat_nestpay`. Ziraat Bankası NestPay hesabıdır. Ziraat Katılım PayFor ayrıdır: [`ziraat-katilim-payfor.md`](ziraat-katilim-payfor.md).

Kart ve 3D Secure ortak ödeme sayfasında alınır. `pay()` ve `createPaymentForm()` kart istemez.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/ziraat_nestpay.php`](../example/ziraat_nestpay.php).

## Config

`client_id`, `store_key`, iade / iptal / sorgu / capture için `username` / `password`, `test_mode`, `timeout`, `lang`, `success_url` / `error_url`, isteğe bağlı `notify_url`, `payment_url`, `api_base_url`.

`PaymentClient::ziraatNestpay()` veya `make('ziraat_nestpay')` kullanılır.

## Tahsilat

- Tutar SDK’da minor unit’tir. NestPay’e ondalık gider: `14990` → `149.90`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`. `TL`, `TRY` sayılır. Verilmezse `TRY` gider.
- Form ver3 SHA-512 ile imzalanır; `store_key` forma konmaz.
- `verifyPaymentForm()` `HASH`, `clientid`, `oid` ve `amount` doğrular; ardından `ORDERSTATUS` ile teyit eder.
- Callback alan adları olduğu gibi verilmelidir; PHP `$_POST` noktalı adları alt çizgiye çevirebilir.
- Ön provizyon, capture, iptal, iade ve sorgu desteklenir. İade, iptal, sorgu ve capture XML API kullanıcısı ister.

## Uçlar

| Ortam | Tahsilat | API |
|-------|----------|-----|
| Test | `https://entegrasyon.asseco-see.com.tr/fim/est3Dgate` | `https://entegrasyon.asseco-see.com.tr/fim/api` |
| Canlı | `https://sanalpos2.ziraatbank.com.tr/fim/est3Dgate` | `https://sanalpos2.ziraatbank.com.tr/fim/api` |

## Test ortamı

`test_mode` açıkken istekler Payten’in test ortamına gider, para çekilmez. Kart ve 3D Secure ortak ödeme sayfasında girilir.

| Alan | Değer |
|------|--------|
| Mağaza no (`client_id`) | `700655000200` |
| Store key (`store_key`) | `TRPS0200` |
| API kullanıcısı (`username` / `password`) | `ISBANKAPI` / `ISBANK07` |
| Test kartı | `4546 7112 3456 7894`, son kullanma `12/26`, CVV `000` |
