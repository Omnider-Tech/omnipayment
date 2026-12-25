# DenizBank InterPos

DenizBank InterPos sanal POS’udur. SDK adı `denizbank`. Varsayılan model `3DHost` ortak ödeme sayfasıdır; `createPaymentForm()` kart istemez. Klasik 3D (`3DModel`), 3D Pay (`3DPay`) ve Non3D de desteklenir.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/denizbank.php`](../example/denizbank.php).

## Config

`merchant_id` (ShopCode), `user_code`, iade / iptal / sorgu / capture / Non3D / klasik 3D provizyon için `user_pass`, `merchant_pass` (3D store key; forma konmaz), `test_mode`, `timeout`, `lang`, `success_url` / `error_url`, isteğe bağlı `payment_url` / `gateway_3d_url` / `api_base_url`, `secure_type`, `allow_non_secure`.

`shop_code`, `username`, `password` ve `store_key` aynı alanların takma adıdır. `PaymentClient::denizbank()` veya `make('denizbank')` kullanılır.

## Tahsilat

- Tutar SDK’da minor unit’tir: `14990` = 149.90 TL. InterPos’a iki ondalık gider: `14990` → `149.90`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. `DenizbankCurrency` değerini alır; verilmezse `TRY` gider. `TL`, `TRY` sayılır.
- Form SHA-1 + Base64 ile imzalanır: `ShopCode + OrderId + PurchAmount + OkUrl + FailUrl + TxnType + InstallmentCount + Rnd + merchant_pass`. `merchant_pass` ve `user_pass` forma konmaz.
- `verifyPaymentForm()` `HASH` / `HASHPARAMS` doğrular; `HASHPARAMS` `OrderId` içermelidir. 3D Host ve 3D Pay dönüşünde `StatusHistory` ile teyit edilir. Callback yoksa boş `payload` ile aynı sorguya düşer.
- `createThreeDForm()` kart ister. `secure_type` `3DPay` ise form `3DPay` gider; aksi halde klasik `3DModel` gider. Kart son kullanma `MMYY` gider. Peşin taksit `InstallmentCount` boş gider.
- Klasik 3D dönüşünde `verify()` `3DStatus` `1`–`4` ise `NonSecure` `Auth` ile `MD`, `PayerTxnId`, `Eci` ve `PayerAuthenticationCode` üzerinden provizyon yapar. 3D Pay dönüşünde banka tahsilatı tamamlar; `verify()` hash ve `StatusHistory` ile teyit eder.
- Kartlı `pay()` varsayılan olarak 3D form döner. Non3D satış `allow_non_secure` ister.
- Ön provizyon, capture (`PostAuth`), iptal (`Void`), iade (`Refund`) ve sorgu (`StatusHistory`) desteklenir. İade, iptal, sorgu, capture, Non3D ve klasik 3D provizyon `user_pass` ister.
- InterPos sipariş hareket dökümü vermez.

## Uçlar

3D Host, klasik 3D, 3D Pay, Non3D, sorgu, iptal, iade ve capture aynı InterPos uçlarını kullanır. Test ortamı IP kısıtlıdır.

| Ortam | 3DHost | 3D / 3D Pay / API |
|-------|--------|-------------------|
| Test | `https://test.inter-vpos.com.tr/mpi/3DHost.aspx` | `https://test.inter-vpos.com.tr/mpi/Default.aspx` |
| Canlı | `https://inter-vpos.com.tr/mpi/3DHost.aspx` | `https://inter-vpos.com.tr/mpi/Default.aspx` |

## Test ortamı

`test_mode` açıkken istekler DenizBank’ın test ortamına gider, para çekilmez. Test üye işyeri bilgileri bankadan alınır; genel yayınlanmış test merchant yoktur. Hosting modelinde kart ortak ödeme sayfasında girilir; klasik 3D, 3D Pay ve Non3D kartı istekte alır.
