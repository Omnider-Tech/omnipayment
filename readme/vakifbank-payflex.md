# Vakıfbank PayFlex

Vakıfbank PayFlex / VPOS 7/24 sanal POS’udur. SDK adı `vakifbank`. Ortak `PayFlexGateway` sınıfını kullanır. Kart üye iş yeri formunda alınır. 3D Secure için `createThreeDForm()` / `verify()` kullanılır; ardından `pay()` tamamlanır. Non-secure satış `allow_non_secure` ister. Ziraat PayFlex ayrıdır: [`ziraat-payflex.md`](ziraat-payflex.md). İş Bankası PayFlex ayrıdır: [`isbank-payflex.md`](isbank-payflex.md).

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/vakifbank_payflex.php`](../example/vakifbank_payflex.php).

## Config

`merchant_id`, `password`, `terminal_no`, `test_mode`, `timeout`, `allow_non_secure`, `success_url` / `failure_url`, isteğe bağlı `merchant_type` ve `sub_merchant_id`.

Alt bayi işlemleri ayrı bir metot değildir; `merchant_type` ve `sub_merchant_id` ile açılır.

## Tahsilat

- Tutar SDK’da minor unit’tir: `1050` = 10.50. Bankaya `10.50` gider.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. `PayFlexCurrency` değerini alır; verilmezse `TRY` gider. `TL`, `TRY` sayılır.
- `pay()` kart ve `clientIp` ister.
- Surcharge satış `pay()` üzerinden `surchargeAmount` ile yapılır.
- Half secure kapalıdır; 3D yalnızca full secure (`Status=Y`, `MdStatus=1`, ECI `02|05`) kabul edilir.
- Cevaptaki `TransactionId` saklanır; iptal, iade, capture ve sorgu bununla yapılır.

## Ek işlemler

Ön provizyon, capture, iptal, iade, kısmi iade, teknik iptal, sorgu, taksit, müşteri / kart saklama, puan, kampanya, tarım kart, tekrarlayan ödeme ve mutabakat desteklenir. Desteklenen metotlar ana README tablosundadır.

Tekrarlayan ödeme `createRecurring()` ile `RecurringFrequencyType` (`Day` / `Month` / `Year`), `RecurringFrequency`, `TriggerDate` ve `RecurringInstallmentCount` gönderir. İsteğe bağlı `endDate` `RecurringEndDate` olur. 3D enrollment için `createThreeDForm()` `isRecurring` açıkken aynı frekans tipini, bitiş tarihini ve varsa taksit sayısı ile `TriggerDate` alanını MPI’a bildirir.

## Uçlar

| Servis | Test | Canlı |
|--------|------|-------|
| 3D Enrollment | `https://3dsecuretest.vakifbank.com.tr:4443/MPIAPI/MPI_Enrollment.aspx` | `https://3dsecure.vakifbank.com.tr:4443/MPIAPI/MPI_Enrollment.aspx` |
| VPOS | `https://onlineodemetest.vakifbank.com.tr:4443/VposService/v3/Vposreq.aspx` | `https://onlineodeme.vakifbank.com.tr:4443/VposService/v3/Vposreq.aspx` |
| UIService | `https://onlineodemetest.vakifbank.com.tr:4443/UIService/` | `https://onlineodeme.vakifbank.com.tr:4443/UIService/` |
