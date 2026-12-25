# Vakıf Katılım

Vakıf Katılım sanal POS’udur. SDK adı `vakif_katilim`. Kart ve 3D Secure ortak ödeme sayfasında alınır.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/vakif_katilim.php`](../example/vakif_katilim.php).

## Config

`merchant_id`, `customer_id`, `username`, `password`, isteğe bağlı `sub_merchant_id`, `test_mode`, `timeout`, `client_ip`, `success_url` / `error_url` (`pay()` için gerekli), isteğe bağlı `payment_url` / `api_base_url`.

## Tahsilat

- Tutar SDK’da minor unit’tir: `14990`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`. `VakifKatilimCurrency` değerini alır; verilmezse `TRY` gider. `TL`, `TRY` sayılır. Bankaya 4 haneli kod gider: `0949`, `0840`, `0978`, `0826`, `0392`, `0810`.
- `pay()` ve `createPaymentForm()` kart istemez.
- Ortak ödeme formunda `HashPassword` gider; açık `password` konmaz.
- `verifyPaymentForm()` callback’i doğrular; MD varsa provizyon alır, ardından sipariş sorgular. `MerchantOrderId` ve varsa `HashData` doğrulanır.
- İptal, iade ve capture önce sorgu yapıp `OrderId` alır.

## Uçlar

| Yüzey | Uç |
|-------|-----|
| Ortak ödeme | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/CommonPaymentPage/CommonPaymentPage` |
| API | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home` |

Bankanın herkese açık test hesabı yoktur; test mağazası bankadan istenir.
