# Metropol

Metropol yemek kartı tahsilatıdır. SDK adı `metropol`. Kart numarası 16 hanelidir; CVV ve vade istenmez. Tahsilat SMS OTP ile tamamlanır.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/metropol.php`](../example/metropol.php).

## Config

`consumer_id`, `consumer_name`, `ref_no`, `access_key`, `salt_key`, `merchant_code`, `terminal_code`, `test_mode`, `timeout` (varsayılan `30`), isteğe bağlı `product_id`, `wallet_id`, `branch_name`, `api_base_url`.

## Tahsilat

- Tutar SDK’da minor unit’tir: `1025` = 10.25 TL. Metropol’e ondalık TL gider.
- Para birimi yalnızca `TRY`.
- `pay()` kart numarasını `paymentCode` veya `card.number` ile alır. `order.id` `SaleRefCode` olur.
- `pay()` önce kullanılabilir cüzdanları okur, sonra `SendOtp` çağırır ve `status=pending` döner. `raw.otpRefCode` saklanmalıdır.
- Tek cüzdan varsa otomatik seçilir. Birden fazla cüzdan varsa `productId` ve `walletId` gerekir. Aynı `WalletId` birden fazla üründe dönebilir; bu durumda iki alan birlikte verilmelidir.
- OTP geldikten sonra `verifyOtp()` `SaleWithOtp` ile tahsilatı kapatır. TokenFlex’ten farklı olarak bu adım satışı tamamlar.
- `resendOtp()` aynı kart ve tutar için yeni OTP ister.
- Aynı process içinde `pay()` sonrası `verifyOtp()` / `resendOtp()` kart, tutar ve `otpRefCode` değerlerini gateway bağlamından alabilir. Ayrı process’te bu alanlar request’e yazılmalıdır.

## İade, iptal, sorgu, cüzdan

- `query()` `QuerySaleInfo` okur; `transactionId` satış sonrası dönen Metropol `TransactionId` olmalıdır. `SaleRefCode` sorgu anahtarı değildir.
- `refund()` ve `partialRefund()` `Return` ucunu `ReturnType=2` ile çağırır. Önce satış tutarı sorgulanır.
- `cancel()` aynı gün tam iptal için `ReturnType=1` gönderir.
- `usableWallets($cardNo)` cüzdan listesini döner.

## Uçlar

| Servis | Test | Canlı |
|--------|------|-------|
| API | `https://testapi.metropolcard.com` | `https://api.metropolcard.com` |
| Token | `POST /auth/v1/generatetoken` | aynı yol |
| Saat | `GET /auth/v1/GenerateToken/getdate` | aynı yol |
| Cüzdan | `POST /vpos/v2/account/usablewalletlist` | aynı yol |
| OTP | `POST /vpos/v3/sale/sendotp` | aynı yol |
| Satış | `POST /vpos/v3/sale/salewithotp` | aynı yol |
| İade / iptal | `POST /vpos/v2/sale/return` | aynı yol |
| Sorgu | `POST /vpos/v2/sale/querysaleinfo` | aynı yol |
