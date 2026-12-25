# İş Bankası PayFlex

İş Bankası PayFlex sanal POS’udur. SDK adı `isbank_payflex`. Ortak `PayFlexGateway` sınıfını kullanır. İş Bankası NestPay ayrıdır: [`isbank-nestpay.md`](isbank-nestpay.md).

Kart üye iş yeri formunda alınır. 3D Secure için `createThreeDForm()` / `verify()` kullanılır; ardından `pay()` tamamlanır. Non-secure satış `allow_non_secure` ister.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/isbank_payflex.php`](../example/isbank_payflex.php).

## Config

`merchant_id`, `password`, `terminal_no`, `test_mode`, `timeout`, `allow_non_secure`, `success_url` / `failure_url`, isteğe bağlı `enrollment_url` / `vpos_url` / `search_url`, `merchant_type` ve `sub_merchant_id`.

Banka farklı uç bildirdiyse `enrollment_url`, `vpos_url` ve `search_url` ile ezilir.

`PaymentClient::isbankPayflex()` veya `make('isbank_payflex')` kullanılır.

## Tahsilat

- Tutar SDK’da minor unit’tir: `1050` = 10.50. Bankaya `10.50` gider.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. `PayFlexCurrency` değerini alır; verilmezse `TRY` gider. `TL`, `TRY` sayılır.
- `pay()` kart ve `clientIp` ister.
- Half secure kapalıdır; 3D yalnızca full secure (`Status=Y`, `MdStatus=1`, ECI `02|05`) kabul edilir.
- Cevaptaki `TransactionId` saklanır; iptal, iade, capture ve sorgu bununla yapılır.

## Ek işlemler

Ön provizyon, capture, iptal, iade, kısmi iade, teknik iptal, sorgu ve tekrarlayan satış (`createRecurring`) desteklenir. Kart saklama, puan, tarım kart, taksit sorgusu, tekrarlayan ödeme sorgusu / güncellemesi ve UIService mutabakatı bu bankada yoktur; `PaymentClient` bu metotları reddeder.

## Uçlar

| Servis | Test | Canlı |
|--------|------|-------|
| 3D Enrollment | `https://sanalpos.innova.com.tr/ISBANK/MpiWeb/Enrollment.aspx` | `https://mpi.vpos.isbank.com.tr/Enrollment.aspx` |
| VPOS | `https://sanalpos.innova.com.tr/ISBANK/VposWeb/v3/Vposreq.aspx` | `https://trx.vpos.isbank.com.tr/v3/Vposreq.aspx` |
| Sorgulama | `https://sanalpos.innova.com.tr/ISBANK/UIWebService/Search.aspx` | `https://trx.vpos.isbank.com.tr/UIWebService/Search.aspx` |

## Test ortamı

`test_mode` açıkken istekler bankanın test ortamına gider, para çekilmez. Üye iş yeri, şifre ve terminal bankadan alınır.
