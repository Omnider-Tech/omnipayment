# Garanti BBVA

Garanti Virtual POS sanal POS’udur. SDK adı `garanti`. Varsayılan model `3D_OOS_PAY` ortak ödeme sayfasıdır; kart ve 3D Secure Garanti sayfasında alınır. Klasik 3D (`3D`), 3D Pay (`3D_PAY`) ve Non3D de desteklenir.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/garanti.php`](../example/garanti.php).

## Config

`merchant_id`, `terminal_id`, `password` (veya `prov_password`), `store_key`, isteğe bağlı `refund_password`, `prov_user` (varsayılan `PROVAUT`), `refund_user` (varsayılan `PROVRFN`), `user_id` (varsayılan `GARANTI`), `company_name`, `test_mode`, `timeout`, `lang`, `client_ip`, `success_url` / `error_url` (`pay()` için gerekli), isteğe bağlı `payment_url` / `api_base_url`, `secure_type`, `allow_non_secure`, `sub_merchant_id`, `sub_merchant_id_path`.

`secure_type` varsayılanı `3D_OOS_PAY`’dir. `3D` klasik 3D, `3D_PAY` 3D Pay seçer. Bayi terminalinde `sub_merchant_id` gerekir; XML’de varsayılan yer `Terminal.SubMerchantID`, 3D formda `submerchantid` hash’ten sonra eklenir.

## Tahsilat

- Tutar SDK’da minor unit’tir: `14990` = 149.90 TL. Garanti’ye `14990` gider.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`. `GarantiCurrency` değerini alır; verilmezse `TRY` gider. `TL`, `TRY` sayılır. RUB bankaya `810` gider.
- `createPaymentForm()` kart istemez. `createThreeDForm()` kart ister; `secure_type` `3D_PAY` ise form `3D_PAY` gider, aksi halde klasik `3D` gider. Kart son kullanma `MMYY` gider.
- Klasik 3D dönüşünde `verify()` `mdstatus=1` ise `CardholderPresentCode=13` ve `Secure3D` ile provizyon yapar. 3D Pay dönüşünde banka tahsilatı tamamlar; `verify()` hash ve `orderinq` ile teyit eder.
- Kartlı `pay()` varsayılan olarak 3D form döner. Non3D satış `allow_non_secure` ister; hash kart numarasını içerir.
- Aynı `order.id` ikinci kez kullanılmamalıdır.
- Form SHA-512 ile imzalanır; `password` ve `store_key` forma konmaz.
- `verifyPaymentForm()` `hash` / `hashparams` doğrular; ardından `orderinq` ile teyit eder. Callback yoksa boş `payload` ile aynı sorguya düşer.
- `queryDetailed()` `orderhistoryinq` sipariş dökümünü döner. `queryBin()` `bininq` ile BIN sorgular.
- Tekrarlayan ödeme `allow_non_secure` ister. `createRecurring()` `Order.Recurring` bloğu gönderir. `queryRecurring()` sipariş dökümünü okur. `updateRecurring()` yalnızca `status=cancel` ile `recurringvoid` yapar; bu işlem `PROVAUT` kullanır.
- İade, iptal, sorgu ve capture XML API şifresi ister. İptal ve iade `PROVRFN`, satış / sorgu / capture / BIN / döküm / recurringvoid `PROVAUT` kullanır.
- İptal, iade ve capture önce sorgu yapıp `RetrefNum` alır.

## Uçlar

Klasik 3D, 3D Pay, ortak ödeme, Non3D, BIN, sipariş dökümü ve tekrarlayan ödeme aynı uçları kullanır.

| Ortam | Tahsilat | API |
|-------|----------|-----|
| Test | `https://sanalposprovtest.garantibbva.com.tr/servlet/gt3dengine` | `https://sanalposprovtest.garantibbva.com.tr/VPServlet` |
| Canlı | `https://sanalposprov.garanti.com.tr/servlet/gt3dengine` | `https://sanalposprov.garanti.com.tr/VPServlet` |

## Test ortamı

`test_mode` açıkken istekler Garanti’nin test ortamına gider, para çekilmez. Hosting modelinde kart ortak ödeme sayfasında girilir; klasik 3D, 3D Pay ve Non3D kartı istekte alır.

| Alan | Değer |
|------|--------|
| Üye iş yeri (`merchant_id`) | `7000679` |
| Terminal (`terminal_id`) | `30691297` |
| Provizyon şifresi (`password`) | `123qweASD/` |
| Store key (`store_key`) | `12345678` |
| Test kartı | `4282 2090 0434 8015`, son kullanma `08/27`, CVV `123`, 3D şifresi `147852` |
