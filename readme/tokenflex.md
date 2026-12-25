# TokenFlex

TokenFlex yemek kartı tahsilatıdır. SDK adı `tokenflex`. Kart numarası, CVV ve vade istenmez. Müşteri TokenFlex uygulamasındaki ödeme kodu veya QR verisi ile tanımlanır.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/tokenflex.php`](../example/tokenflex.php).

## Config

`merchant_no`, `terminal_no`, `username` / `password` (OAS), `ois_username` / `ois_password` (OIS), `service_id` (varsayılan `7000`), `test_mode`, `timeout` (OAS, varsayılan `45`), `ois_timeout` (varsayılan `120`), isteğe bağlı `cashier_info`, `sales_with_confirm`, `oas_base_url`, `ois_base_url`, `status_poll_attempts`, `status_poll_delay_ms`.

Canlı OAS/OIS kökleri TokenFlex tarafından iletilir. Canlıda `oas_base_url` ve `ois_base_url` HTTPS olarak verilmelidir.

## Tahsilat

- Tutar SDK’da minor unit’tir: `1025` = 10.25 TL. OAS’a kuruş gider.
- Para birimi yalnızca `TRY`.
- `pay()` kart istemez. `paymentCode` zorunludur. `order.id` veya `transactionId` sayısal `ReferenceId` olmalıdır.
- 4–8 haneli kod `SalesMediaType=3` sayılır; diğer dolu değer QR (`2`) kabul edilir. `salesMediaType` verilirse o kullanılır. Tip `6` için `applicationId` gerekir.
- `useStoredCard` hesapta tanımlıysa gönderilir. `balanceTransferId` yalnızca `SalesWithConfirm` ucuna yazılır.
- `pay()` `Sales` çağırır ve `status=pending` döner. OTP gerekiyorsa `raw.otpRequired=true` olur. Tahsilat henüz yoktur.
- OTP varsa `verifyOtp()` sonra `capture()` (`Confirm`) çağrılır. OTP yoksa doğrudan `capture()`.
- `sales_with_confirm=true` ise `pay()` `SalesWithConfirm` kullanır ve başarıda `paid` döner. Bu uç hesapta kapalı olabilir; medya tipi 1–4 ile sınırlıdır.
- Aynı `ReferenceId` ikinci satışta kullanılmamalıdır.
- `Sales` yanıtı gelmezse `GetSaleStatus` okunur. Statü `0` / `1` kısa aralıkla yeniden sorulur. `4` / `5` satış başarısız sayılır. `191` ise aynı `ReferenceId` ile `Sales` bir kez daha denenir.

## OTP, iptal, iade, sorgu

- `verifyOtp()` `VerifyOtp` çağırır. Başarı tahsilat değildir.
- `resendOtp()` en fazla 3 kez kullanılabilir. Yanıt gelmezse statü `7` ise bir kez daha denenir.
- `capture()` önce `GetSaleStatus` okur, ardından `Confirm` ile tahsilatı kapatır. Tutar provizyondan büyük olamaz. Zaten `3` ise başarı döner.
- `query()` `GetSaleStatus` okur. Statü `3` `paid` olur. `0`, `1`, `2`, `7` pending kalır.
- `cancel()` Confirm öncesi `Rollback` yapar. Tutarı sorgudan alır. Yanıt gelmezse statü `4` ise başarı sayılır.
- `refund()` Confirm sonrası tam tutarda önce `Void` dener. Gün sonu sonrası `202` / `191` gelirse OIS harcama itirazına düşer. Kısmi tutar doğrudan OIS’e gider. `Void` yanıtı gelmezse önce `GetSaleStatus` okunur; statü `6` ise başarıdır.
- `partialRefund()` önce onaylı satışı doğrular, sonra OIS kullanır. Bir işlem için tek itiraz hakkı vardır. Aynı itirazın tekrarında dönen “kayıtlı harcama itirazı bulunmaktadır” yanıtı başarı sayılır.
- OIS `401` alınırsa token silinir, login yenilenir ve istek bir kez tekrarlanır.
- “transaction kaydı bulunamadı” gün sonunun henüz yansımadığı anlamına gelebilir. En az 5 dakika beklenip yeniden denenmelidir.
- Cevap alınmayan OAS isteği belirsizdir; ilk adım `query()` olmalıdır.

## Mutabakat ve raporlama

- `openBatch()` `GetWaitingBatches` okur. İlk batch `batchNo` olarak döner.
- `eod($batchNo)` isteğe bağlı gün sonu alır. Normalde TokenFlex her gün 06:00’da otomatik alır.
- `batchSummary($batchNo)` işlem adedi ve net tutarı döner.
- `batchTransactions($batchNo)` batch kırılımını döner.
- `settlement()` / `settlementDetail()` aynı gün için `GetTransactionsByDate` kullanır; bu uç `ReferenceId` döner. Tarih aralığında `GetAllTransactionsByDateRange` kullanılır; aralık en fazla 30 gündür.
- `transactionsByDate()` yalnızca başarılı ve iptal edilmemiş application işlemlerini döner.
- `allTransactionsByDateRange()` tüm statüleri döner; `ReferenceId` yoktur.
- `nonApplicationTransactions()` application dışı terminaller içindir. Aralık en fazla 7 gündür. `filterMerchantNo` gerekir.
- `healthCheck()` OAS `GET /api/home/info` ve OIS `GET /hc` çağırır.

## Uçlar

| Servis | Test | Canlı |
|--------|------|-------|
| OAS | `https://test-onlineauthapi.tokenflex.com.tr` | TokenFlex iletir; `oas_base_url` |
| OIS | `https://test-online-integration-service.tokenflex.com.tr/api/v1` | TokenFlex iletir; `ois_base_url` |
| OAS sağlık | `GET /api/home/info` | aynı yol |
| OIS sağlık | `GET /hc` | aynı yol |
