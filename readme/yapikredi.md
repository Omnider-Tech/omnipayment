# Yapı Kredi PosNet

Yapı Kredi PosNet XML sanal POS’udur. SDK adı `yapikredi`. Ortak `PosNetGateway` sınıfını kullanır. Albaraka Türk PosNet V1 JSON için [`albaraka.md`](albaraka.md).

Varsayılan model 3D’dir. `createThreeDForm()` kart ister; kart yoksa `createPaymentForm()` ortak ödeme sayfasını açar. Non3D de desteklenir.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/yapikredi.php`](../example/yapikredi.php).

## Config

`merchant_id`, `terminal_id`, `posnet_id`, `enc_key`, `test_mode`, `timeout`, `lang`, `success_url` / `error_url`, isteğe bağlı `api_base_url` / `gateway_3d_url`, `allow_non_secure`, `payment_model`.

`secret_key` `enc_key` takma adıdır. `PaymentClient::yapikredi()` veya `make('yapikredi')` kullanılır.

## Tahsilat

- Tutar SDK’da minor unit’tir ve PosNet’e kuruş gider: `14990`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. Bankaya `TL`, `US`, `EU`, `GB`, `JP` gider. `TL`, `TRY` sayılır.
- Sipariş no 20 haneye, sorgu / iptal / iade için 3D işlemlerde `TDSC` önekiyle 24 haneye tamamlanır. Tire gibi karakterler ayıklanır.
- 3D form `oosRequestData` ile şifrelenir. Kart yoksa `posnetData2` boş kalır ve ortak ödeme sayfası açılır.
- Callback `MerchantPacket`, `BankPacket`, `Sign` taşır. `verify()` `oosResolveMerchantData` MAC’ini doğrular; `mdStatus=1` ise `oosTranData` ile finansallaştırır ve `agreement` ile teyit eder.
- Non3D satış `allow_non_secure` ister. Kart son kullanma `YYAA` gider.
- İptal `reverse`, iade `return`, sorgu `agreement`, capture `capt` kullanır. İptal, iade ve capture önce sorgudan `hostLogKey` alır.
- MAC SHA-256 + Base64’tür; `enc_key` forma ve XML’e konmaz.

## Uçlar

| Ortam | XML API | 3D |
|-------|---------|----|
| Test | `https://setmpos.ykb.com/PosnetWebService/XML` | `https://setmpos.ykb.com/3DSWebService/YKBPaymentService` |
| Canlı | `https://posnet.yapikredi.com.tr/PosnetWebService/XML` | `https://posnet.yapikredi.com.tr/3DSWebService/YKBPaymentService` |

## Test ortamı

`test_mode` açıkken istekler Yapı Kredi’nin test ortamına gider, para çekilmez. Banka statik IP ister.

| Alan | Değer |
|------|--------|
| Üye iş yeri (`merchant_id`) | `6706598320` |
| Terminal (`terminal_id`) | `67005551` |
| PosNet no (`posnet_id`) | `9644` |
| Enc key (`enc_key`) | `10,10,10,10,10,10,10,10` |
| Örnek kart | `5400 6375 0000 5263`, son kullanma `12/30`, CVV `111` |
