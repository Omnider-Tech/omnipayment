# Garanti BBVA

Garanti Virtual POS sanal POS’udur. SDK adı `garanti`. Kart ve 3D Secure Garanti Ortak Ödeme sayfasında alınır.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/garanti.php`](../example/garanti.php).

## Config

`merchant_id`, `terminal_id`, `password` (veya `prov_password`), `store_key`, isteğe bağlı `refund_password`, `prov_user` (varsayılan `PROVAUT`), `refund_user` (varsayılan `PROVRFN`), `user_id` (varsayılan `GARANTI`), `company_name`, `test_mode`, `timeout`, `lang`, `client_ip`, `success_url` / `error_url` (`pay()` için gerekli), isteğe bağlı `payment_url` / `api_base_url`.

## Tahsilat

- Tutar SDK’da minor unit’tir: `14990` = 149.90 TL. Garanti’ye `14990` gider.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`. `GarantiCurrency` değerini alır; verilmezse `TRY` gider. `TL`, `TRY` sayılır. RUB bankaya `810` gider.
- `pay()` ve `createPaymentForm()` kart istemez.
- Aynı `order.id` ikinci kez kullanılmamalıdır.
- Form SHA-512 ile imzalanır; `password` ve `store_key` forma konmaz.
- `verifyPaymentForm()` `hash` / `hashparams` doğrular; ardından `orderinq` ile teyit eder. Callback yoksa boş `payload` ile aynı sorguya düşer.
- İade, iptal, sorgu ve capture XML API şifresi ister. İptal ve iade `PROVRFN`, satış / sorgu / capture `PROVAUT` kullanır.
- İptal, iade ve capture önce sorgu yapıp `RetrefNum` alır.

## Uçlar

| Ortam | Tahsilat | API |
|-------|----------|-----|
| Test | `https://sanalposprovtest.garantibbva.com.tr/servlet/gt3dengine` | `https://sanalposprovtest.garantibbva.com.tr/VPServlet` |
| Canlı | `https://sanalposprov.garanti.com.tr/servlet/gt3dengine` | `https://sanalposprov.garanti.com.tr/VPServlet` |

## Test ortamı

`test_mode` açıkken istekler Garanti’nin test ortamına gider, para çekilmez. Kart ve 3D Secure ortak ödeme sayfasında girilir.

| Alan | Değer |
|------|--------|
| Üye iş yeri (`merchant_id`) | `7000679` |
| Terminal (`terminal_id`) | `30691297` |
| Provizyon şifresi (`password`) | `123qweASD/` |
| Store key (`store_key`) | `12345678` |
| Test kartı | `4282 2090 0434 8015`, son kullanma `08/27`, CVV `123`, 3D şifresi `147852` |
