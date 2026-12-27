[English](README.md) | Türkçe

# OmniPayment

[![CI](https://github.com/Omnider-Tech/omnipayment/actions/workflows/ci.yml/badge.svg)](https://github.com/Omnider-Tech/omnipayment/actions/workflows/ci.yml)
[![codecov](https://codecov.io/gh/Omnider-Tech/omnipayment/branch/main/graph/badge.svg)](https://app.codecov.io/gh/Omnider-Tech/omnipayment)
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/Omnider-Tech/omnipayment/badge)](https://scorecard.dev/viewer/?uri=github.com/Omnider-Tech/omnipayment)
[![Latest Stable Version](https://img.shields.io/packagist/v/omnipayment/php.svg)](https://packagist.org/packages/omnipayment/php)
[![Packagist Downloads](https://img.shields.io/packagist/dt/omnipayment/php.svg)](https://packagist.org/packages/omnipayment/php)
[![PHP Version](https://img.shields.io/packagist/php-v/omnipayment/php.svg)](https://packagist.org/packages/omnipayment/php)
[![PHPStan Level 8](https://img.shields.io/badge/PHPStan-level%208-brightgreen.svg)](https://phpstan.org/)
[![License: MIT](https://img.shields.io/packagist/l/omnipayment/php.svg)](LICENSE)
[![GitHub Stars](https://img.shields.io/github/stars/Omnider-Tech/omnipayment.svg)](https://github.com/Omnider-Tech/omnipayment)

OmniPayment, [Omnider](https://omnider.com) tarafından geliştirilen bağımsız, ücretsiz ve MIT lisanslı bir açık kaynak PHP SDK’dır. PHP uygulamalarına, bu depoda uygulanan sağlayıcılar için kart, ortak ödeme, 3D Secure, iade ve sorgu işlemlerinde tek bir istemci sunar.

Paket Omnider hesabı, aboneliği veya Omnider API anahtarı **gerektirmez**. Üye iş yeri kimlik bilgileri banka, ödeme kuruluşu veya yemek kartı sağlayıcısından alınır.

- Paket: [`omnipayment/php`](https://packagist.org/packages/omnipayment/php)
- Kaynak: [github.com/Omnider-Tech/omnipayment](https://github.com/Omnider-Tech/omnipayment)
- Namespace: `OmniPayment\`

## İçindekiler

- [Proje tanıtımı](#proje-tanıtımı)
- [Özellikler](#özellikler)
- [Gereksinimler](#gereksinimler)
- [Kurulum](#kurulum)
- [Hızlı başlangıç](#hızlı-başlangıç)
- [Desteklenen sağlayıcılar](#desteklenen-sağlayıcılar)
- [Desteklenen ödeme işlemleri](#desteklenen-ödeme-işlemleri)
- [Sağlayıcı doğrulama](#sağlayıcı-doğrulama)
- [Dokümantasyon](#dokümantasyon)
- [Kullanım örnekleri](#kullanım-örnekleri)
- [Güvenlik](#güvenlik)
- [Test ve kod kalitesi](#test-ve-kod-kalitesi)
- [Katkı](#katkı)
- [Lisans](#lisans)
- [Omnider hakkında](#omnider-hakkında)

## Proje tanıtımı

Uygulama kodu `PaymentClient` ile konuşur. Her sağlayıcı `vakifbank` veya `iyzico` gibi bir gateway ID ile seçilir. Sağlayıcıya özel XML, JSON, hash ve uç adresleri SDK içinde kalır.

Public API tutarları minor unit tamsayıdır (`1050` = iki ondalıklı para birimlerinde `10.50`). Ortak dönüşüm JPY dahil şu anda her para biriminde iki ondalık kullanır. Bkz. [para birimleri](readme/tr/currencies.md).

Bu depo yalnızca PHP SDK’yı belgeler. Uygulanmamış entegrasyonlar destekleniyor olarak listelenmez.

## Özellikler

- Banka, ödeme kuruluşu ve yemek kartı için tek `PaymentClient`
- Sağlayıcı destekliyorsa satış, 3D Secure, ortak ödeme, ön provizyon, capture, iptal, iade, kısmi iade ve sorgu
- Taksit, kart saklama, puan, tarım kart, tekrarlayan ödeme, mutabakat, OTP ve webhook gibi sağlayıcıya özel işlemler
- Tutarların minor unit tamsayı tutulması
- Mock HTTP testleri; varsayılan CI canlı banka API’sine istek göndermez
- GitHub Actions içinde PHPStan level 8 ve Composer audit

## Gereksinimler

- PHP **8.2+**
- Composer 2
- Eklentiler: `mbstring`, `openssl`, `simplexml`
- `composer.json` içindeki çalışma zamanı kütüphaneleri: Guzzle 7.19.1+ veya 8.8.1+ ve PSR HTTP paketleri

## Kurulum

```bash
composer require omnipayment/php
```

## Hızlı başlangıç

Aşağıdaki örnekler mevcut public API’yi kullanır. Ortam değişkeni yer tutucularını üye iş yeri kimlik bilgileriyle değiştirin. Secret, PAN veya CVV commit etmeyin.

### Gateway oluşturma ve konfigürasyon

```php
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use OmniPayment\PaymentClient;

$client = PaymentClient::vakifbank([
    'merchant_id' => getenv('VAKIFBANK_MERCHANT_ID') ?: '',
    'password' => getenv('VAKIFBANK_PASSWORD') ?: '',
    'terminal_no' => getenv('VAKIFBANK_TERMINAL_NO') ?: '',
    'test_mode' => true,
]);

// Eşdeğeri:
// $client = PaymentClient::make('vakifbank', [...]);
```

### Ödeme isteği ve sonuç

Varsayılanı 3D Secure olan gateway’lerde non-secure satış `allow_non_secure` ister.

```php
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\PaymentRequest;

$nonSecure = PaymentClient::vakifbank([
    'merchant_id' => getenv('VAKIFBANK_MERCHANT_ID') ?: '',
    'password' => getenv('VAKIFBANK_PASSWORD') ?: '',
    'terminal_no' => getenv('VAKIFBANK_TERMINAL_NO') ?: '',
    'test_mode' => true,
    'allow_non_secure' => true,
]);

$result = $nonSecure->pay(new PaymentRequest(
    amount: 1050,
    currency: 'TRY',
    card: new Card(
        number: getenv('TEST_CARD_NUMBER') ?: '4111111111111111',
        expireMonth: getenv('TEST_CARD_EXPIRE_MONTH') ?: '12',
        expireYear: getenv('TEST_CARD_EXPIRE_YEAR') ?: '2030',
        cvv: getenv('TEST_CARD_CVV') ?: '000',
        holderName: 'Test User',
    ),
    order: new Order('order-1001'),
    clientIp: '203.0.113.10',
));

if ($result->success) {
    $transactionId = $result->transactionId;
}
```

Canlı sandbox isteği çalıştırırken sağlayıcı dokümanındaki sandbox kartını kullanın. Yukarıdaki yer tutucu PAN canlı kart değildir.

### 3D Secure akışı

```php
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\VerifyRequest;

$card = new Card(
    number: getenv('TEST_CARD_NUMBER') ?: '4111111111111111',
    expireMonth: getenv('TEST_CARD_EXPIRE_MONTH') ?: '12',
    expireYear: getenv('TEST_CARD_EXPIRE_YEAR') ?: '2030',
    cvv: getenv('TEST_CARD_CVV') ?: '000',
);

$form = $client->createThreeDForm(new ThreeDFormRequest(
    amount: 1050,
    card: $card,
    successUrl: 'https://merchant.example/ok',
    failureUrl: 'https://merchant.example/fail',
    order: new Order('order-1001'),
    clientIp: '203.0.113.10',
));

echo $form->html;
```

### Callback doğrulama

```php
$verified = $client->verify(new VerifyRequest(
    payload: $_POST,
    verifyEnrollmentRequestId: $form->verifyEnrollmentRequestId,
    amount: 1050,
    currency: 'TRY',
));

if ($verified->success) {
    $payment = $client->pay(new PaymentRequest(
        amount: 1050,
        currency: 'TRY',
        card: $card,
        order: new Order('order-1001'),
        clientIp: '203.0.113.10',
        eci: $verified->eci,
        cavv: $verified->cavv,
        mpiTransactionId: $verified->mpiTransactionId,
    ));
}
```

Ortak ödeme sağlayıcıları 3D metotları yerine veya bunlara ek olarak `createPaymentForm()` ve `verifyPaymentForm()` kullanır. Sağlayıcı dokümanına bakın.

### İade

```php
use OmniPayment\Models\Request\RefundRequest;

$refund = $client->refund(new RefundRequest(
    referenceTransactionId: $transactionId,
    amount: 1050,
    currency: 'TRY',
    clientIp: '203.0.113.10',
    orderId: 'order-1001',
));
```

`referenceTransactionId`, orijinal satışın döndürdüğü sağlayıcı işlem kimliğidir. Bazı sağlayıcılar ayrıca `orderId` ister.

## Desteklenen sağlayıcılar

Ülke, mevcut entegrasyonun pazarıdır. Gateway ID değerleri `src/Config/gateways.php` içinden alınmıştır. `finansbank_nestpay` ve `finansbank_payfor` alias’ları `qnb_nestpay` ve `qnb_payfor` değerlerine çözülür; ayrı sağlayıcı değildir.

Altyapı aileleri:

- **NestPay** — ortak `NestPayGateway`
- **PayFlex** — ortak `PayFlexGateway`
- **PayFor** — ortak `PayForGateway`
- **PosNet** — Yapı Kredi XML (`PosNetGateway`)
- **PosNet V1** — Albaraka Türk JSON (`PosNetV1Gateway`)
- **Independent** — sağlayıcıya özel gateway sınıfı

### Bankalar / sanal POS

| Sağlayıcı | Ülke | Gateway ID | Altyapı | Doküman | PHP örneği |
| --- | --- | --- | --- | --- | --- |
| VakıfBank | TR | `vakifbank` | PayFlex | [EN](readme/en/vakifbank-payflex.md) · [TR](readme/tr/vakifbank-payflex.md) | [örnek](example/vakifbank_payflex.php) |
| Ziraat Bankası | TR | `ziraat_payflex` | PayFlex | [EN](readme/en/ziraat-payflex.md) · [TR](readme/tr/ziraat-payflex.md) | [örnek](example/ziraat_payflex.php) |
| İş Bankası | TR | `isbank_payflex` | PayFlex | [EN](readme/en/isbank-payflex.md) · [TR](readme/tr/isbank-payflex.md) | [örnek](example/isbank_payflex.php) |
| Akbank | TR | `akbank` | Independent | [EN](readme/en/akbank.md) · [TR](readme/tr/akbank.md) | [örnek](example/akbank.php) |
| Akbank NestPay | TR | `akbank_nestpay` | NestPay | [EN](readme/en/akbank-nestpay.md) · [TR](readme/tr/akbank-nestpay.md) | [örnek](example/akbank_nestpay.php) |
| İş Bankası NestPay | TR | `isbank_nestpay` | NestPay | [EN](readme/en/isbank-nestpay.md) · [TR](readme/tr/isbank-nestpay.md) | [örnek](example/isbank_nestpay.php) |
| Halkbank | TR | `halkbank_nestpay` | NestPay | [EN](readme/en/halkbank-nestpay.md) · [TR](readme/tr/halkbank-nestpay.md) | [örnek](example/halkbank_nestpay.php) |
| Ziraat NestPay | TR | `ziraat_nestpay` | NestPay | [EN](readme/en/ziraat-nestpay.md) · [TR](readme/tr/ziraat-nestpay.md) | [örnek](example/ziraat_nestpay.php) |
| TEB | TR | `teb_nestpay` | NestPay | [EN](readme/en/teb-nestpay.md) · [TR](readme/tr/teb-nestpay.md) | [örnek](example/teb_nestpay.php) |
| QNB NestPay | TR | `qnb_nestpay` | NestPay | [EN](readme/en/qnb-nestpay.md) · [TR](readme/tr/qnb-nestpay.md) | [örnek](example/qnb_nestpay.php) |
| ING | TR | `ingbank_nestpay` | NestPay | [EN](readme/en/ingbank-nestpay.md) · [TR](readme/tr/ingbank-nestpay.md) | [örnek](example/ingbank_nestpay.php) |
| Şekerbank | TR | `sekerbank_nestpay` | NestPay | [EN](readme/en/sekerbank-nestpay.md) · [TR](readme/tr/sekerbank-nestpay.md) | [örnek](example/sekerbank_nestpay.php) |
| Anadolubank | TR | `anadolubank_nestpay` | NestPay | [EN](readme/en/anadolubank-nestpay.md) · [TR](readme/tr/anadolubank-nestpay.md) | [örnek](example/anadolubank_nestpay.php) |
| Alternatif Bank | TR | `alternatifbank_nestpay` | NestPay | [EN](readme/en/alternatifbank-nestpay.md) · [TR](readme/tr/alternatifbank-nestpay.md) | [örnek](example/alternatifbank_nestpay.php) |
| Türkiye Finans | TR | `turkiyefinans_nestpay` | NestPay | [EN](readme/en/turkiyefinans-nestpay.md) · [TR](readme/tr/turkiyefinans-nestpay.md) | [örnek](example/turkiyefinans_nestpay.php) |
| QNB PayFor | TR | `qnb_payfor` | PayFor | [EN](readme/en/qnb-payfor.md) · [TR](readme/tr/qnb-payfor.md) | [örnek](example/qnb_payfor.php) |
| Enpara | TR | `enpara_payfor` | PayFor | [EN](readme/en/enpara-payfor.md) · [TR](readme/tr/enpara-payfor.md) | [örnek](example/enpara_payfor.php) |
| Ziraat Katılım | TR | `ziraat_katilim_payfor` | PayFor | [EN](readme/en/ziraat-katilim-payfor.md) · [TR](readme/tr/ziraat-katilim-payfor.md) | [örnek](example/ziraat_katilim_payfor.php) |
| Garanti BBVA | TR | `garanti` | Independent | [EN](readme/en/garanti.md) · [TR](readme/tr/garanti.md) | [örnek](example/garanti.php) |
| DenizBank | TR | `denizbank` | Independent | [EN](readme/en/denizbank.md) · [TR](readme/tr/denizbank.md) | [örnek](example/denizbank.php) |
| Yapı Kredi | TR | `yapikredi` | PosNet | [EN](readme/en/yapikredi.md) · [TR](readme/tr/yapikredi.md) | [örnek](example/yapikredi.php) |
| Albaraka Türk | TR | `albaraka` | PosNet V1 | [EN](readme/en/albaraka.md) · [TR](readme/tr/albaraka.md) | [örnek](example/albaraka.php) |
| Kuveyt Türk | TR | `kuveyt` | Independent | [EN](readme/en/kuveyt.md) · [TR](readme/tr/kuveyt.md) | [örnek](example/kuveyt.php) |
| Vakıf Katılım | TR | `vakif_katilim` | Independent | [EN](readme/en/vakif-katilim.md) · [TR](readme/tr/vakif-katilim.md) | [örnek](example/vakif_katilim.php) |

Ziraat Bankası ve İş Bankası için NestPay ve PayFlex gateway ID’leri ayrıdır. QNB için NestPay ve PayFor gateway ID’leri ayrıdır. Akbank JSON ile Akbank NestPay ayrı entegrasyonlardır.

### Ödeme kuruluşları

| Sağlayıcı | Ülke | Gateway ID | Altyapı | Doküman | PHP örneği |
| --- | --- | --- | --- | --- | --- |
| iyzico | TR | `iyzico` | Independent | [EN](readme/en/iyzico.md) · [TR](readme/tr/iyzico.md) | [örnek](example/iyzico.php) |
| PayTR | TR | `paytr` | Independent | [EN](readme/en/paytr.md) · [TR](readme/tr/paytr.md) | [örnek](example/paytr.php) |
| Param | TR | `param` | Independent | [EN](readme/en/param.md) · [TR](readme/tr/param.md) | [örnek](example/param.php) |
| Tosla | TR | `tosla` | Independent | [EN](readme/en/tosla.md) · [TR](readme/tr/tosla.md) | [örnek](example/tosla.php) |
| Sipay | TR | `sipay` | Independent | [EN](readme/en/sipay.md) · [TR](readme/tr/sipay.md) | [örnek](example/sipay.php) |
| Moka | TR | `moka` | Independent | [EN](readme/en/moka.md) · [TR](readme/tr/moka.md) | [örnek](example/moka.php) |
| Paratika | TR | `paratika` | Independent | [EN](readme/en/paratika.md) · [TR](readme/tr/paratika.md) | [örnek](example/paratika.php) |
| Paycell | TR | `paycell` | Independent | [EN](readme/en/paycell.md) · [TR](readme/tr/paycell.md) | [örnek](example/paycell.php) |

### Yemek kartları

| Sağlayıcı | Ülke | Gateway ID | Altyapı | Doküman | PHP örneği |
| --- | --- | --- | --- | --- | --- |
| Setcard | TR | `setcard` | Independent | [EN](readme/en/setcard.md) · [TR](readme/tr/setcard.md) | [örnek](example/setcard.php) |
| Multinet | TR | `multinet` | Independent | [EN](readme/en/multinet.md) · [TR](readme/tr/multinet.md) | [örnek](example/multinet.php) |
| TokenFlex | TR | `tokenflex` | Independent | [EN](readme/en/tokenflex.md) · [TR](readme/tr/tokenflex.md) | [örnek](example/tokenflex.php) |
| Metropol | TR | `metropol` | Independent | [EN](readme/en/metropol.md) · [TR](readme/tr/metropol.md) | [örnek](example/metropol.php) |
| Pluxee | TR | `pluxee` | Independent | [EN](readme/en/pluxee.md) · [TR](readme/tr/pluxee.md) | [örnek](example/pluxee.php) |
| Ticket (Edenred) | TR | `ticket` | Independent | [EN](readme/en/ticket.md) · [TR](readme/tr/ticket.md) | [örnek](example/ticket.php) |

## Desteklenen ödeme işlemleri

Destek sağlayıcıya göre değişir. Tam matrisler:

- [Uyumluluk matrisi](readme/tr/compatibility.md)
- [Para birimi desteği](readme/tr/currencies.md)

Webhook imza doğrulama (`verifyWebhook`) ile webhook acknowledgement (`webhookAcknowledgement`) ayrı işlemlerdir. iyzico imza doğrulamayı uygular. PayTR ve Moka acknowledgement (`OK`) uygular.

## Sağlayıcı doğrulama

SDK kaydı ve mock HTTP testleri, sandbox veya production doğrulamasını kanıtlamaz. Her benzersiz sağlayıcının güncel sandbox ve production durumu **Doğrulanmadı**'dır. Alias ID'ler ayrı sağlayıcı sayılmaz.

- [Sağlayıcı doğrulama matrisi](readme/tr/provider-verification.md)
- Makine tarafından okunabilir kayıt: [metadata/provider-verification.json](metadata/provider-verification.json)

## Dokümantasyon

| Doküman | English | Türkçe |
| --- | --- | --- |
| Uyumluluk matrisi | [readme/en/compatibility.md](readme/en/compatibility.md) | [readme/tr/compatibility.md](readme/tr/compatibility.md) |
| Sağlayıcı doğrulama | [readme/en/provider-verification.md](readme/en/provider-verification.md) | [readme/tr/provider-verification.md](readme/tr/provider-verification.md) |
| Para birimleri | [readme/en/currencies.md](readme/en/currencies.md) | [readme/tr/currencies.md](readme/tr/currencies.md) |
| Güvenlik politikası | [SECURITY.md](SECURITY.md) | [SECURITY.tr.md](SECURITY.tr.md) |
| Güvenlik | [readme/en/security.md](readme/en/security.md) | [readme/tr/security.md](readme/tr/security.md) |
| Test | [readme/en/testing.md](readme/en/testing.md) | [readme/tr/testing.md](readme/tr/testing.md) |
| Değişiklik günlüğü | [CHANGELOG.md](CHANGELOG.md) | [CHANGELOG.tr.md](CHANGELOG.tr.md) |
| Sağlayıcı kılavuzları | [readme/en/](readme/en/) | [readme/tr/](readme/tr/) |

`readme/*.md` altındaki önceki sağlayıcı adresleri, iki dilli dokümanlara yönlendirme olarak durur.

## Kullanım örnekleri

Çalıştırılabilir betikler [`example/`](example/) klasöründedir. Canlı HTTP yalnızca kimlik bilgileri varken ve ilgili `*_RUN_EXAMPLES=1` bayrağı açıkken gider. Yerel değerler için `.env.example` dosyasını `.env` olarak kopyalayın. Secret commit etmeyin.

Her sağlayıcı dokümanı kendi örnek dosyasına bağlanır.

## Güvenlik

Desteklenen sürümler ve özel güvenlik açığı bildirimi için [güvenlik politikası](SECURITY.tr.md) belgesine bakın. Uygulanan SDK kontrolleri ve mevcut sınırlamalar için [güvenlik dokümanı](readme/tr/security.md) belgesine bakın.

SDK, exception ve HTTP hata bağlamındaki hassas değerleri sanitize eder, uygulandığı yerde sağlayıcı hash veya imzasını doğrular ve TLS sertifika doğrulamasını varsayılan olarak açar. PCI kapsamı, secret saklama, callback replay koruması ve idempotency entegre eden uygulamanın sorumluluğundadır.

Gitleaks CLI taraması `.github/workflows/gitleaks.yml` içinde yapılandırılmıştır. **Gitleaks Current**, push ve pull request’te çalışma dizinini ve yeni commit’leri tarar. **Gitleaks History**, haftalık zamanlamada ve elle çalıştırmada erişilebilir Git geçmişini tarar. Tarihî bulgular açık kalır; bunlar arasında iyzico PayPos `session_key` ile NestPay `store_key` / `password` değerleri vardır. Gitleaks tüm secret’ların bulunacağını garanti etmez. GitHub Actions doğrulamasında **Gitleaks Current** başarılı oldu. **Gitleaks History**, bu üç tarihî bulgu çözülmediği için hâlâ başarısız olur.

OpenSSF Scorecard taraması `.github/workflows/scorecard.yml` içinde yapılandırılmıştır. Workflow resmi Scorecard Action kullanır, sonuçları Scorecard API’ye yayımlar, SARIF raporu üretir ve bu raporu GitHub Code Scanning’e yükler. İlk başarılı yayın `https://api.scorecard.dev/projects/github.com/Omnider-Tech/omnipayment` adresindedir. Sonuç görüntüleyici: `https://scorecard.dev/viewer/?uri=github.com/Omnider-Tech/omnipayment`. Scorecard bir tedarik zinciri kontrolüdür. Ödeme güvenliği sertifikasyonu değildir. PHPStan, `src/` için statik analiz olarak kalır ve Scorecard SAST aracı değildir.

Şüphelenilen güvenlik açıklarını [GitHub Private Vulnerability Reporting](https://github.com/Omnider-Tech/omnipayment/security/advisories/new) üzerinden özel olarak bildirin. Güvenlik bildirimi için herkese açık Issue veya Pull Request açmayın.

Bu proje PCI DSS sertifikasyonu iddiasında bulunmaz.

## Test ve kod kalitesi

```bash
composer install
composer validate
composer test
composer analyse
composer audit
```

Ayrıntılar: [test dokümanı](readme/tr/testing.md).

GitHub Actions; Composer validate, Composer audit ve PHPUnit komutlarını PHP 8.2, 8.3, 8.4 ve 8.5 üzerinde, Guzzle `^7.19.1` ve `^8.8.1` için, lowest ve highest bağımlılık sürümleriyle çalıştırır. PHPStan level 8, PHP 8.2 üzerinde her iki Guzzle major sürümü için çalışır. PHP 8.2 üzerindeki ayrı Coverage işi sonuçları Codecov’a yükler. OpenSSF Scorecard varsayılan dalda ve haftalık zamanlamada çalışır.

## Katkı

Issue ve pull request’ler [GitHub](https://github.com/Omnider-Tech/omnipayment) üzerinden kabul edilir. Değişiklikleri mock testlerle koruyun. Canlı üye iş yeri secret’ı, PAN veya CVV eklemeyin.

Şüphelenilen güvenlik açıklarını [güvenlik politikası](SECURITY.tr.md) üzerinden bildirin. Bu depoda henüz ayrı bir `CONTRIBUTING.md` yoktur.

## Lisans

OmniPayment [MIT License](LICENSE) ile yayınlanır.

## Omnider hakkında

OmniPayment, Omnider tarafından geliştirilir.

- Omnider: [https://omnider.com](https://omnider.com)
- GitHub organizasyonu: [https://github.com/Omnider-Tech](https://github.com/Omnider-Tech)
