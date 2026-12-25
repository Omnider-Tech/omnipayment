# Pluxee

Pluxee (eski adıyla Sodexo) yemek kartı tahsilatıdır. SDK adı `pluxee`. Kart numarası istenmez. Müşteri Pluxee mobil uygulamasına kayıtlı GSM ve mobil ödeme kodu ile öder.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/pluxee.php`](../example/pluxee.php).

## Config

`username`, `password`, `merchant_no`, `terminal_no`, `payment_key`, `test_mode`, `timeout` (varsayılan `30`). İsteğe bağlı: `payment_exponent` (varsayılan `AQAB`), `hmac_key`, `login_url`, `payment_url`.

`user_name`, `merchant_code` ve `terminal_code` aynı alanların diğer adlarıdır.

## Tahsilat

- Tutar SDK’da minor unit’tir: `2500` = 25.00 TL. Pluxee’ye ondalık TL gider.
- Para birimi yalnızca `TRY`.
- `pay()` GSM’i `phone` veya `customerNumber` ile, OTP’yi `otpCode` veya `paymentCode` ile alır.
- GSM 10 hanedir ve `5` ile başlar. `0555…` ve `90 555…` normalize edilir.
- OTP Pluxee mobil uygulamasında üretilir. SDK OTP göndermez.
- OTP, Pluxee `payment_key` ile RSA-OAEP şifrelenir.
- `order.id` `ExternalRrn` olur. Yoksa `transactionId` kullanılır.
- Login/action token `5` veya `6`, ödeme token `33` veya `34` dönerse token yenilenir.
- `MakePayment` yanıt vermezse aynı `ExternalRrn` ile teknik iptal denenir.

## İade ve teknik iptal

- `refund()` ve `partialRefund()` `MakeRefund` çağırır. `referenceTransactionId` satış sonrası dönen Pluxee `Rrn` olmalıdır. Tutar zorunludur. Parçalı iade yapılabilir.
- `reversal()` `TxnStatus=R` gönderir. Aynı process’teki son satış bağlamı gerekir; `referenceTransactionId` o satışın `ExternalRrn` değeridir.
- Void (`TxnStatus=V`) kullanılmaz.
- v5.3 dokümanında işlem sorgusu yoktur.

## Uçlar

| Servis | Test | Canlı |
|--------|------|-------|
| LoginWS | `https://payment.partners.uat.pluxee.com.tr/LoginWS.svc` | `https://payment.partners.pluxee.com.tr/LoginWS.svc` |
| PaymentWS | `https://payment.partners.uat.pluxee.com.tr/PaymentWS.svc` | `https://payment.partners.pluxee.com.tr/PaymentWS.svc` |

Servisler IP kısıtlıdır. Entegrasyon için sunucu IP’si Pluxee’ye iletilmelidir.
