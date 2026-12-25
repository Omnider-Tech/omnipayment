# Tosla

Tosla (eski AKÖde) banka sanal POS’u değildir; harici ödeme kuruluşudur. SDK adı `tosla`. Banka tablosuna dahil edilmez.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/tosla.php`](../example/tosla.php).

## Config

`merchant_id` (`clientId`), `username` (`apiUser`), `password` (`apiPass`), `test_mode`, `timeout`, `success_url` (`pay()` için gerekli), isteğe bağlı `error_url`, `api_base_url`, `allow_non_secure`.

## Tahsilat

- Tutar SDK’da minor unit’tir ve Tosla’ya kuruş gider: `14990`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`. Verilmezse `TRY` gider. `TL`, `TRY` sayılır. Tosla’ya ISO sayısal kod gider: TRY `949`.
- Taksit `1` tek çekimdir ve Tosla’ya `0` gider. `2`–`12` taksit sayısıdır.
- `pay()` kart yoksa `threeDPayment` oturumu açar ve ortak ödeme sayfasına yönlendirir. Kart varsa Non3D `Payment` çağrılır; bunun için `allow_non_secure` gerekir.
- 3D için `createThreeDForm()` oturum açar ve kartı `ProcessCardForm` adresine POST eder. Tahsilat callback’te tamamlanır; ikinci provizyon yoktur.
- `verify()` callback `Hash` değerini doğrular. Hash, `HashParameters` alanlarının `apiPass` ile SHA-512 + Base64 özetidir. Başarı `MdStatus=1` ve `BankResponseCode=00` ister.
- `verifyPaymentForm()` aynı callback’i doğrular, ardından `inquiry` yapar.
- Aynı `order.id` ikinci kez kullanılmamalıdır.
- İptal `void`, iade `refund`, sorgu `inquiry`, ön provizyon `threeDPreAuth`, kapama `postAuth` kullanır.
- Taksit `queryInstallments()` `GetInstallmentOptions` okur. Tutar kuruş gider; seçilen taksitin `Amount` değeri `vftAmount` olur.
- Sipariş hareket dökümü `queryDetailed()` `history` okur.

İstek hash: SHA-512 + Base64(`apiPass + clientId + apiUser + rnd + timeSpan`). `timeSpan` `YmdHis` biçimindedir.

## Uçlar

| Ortam | API |
|-------|-----|
| Test | `https://prepentegrasyon.tosla.com/api/Payment` |
| Canlı | `https://entegrasyon.tosla.com/api/Payment` |

3D kart formu `{api}/ProcessCardForm`, ortak ödeme `{api}/threeDSecure/{ThreeDSessionId}` adresine gider.

## Test ortamı

`test_mode` açıkken istekler Tosla test ortamına gider, para çekilmez. Kimlik bilgileri Tosla panelinden alınır.
