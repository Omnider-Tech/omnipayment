# Enpara PayFor

Enpara PayFor sanal POS’udur. SDK adı `enpara_payfor`. QNB PayFor uçlarını kullanır. Enpara kendi üye iş yeri bilgilerini ister.

Varsayılan model `3DHost` ortak ödeme sayfasıdır; `createPaymentForm()` kart istemez. Klasik 3D (`3DModel`), 3D Pay (`3DPay`) ve Non3D de desteklenir.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/enpara_payfor.php`](../example/enpara_payfor.php).

## Config

`merchant_id`, `user_code`, iade / iptal / sorgu / capture / Non3D / klasik 3D provizyon için `user_pass`, `merchant_pass`, `mbr_id` (varsayılan `5`), `test_mode`, `timeout`, `lang`, `success_url` / `error_url`, isteğe bağlı `payment_url` / `gateway_3d_url` / `api_base_url`, `secure_type`, `allow_non_secure`.

`PaymentClient::enparaPayfor()` veya `make('enpara_payfor')` kullanılır.

## Tahsilat

- Tutar SDK’da minor unit’tir. PayFor’a kırpılmış ondalık gider: `14990` → `149.9`, `100` → `1`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`. `TL`, `TRY` sayılır. Verilmezse `TRY` gider.
- Form SHA-1 + Base64 ile imzalanır; `merchant_pass` ve `user_pass` forma konmaz.
- `verifyPaymentForm()` `ResponseHash`, `MerchantID`, `OrderId` ve tutar doğrular; ardından `OrderInquiry` ile teyit eder. Callback yoksa boş `payload` ile aynı sorguya düşer.
- `createThreeDForm()` kart ister. `secure_type` `3DPay` ise form `3DPay` gider; aksi halde klasik `3DModel` gider. Kart son kullanma `MMYY` gider.
- Klasik 3D dönüşünde `verify()` `3DStatus=1` ise `3DModelPayment` ile `RequestGuid` üzerinden provizyon yapar. 3D Pay dönüşünde banka tahsilatı tamamlar; `verify()` hash ve `OrderInquiry` ile teyit eder.
- Kartlı `pay()` varsayılan olarak 3D form döner. Non3D satış `allow_non_secure` ister.
- `queryDetailed()` `Report` / `TxnHistory` hareket dökümünü döner.
- Ön provizyon, capture, iptal, iade ve sorgu desteklenir. İade, iptal, sorgu, capture, Non3D ve klasik 3D provizyon `user_pass` ister.

## Uçlar

| Ortam | 3DHost | 3D / 3D Pay | API |
|-------|--------|-------------|-----|
| Test | `https://vpostest.qnb.com.tr/Gateway/3DHost.aspx` | `https://vpostest.qnb.com.tr/Gateway/Default.aspx` | `https://vpostest.qnb.com.tr/Gateway/XMLGate.aspx` |
| Canlı | `https://vpos.qnb.com.tr/Gateway/3DHost.aspx` | `https://vpos.qnb.com.tr/Gateway/Default.aspx` | `https://vpos.qnb.com.tr/Gateway/XMLGate.aspx` |

## Test ortamı

`test_mode` açıkken istekler bankanın test ortamına gider, para çekilmez. Hosting modelinde kart ortak ödeme sayfasında girilir; klasik 3D, 3D Pay ve Non3D kartı istekte alır. Bu banka kendi üye iş yeri bilgilerini ister; QNB’nin herkese açık test hesabı burada kullanılmaz.
