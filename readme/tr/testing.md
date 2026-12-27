[English](../en/testing.md) | Türkçe

# Test ve kod kalitesi

Varsayılan testler mock HTTP kullanır. Canlı banka, ödeme kuruluşu veya yemek kartı API’lerine istek göndermez.

## Komutlar

Mevcut `composer.json` ve Composer yerleşik komutlarından doğrulanmıştır:

```bash
composer install
composer validate
composer test
composer analyse
composer audit
```

`composer.json` `test` ve `analyse` script’lerini tanımlar. `validate` ve `audit` Composer komutlarıdır.

## PHPUnit

- Yapılandırma: `phpunit.xml.dist`
- Bootstrap: `tests/bootstrap.php`
- Suite dizini: `tests/`
- HTTP, Guzzle `MockHandler` ile mock edilir

Geçen bir mock suite, sandbox veya production doğrulaması sayılmaz.

## Mock HTTP

Gateway testleri `MockHandler` kullanan bir Guzzle istemcisi enjekte eder. Assertion’lar istek alanlarını, hash’leri ve eşlenen response DTO’larını kapsar.

## Regression, güvenlik ve gateway testleri

Suite şunları içerir:

- Uygulanan sağlayıcılar için gateway testleri
- `NestPayBanksTest`, `PayFlexBanksTest` ve `PayForBanksTest` gibi ortak aile testleri
- Hash testleri
- Para birimi testleri
- `tests/Payment/AmountValidationTest.php` içindeki tutar doğrulama testleri
- `tests/Security/` içindeki güvenlik testleri
- `tests/Http/` içindeki HTTP taşıma testleri
- `PaymentClient` registry ve yetenek testleri

Test sayıları suite geliştikçe değişir ve burada listelenmez.

## PHPStan Level 8

`phpstan.neon`, `src/` için level 8 ve `phpVersion` 80200 ayarlar.

```bash
composer analyse
```

## Composer Audit

```bash
composer audit
```

GitHub Actions bunu `composer install` sonrasında çalıştırır.

## GitHub Actions

Workflow: `.github/workflows/ci.yml`

- Tetikleyici: push ve pull request
- PHP matrisi: 8.2, 8.3, 8.4, 8.5
- Adımlar: Composer validate, install, audit, PHPUnit
- PHP 8.2 üzerinde ayrı PHPStan işi

## Sağlayıcı doğrulama durumu

| Durum | Anlamı |
| --- | --- |
| Implemented | Bir gateway sınıfı kayıtlıdır |
| Mock Tested | PHPUnit, gateway’i mock HTTP ile kapsar |
| Sandbox Verified | Başarılı bir sağlayıcı sandbox çalıştırması kanıtı |
| Production Verified | Başarılı bir production çalıştırması kanıtı |

Mevcut sağlayıcı dokümanları Implemented ve Mock Tested değerlerini Yes olarak işaretler. Ayrı kanıt kaydı yoksa Sandbox Verified ve Production Verified **Not Verified**’dır. Mock başarı, sandbox veya production doğrulaması değildir.

## Canlı örnekler

`example/` betikleri canlı HTTP’yi yalnızca kimlik bilgileri varken ve ilgili `*_RUN_EXAMPLES=1` bayrağı açıkken gönderir. Varsayılan CI bu canlı çağrıları çalıştırmaz.
