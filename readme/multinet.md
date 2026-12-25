# Multinet

Multinet yemek kartı 3D tahsilatıdır. SDK adı `multinet`. Kart, cüzdan ve OTP Multinet 3D sayfasında alınır.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/multinet.php`](../example/multinet.php).

## Config

`merchant_id` (kısa ise soldan `0` ile 6 haneye tamamlanır), `terminal_id`, `salt_key`, `merchant_product_id` (varsayılan `142`), `test_mode`, `timeout`, `success_url` / `error_url` (`pay()` için gerekli), hazır `token` veya Login için `app_token` / `email` / `password`, isteğe bağlı `payment_url` / `api_base_url`.

## Tahsilat

- Tutar SDK’da minor unit’tir: `1000` = 10.00 TL. Multinet’e `1000TRY` gider.
- Para birimi yalnızca `TRY`.
- `pay()` ve `createPaymentForm()` kart istemez.
- Aynı `order.id` / `transferClientRequestRefNo` ikinci kez kullanılmamalıdır.
- `createPaymentForm()` HTML form döner. `fields.requestId` ve `fields.transferClientRequestRefNo` saklanmalıdır.
- `pay()` aynı formu üretir; cevap `status=pending` olur, HTML `raw['html']`, takip id `raw['requestId']` içindedir.
- `pay()` için config `success_url` / `error_url` HTTPS olmalıdır.

## Dönüş, sorgu, iade

- `verifyPaymentForm()` `hasError`, `resultCode`, `responseSign` ve kayıtlı `requestId` doğrular; ardından `GetValidTransactionInfo` ile teyit eder.
- Sorgu henüz kayıt bulamazsa cevap `pending` kalır. Callback yoksa boş `payload` ile aynı sorguya düşer.
- Sorgu başarısı `ResultCode=0`, `State=1` ve `Process=1` ister; `amount` verilmişse tutar da eşleşmelidir. `65510` ve `22161` pending sayılır.
- İade önce sorgu yapar: parçalı `reason=9`, tam tutar ve `Cancelable` ise `reason=2`, yalnızca `IsRefundable` ise `reason=4`. `reason=2` başarısız olur ve satış hâlâ iade edilebilirse `reason=4` bir kez daha denenir.
- Teknik iptal `reversal()` client referansı ister (`reason=3`).

## Uçlar

| Servis | Test | Canlı |
|--------|------|-------|
| 3D form | `https://test-multinet-webpos-merchant.inventiv.services/ThreeDPayment/ThreeDPayment` | `https://multiwebpos.multinet.com.tr/ThreeDPayment/ThreeDPayment` |
| REST | `https://test-posvent-rest.inventiv.services` | `https://webservices.multinet.com.tr/acquiring.rest` |
