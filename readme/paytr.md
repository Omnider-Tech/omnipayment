# PayTR

PayTR banka sanal POS’u değildir; harici ödeme kuruluşudur. SDK adı `paytr`. Banka tablosuna dahil edilmez.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/paytr.php`](../example/paytr.php).

## Config

`merchant_id`, `merchant_key`, `merchant_salt`, `test_mode`, `timeout`, `client_ip`, `success_url` (`pay()` için gerekli), `error_url`, isteğe bağlı `email`, `user_name`, `user_address`, `user_phone`, `lang`, `api_base_url`, `allow_non_secure`, `timeout_limit`, `no_installment`, `max_installment`, `card_type`, `store_card`, `utoken`, `ctoken`, `payment_type`, `non3d_test_failed`, `recurring`, `eft_bank`, `tc_no_last5`, `installment_options`, `single_ratio`, `abroad_ratio`.

`merchant_key` HMAC anahtarıdır. `merchant_salt` hash metnine eklenir. İkisi de forma konmaz.

## Tahsilat

- Tutar SDK’da minor unit’tir. iFrame, EFT iFrame, Link ve platform transfer `payment_amount` / `price` kuruş gider: `14990`. Direkt API, BKM Express ve iade ondalık gider: `"149.90"`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `RUB`. Verilmezse `TRY` gider. `TL`, `TRY` sayılır. PayTR’ye TRY `TL` olarak gider.
- Taksit `1` tek çekimdir ve PayTR’ye `0` gider. `2`–`12` taksit sayısıdır.
- iFrame varsayılanı `no_installment=0`, `max_installment=0`dır; izin verilen taksitler gösterilir. Tek çekim için config `no_installment=1` verilir.
- iFrame sepeti `base64(json(...))` gider. Direkt API ve BKM sepeti `htmlentities(json_encode(...))` gider.
- `pay()` kart yoksa iFrame token alır ve ortak ödeme formunu döner. Kart varsa Non3D satış yapılır; bunun için `allow_non_secure` gerekir. `panCode` + `customerNumber` kayıtlı kart (`ctoken` + `utoken`) ödemesidir.
- 3D için `createThreeDForm()` kartı PayTR Direkt API’sine POST eder. Tahsilat Bildirim URL callback’inde tamamlanır; ikinci provizyon yoktur.
- Non3D `sync_mode=1` yanıtında `wait_callback` pending döner; kesin sonuç callback veya durum sorgusu ile alınır.
- `verify()` callback `hash` değerini doğrular. Hash `merchant_oid + merchant_salt + status + total_amount` ile üretilir.
- `verifyPaymentForm()` aynı callback’i doğrular, ardından durum sorgusu yapar. Callback yoksa boş `payload` ile sorguya düşer.
- Bildirim URL cevabı düz metin `OK` olmalıdır. Aksi halde PayTR bildirimi yineler. `webhookAcknowledgement()` bu cevabı üretir; `webhookAcknowledgementContentType()` `text/plain` döner.
- Aynı `order.id` (`merchant_oid`) ikinci kez kullanılmamalıdır.
- İptal API’si yoktur. İade `/odeme/iade` ile yapılır; kısmi iade aynı uçtur.

iFrame token hash: `merchant_id + user_ip + merchant_oid + email + payment_amount + user_basket + no_installment + max_installment + currency + test_mode`. EFT iFrame hash: `merchant_id + user_ip + merchant_oid + email + payment_amount + payment_type + test_mode`. Direkt API hash: `merchant_id + user_ip + merchant_oid + email + payment_amount + payment_type + installment_count + currency + test_mode + non_3d`. BKM Express hash: `merchant_id + user_ip + merchant_oid + email + payment_amount + payment_type + installment_count + test_mode + installment_options`.

## Ek servisler

- Havale/EFT: `createEftPaymentForm()`. iFrame adresi `https://www.paytr.com/odeme/api/{token}`.
- BKM Express Direkt API: `createBkmForm()`, `payment_type=bex`.
- Kart saklama: ödeme sırasında `store_card=1`; liste `listCards()` (`customerNumber` = `utoken`); silme `deleteCard()` (`panCode` = `ctoken`); kayıtlı kart 3D `createStoredCardThreeDForm()`.
- BIN: `queryBin()`. Taksit oranları: `queryInstallments()` veya `installmentRates()`.
- Link: `createLink()`, `deleteLink()`, `sendLinkSms()`, `sendLinkEmail()`, `verifyLinkCallback()`. Link callback hash `id + merchant_oid + merchant_salt + status + total_amount`.
- Durum sorgu `returns` listesi `queryDetailed()` ile okunur.
- İşlem dökümü: `transactionHistory($startDate, $endDate)`; aralık en fazla 3 gündür.
- Platform transfer: `platformTransfer()`, `returnedTransfers()`, `sendReturnedFromAccount()`. Transfer tutarları kuruş gider.

## Test ortamı

PayTR test ve canlı aynı hostu kullanır. `test_mode` açıkken istekte `test_mode=1` gider, para çekilmez. Kimlik bilgileri PayTR mağaza panelinden alınır.

| Alan | Değer |
|------|--------|
| API | `https://www.paytr.com` |
| iFrame | `https://www.paytr.com/odeme/guvenli/{token}` |
| EFT iFrame | `https://www.paytr.com/odeme/api/{token}` |
| Direkt API | `https://www.paytr.com/odeme` |
| Durum sorgu | `https://www.paytr.com/odeme/durum-sorgu` |
| İade | `https://www.paytr.com/odeme/iade` |
| BIN | `https://www.paytr.com/odeme/api/bin-detail` |
| Taksit oranları | `https://www.paytr.com/odeme/taksit-oranlari` |
| Kart listesi | `https://www.paytr.com/odeme/capi/list` |
| Kart silme | `https://www.paytr.com/odeme/capi/delete` |
| Link | `https://www.paytr.com/odeme/api/link/create` |
| İşlem dökümü | `https://www.paytr.com/rapor/islem-dokumu` |
| Platform transfer | `https://www.paytr.com/odeme/platform/transfer` |
