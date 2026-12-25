# Akbank

Yeni Akbank JSON sanal POS’udur. SDK adı `akbank`. Eski `sanalakpos.com` hesabı ayrıdır: [`akbank-nestpay.md`](akbank-nestpay.md).

Kart ve 3D Secure Akbank ortak ödeme sayfasında alınır. `pay()` ve `createPaymentForm()` kart istemez.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/akbank.php`](../example/akbank.php).

## Config

`merchant_safe_id` ve `terminal_safe_id` (32 karakter), `secret_key`, isteğe bağlı `sub_merchant_id`, `test_mode`, `timeout`, `lang`, `success_url` / `error_url` (`pay()` için gerekli), isteğe bağlı `payment_url` / `api_base_url`.

## Tahsilat

- Tutar SDK’da minor unit’tir: `14990` = 149.90 TL. Akbank’a `"149.90"` gider.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. `TL`, `TRY` sayılır.
- Aynı `order.id` ikinci kez kullanılmamalıdır.
- İade, iptal ve sorgu `rrn` ile değil `orderId` ile yapılır.
- `createPaymentForm()` HTML form döner; `secret_key` forma konmaz.
- `pay()` aynı formu üretir; cevap `status=pending` olur.
- `verifyPaymentForm()` `hash` / `hashParams` doğrular; ardından `1010` dökümü ile teyit eder. Callback yoksa boş `payload` ile aynı sorguya düşer.
- `cancel()` gün sonundan önce `1003` gönderir.
- `refund()` tutar yoksa dökümden kalan tutarı hesaplar.

## Uçlar

| Ortam | Tahsilat | API |
|-------|----------|-----|
| Test | `https://virtualpospaymentgatewaypre.akbank.com/payhosting` | `https://apipre.akbank.com/api/v1/payment/virtualpos` |
| Canlı | `https://virtualpospaymentgateway.akbank.com/payhosting` | `https://api.akbank.com/api/v1/payment/virtualpos` |

## Test ortamı

`test_mode` açıkken istekler Akbank’ın test ortamına gider, para çekilmez. Aşağıdaki üye iş yeri, terminal ve gizli anahtar Akbank’ın herkese açık test bilgileridir. Kart ve 3D Secure ortak ödeme sayfasında girilir.

| Alan | Değer |
|------|--------|
| Merchant Safe ID (`merchant_safe_id`) | `2023090417500272654BD9A49CF07574` |
| Terminal Safe ID (`terminal_safe_id`) | `2023090417500284633D137A249DBBEB` |
| Gizli anahtar (`secret_key`) | `3230323330393034313735303032363031353172675f357637355f3273387373745f7233725f73323333383737335f323272383774767276327672323531355f` |
| Test kartı | `4355 0930 0031 5232`, son kullanma `01/28`, CVV `264`, 3D şifresi `123456` |

Test ortamının ödeme sayfası açılır ve dönüşler imzalıdır. 3D Secure adımı zaman zaman `BKM 3DS Server Doğrulama Yapılamadı` ile sonuçlanabilir. İade, iptal ve sorgu API’si üye iş yerinin IP adresine açılır.
