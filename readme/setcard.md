# Setcard

Setcard yemek kartı tahsilatıdır. SDK adı `setcard`. Kart numarası, CVV ve vade istenmez. Varsayılan tahsilat QR akışıdır; Web 1.2 için `createPaymentForm()` kullanılır.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/setcard.php`](../example/setcard.php).

## Config

`merchant_id`, `terminal_id`, `store_key`, `test_mode`, `timeout`, `success_url` / `error_url`.

## Tahsilat

- Tutar SDK’da minor unit’tir. Setcard’a ondalık string gider.
- Para birimi yalnızca `TRY`.
- `pay()` kart istemez; `order.id` zorunludur. Cevap `status=pending` döner, QR `qrCode` alanındadır.
- Tahsilat `query()` ile kesinleşir; `orderId` ve `amount` gerekir. `PAY00001` pending sayılır.
- Aynı sipariş no ikinci kez kullanılmamalıdır.

## İade, iptal, sorgu

- İade `refund()` / `partialRefund()` ile yapılır; `referenceTransactionId` OrderQuery `transactionid`, ayrıca `orderId` gerekir.
- Kısmi iade tutarı iade edilecek tutardır.
- Teknik iptal `reversal()` aynı referans ve `orderId` ister.
- `queryDetailed()` satış, iade ve net tutarı minor unit olarak döner; `orderId` yeterlidir.
- Web 1.2: `createPaymentForm()` HTML form üretir; `verifyPaymentForm()` callback hash’ini doğrular ve `OrderQuery` ile teyit eder.

## Uçlar

| Servis | Test | Canlı |
|--------|------|-------|
| QR / ödeme API | `https://apitest.setcard.com.tr/VirtualPaymentServices/Payment/` | `https://api.setcard.com.tr/VirtualPaymentServices/Payment/` |
| Sorgu / iade API | `https://apitest.setcard.com.tr/VirtualPaymentServices/VirtualPayment/` | `https://api.setcard.com.tr/VirtualPaymentServices/VirtualPayment/` |
| Web 1.2 form | `https://setcard.com.tr/qrGate` | `https://setcard.com.tr/qrGate` |
