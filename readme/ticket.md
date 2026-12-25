# Ticket

Ticket Restaurant (Edenred) yemek kartı tahsilatıdır. SDK adı `ticket`. Kart bilgisi SDK formunda istenmez; müşteri Edenred güvenli ödeme ekranında öder.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/ticket.php`](../example/ticket.php).

## Config

`merchant_no`, `terminal_no`, `password`, `hash_key`, `test_mode`, `timeout` (varsayılan `30`), `success_url`, `error_url`. İsteğe bağlı: `result_post_url`, `api_base_url`, `service_id` (varsayılan `1000`).

`merchant_code`, `terminal_code`, `hash` ve `base_url` aynı alanların diğer adlarıdır. `failure_url`, `error_url` yerine kullanılabilir.

## Tahsilat

- Tutar SDK’da minor unit’tir: `12345` = 123.45 TL. Ticket’a kuruş gider.
- Para birimi yalnızca `TRY`.
- `order.id` sayısal `ReferenceId` / `SalesReferenceId` olur. Aynı referans ikinci kez kullanılmamalıdır.
- `pay()` ve `createPaymentForm()` `POST api/Sales/Start` çağırır. Kart istenmez.
- Start hash: `MerchantNo+TerminalNo+Password+SalesReferenceId+ReferenceId+ServiceId+TransactionAmount+HashKey`. Girdi ISO-8859-9 byte’larıyla SHA-256 hex alınır. `UserAccountId` hash’e girmez.
- Start başarısı `Success`, `Id` ve HTTPS `VposSalesUrl` ile doğrulanır. Satış URL’si `edenred.com.tr` olmalıdır.
- `pay()` `status=pending` döner. Edenred `Id` `transactionId` ve `raw.Id` içindedir; Inquiry için saklanmalıdır.
- Tarayıcı dönüşü tek başına yeterli değildir. `verifyPaymentForm()` ve `query()` `POST api/Sales/Inquiry` ile teyit eder.
- Inquiry `Status=1` ister. `amount` verilmişse `TransactionAmount` kuruş olarak eşleşmelidir.
- `verifyPaymentForm()` Start `Id` değerini `requestId` ile alır. Callback’teki `Id` kullanılmaz.

## İade

Ticket sanal POS canlı kullanımında iade ucu yoktur. `SupportsRefund` açılmaz.

## Uçlar

| Ortam | API |
|-------|-----|
| Canlı | `https://virtualpos-api.edenred.com.tr` |
| Test | Edenred’in verdiği test kökü; yoksa `api_base_url` |

| İşlem | Yol |
|-------|-----|
| Satış başlat | `POST /api/Sales/Start` |
| Satış teyit | `POST /api/Sales/Inquiry` |

Sunucu IP’si Edenred tarafında tanımlı olmalıdır.
