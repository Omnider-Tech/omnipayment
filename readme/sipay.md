# Sipay

Sipay banka sanal POS’u değildir; harici ödeme kuruluşudur. SDK adı `sipay`. Banka tablosuna dahil edilmez.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/sipay.php`](../example/sipay.php).

## Config

`app_id`, `app_secret`, `merchant_key`, `test_mode`, `timeout`, `success_url`, `error_url`. İsteğe bağlı: `allow_non_secure`, `payment_completed_by` (`app` varsayılan, `merchant` ise 3D sonrası complete çağrılır), `api_base_url`, `app_lang`, `bill_email`, `bill_phone`, `bill_address1`, `customer_name`, `customer_surname`, `client_ip`.

`secret_key` `app_secret` yerine kullanılabilir.

## Tahsilat

- Tutar SDK’da minor unit’tir: `10000` = 100.00 TL. Sipay’e ondalık tutar gider. Hash, gönderilen tutar metnini kullanır.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`. Verilmezse `TRY` gider. `TL`, `TRY` sayılır.
- Token `POST /api/token` ile alınır; sonraki isteklerde `Authorization: Bearer` gider. Token 2 saat geçerlidir.
- Hash v2 HMAC-SHA256 + `app_secret` kullanır. Çıktı 64 karakter hex’tir.
- Satış hash sırası: `total|installments_number|currency_code|merchant_key|invoice_id`.
- 3D dönüş hash sırası: `payment_status|total|invoice_id|order_id|currency_code`.
- Satış webhook hash sırası: `status|total|invoice_id|order_id|currency_code`.
- `order.id` `invoice_id` olur. Aynı `invoice_id` ikinci kez kullanılmamalıdır.
- `pay()` kart yoksa `purchase/link` ortak ödeme bağlantısı üretir. Kart varsa ve `allow_non_secure` açıksa `paySmart2D` çağrılır. Aksi halde 3D `paySmart3D` kullanılır.
- `createThreeDForm()` `paySmart3D` çağırır; Sipay 3DS HTML döner. Kart bilgisi tarayıcı formuna konmaz. İstek sunucudan sunucuya gider.
- `verify()` 3D dönüş veya satış webhook hash’ini doğrular. `payment_completed_by=merchant` ise başarılı 3D dönüşten sonra `complete` çağrılır.
- `verifyPaymentForm()` callback hash’ini doğrular, ardından `checkstatus` okur.
- `query()` `checkstatus` okur. `invoice_id` `order.id` veya `referenceTransactionId` olmalıdır.
- `refund()` / `partialRefund()` `refund` ucunu kullanır. Tutar verilmezse kalan tutar iade edilir.
- `cancel()` önce `checkstatus` okur. Ön provizyon ise `confirmPayment` ile `status=2` gönderir. Satış ise aynı gün iptal için `refund` ucuna `amount=0` gider.
- `preAuth()` `transaction_type=PreAuth` gönderir. `capture()` `confirmPayment` ile `status=1` gönderir.
- `queryInstallments()` `getpos` okur. `vftPay()` taksitli satışı `pay()` ile yapar.

## Uçlar

| Ortam | API |
|-------|-----|
| Test | `https://provisioning.sipay.com.tr/ccpayment` |
| Canlı | `https://app.sipay.com.tr/ccpayment` |

Sunucu IP’si Sipay tarafında tanımlı olmalıdır.

## Test ortamı

`test_mode` açıkken istekler Sipay test ortamına gider. Genel test kartları Sipay dokümanındadır: Visa `4508034508034509`, Mastercard `5406675406675403`, Troy `6501700139082826`. SKT `12/30`, CVV `000`, 3DS şifresi `000000`.
