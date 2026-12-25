# omnipayment/php

**omnipayment**, PHP uygulamalarının yerli ve yabancı kart ödemelerini tek bir istemci üzerinden alması için yazılmış public bir SDK’dır.

Uygulama kodu bankaya özel XML, hash veya uç adresleriyle uğraşmaz. `PaymentClient` üzerinden satış, 3D Secure, iptal, iade, sorgu ve bankanın desteklediği ek işlemler çağrılır. Her banka aynı sözleşme ile eklenir; yeni bir banka geldiğinde uygulama tarafındaki çağrı yüzeyi değişmez.

Bu paket bağımsızdır. Başka bir ürün veya SDK’ya bağlı değildir.

İlk uygulanan banka **Vakıfbank** (PayFlex / VPOS 7/24). Yemek kartı olarak **Setcard** eklendi. Diğer bankalar aynı tabloya ve aynı istemciye eklenecek.

Kullanım örnekleri ve örnek cevaplar: [`example/`](example/).

## Ne sağlar

- Tek `PaymentClient` ile banka / yemek kartı seçimi (`vakifbank`, `setcard`)
- Tutarların minor unit tutulması (`1050` = 10.50)
- 3D Secure, non-secure satış, ön provizyon, iptal, iade, sorgu
- Bankaya özel yetenekler: taksit, kart saklama, puan, tarım kart, recurring, mutabakat
- Setcard QR tahsilat, sipariş sorgu, iade, teknik iptal ve Web 1.2 form
- Mock HTTP testleri; gerçek merchant şifresi, PAN ve CVV repoya girmez

## Gereksinimler

- PHP **8.2+**
- Composer 2
- ext-json, ext-simplexml, ext-mbstring

## Kurulum

```bash
composer require omnipayment/php
```

Paket Packagist’te yayınlanana kadar yerel path ile kurulabilir.

## Desteklenen bankalar ve metotlar

Yeni banka eklendiğinde bu tabloya bir sütun eklenir. `Evet` ilgili bankanın o metodu desteklediğini gösterir.

| Metot | Vakıfbank | Setcard |
|-------|-----------|---------|
| `pay` | Evet | Evet |
| `createThreeDForm` | Evet | — |
| `verify` | Evet | — |
| `createPaymentForm` | — | Evet |
| `verifyPaymentForm` | — | Evet |
| `preAuth` | Evet | — |
| `capture` | Evet | — |
| `cancel` | Evet | — |
| `refund` | Evet | Evet |
| `partialRefund` | Evet | Evet |
| `reversal` | Evet | Evet |
| `query` | Evet | Evet |
| `queryDetailed` | — | Evet |
| `queryInstallments` | Evet | — |
| `vftPay` | Evet | — |
| `createCustomer` | Evet | — |
| `updateCustomer` | Evet | — |
| `tokenize` | Evet | — |
| `updateCard` | Evet | — |
| `listCards` | Evet | — |
| `deleteCard` | Evet | — |
| `verifyCard` | Evet | — |
| `queryCampaigns` | Evet | — |
| `queryPoints` | Evet | — |
| `payWithPoints` | Evet | — |
| `agricultureSale` | Evet | — |
| `agricultureFlexSale` | Evet | — |
| `agricultureLimit` | Evet | — |
| `agriculturePlan` | Evet | — |
| `agricultureFlexRefund` | Evet | — |
| `createRecurring` | Evet | — |
| `queryRecurring` | Evet | — |
| `updateRecurring` | Evet | — |
| `settlement` | Evet | — |
| `settlementDetail` | Evet | — |
| `openBatch` | Evet | — |

Vakıfbank alt bayi işlemleri ayrı bir metot değildir; config içindeki `merchant_type` ve `sub_merchant_id` ile açılır.

Surcharge satış `pay()` üzerinden `surchargeAmount` ile yapılır. Half secure kapalıdır; 3D yalnızca full secure (`Status=Y`, `MdStatus=1`, ECI `02|05`) kabul edilir.

Setcard `pay()` kart istemez; `order.id` zorunludur. Cevap `status=pending` döner, QR `qrCode` alanındadır. Tahsilat `query()` ile kesinleşir; `orderId` ve `amount` gerekir. `PAY00001` pending sayılır. İade `refund()` / `partialRefund()` ile yapılır; `referenceTransactionId` OrderQuery `transactionid`, ayrıca `orderId` gerekir. Kısmi iade tutarı iade edilecek tutardır. Teknik iptal `reversal()` ile aynı referans ve `orderId` ister. `queryDetailed()` satış, iade ve net tutarı minor unit olarak döner; `orderId` yeterlidir. Web 1.2 için `createPaymentForm()` HTML form üretir; `verifyPaymentForm()` callback hash’ini doğrular ve `OrderQuery` ile teyit eder.

Para birimleri: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. Setcard yalnızca TRY kabul eder.

## Örnekler

Banka bazlı örnekler `example/` klasöründedir.

| Banka | Dosya |
|-------|--------|
| Vakıfbank | [`example/vakifbank.php`](example/vakifbank.php) |
| Setcard | [`example/setcard.php`](example/setcard.php) |

## Geliştirme

```bash
composer install
composer test
```

Yerel kimlik bilgileri için `.env.example` dosyasını `.env` olarak kopyalayın. Secret commit etmeyin.

## Paket

| Alan | Değer |
|------|--------|
| Packagist | `omnipayment/php` |
| Namespace | `OmniPayment\` |
| License | MIT |
