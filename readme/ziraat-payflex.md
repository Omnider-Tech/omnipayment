# Ziraat PayFlex

Ziraat Bankası PayFlex sanal POS’udur. SDK adı `ziraat_payflex`. Ortak `PayFlexGateway` sınıfını kullanır. Ziraat NestPay ayrıdır: [`ziraat-nestpay.md`](ziraat-nestpay.md).

Kart üye iş yeri formunda alınır. 3D Secure için `createThreeDForm()` / `verify()` kullanılır; ardından `pay()` tamamlanır. Non-secure satış `allow_non_secure` ister.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/ziraat_payflex.php`](../example/ziraat_payflex.php).

## Config

`merchant_id`, `password`, `terminal_no`, `test_mode`, `timeout`, `allow_non_secure`, `success_url` / `failure_url`, isteğe bağlı `enrollment_url` / `vpos_url` / `search_url`, `merchant_type` ve `sub_merchant_id`.

`PaymentClient::ziraatPayflex()` veya `make('ziraat_payflex')` kullanılır.

## Tahsilat

- Tutar SDK’da minor unit’tir: `1050` = 10.50. Bankaya `10.50` gider.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. `PayFlexCurrency` değerini alır; verilmezse `TRY` gider. `TL`, `TRY` sayılır.
- `pay()` kart ve `clientIp` ister.
- Half secure kapalıdır; 3D yalnızca full secure (`Status=Y`, `MdStatus=1`, ECI `02|05`) kabul edilir.
- Cevaptaki `TransactionId` saklanır; iptal, iade, capture ve sorgu bununla yapılır.
- MPI şifresi ile VPOS şifresi bankada ayrı olabilir. Preprod yavaştır; `timeout` için 120 önerilir.
- Test MPI isteğinde `Currency` 840 (USD) istenir; VPOS tarafında işlem para birimi kullanılır.

## Ek işlemler

Ön provizyon, capture, iptal, iade, kısmi iade, teknik iptal, sorgu ve tekrarlayan satış (`createRecurring`) desteklenir. Kart saklama, puan, tarım kart, taksit sorgusu, tekrarlayan ödeme sorgusu / güncellemesi ve UIService mutabakatı bu bankada yoktur; `PaymentClient` bu metotları reddeder.

## Uçlar

| Servis | Test | Canlı |
|--------|------|-------|
| 3D Enrollment | `https://preprod.payflex.com.tr/ZiraatBank/MpiWeb/Enrollment.aspx` | `https://mpi.ziraatbank.com.tr/Enrollment.aspx` |
| VPOS | `https://preprod.payflex.com.tr/Ziraatbank/VposWeb/v3/Vposreq.aspx` | `https://sanalpos.ziraatbank.com.tr/v4/v3/Vposreq.aspx` |
| Sorgulama | `https://preprod.payflex.com.tr/ZIRAATBANK/UIWebService/Search.aspx` | `https://sanalpos.ziraatbank.com.tr/v4/UIWebService/Search.aspx` |

## Test ortamı

`test_mode` açıkken istekler bankanın test ortamına gider, para çekilmez.

| Alan | Değer |
|------|--------|
| Üye iş yeri (`merchant_id`) | `000000000281567` |
| MPI şifresi (`password`) | `123456` |
| Terminal (`terminal_no`) | Bankadan alınır |
