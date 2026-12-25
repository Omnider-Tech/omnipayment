# Albaraka Türk PosNet V1

Albaraka Türk PosNet V1 JSON sanal POS’udur. SDK adı `albaraka`. Ortak `PosNetV1Gateway` sınıfını kullanır. Yapı Kredi PosNet XML için [`yapikredi.md`](yapikredi.md).

Varsayılan model 3D’dir. `createThreeDForm()` kart ister. `createPaymentForm()` `UseOOS=1` ile 3D Host ortak ödeme sayfasını açar. Non3D de desteklenir.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/albaraka.php`](../example/albaraka.php).

## Config

`merchant_id`, `terminal_id`, `posnet_id`, `enc_key`, `test_mode`, `timeout`, `lang`, `success_url`, isteğe bağlı `api_base_url` / `gateway_3d_url`, `allow_non_secure`, `payment_model`.

`secret_key` `enc_key` takma adıdır. `PaymentClient::albaraka()` veya `make('albaraka')` kullanılır.

## Tahsilat

- Tutar SDK’da minor unit’tir ve PosNet V1’e kuruş gider: `14990`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. Bankaya `TL`, `US`, `EU`, `GB`, `JP` gider. `TL`, `TRY` sayılır.
- Sipariş no 20 haneye, sorgu / iptal / iade için 3D işlemlerde `TDS_` önekiyle 24 haneye tamamlanır.
- 3D form MAC SHA-256 + Base64’tür. Kartlı form `MerchantNo + TerminalNo + CardNo + Cvv + ExpiredDate + Amount + enc_key` kullanır. 3D Host `MerchantNo + TerminalNo + Amount + enc_key` kullanır.
- Callback `Mac` / `MacParams` doğrulanır; `MdStatus=1` ise JSON `Sale` 3D verisiyle finansallaştırılır ve `TransactionInquiry` ile teyit edilir.
- Non3D satış `allow_non_secure` ister. Kart son kullanma `YYAA` gider.
- İptal `Reverse`, iade `Return`, sorgu `TransactionInquiry`, capture `Capture` kullanır. İptal, iade ve capture önce sorgudan `ReferenceCode` alır.
- `enc_key` forma ve JSON’a konmaz.

## Uçlar

| Ortam | JSON API | 3D |
|-------|----------|----|
| Test | `https://epostest.albarakaturk.com.tr/ALBMerchantService/MerchantJSONAPI.svc` | `https://epostest.albarakaturk.com.tr/ALBSecurePaymentUI/SecureProcess/SecureVerification.aspx` |
| Canlı | `https://epos.albarakaturk.com.tr/ALBMerchantService/MerchantJSONAPI.svc` | `https://epos.albarakaturk.com.tr/ALBSecurePaymentUI/SecureProcess/SecureVerification.aspx` |

JSON işlem adı API kökünün sonuna eklenir: `/Sale`, `/Auth`, `/Return`, `/Reverse`, `/Capture`, `/TransactionInquiry`.

## Test ortamı

`test_mode` açıkken istekler Albaraka’nın test ortamına gider, para çekilmez. Test üye işyeri bilgileri bankadan alınır.
