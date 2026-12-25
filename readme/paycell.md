# Paycell (Turkcell)

Paycell banka sanal POS’u değildir; Turkcell ödeme kuruluşudur. SDK adı `paycell`. Banka tablosuna dahil edilmez.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/paycell.php`](../example/paycell.php).

## Config

`application_name`, `application_pwd`, `secure_code`, `merchant_code`, `msisdn`, `test_mode`, `timeout`, `success_url`, `error_url`. İsteğe bağlı: `allow_non_secure`, `client_ip`, `reference_prefix`, `api_base_url`, `token_base_url`, `gateway_3d_url`.

`username` `application_name`, `password` `application_pwd`, `secret_key` `secure_code`, `merchant_id` `merchant_code`, `phone` `msisdn` yerine kullanılabilir. `PaymentClient::paycell()` veya `make('paycell')` kullanılır.

## Tahsilat

- Tutar SDK’da minor unit’tir ve Paycell’e kuruş string gider: `14990`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`. Verilmezse `TRY` gider. `TL` ve `99`, `TRY` sayılır.
- `order.id` 20 haneli `referenceNumber` olur. Tire ve benzeri karakterler atılır.
- `msisdn` zorunludur. `90` veya baştaki `0` atılır.
- Kart önce `getCardTokenSecure` ile tokenlanır. PAN ve CVV token isteğinde gider; sonraki provizyonda `cardToken` kullanılır.
- `pay()` kart ister. `allow_non_secure` açıksa token sonrası `provisionAll` `SALE` çağrılır. Aksi halde 3D kullanılır.
- `createThreeDForm()` token alır, `getThreeDSession` çağırır ve `threeDSecure` formunu üretir. `threeDSessionId` `verifyEnrollmentRequestId`, `cardToken` `md` alanındadır. İkisi de saklanmalıdır.
- `verify()` `getThreeDSessionResult` okur. `mdStatus=1` ise `provisionAll` tamamlanır ve `inquireAll` ile teyit edilir. Payload `cardToken`, `orderId` ve `threeDSessionId` içermelidir.
- Ön provizyon 3D oturumunda `transactionType=PREAUTH` gider. Kapama `POSTAUTH` kullanır.
- İptal `reverse`, iade `refundAll`, sorgu `inquireAll` kullanır. İptal ve tutarsız iade önce sorgudan tutar okur.
- `tokenize()` `getCardTokenSecure` çağırır. `createCustomer()` ve `updateCustomer()` yerel `msisdn` kaydıdır.
- Hash iki aşamalıdır: `SHA256(applicationPwd + applicationName)` Base64, ardından `SHA256(applicationName + transactionId + transactionDateTime + secureCode + UPPER(securityData))` Base64. Değerler büyük harfe çevrilir.
- `successUrl` HTTPS olmalıdır.

## Uçlar

| Ortam | Token / 3D | Provizyon |
|-------|------------|-----------|
| Test | `https://omccstb.turkcell.com.tr/paymentmanagement/rest` | `https://tpay-test.turkcell.com.tr/tpay/provision/services/restful/getCardToken` |
| Canlı | `https://epayment.turkcell.com.tr/paymentmanagement/rest` | `https://tpay.turkcell.com.tr/tpay/provision/services/restful/getCardToken` |

| İşlem | Yol |
|-------|-----|
| Kart token | `POST /paymentmanagement/rest/getCardTokenSecure` |
| 3D oturum | `POST .../getThreeDSession/` |
| 3D form | `POST /paymentmanagement/rest/threeDSecure` |
| 3D sonuç | `POST .../getThreeDSessionResult/` |
| Satış / ön provizyon / kapama | `POST .../provisionAll/` |
| Sorgu | `POST .../inquireAll/` |
| İptal | `POST .../reverse/` |
| İade | `POST .../refundAll/` |

Başarı kodu `responseCode=0`’dır. `transactionId` 20, `transactionDateTime` 17 karakterdir (`YmdHis` + milisaniye).

## Test ortamı

`test_mode` açıkken istekler Paycell test ortamına gider. Yayınlanmış test değerleri: `PAYCELLTEST` / `PaycellTestPassword` / `PAYCELL12345` / merchant `9998`. Örnek test kartı `5578293000121055`, SKT `11/40`, CVV `238`.
