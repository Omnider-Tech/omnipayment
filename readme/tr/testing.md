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

## Kod coverage ve Codecov

PHPUnit coverage yalnızca `src/` dizinini kapsar. `tests/`, `vendor/` ve `example/` coverage kaynağının dışındadır.

PCOV veya Xdebug varsa yerel rapor:

```bash
vendor/bin/phpunit --coverage-text --coverage-clover coverage/clover.xml
```

GitHub Actions içinde PHP 8.2 ve PCOV kullanan ayrı bir Coverage işi vardır. Bu iş `coverage/clover.xml` üretir ve dosyayı OIDC ile Codecov’a yükler.

Codecov project ve patch status’ları informational’dır. CI, coverage threshold nedeniyle başarısız olmaz.

PHPUnit satır coverage değeri çalıştırılabilir statement’ları sayar. Codecov aynı Clover raporunu kendi satır kurallarıyla işler; bu yüzden Codecov yüzdesi ve satır toplamları PHPUnit özetinden farklı olabilir. Her aracın kendi toplamını kullanın; iki yüzdeyi aynı metrik saymayın.

Panel: [https://app.codecov.io/gh/Omnider-Tech/omnipayment](https://app.codecov.io/gh/Omnider-Tech/omnipayment)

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
- Guzzle matrisi: `^7.19.1` ve `^8.8.1`
- Bağımlılık sürümü matrisi: lowest ve highest
- 16 PHPUnit kombinasyonu
- Adımlar: Composer validate, install, kurulan Guzzle/PSR-7/Promises sürüm kontrolü, audit, PHPUnit
- PHP 8.2 üzerinde Guzzle 7 ve Guzzle 8 için ayrı PHPStan işleri
- PHP 8.2 ve PCOV ile Clover XML üretip Codecov’a yükleyen ayrı Coverage işi

SDK, Guzzle 7 ve Guzzle 8 destekler. Minimum sürümler 7.19.1 ve 8.8.1’dir; önceki sürümler [GHSA-jxpx-53gf-mvvw](https://github.com/guzzle/guzzle/security/advisories/GHSA-jxpx-53gf-mvvw) açığından etkilenir.

## Gitleaks

Workflow: `.github/workflows/gitleaks.yml`

- **Gitleaks Current**: push, pull request ve workflow dispatch. Çalışma dizinini ve yeni commit’leri tarar. İlk push ve yeni dal durumlarını yönetir. Yeni secret bulunursa başarısız olur.
- **Gitleaks History**: haftalık zamanlama ve workflow dispatch. Erişilebilir Git geçmişinin tamamını tarar, tarihî bulguları raporlar ve secret bulunursa başarısız olur.
- Sabitlenen Gitleaks CLI `8.30.1` sürümünü kurar ve arşiv SHA-256 değerini doğrular
- `.gitleaks.toml` içindeki varsayılan kurallar ve OmniPayment kimlik bilgisi kurallarını kullanır
- `.gitleaksignore` içindeki fingerprint istisnalarını kullanır
- Doğrulanmış dummy test kimlik bilgilerini, listelenen test dosyaları ve tam değerler için kurala özel AND allowlist’leriyle tutar
- Secret değerlerini %100 redakte eder ve leak bulunursa başarısız olur
- Gitleaks Action, lisans anahtarı, GitHub Secret, `continue-on-error` veya `--exit-code 0` kullanmaz

Yeni testlerde mümkün olduğunca açıkça sentetik kimlik bilgisi değerleri kullanın. Fixture’lara canlı üye iş yeri secret’ı koymayın. Gitleaks aktiftir, ancak tarihî bulgular henüz tamamen çözümlenmemiştir. Gitleaks tüm gerçek secret’ları yakalama garantisi vermez.

GitHub Actions doğrulaması: **Gitleaks Current** başarılı oldu. **Gitleaks History**, üç açık tarihî bulgu nedeniyle hâlâ başarısız olur.

Aynı CLI sürümü kurulduktan sonra yerel tarama:

```bash
gitleaks dir --config .gitleaks.toml --redact=100 --no-banner .
gitleaks git --config .gitleaks.toml --redact=100 --no-banner --log-opts="<base>..<head>" .
gitleaks git --config .gitleaks.toml --redact=100 --no-banner --log-opts="--all" .
```

`vendor/` varsa, bu izlenmeyen dizini yalnızca dizin taramasından hariç tutun.

## OpenSSF Scorecard

Workflow: `.github/workflows/scorecard.yml`

- Tam commit SHA ile sabitlenen resmi `ossf/scorecard-action`
- Varsayılan dal push’u, haftalık zamanlama ve `branch_protection_rule`
- `workflow_dispatch` yok; Scorecard Action bu tetikleyiciyi deneysel sayar
- Workflow izinleri `{}`; iş izinleri `security-events: write` ve `id-token: write`
- SARIF çıktısı, artifact yüklemesi, GitHub Code Scanning yüklemesi ve herkese açık sonuç yayını
- PAT, API anahtarı veya depo secret’ı yok
- 20 dakikalık timeout

PHPStan, `src/` için statik analiz olarak kalır. Burada Scorecard SAST aracı olarak belgelenmez. Scorecard workflow’unun GitHub Actions doğrulaması başarılı oldu; SARIF yüklemesi ve GitHub Code Scanning dahildir. İlk başarılı yayın doğrulandı ve README Scorecard rozetini gösterir.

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
