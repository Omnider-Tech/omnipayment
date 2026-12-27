# omnipayment/php

[![CI](https://github.com/Omnider-Tech/omnipayment/actions/workflows/ci.yml/badge.svg)](https://github.com/Omnider-Tech/omnipayment/actions/workflows/ci.yml)
[![PHPStan](https://img.shields.io/badge/PHPStan-level%208-brightgreen.svg)](https://phpstan.org/)

**omnipayment**, PHP uygulamalarının yerli ve yabancı kart ödemelerini tek bir istemci üzerinden alması için yazılmış public bir SDK’dır.

Uygulama kodu bankaya özel XML, hash veya uç adresleriyle uğraşmaz. `PaymentClient` üzerinden satış, 3D Secure, iptal, iade, sorgu ve bankanın desteklediği ek işlemler çağrılır. Her banka aynı sözleşme ile eklenir; yeni bir banka geldiğinde uygulama tarafındaki çağrı yüzeyi değişmez.

Bu paket bağımsızdır. Başka bir ürün veya SDK’ya bağlı değildir.

İlk uygulanan banka **Vakıfbank** (PayFlex / VPOS 7/24). Yemek kartı olarak **Setcard**, **Multinet**, **TokenFlex**, **Metropol**, **Pluxee** ve **Ticket** eklendi; bunlar banka tablosuna dahil değildir. Sanal POS olarak **Akbank** (yeni JSON), **Garanti BBVA** (Garanti Virtual POS), **DenizBank** (InterPos), **Yapı Kredi** (PosNet XML), **Albaraka Türk** (PosNet V1 JSON), **Kuveyt Türk** (Kuveyt POS) ve **Vakıf Katılım** ile NestPay bankaları vardır: Akbank NestPay, İş Bankası, Halkbank, Ziraat, TEB, QNB, ING, Şekerbank, Anadolubank, Alternatif Bank, Türkiye Finans. NestPay bankaları ortak `NestPayGateway` sınıfını kullanır. PayFor bankaları ortak `PayForGateway` sınıfını kullanır: QNB PayFor, Enpara, Ziraat Katılım. PayFlex bankaları ortak `PayFlexGateway` sınıfını kullanır: Vakıfbank, Ziraat PayFlex, İş Bankası PayFlex. Yapı Kredi ortak `PosNetGateway` sınıfını kullanır. Albaraka Türk ortak `PosNetV1Gateway` sınıfını kullanır. Yapı Kredi PosNet XML, Albaraka Türk PosNet V1 JSON kullanır. Eski QNB NestPay hesabı `qnb_nestpay` olarak kalır. Ziraat NestPay `ziraat_nestpay`, İş Bankası NestPay `isbank_nestpay` olarak kalır. Harici ödeme kuruluşu olarak **iyzico**, **PayTR**, **Param** (Türk Elektronik Para), **Tosla** (eski AKÖde), **Sipay**, **Moka**, **Paratika** (Payten) ve **Paycell** (Turkcell) vardır; banka tablosuna dahil değildir.

Dokümanlar: [`readme/`](readme/). Kullanım örnekleri ve örnek cevaplar: [`example/`](example/).

## Ne sağlar

- Tek `PaymentClient` ile banka / yemek kartı / ödeme kuruluşu seçimi (`vakifbank`, `ziraat_payflex`, `isbank_payflex`, `setcard`, `multinet`, `tokenflex`, `metropol`, `pluxee`, `ticket`, `akbank`, `garanti`, `denizbank`, `yapikredi`, `albaraka`, `kuveyt`, `vakif_katilim`, `akbank_nestpay`, `isbank_nestpay`, `halkbank_nestpay`, `ziraat_nestpay`, `teb_nestpay`, `qnb_nestpay`, `finansbank_nestpay`, `ingbank_nestpay`, `sekerbank_nestpay`, `anadolubank_nestpay`, `alternatifbank_nestpay`, `turkiyefinans_nestpay`, `qnb_payfor`, `finansbank_payfor`, `enpara_payfor`, `ziraat_katilim_payfor`, `iyzico`, `paytr`, `param`, `tosla`, `sipay`, `moka`, `paratika`, `paycell`)
- Tutarların minor unit tutulması (`1050` = 10.50)
- 3D Secure, non-secure satış, ön provizyon, iptal, iade, sorgu
- Bankaya özel yetenekler: taksit, kart saklama, puan, tarım kart, recurring, mutabakat
- Setcard QR tahsilat, sipariş sorgu, iade, teknik iptal ve Web 1.2 form
- Multinet 3D form tahsilat, işlem sorgu, iptal, iade ve teknik iptal
- TokenFlex ödeme kodu / QR tahsilat, OTP, Confirm, Rollback, Void, OIS harcama itirazı, gün sonu ve raporlama
- Metropol kart + SMS OTP tahsilat, cüzdan seçimi, sorgu, iptal ve iade
- Pluxee GSM + mobil ödeme kodu tahsilat, iade, kısmi iade ve teknik iptal
- Ticket (Edenred) form tahsilat ve Inquiry teyidi
- Akbank 3D Pay Hosting form tahsilat, sipariş dökümü, iptal ve iade
- NestPay 3D Pay Hosting, klasik 3D, 3D Pay, 3D Host, Non3D, ORDERSTATUS / ORDERHISTORY sorgu, iptal, iade, ön provizyon, capture ve tekrarlayan ödeme
- PayFor 3DHost, klasik 3D, 3D Pay, Non3D, OrderInquiry / TxnHistory sorgu, Void iptal, Refund iade, PreAuth ve PostAuth
- Garanti 3D Ortak Ödeme, klasik 3D, 3D Pay, Non3D, BIN, sipariş dökümü, tekrarlayan ödeme, `orderinq` sorgu, `void` iptal, `refund` iade, `preauth` ve `postauth`
- DenizBank InterPos 3D Host, klasik 3D, 3D Pay, Non3D, `StatusHistory` sorgu, `Void` iptal, `Refund` iade, `PreAuth` ve `PostAuth`
- Yapı Kredi PosNet XML 3D, 3D Host, Non3D, `agreement` sorgu, `reverse` iptal, `return` iade, `auth` ön provizyon ve `capt` capture
- Albaraka Türk PosNet V1 JSON 3D, 3D Host, Non3D, `TransactionInquiry` sorgu, `Reverse` iptal, `Return` iade, `Auth` ön provizyon ve `Capture`
- Kuveyt Türk 3D Model form, SOAP sorgu, iptal ve iade
- Vakıf Katılım 3D Model, ortak ödeme form, Non3D, mail order, fatura, sipariş sorgu, sipariş dökümü, tarih aralıklı liste, iptal, iade, ön provizyon, kısmi kapama, capture ve kart saklama
- iyzico Checkout Form, Non3D, 3D, taksit, BIN, kart saklama, Pay with iyzico, Link, pazaryeri, raporlama, abonelik, PayPos, health check ve webhook imza doğrulama
- PayTR iFrame, EFT iFrame, Direkt API 3D, Non3D, BKM Express, kart saklama, taksit, BIN, Link, durum sorgu, iade, işlem dökümü, platform transfer ve webhook `OK` cevabı
- Param SOAP 3D Model, 3D Host, Non3D, kart saklama, BIN, taksit oranları, sorgu, izleme, iptal, iade, ön provizyon, capture, ETS ve talimat
- Tosla 3D, ortak ödeme, Non3D, taksit, sorgu, sipariş dökümü, iptal, iade, ön provizyon ve capture
- Sipay 3D, ortak ödeme, Non3D, taksit, sorgu, iptal, iade, ön provizyon ve capture
- Moka 3D, ortak ödeme, Non3D, taksit, BIN, sorgu, sipariş dökümü, iptal, iade, ön provizyon, capture ve webhook `OK` cevabı
- Paratika 3D, 3D Pay, 3D Host, Non3D, taksit, BIN, sorgu, sipariş dökümü, iptal, iade, ön provizyon ve capture
- Paycell kart token + 3D, Non3D, sorgu, iptal, iade, ön provizyon ve capture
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

Yeni banka eklendiğinde bu tabloya bir sütun eklenir. İlk sütun işlemin ne yaptığını, parantez içi `PaymentClient` metodunu gösterir. `Evet` ilgili bankanın o işlemi desteklediğini gösterir.

| İşlem | Vakıfbank | Akbank | Garanti | DenizBank | Yapı Kredi | Albaraka | Kuveyt | Vakıf Katılım | NestPay bankaları | PayFor bankaları | PayFlex bankaları |
|-------|-----------|--------|---------|-----------|------------|----------|--------|---------------|-------------------|------------------|-------------------|
| Satış (`pay`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| 3D Secure formu oluşturma (`createThreeDForm`) | Evet | — | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| 3D Secure dönüş doğrulama (`verify`) | Evet | — | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Ortak ödeme formu oluşturma (`createPaymentForm`) | — | Evet | Evet | Evet | Evet | Evet | — | Evet | Evet | Evet | — |
| Ortak ödeme formu dönüş doğrulama (`verifyPaymentForm`) | — | Evet | Evet | Evet | Evet | Evet | — | Evet | Evet | Evet | — |
| Ön provizyon (`preAuth`) | Evet | — | Evet | Evet | Evet | Evet | — | Evet | Evet | Evet | Evet |
| Provizyon kapama (`capture`) | Evet | — | Evet | Evet | Evet | Evet | — | Evet | Evet | Evet | Evet |
| İptal (`cancel`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| İade (`refund`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Kısmi iade (`partialRefund`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Teknik iptal (`reversal`) | Evet | — | — | — | — | — | — | — | — | — | Evet |
| İşlem sorgulama (`query`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Detaylı işlem sorgulama (`queryDetailed`) | — | — | Evet | — | — | — | — | Evet | Evet | Evet | — |
| BIN sorgulama (`queryBin`) | — | — | Evet | — | — | — | — | — | — | — | — |
| Taksit sorgulama (`queryInstallments`) | Evet | — | — | — | — | — | — | — | — | — | — |
| Vade farklı taksitli satış (`vftPay`) | Evet | — | — | — | — | — | — | — | — | — | — |
| Müşteri oluşturma (`createCustomer`) | Evet | — | — | — | — | — | — | — | — | — | — |
| Müşteri güncelleme (`updateCustomer`) | Evet | — | — | — | — | — | — | — | — | — | — |
| Kart kaydetme (`tokenize`) | Evet | — | — | — | — | — | — | Evet | — | — | — |
| Kayıtlı kart güncelleme (`updateCard`) | Evet | — | — | — | — | — | — | — | — | — | — |
| Kayıtlı kartları listeleme (`listCards`) | Evet | — | — | — | — | — | — | Evet | — | — | — |
| Kayıtlı kart silme (`deleteCard`) | Evet | — | — | — | — | — | — | Evet | — | — | — |
| Kart doğrulama (`verifyCard`) | Evet | — | — | — | — | — | — | — | — | — | — |
| Kampanya sorgulama (`queryCampaigns`) | Evet | — | — | — | — | — | — | — | — | — | — |
| Puan sorgulama (`queryPoints`) | Evet | — | — | — | — | — | — | — | — | — | — |
| Puan ile satış (`payWithPoints`) | Evet | — | — | — | — | — | — | — | — | — | — |
| Tarım kart satışı (`agricultureSale`) | Evet | — | — | — | — | — | — | — | — | — | — |
| Esnek vadeli tarım kart satışı (`agricultureFlexSale`) | Evet | — | — | — | — | — | — | — | — | — | — |
| Tarım kart limit sorgulama (`agricultureLimit`) | Evet | — | — | — | — | — | — | — | — | — | — |
| Tarım kart vade planı sorgulama (`agriculturePlan`) | Evet | — | — | — | — | — | — | — | — | — | — |
| Esnek vadeli tarım kart iadesi (`agricultureFlexRefund`) | Evet | — | — | — | — | — | — | — | — | — | — |
| Tekrarlayan ödeme oluşturma (`createRecurring`) | Evet | — | Evet | — | — | — | — | — | Evet | — | Evet |
| Tekrarlayan ödeme sorgulama (`queryRecurring`) | Evet | — | Evet | — | — | — | — | — | Evet | — | — |
| Tekrarlayan ödeme güncelleme (`updateRecurring`) | Evet | — | Evet | — | — | — | — | — | Evet | — | — |
| Mutabakat özeti (`settlement`) | Evet | — | — | — | — | — | — | — | — | — | — |
| Mutabakat detayı (`settlementDetail`) | Evet | — | — | — | — | — | — | — | — | — | — |
| Açık gün sonu sorgulama (`openBatch`) | Evet | — | — | — | — | — | — | — | — | — | — |

### NestPay bankaları

Bu bankalar ortak `NestPayGateway` sınıfını kullanır. İlk sütun işlemin ne yaptığını, parantez içi `PaymentClient` metodunu gösterir. `Evet` ilgili bankanın o işlemi desteklediğini gösterir. `finansbank_nestpay`, QNB ile aynı gateway’dir.

| İşlem | Akbank NestPay | İş Bankası | Halkbank | Ziraat | TEB | QNB | ING | Şekerbank | Anadolubank | Alternatif Bank | Türkiye Finans |
| ------- | ---------------- | ------------ | ---------- | -------- | ----- | ----- | ----- | ----------- | ------------- | ----------------- | ----------------- |
| Satış (`pay`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| 3D Secure formu oluşturma (`createThreeDForm`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| 3D Secure dönüş doğrulama (`verify`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Ortak ödeme formu oluşturma (`createPaymentForm`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Ortak ödeme formu dönüş doğrulama (`verifyPaymentForm`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Ön provizyon (`preAuth`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Provizyon kapama (`capture`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| İptal (`cancel`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| İade (`refund`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Kısmi iade (`partialRefund`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Teknik iptal (`reversal`) | — | — | — | — | — | — | — | — | — | — | — |
| İşlem sorgulama (`query`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Detaylı işlem sorgulama (`queryDetailed`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Taksit sorgulama (`queryInstallments`) | — | — | — | — | — | — | — | — | — | — | — |
| Vade farklı taksitli satış (`vftPay`) | — | — | — | — | — | — | — | — | — | — | — |
| Müşteri oluşturma (`createCustomer`) | — | — | — | — | — | — | — | — | — | — | — |
| Müşteri güncelleme (`updateCustomer`) | — | — | — | — | — | — | — | — | — | — | — |
| Kart kaydetme (`tokenize`) | — | — | — | — | — | — | — | — | — | — | — |
| Kayıtlı kart güncelleme (`updateCard`) | — | — | — | — | — | — | — | — | — | — | — |
| Kayıtlı kartları listeleme (`listCards`) | — | — | — | — | — | — | — | — | — | — | — |
| Kayıtlı kart silme (`deleteCard`) | — | — | — | — | — | — | — | — | — | — | — |
| Kart doğrulama (`verifyCard`) | — | — | — | — | — | — | — | — | — | — | — |
| Kampanya sorgulama (`queryCampaigns`) | — | — | — | — | — | — | — | — | — | — | — |
| Puan sorgulama (`queryPoints`) | — | — | — | — | — | — | — | — | — | — | — |
| Puan ile satış (`payWithPoints`) | — | — | — | — | — | — | — | — | — | — | — |
| Tarım kart satışı (`agricultureSale`) | — | — | — | — | — | — | — | — | — | — | — |
| Esnek vadeli tarım kart satışı (`agricultureFlexSale`) | — | — | — | — | — | — | — | — | — | — | — |
| Tarım kart limit sorgulama (`agricultureLimit`) | — | — | — | — | — | — | — | — | — | — | — |
| Tarım kart vade planı sorgulama (`agriculturePlan`) | — | — | — | — | — | — | — | — | — | — | — |
| Esnek vadeli tarım kart iadesi (`agricultureFlexRefund`) | — | — | — | — | — | — | — | — | — | — | — |
| Tekrarlayan ödeme oluşturma (`createRecurring`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Tekrarlayan ödeme sorgulama (`queryRecurring`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Tekrarlayan ödeme güncelleme (`updateRecurring`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Mutabakat özeti (`settlement`) | — | — | — | — | — | — | — | — | — | — | — |
| Mutabakat detayı (`settlementDetail`) | — | — | — | — | — | — | — | — | — | — | — |
| Açık gün sonu sorgulama (`openBatch`) | — | — | — | — | — | — | — | — | — | — | — |


### PayFor bankaları

Bu bankalar ortak `PayForGateway` sınıfını kullanır. İlk sütun işlemin ne yaptığını, parantez içi `PaymentClient` metodunu gösterir. `Evet` ilgili bankanın o işlemi desteklediğini gösterir. `finansbank_payfor`, QNB PayFor ile aynı gateway’dir. Eski QNB NestPay hesabı `qnb_nestpay` olarak kalır.

| İşlem | QNB PayFor | Enpara | Ziraat Katılım |
|-------|------------|--------|----------------|
| Satış (`pay`) | Evet | Evet | Evet |
| 3D Secure formu oluşturma (`createThreeDForm`) | Evet | Evet | Evet |
| 3D Secure dönüş doğrulama (`verify`) | Evet | Evet | Evet |
| Ortak ödeme formu oluşturma (`createPaymentForm`) | Evet | Evet | Evet |
| Ortak ödeme formu dönüş doğrulama (`verifyPaymentForm`) | Evet | Evet | Evet |
| Ön provizyon (`preAuth`) | Evet | Evet | Evet |
| Provizyon kapama (`capture`) | Evet | Evet | Evet |
| İptal (`cancel`) | Evet | Evet | Evet |
| İade (`refund`) | Evet | Evet | Evet |
| Kısmi iade (`partialRefund`) | Evet | Evet | Evet |
| Teknik iptal (`reversal`) | — | — | — |
| İşlem sorgulama (`query`) | Evet | Evet | Evet |
| Detaylı işlem sorgulama (`queryDetailed`) | Evet | Evet | Evet |
| Taksit sorgulama (`queryInstallments`) | — | — | — |
| Vade farklı taksitli satış (`vftPay`) | — | — | — |
| Müşteri oluşturma (`createCustomer`) | — | — | — |
| Müşteri güncelleme (`updateCustomer`) | — | — | — |
| Kart kaydetme (`tokenize`) | — | — | — |
| Kayıtlı kart güncelleme (`updateCard`) | — | — | — |
| Kayıtlı kartları listeleme (`listCards`) | — | — | — |
| Kayıtlı kart silme (`deleteCard`) | — | — | — |
| Kart doğrulama (`verifyCard`) | — | — | — |
| Kampanya sorgulama (`queryCampaigns`) | — | — | — |
| Puan sorgulama (`queryPoints`) | — | — | — |
| Puan ile satış (`payWithPoints`) | — | — | — |
| Tarım kart satışı (`agricultureSale`) | — | — | — |
| Esnek vadeli tarım kart satışı (`agricultureFlexSale`) | — | — | — |
| Tarım kart limit sorgulama (`agricultureLimit`) | — | — | — |
| Tarım kart vade planı sorgulama (`agriculturePlan`) | — | — | — |
| Esnek vadeli tarım kart iadesi (`agricultureFlexRefund`) | — | — | — |
| Tekrarlayan ödeme oluşturma (`createRecurring`) | — | — | — |
| Tekrarlayan ödeme sorgulama (`queryRecurring`) | — | — | — |
| Tekrarlayan ödeme güncelleme (`updateRecurring`) | — | — | — |
| Mutabakat özeti (`settlement`) | — | — | — |
| Mutabakat detayı (`settlementDetail`) | — | — | — |
| Açık gün sonu sorgulama (`openBatch`) | — | — | — |

### PayFlex bankaları

Bu bankalar ortak `PayFlexGateway` sınıfını kullanır. İlk sütun işlemin ne yaptığını, parantez içi `PaymentClient` metodunu gösterir. `Evet` ilgili bankanın o işlemi desteklediğini gösterir. Vakıfbank SDK adı `vakifbank` olarak kalır. Ziraat NestPay `ziraat_nestpay`, İş Bankası NestPay `isbank_nestpay` ayrıdır.

| İşlem | Vakıfbank | Ziraat PayFlex | İş Bankası PayFlex |
|-------|-----------|----------------|--------------------|
| Satış (`pay`) | Evet | Evet | Evet |
| 3D Secure formu oluşturma (`createThreeDForm`) | Evet | Evet | Evet |
| 3D Secure dönüş doğrulama (`verify`) | Evet | Evet | Evet |
| Ortak ödeme formu oluşturma (`createPaymentForm`) | — | — | — |
| Ortak ödeme formu dönüş doğrulama (`verifyPaymentForm`) | — | — | — |
| Ön provizyon (`preAuth`) | Evet | Evet | Evet |
| Provizyon kapama (`capture`) | Evet | Evet | Evet |
| İptal (`cancel`) | Evet | Evet | Evet |
| İade (`refund`) | Evet | Evet | Evet |
| Kısmi iade (`partialRefund`) | Evet | Evet | Evet |
| Teknik iptal (`reversal`) | Evet | Evet | Evet |
| İşlem sorgulama (`query`) | Evet | Evet | Evet |
| Detaylı işlem sorgulama (`queryDetailed`) | — | — | — |
| Taksit sorgulama (`queryInstallments`) | Evet | — | — |
| Vade farklı taksitli satış (`vftPay`) | Evet | — | — |
| Müşteri oluşturma (`createCustomer`) | Evet | — | — |
| Müşteri güncelleme (`updateCustomer`) | Evet | — | — |
| Kart kaydetme (`tokenize`) | Evet | — | — |
| Kayıtlı kart güncelleme (`updateCard`) | Evet | — | — |
| Kayıtlı kartları listeleme (`listCards`) | Evet | — | — |
| Kayıtlı kart silme (`deleteCard`) | Evet | — | — |
| Kart doğrulama (`verifyCard`) | Evet | — | — |
| Kampanya sorgulama (`queryCampaigns`) | Evet | — | — |
| Puan sorgulama (`queryPoints`) | Evet | — | — |
| Puan ile satış (`payWithPoints`) | Evet | — | — |
| Tarım kart satışı (`agricultureSale`) | Evet | — | — |
| Esnek vadeli tarım kart satışı (`agricultureFlexSale`) | Evet | — | — |
| Tarım kart limit sorgulama (`agricultureLimit`) | Evet | — | — |
| Tarım kart vade planı sorgulama (`agriculturePlan`) | Evet | — | — |
| Esnek vadeli tarım kart iadesi (`agricultureFlexRefund`) | Evet | — | — |
| Tekrarlayan ödeme oluşturma (`createRecurring`) | Evet | Evet | Evet |
| Tekrarlayan ödeme sorgulama (`queryRecurring`) | Evet | — | — |
| Tekrarlayan ödeme güncelleme (`updateRecurring`) | Evet | — | — |
| Mutabakat özeti (`settlement`) | Evet | — | — |
| Mutabakat detayı (`settlementDetail`) | Evet | — | — |
| Açık gün sonu sorgulama (`openBatch`) | Evet | — | — |

### PosNet bankaları

Bu bankalar ortak `PosNetGateway` sınıfını kullanır. İlk sütun işlemin ne yaptığını, parantez içi `PaymentClient` metodunu gösterir. `Evet` ilgili bankanın o işlemi desteklediğini gösterir. Albaraka Türk PosNet V1 JSON kullanır.

| İşlem | Yapı Kredi |
|-------|------------|
| Satış (`pay`) | Evet |
| 3D Secure formu oluşturma (`createThreeDForm`) | Evet |
| 3D Secure dönüş doğrulama (`verify`) | Evet |
| Ortak ödeme formu oluşturma (`createPaymentForm`) | Evet |
| Ortak ödeme formu dönüş doğrulama (`verifyPaymentForm`) | Evet |
| Ön provizyon (`preAuth`) | Evet |
| Provizyon kapama (`capture`) | Evet |
| İptal (`cancel`) | Evet |
| İade (`refund`) | Evet |
| Kısmi iade (`partialRefund`) | Evet |
| Teknik iptal (`reversal`) | — |
| İşlem sorgulama (`query`) | Evet |
| Detaylı işlem sorgulama (`queryDetailed`) | — |
| Taksit sorgulama (`queryInstallments`) | — |
| Vade farklı taksitli satış (`vftPay`) | — |
| Müşteri oluşturma (`createCustomer`) | — |
| Müşteri güncelleme (`updateCustomer`) | — |
| Kart kaydetme (`tokenize`) | — |
| Kayıtlı kart güncelleme (`updateCard`) | — |
| Kayıtlı kartları listeleme (`listCards`) | — |
| Kayıtlı kart silme (`deleteCard`) | — |
| Kart doğrulama (`verifyCard`) | — |
| Kampanya sorgulama (`queryCampaigns`) | — |
| Puan sorgulama (`queryPoints`) | — |
| Puan ile satış (`payWithPoints`) | — |
| Tarım kart satışı (`agricultureSale`) | — |
| Esnek vadeli tarım kart satışı (`agricultureFlexSale`) | — |
| Tarım kart limit sorgulama (`agricultureLimit`) | — |
| Tarım kart vade planı sorgulama (`agriculturePlan`) | — |
| Esnek vadeli tarım kart iadesi (`agricultureFlexRefund`) | — |
| Tekrarlayan ödeme oluşturma (`createRecurring`) | — |
| Tekrarlayan ödeme sorgulama (`queryRecurring`) | — |
| Tekrarlayan ödeme güncelleme (`updateRecurring`) | — |
| Mutabakat özeti (`settlement`) | — |
| Mutabakat detayı (`settlementDetail`) | — |
| Açık gün sonu sorgulama (`openBatch`) | — |

### PosNet V1 bankaları

Bu bankalar ortak `PosNetV1Gateway` sınıfını kullanır. İlk sütun işlemin ne yaptığını, parantez içi `PaymentClient` metodunu gösterir. `Evet` ilgili bankanın o işlemi desteklediğini gösterir. Yapı Kredi PosNet XML kullanır.

| İşlem | Albaraka Türk |
|-------|---------------|
| Satış (`pay`) | Evet |
| 3D Secure formu oluşturma (`createThreeDForm`) | Evet |
| 3D Secure dönüş doğrulama (`verify`) | Evet |
| Ortak ödeme formu oluşturma (`createPaymentForm`) | Evet |
| Ortak ödeme formu dönüş doğrulama (`verifyPaymentForm`) | Evet |
| Ön provizyon (`preAuth`) | Evet |
| Provizyon kapama (`capture`) | Evet |
| İptal (`cancel`) | Evet |
| İade (`refund`) | Evet |
| Kısmi iade (`partialRefund`) | Evet |
| Teknik iptal (`reversal`) | — |
| İşlem sorgulama (`query`) | Evet |
| Detaylı işlem sorgulama (`queryDetailed`) | — |
| Taksit sorgulama (`queryInstallments`) | — |
| Vade farklı taksitli satış (`vftPay`) | — |
| Müşteri oluşturma (`createCustomer`) | — |
| Müşteri güncelleme (`updateCustomer`) | — |
| Kart kaydetme (`tokenize`) | — |
| Kayıtlı kart güncelleme (`updateCard`) | — |
| Kayıtlı kartları listeleme (`listCards`) | — |
| Kayıtlı kart silme (`deleteCard`) | — |
| Kart doğrulama (`verifyCard`) | — |
| Kampanya sorgulama (`queryCampaigns`) | — |
| Puan sorgulama (`queryPoints`) | — |
| Puan ile satış (`payWithPoints`) | — |
| Tarım kart satışı (`agricultureSale`) | — |
| Esnek vadeli tarım kart satışı (`agricultureFlexSale`) | — |
| Tarım kart limit sorgulama (`agricultureLimit`) | — |
| Tarım kart vade planı sorgulama (`agriculturePlan`) | — |
| Esnek vadeli tarım kart iadesi (`agricultureFlexRefund`) | — |
| Tekrarlayan ödeme oluşturma (`createRecurring`) | — |
| Tekrarlayan ödeme sorgulama (`queryRecurring`) | — |
| Tekrarlayan ödeme güncelleme (`updateRecurring`) | — |
| Mutabakat özeti (`settlement`) | — |
| Mutabakat detayı (`settlementDetail`) | — |
| Açık gün sonu sorgulama (`openBatch`) | — |

## Yemek kartları

Setcard, Multinet, TokenFlex, Metropol, Pluxee ve Ticket banka sanal POS’u değildir. Aşağıdaki tabloya alınır; banka tablolarına dahil edilmez. İlk sütun işlemin ne yaptığını, parantez içi `PaymentClient` metodunu gösterir. `Evet` ilgili yemek kartının o işlemi desteklediğini gösterir.

| İşlem | Setcard | Multinet | TokenFlex | Metropol | Pluxee | Ticket |
|-------|---------|----------|-----------|----------|--------|--------|
| Satış (`pay`) | Evet | Evet | Evet | Evet | Evet | Evet |
| Ortak ödeme formu oluşturma (`createPaymentForm`) | Evet | Evet | — | — | — | Evet |
| Ortak ödeme formu dönüş doğrulama (`verifyPaymentForm`) | Evet | Evet | — | — | — | Evet |
| Provizyon kapama (`capture`) | — | — | Evet | — | — | — |
| İptal (`cancel`) | — | — | Evet | Evet | — | — |
| İade (`refund`) | Evet | Evet | Evet | Evet | Evet | — |
| Kısmi iade (`partialRefund`) | Evet | Evet | Evet | Evet | Evet | — |
| Teknik iptal (`reversal`) | Evet | Evet | — | — | Evet | — |
| İşlem sorgulama (`query`) | Evet | Evet | Evet | Evet | — | Evet |
| OTP doğrulama (`verifyOtp`) | — | — | Evet | Evet | — | — |
| OTP yeniden gönderme (`resendOtp`) | — | — | Evet | Evet | — | — |
| Detaylı işlem sorgulama (`queryDetailed`) | Evet | — | — | — | — | — |
| Mutabakat özeti (`settlement`) | — | — | Evet | — | — | — |
| Mutabakat detayı (`settlementDetail`) | — | — | Evet | — | — | — |
| Açık gün sonu sorgulama (`openBatch`) | — | — | Evet | — | — | — |
| Gün sonu (`eod`) | — | — | Evet | — | — | — |
| Batch özeti (`batchSummary`) | — | — | Evet | — | — | — |
| Batch işlem listesi (`batchTransactions`) | — | — | Evet | — | — | — |
| Günlük işlem listesi (`transactionsByDate`) | — | — | Evet | — | — | — |
| Tarih aralığı işlem listesi (`allTransactionsByDateRange`) | — | — | Evet | — | — | — |
| Application dışı işlem listesi (`nonApplicationTransactions`) | — | — | Evet | — | — | — |
| Servis sağlık kontrolü (`healthCheck`) | — | — | Evet | — | — | — |
| Kullanılabilir cüzdan listesi (`usableWallets`) | — | — | — | Evet | — | — |

## Harici Ödeme Kuruluşu

iyzico, PayTR, Param, Tosla, Sipay, Moka, Paratika ve Paycell banka sanal POS’u değildir. Aşağıdaki tabloya alınır; banka tablolarına dahil edilmez. İlk sütun işlemin ne yaptığını, parantez içi `PaymentClient` metodunu gösterir. `Evet` ilgili kuruluşun o işlemi desteklediğini gösterir.

| İşlem | iyzico | PayTR | Param | Tosla | Sipay | Moka | Paratika | Paycell |
|-------|--------|-------|-------|-------|-------|------|----------|---------|
| Satış (`pay`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| 3D Secure formu oluşturma (`createThreeDForm`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| 3D Secure dönüş doğrulama (`verify`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Ortak ödeme formu oluşturma (`createPaymentForm`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | — |
| Ortak ödeme formu dönüş doğrulama (`verifyPaymentForm`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | — |
| Ön provizyon (`preAuth`) | Evet | — | Evet | Evet | Evet | Evet | Evet | Evet |
| Provizyon kapama (`capture`) | Evet | — | Evet | Evet | Evet | Evet | Evet | Evet |
| İptal (`cancel`) | Evet | — | Evet | Evet | Evet | Evet | Evet | Evet |
| İade (`refund`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Kısmi iade (`partialRefund`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Teknik iptal (`reversal`) | Evet | — | — | — | — | — | — | — |
| İşlem sorgulama (`query`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | Evet |
| Detaylı işlem sorgulama (`queryDetailed`) | Evet | Evet | — | Evet | — | Evet | Evet | — |
| Taksit sorgulama (`queryInstallments`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | — |
| Vade farklı taksitli satış (`vftPay`) | Evet | Evet | Evet | Evet | Evet | Evet | Evet | — |
| Müşteri oluşturma (`createCustomer`) | Evet | — | Evet | — | — | — | — | Evet |
| Müşteri güncelleme (`updateCustomer`) | Evet | — | Evet | — | — | — | — | Evet |
| Kart kaydetme (`tokenize`) | Evet | — | Evet | — | — | — | — | Evet |
| Kayıtlı kart güncelleme (`updateCard`) | — | — | — | — | — | — | — | Evet |
| Kayıtlı kartları listeleme (`listCards`) | Evet | Evet | Evet | — | — | — | — | — |
| Kayıtlı kart silme (`deleteCard`) | Evet | Evet | Evet | — | — | — | — | — |
| Kart doğrulama (`verifyCard`) | — | — | — | — | — | — | — | — |
| Kampanya sorgulama (`queryCampaigns`) | — | — | — | — | — | — | — | — |
| Puan sorgulama (`queryPoints`) | — | — | — | — | — | — | — | — |
| Puan ile satış (`payWithPoints`) | — | — | — | — | — | — | — | — |
| Tarım kart satışı (`agricultureSale`) | — | — | — | — | — | — | — | — |
| Esnek vadeli tarım kart satışı (`agricultureFlexSale`) | — | — | — | — | — | — | — | — |
| Tarım kart limit sorgulama (`agricultureLimit`) | — | — | — | — | — | — | — | — |
| Tarım kart vade planı sorgulama (`agriculturePlan`) | — | — | — | — | — | — | — | — |
| Esnek vadeli tarım kart iadesi (`agricultureFlexRefund`) | — | — | — | — | — | — | — | — |
| Tekrarlayan ödeme oluşturma (`createRecurring`) | Evet | — | — | — | — | — | — | — |
| Tekrarlayan ödeme sorgulama (`queryRecurring`) | Evet | — | — | — | — | — | — | — |
| Tekrarlayan ödeme güncelleme (`updateRecurring`) | Evet | — | — | — | — | — | — | — |
| Mutabakat özeti (`settlement`) | Evet | — | — | — | — | — | — | — |
| Mutabakat detayı (`settlementDetail`) | Evet | — | — | — | — | — | — | — |
| Açık gün sonu sorgulama (`openBatch`) | Evet | — | — | — | — | — | — | — |
| BIN sorgulama (`queryBin`) | Evet | Evet | Evet | — | — | Evet | Evet | — |
| Webhook imza doğrulama (`verifyWebhook`) | Evet | — | — | — | — | — | — | — |
| Webhook `OK` cevabı (`webhookAcknowledgement`) | — | Evet | — | — | — | Evet | — | — |
| Pay with iyzico formu (`createPayWithIyzicoForm`) | Evet | — | — | — | — | — | — | — |
| 3D ön provizyon formu (`createThreeDPreAuthForm`) | Evet | — | — | — | — | — | — | — |
| Alt üye işyeri oluşturma (`createSubMerchant`) | Evet | — | — | — | — | — | — | — |
| Alt üye işyeri güncelleme (`updateSubMerchant`) | Evet | — | — | — | — | — | — | — |
| Alt üye işyeri sorgulama (`retrieveSubMerchant`) | Evet | — | — | — | — | — | — | — |
| Pazaryeri kalem onaylama (`approveItem`) | Evet | — | — | — | — | — | — | — |
| Pazaryeri kalem reddetme (`disapproveItem`) | Evet | — | — | — | — | — | — | — |
| Pazaryeri kalem güncelleme (`updatePaymentItem`) | Evet | — | — | — | — | — | — | — |
| Link oluşturma (`createLink`) | Evet | Evet | — | — | — | — | — | — |
| Hızlı iyzico Link oluşturma (`createFastLink`) | Evet | — | — | — | — | — | — | — |
| iyzico Link güncelleme (`updateLink`) | Evet | — | — | — | — | — | — | — |
| iyzico Link durumu güncelleme (`updateLinkStatus`) | Evet | — | — | — | — | — | — | — |
| iyzico Link arama (`searchLinks`) | Evet | — | — | — | — | — | — | — |
| iyzico Link sorgulama (`retrieveLink`) | Evet | — | — | — | — | — | — | — |
| Link silme (`deleteLink`) | Evet | Evet | — | — | — | — | — | — |
| Kaydırarak işlem raporu (`reportingScroll`) | Evet | — | — | — | — | — | — | — |
| Günlük işlem raporu (`reportingTransactions`) | Evet | — | — | — | — | — | — | — |
| Ödeme detay raporu (`reportingPayment`) | Evet | — | — | — | — | — | — | — |
| Tamamlanan ödemeler raporu (`payoutCompleted`) | Evet | — | — | — | — | — | — | — |
| Geri dönen ödemeler raporu (`bouncedPayments`) | Evet | — | — | — | — | — | — | — |
| Abonelik API isteği (`subscriptionRequest`) | Evet | — | — | — | — | — | — | — |
| PayPos / SoftPOS işlemi (`payPos`) | Evet | — | — | — | — | — | — | — |
| Servis sağlık kontrolü (`healthCheck`) | Evet | — | — | — | — | — | — | — |
| Havale/EFT iFrame formu (`createEftPaymentForm`) | — | Evet | — | — | — | — | — | — |
| BKM Express formu (`createBkmForm`) | — | Evet | — | — | — | — | — | — |
| Kayıtlı kart 3D formu (`createStoredCardThreeDForm`) | — | Evet | — | — | — | — | — | — |
| Taksit oranları (`installmentRates`) | — | Evet | Evet | — | — | — | — | — |
| Link SMS gönderme (`sendLinkSms`) | — | Evet | — | — | — | — | — | — |
| Link e-posta gönderme (`sendLinkEmail`) | — | Evet | — | — | — | — | — | — |
| Link callback doğrulama (`verifyLinkCallback`) | — | Evet | — | — | — | — | — | — |
| İşlem dökümü (`transactionHistory`) | — | Evet | Evet | — | — | — | — | — |
| Platform transfer (`platformTransfer`) | — | Evet | — | — | — | — | — | — |
| Geri dönen transfer listesi (`returnedTransfers`) | — | Evet | — | — | — | — | — | — |
| Geri dönen ödemeyi hesaptan gönderme (`sendReturnedFromAccount`) | — | Evet | — | — | — | — | — | — |
| Firma POS oranları (`companyRates`) | — | — | Evet | — | — | — | — | — |
| Özel oran güncelleme (`updateSpecialRates`) | — | — | Evet | — | — | — | — | — |
| Eski satış (`payLegacy`) | — | — | Evet | — | — | — | — | — |
| Pos_Odeme satışı (`payPosOdeme`) | — | — | Evet | — | — | — | — | — |
| WNS satışı (`payWns`) | — | — | Evet | — | — | — | — | — |
| Dekont sorgulama (`queryByReceipt`) | — | — | Evet | — | — | — | — | — |
| Dekont ile iptal (`cancelByReceipt`) | — | — | Evet | — | — | — | — | — |
| Dekont ile kısmi iade (`refundByReceipt`) | — | — | Evet | — | — | — | — | — |
| Dekont e-posta (`sendReceipt`) | — | — | Evet | — | — | — | — | — |
| ETS kontrol (`etsKontrol`) | — | — | Evet | — | — | — | — | — |
| Ortak ödeme ETS formu (`createSharedPaymentForm`) | — | — | Evet | — | — | — | — | — |
| Ortak ödeme listesi (`sharedPaymentList`) | — | — | Evet | — | — | — | — | — |
| Host dekont (`sendHostReceipt`) | — | — | Evet | — | — | — | — | — |
| Talimat önizleme (`instructionPreview`) | — | — | Evet | — | — | — | — | — |
| Talimat kaydetme (`instructionSave`) | — | — | Evet | — | — | — | — | — |
| Talimat listesi (`instructionList`) | — | — | Evet | — | — | — | — | — |
| Talimat detayı (`instructionDetail`) | — | — | Evet | — | — | — | — | — |
| Talimat aktifleştirme (`instructionActivate`) | — | — | Evet | — | — | — | — | — |
| Talimat pasifleştirme (`instructionDeactivate`) | — | — | Evet | — | — | — | — | — |
| Talimat kart şifreleme (`encryptInstructionCard`) | — | — | Evet | — | — | — | — | — |

Para birimleri: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. Setcard, Multinet, TokenFlex, Metropol, Pluxee ve Ticket yalnızca TRY kabul eder. Yeni Akbank bu beş para birimini kabul eder. PayFlex bankaları (`vakifbank`, `ziraat_payflex`, `isbank_payflex`) istekte `currency` olarak `PayFlexCurrency` değerini alır; verilmezse `TRY` gider. Garanti ve Vakıf Katılım `TRY`, `USD`, `EUR`, `GBP`, `JPY` ve `RUB` kabul eder. Garanti istekte `GarantiCurrency` değerini alır; RUB bankaya `810` gider. Vakıf Katılım istekte `VakifKatilimCurrency` değerini alır; RUB bankaya `0810` gider. NestPay ve PayFor `TRY`, `USD`, `EUR`, `GBP`, `JPY` ve `RUB` kabul eder. NestPay istekte `currency` olarak `NestPayCurrency` değerini alır; verilmezse `TRY` gider. PayFor istekte `currency` olarak `PayForCurrency` değerini alır; verilmezse `TRY` gider. `TL`, `TRY` sayılır. DenizBank `TRY`, `USD`, `EUR`, `GBP` ve `JPY` kabul eder. DenizBank istekte `DenizbankCurrency` değerini alır; verilmezse `TRY` gider. Yapı Kredi ve Albaraka `TRY`, `USD`, `EUR`, `GBP` ve `JPY` kabul eder. Yapı Kredi istekte `PosNetCurrency` değerini alır; Albaraka `PosNetV1Currency` değerini alır. `TL`, `TRY` sayılır; bankaya `TL`, `US`, `EU`, `GB`, `JP` gider. Kuveyt Türk `TRY`, `USD` ve `EUR` kabul eder. Kuveyt istekte `KuveytCurrency` değerini alır; verilmezse `TRY` gider. iyzico `TRY`, `USD`, `EUR`, `GBP`, `CHF`, `NOK` ve `RUB` kabul eder. iyzico istekte `currency` olarak `IyzicoCurrency` değerini alır; verilmezse `TRY` gider. PayTR `TRY`, `USD`, `EUR`, `GBP` ve `RUB` kabul eder. PayTR istekte `PayTrCurrency` değerini alır; TRY PayTR’ye `TL` gider. Param `TRY`, `USD`, `EUR` ve `GBP` kabul eder. Param istekte `ParamCurrency` değerini alır. Tosla `TRY`, `USD`, `EUR`, `GBP`, `JPY` ve `RUB` kabul eder. Tosla istekte `ToslaCurrency` değerini alır; Tosla’ya ISO sayısal kod gider. Sipay `TRY`, `USD` ve `EUR` kabul eder. Sipay istekte `SipayCurrency` değerini alır; verilmezse `TRY` gider. Moka `TRY`, `USD`, `EUR` ve `GBP` kabul eder. Moka istekte `MokaCurrency` değerini alır; TRY Moka’ya `TL` gider. Paratika `TRY`, `USD`, `EUR`, `GBP` ve `JPY` kabul eder. Paratika istekte `ParatikaCurrency` değerini alır; verilmezse `TRY` gider. Paycell `TRY`, `USD`, `EUR` ve `GBP` kabul eder. Paycell istekte `PaycellCurrency` değerini alır; `TL` ve `99`, `TRY` sayılır.

## Dokümanlar ve örnekler

Config, tahsilat akışı, uçlar ve test ortamı her kuruluşun kendi dosyasındadır. Kod örnekleri yalnızca `example/` klasöründedir.

| Kuruluş | Doküman | Örnek |
|---------|---------|--------|
| Vakıfbank | [`readme/vakifbank-payflex.md`](readme/vakifbank-payflex.md) | [`example/vakifbank_payflex.php`](example/vakifbank_payflex.php) |
| Ziraat PayFlex | [`readme/ziraat-payflex.md`](readme/ziraat-payflex.md) | [`example/ziraat_payflex.php`](example/ziraat_payflex.php) |
| İş Bankası PayFlex | [`readme/isbank-payflex.md`](readme/isbank-payflex.md) | [`example/isbank_payflex.php`](example/isbank_payflex.php) |
| Setcard | [`readme/setcard.md`](readme/setcard.md) | [`example/setcard.php`](example/setcard.php) |
| Multinet | [`readme/multinet.md`](readme/multinet.md) | [`example/multinet.php`](example/multinet.php) |
| TokenFlex | [`readme/tokenflex.md`](readme/tokenflex.md) | [`example/tokenflex.php`](example/tokenflex.php) |
| Metropol | [`readme/metropol.md`](readme/metropol.md) | [`example/metropol.php`](example/metropol.php) |
| Pluxee | [`readme/pluxee.md`](readme/pluxee.md) | [`example/pluxee.php`](example/pluxee.php) |
| Ticket | [`readme/ticket.md`](readme/ticket.md) | [`example/ticket.php`](example/ticket.php) |
| Akbank | [`readme/akbank.md`](readme/akbank.md) | [`example/akbank.php`](example/akbank.php) |
| Akbank NestPay | [`readme/akbank-nestpay.md`](readme/akbank-nestpay.md) | [`example/akbank_nestpay.php`](example/akbank_nestpay.php) |
| İş Bankası NestPay | [`readme/isbank-nestpay.md`](readme/isbank-nestpay.md) | [`example/isbank_nestpay.php`](example/isbank_nestpay.php) |
| Halkbank NestPay | [`readme/halkbank-nestpay.md`](readme/halkbank-nestpay.md) | [`example/halkbank_nestpay.php`](example/halkbank_nestpay.php) |
| Ziraat NestPay | [`readme/ziraat-nestpay.md`](readme/ziraat-nestpay.md) | [`example/ziraat_nestpay.php`](example/ziraat_nestpay.php) |
| TEB NestPay | [`readme/teb-nestpay.md`](readme/teb-nestpay.md) | [`example/teb_nestpay.php`](example/teb_nestpay.php) |
| QNB NestPay | [`readme/qnb-nestpay.md`](readme/qnb-nestpay.md) | [`example/qnb_nestpay.php`](example/qnb_nestpay.php) |
| ING NestPay | [`readme/ingbank-nestpay.md`](readme/ingbank-nestpay.md) | [`example/ingbank_nestpay.php`](example/ingbank_nestpay.php) |
| Şekerbank NestPay | [`readme/sekerbank-nestpay.md`](readme/sekerbank-nestpay.md) | [`example/sekerbank_nestpay.php`](example/sekerbank_nestpay.php) |
| Anadolubank NestPay | [`readme/anadolubank-nestpay.md`](readme/anadolubank-nestpay.md) | [`example/anadolubank_nestpay.php`](example/anadolubank_nestpay.php) |
| Alternatif Bank NestPay | [`readme/alternatifbank-nestpay.md`](readme/alternatifbank-nestpay.md) | [`example/alternatifbank_nestpay.php`](example/alternatifbank_nestpay.php) |
| Türkiye Finans NestPay | [`readme/turkiyefinans-nestpay.md`](readme/turkiyefinans-nestpay.md) | [`example/turkiyefinans_nestpay.php`](example/turkiyefinans_nestpay.php) |
| QNB PayFor | [`readme/qnb-payfor.md`](readme/qnb-payfor.md) | [`example/qnb_payfor.php`](example/qnb_payfor.php) |
| Enpara PayFor | [`readme/enpara-payfor.md`](readme/enpara-payfor.md) | [`example/enpara_payfor.php`](example/enpara_payfor.php) |
| Ziraat Katılım PayFor | [`readme/ziraat-katilim-payfor.md`](readme/ziraat-katilim-payfor.md) | [`example/ziraat_katilim_payfor.php`](example/ziraat_katilim_payfor.php) |
| Garanti BBVA | [`readme/garanti.md`](readme/garanti.md) | [`example/garanti.php`](example/garanti.php) |
| DenizBank | [`readme/denizbank.md`](readme/denizbank.md) | [`example/denizbank.php`](example/denizbank.php) |
| Yapı Kredi | [`readme/yapikredi.md`](readme/yapikredi.md) | [`example/yapikredi.php`](example/yapikredi.php) |
| Albaraka Türk | [`readme/albaraka.md`](readme/albaraka.md) | [`example/albaraka.php`](example/albaraka.php) |
| Kuveyt Türk | [`readme/kuveyt.md`](readme/kuveyt.md) | [`example/kuveyt.php`](example/kuveyt.php) |
| Vakıf Katılım | [`readme/vakif-katilim.md`](readme/vakif-katilim.md) | [`example/vakif_katilim.php`](example/vakif_katilim.php) |
| iyzico | [`readme/iyzico.md`](readme/iyzico.md) | [`example/iyzico.php`](example/iyzico.php) |
| PayTR | [`readme/paytr.md`](readme/paytr.md) | [`example/paytr.php`](example/paytr.php) |
| Param | [`readme/param.md`](readme/param.md) | [`example/param.php`](example/param.php) |
| Tosla | [`readme/tosla.md`](readme/tosla.md) | [`example/tosla.php`](example/tosla.php) |
| Sipay | [`readme/sipay.md`](readme/sipay.md) | [`example/sipay.php`](example/sipay.php) |
| Moka | [`readme/moka.md`](readme/moka.md) | [`example/moka.php`](example/moka.php) |
| Paratika | [`readme/paratika.md`](readme/paratika.md) | [`example/paratika.php`](example/paratika.php) |
| Paycell | [`readme/paycell.md`](readme/paycell.md) | [`example/paycell.php`](example/paycell.php) |

## Geliştirme

```bash
composer install
composer test
composer analyse
```

Yerel kimlik bilgileri için `.env.example` dosyasını `.env` olarak kopyalayın. Secret commit etmeyin.

## Paket

| Alan | Değer |
|------|--------|
| Packagist | `omnipayment/php` |
| Namespace | `OmniPayment\` |
| License | MIT |
