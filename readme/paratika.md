# Paratika (Payten)

Paratika banka sanal POS’u değildir; Payten ödeme kuruluşudur. SDK adı `paratika`. Banka tablosuna dahil edilmez.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/paratika.php`](../example/paratika.php).

## Config

`merchant`, `merchant_user`, `merchant_password`, `test_mode`, `timeout`, `success_url`, `error_url`. İsteğe bağlı: `secret_key`, `allow_non_secure`, `payment_model`, `customer`, `customer_email`, `client_ip`, `api_base_url`.

`merchant_id` `merchant`, `username` `merchant_user`, `password` `merchant_password` yerine kullanılabilir. `PaymentClient::paratika()` veya `make('paratika')` kullanılır.

## Tahsilat

- Tutar SDK’da minor unit’tir: `14990` = 149.90 TL. Paratika’ya ondalık tutar gider.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. Verilmezse `TRY` gider. `TL`, `TRY` sayılır.
- `order.id` `MERCHANTPAYMENTID` olur.
- `RETURNURL` HTTPS olmalıdır.
- `pay()` kart yoksa 3D Host ortak ödeme sayfası üretir. Kart varsa ve `allow_non_secure` açıksa API `SALE` çağrılır. Aksi halde 3D kullanılır.
- Varsayılan 3D modeli klasik 3D’dir: kart `auth3d` adresine gider. `payment_model=3dpay` ise kart `sale3d` adresine gider.
- `createPaymentForm()` `SESSIONTOKEN` alır ve `/payment/{token}` sayfasını açar. Kart Paratika sayfasında alınır.
- `createThreeDForm()` önce `SESSIONTOKEN` alır, sonra kart formunu `auth3d` veya `sale3d` adresine gönderir. `sessionToken` saklanmalıdır.
- `verify()` callback `sdSha512` değerini doğrular. Hash `merchantPaymentId|customerId|sessionToken|responseCode|random|secretKey` SHA-512 hex’tir. `secret_key` yoksa hash atlanır.
- Klasik 3D dönüşünde `auth3DToken` varsa `SALE` veya `PREAUTH` `AUTH3DTOKEN` ile tamamlanır, ardından `QUERYTRANSACTION` okunur.
- 3D Pay dönüşünde ödeme `sale3d` üzerinde tamamlanır; `verify()` sorgu ile teyit eder.
- `verifyPaymentForm()` aynı hash ve sorgu akışını kullanır.
- Non3D satış `allow_non_secure` ister. Kart son kullanma `mm.yyyy` gider.
- İptal `VOID`, iade `REFUND`, sorgu `QUERYTRANSACTION`, ön provizyon `PREAUTH`, kapama `POSTAUTH` kullanır.
- `queryInstallments()` `QUERYINSTALLMENT` okur. BIN kartın ilk 8 hanesidir.
- `queryBin()` `QUERYBIN` okur.
- `queryDetailed()` `QUERYTRANSACTION` listesini okur. `transactionStatus=AP` onay, `VD` iptaldir. `PREAUTH` ön provizyondur.

## Uçlar

| Ortam | API | Ortak ödeme |
|-------|-----|-------------|
| Test | `https://entegrasyon.paratika.com.tr/paratika/api/v2` | `https://entegrasyon.paratika.com.tr/payment/{token}` |
| Canlı | `https://vpos.paratika.com.tr/paratika/api/v2` | `https://vpos.paratika.com.tr/payment/{token}` |

| İşlem | Yol |
|-------|-----|
| Oturum | `POST /paratika/api/v2` `ACTION=SESSIONTOKEN` |
| 3D Pay | `POST /paratika/api/v2/post/sale3d/{token}` |
| Klasik 3D | `POST /paratika/api/v2/post/auth3d/{token}` |
| Non3D satış | `POST /paratika/api/v2` `ACTION=SALE` |
| Ön provizyon | `POST /paratika/api/v2` `ACTION=PREAUTH` |
| Kapama | `POST /paratika/api/v2` `ACTION=POSTAUTH` |
| İptal | `POST /paratika/api/v2` `ACTION=VOID` |
| İade | `POST /paratika/api/v2` `ACTION=REFUND` |
| Sorgu | `POST /paratika/api/v2` `ACTION=QUERYTRANSACTION` |
| BIN | `POST /paratika/api/v2` `ACTION=QUERYBIN` |
| Taksit | `POST /paratika/api/v2` `ACTION=QUERYINSTALLMENT` |

Başarı kodu `responseCode=00`’dır.

## Test ortamı

`test_mode` açıkken istekler Paratika entegrasyon ortamına gider. Test üye işyeri bilgileri Paratika’dan alınır. Örnek test kartı `4546711234567894`, SKT `12/2026`, CVV `000`.
