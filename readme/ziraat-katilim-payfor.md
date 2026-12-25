# Ziraat Katılım PayFor

Ziraat Katılım PayFor sanal POS’udur. SDK adı `ziraat_katilim_payfor`. Kendi PayFor uçlarını kullanır. Ziraat Bankası NestPay ayrıdır: [`ziraat-nestpay.md`](ziraat-nestpay.md).

Kart ve 3D Secure ortak ödeme sayfasında alınır. `pay()` ve `createPaymentForm()` kart istemez.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/ziraat_katilim_payfor.php`](../example/ziraat_katilim_payfor.php).

## Config

`merchant_id`, `user_code`, iade / iptal / sorgu / capture için `user_pass`, `merchant_pass`, `mbr_id` (varsayılan `12`), `test_mode`, `timeout`, `lang`, `success_url` / `error_url`, isteğe bağlı `payment_url` / `api_base_url`.

`PaymentClient::ziraatKatilimPayfor()` veya `make('ziraat_katilim_payfor')` kullanılır.

## Tahsilat

- Tutar SDK’da minor unit’tir. PayFor’a kırpılmış ondalık gider: `14990` → `149.9`, `100` → `1`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`. `TL`, `TRY` sayılır. Verilmezse `TRY` gider.
- Form SHA-1 + Base64 ile imzalanır; `merchant_pass` ve `user_pass` forma konmaz.
- `verifyPaymentForm()` `ResponseHash`, `MerchantID`, `OrderId` ve tutar doğrular; ardından `OrderInquiry` ile teyit eder. Callback yoksa boş `payload` ile aynı sorguya düşer.
- Ön provizyon, capture, iptal, iade ve sorgu desteklenir. İade, iptal, sorgu ve capture `user_pass` ister.

## Uçlar

| Ortam | Tahsilat | API |
|-------|----------|-----|
| Test | `https://payfortestziraatkatilim.cordisnetwork.com/Mpi/3DHost.aspx` | `https://payfortestziraatkatilim.cordisnetwork.com/Mpi/XMLGate.aspx` |
| Canlı | `https://vpos.ziraatkatilim.com.tr/Mpi/3Dhost.aspx` | `https://vpos.ziraatkatilim.com.tr/Mpi/XMLGate.aspx` |

## Test ortamı

`test_mode` açıkken istekler bankanın test ortamına gider, para çekilmez. Kart ve 3D Secure ortak ödeme sayfasında girilir. Bu banka kendi üye iş yeri bilgilerini ister; QNB’nin herkese açık test hesabı burada kullanılmaz.
