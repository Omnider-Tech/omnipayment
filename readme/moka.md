# Moka

Moka United banka sanal POS’u değildir; harici ödeme kuruluşudur. SDK adı `moka`. Banka tablosuna dahil edilmez.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/moka.php`](../example/moka.php).

## Config

`dealer_code`, `username`, `password`, `test_mode`, `timeout`, `success_url`, `error_url`. İsteğe bağlı: `allow_non_secure`, `client_ip`, `software`, `api_base_url`, `webpos_base_url`.

`dealerCode` ve `merchant_id`, `dealer_code` yerine kullanılabilir.

## Tahsilat

- Tutar SDK’da minor unit’tir: `2750` = 27.50 TL. Moka’ya ondalık tutar gider.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`. Verilmezse `TRY` gider. `TL`, `TRY` sayılır. Moka’ya `TL` gider.
- CheckKey: `DealerCode + "MK" + Username + "PD" + Password` SHA-256 hex.
- `order.id` `OtherTrxCode` olur. Aynı kod ikinci kez kullanılmamalıdır.
- `ClientIP` zorunludur; istek `clientIp` veya config `client_ip` ile verilir.
- `pay()` kart yoksa ortak ödeme sayfası üretir. Kart varsa ve `allow_non_secure` açıksa `DoDirectPayment` çağrılır. Aksi halde 3D `DoDirectPaymentThreeD` kullanılır.
- `createThreeDForm()` kartı sunucudan Moka’ya gönderir; dönen `Url` adresine yönlendirilir. `CodeForHash` saklanmalıdır.
- `verify()` callback `hashValue` değerini doğrular. `SHA256(CodeForHash + "T")` başarı, `SHA256(CodeForHash + "F")` başarısızlıktır. `CodeForHash` büyük harf olmalıdır. `verifyEnrollmentRequestId` bu değerdir.
- `createPaymentForm()` `CreateWebPosRequest` ile ortak ödeme sayfası açar. Kart Moka sayfasında alınır.
- `verifyPaymentForm()` callback hash’ini doğrular, ardından `GetDealerPaymentTrxDetailList` okur.
- `query()` `OtherTrxCode` veya `PaymentId` ile detay listesi okur. `PaymentStatus=2` ve `TrxStatus=1` tahsilattır.
- İptal `DoVoid`, iade `DoCreateRefundRequest`, ön provizyon `IsPreAuth=1`, kapama `DoCapture` kullanır. İptal, iade ve kapama `trxCode` / `VirtualPosOrderId` veya `OtherTrxCode` ister.
- `queryInstallments()` `DoCalcPaymentAmount` okur. BIN kartın ilk 8 hanesidir.
- `queryBin()` `GetBankCardInformation` okur. İstek `BankCardInformationRequest` içindedir; BIN ilk 8 hanedir.
- `queryDetailed()` aynı detay listesini okur. `TrxType=4` ve `TrxStatus=1` iade, `TrxType=3` ve `TrxStatus=1` iptaldir.
- Bildirim URL’si düz metin `OK` bekler. `webhookAcknowledgement()` bu cevabı üretir.

## Uçlar

| Ortam | API | Ortak ödeme |
|-------|-----|-------------|
| Test | `https://service.refmokaunited.com` | `https://clientwebpos.refmokaunited.com` |
| Canlı | `https://service.mokaunited.com` | `https://clientwebpos.mokaunited.com` |

| İşlem | Yol |
|-------|-----|
| Non3D satış | `POST /PaymentDealer/DoDirectPayment` |
| 3D satış | `POST /PaymentDealer/DoDirectPaymentThreeD` |
| Ortak ödeme | `POST /Api/WebPos/CreateWebPosRequest` |
| Sorgu | `POST /PaymentDealer/GetDealerPaymentTrxDetailList` |
| İptal | `POST /PaymentDealer/DoVoid` |
| İade | `POST /PaymentDealer/DoCreateRefundRequest` |
| Kapama | `POST /PaymentDealer/DoCapture` |
| Taksit | `POST /PaymentDealer/DoCalcPaymentAmount` |
| BIN | `POST /PaymentDealer/GetBankCardInformation` |

Sunucu IP’si Moka tarafında tanımlı olmalıdır.

## Test ortamı

`test_mode` açıkken istekler Moka test ortamına gider. Test kartları Moka dokümanındadır: Akbank Mastercard `5127541122223332`, SKT `12/2030`, CVC `000`.
