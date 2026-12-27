[English](CHANGELOG.md) | Türkçe

# Değişiklik Günlüğü

Bu projedeki önemli değişiklikler bu dosyada belgelenir.

Biçim [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) standardına dayanır
ve bu proje [Semantic Versioning](https://semver.org/spec/v2.0.0.html) kullanır.

Tarihler, Git annotated tag tarihleridir (`YYYY-MM-DD`). GitHub Release kaydı şu anda `0.6.2`, `0.6.1` ve `0.1.0` için vardır. `0.2.0` ile `0.6.0` Git tag ve Packagist sürümüdür; GitHub Release kaydı yoktur.

## [Yayınlanmamış]

`v0.6.2` etiketinden (`b4977e7`) sonra `main` üzerindeki değişiklikler. Bu değişiklikler yayınlanmış bir sürümün parçası değildir.

### Eklendi

- `src/` için PHPStan level 8 analizi ve `composer analyse`.
- Ödeme tutarı, HTTP taşıma hataları, callback güvenliği, yanıt işleme ve hassas veri sanitization için genişletilmiş PHPUnit kapsamı.
- Exception context ve HTTP hata gövdeleri için `SensitiveDataSanitizer`.
- Composer ve GitHub Actions için GitHub Actions Dependabot güncellemeleri.
- PHP 8.2 Coverage işinden Codecov coverage yüklemesi ve README coverage rozeti.
- `readme/en/` ve `readme/tr/` altında iki dilli İngilizce ve Türkçe dokümantasyon.
- GitHub Private Vulnerability Reporting kullanan `SECURITY.md` ve `SECURITY.tr.md` güvenlik açığı bildirim politikası.
- `.github/workflows/gitleaks.yml` içinde ücretsiz Gitleaks CLI secret taraması. Sabitlenen Gitleaks `8.30.1` kullanılır; Gitleaks Action veya lisans secret’ı yoktur. Workflow ayrı **Gitleaks Current** ve **Gitleaks History** işleri içerir. GitHub Actions doğrulamasında **Gitleaks Current** başarılı oldu. **Gitleaks History**, üç açık tarihî bulgu nedeniyle hâlâ başarısız olur.
- iyzico hash testi UUID fixture’ı ve Akbank’ın herkese açık sandbox secret’ı için dar Gitleaks fingerprint istisnaları.
- `store_key`, `merchant_secret`, `client_secret` ve `access_token` dahil bankacılık ve ödeme alanları için OmniPayment Gitleaks kimlik bilgisi kuralları.
- Listelenen test dosyalarında zaten bulunan doğrulanmış dummy kimlik bilgileri için kurala özel Gitleaks AND allowlist’leri.
- iyzico BKM başlatma ve sorgulama metotları: `initializeBkm()` ve `retrieveBkm()`.
- iyzico blacklist metotları: `addBlacklistedCard()`, `retrieveBlacklistedCard()` ve `removeBlacklistedCard()`.
- iyzico loyalty sorgusu: `inquireLoyalty()`.
- `.github/workflows/scorecard.yml` içinde OpenSSF Scorecard taraması. Resmi Scorecard Action `v2.6.0` tam commit SHA ile sabitlenir. Workflow sonuçları yayımlar, SARIF üretir ve raporu GitHub Code Scanning’e yükler.
- İlk başarılı yayın doğrulandıktan sonra `README.md` ve `README.tr.md` üzerine OpenSSF Scorecard rozeti.
- `readme/en/provider-verification.md` ve `readme/tr/provider-verification.md` içinde iki dilli sağlayıcı doğrulama matrisi ve `metadata/provider-verification.json` içinde makine tarafından okunabilir kayıt. Kanıt kaydı yoksa sandbox ve production durumu Doğrulanmadı kalır.
- `omnipayment/php` için resmi GitHub repository webhook ile Packagist otomatik güncellemesi. `main` üzerine push sonrası Packagist `dev-main`, GitHub `main` commit’ini izler. Kararlı sürümler onaylı `vX.Y.Z` tag’lerinden gelmeye devam eder.

### Değiştirildi

- `guzzlehttp/guzzle` artık `^7.19.1 || ^8.8.1` kabul eder. SDK, Guzzle 7 ve Guzzle 8 destekler. 7.19.1 ve 8.8.1 altındaki sürümler [GHSA-jxpx-53gf-mvvw](https://github.com/guzzle/guzzle/security/advisories/GHSA-jxpx-53gf-mvvw) açığından etkilendiği için dışarıda bırakılır.
- GitHub Actions CI artık PHP 8.2–8.5 üzerinde Guzzle 7 ve 8 ile lowest ve highest bağımlılık sürümlerini test eder ve PHPStan’i her iki Guzzle major sürümünde çalıştırır.
- Varsayılan `HttpClient`, Guzzle `verify` değerini açıkça `true` yapar.
- Nesne beklenen yerde JSON listesi dahil geçersiz JSON yanıtları reddedilir.
- Gateway exception context saklanmadan önce sanitize edilir.
- PayFlex XML işleme boş gövde ile `DOCTYPE`/`ENTITY` reddeder ve belgeleri `LIBXML_NONET` ile yükler.
- Tutar kontrolleri ek pozitif olmayan satış ve capture değerlerini reddeder.
- `composer.json` dosyasına `phpstan/phpstan` geliştirme bağımlılığı ve `analyse` betiği eklendi.
- `composer.json` artık `version` alanı içermez. Paket sürümleri `vX.Y.Z` adlı Git tag’lerinden gelir.
- `composer.json` artık `homepage`, `support` (`issues`, `source`, `docs`, `security`) ve ana sayfası `https://omnider.com` olan `Omnider Tech` yazar bilgisini tanımlar.
- iyzico Link durum güncellemesi artık `PATCH`, Link silme artık `DELETE /v2/iyzilink/products/{token}` kullanır.
- iyzico PayPos agent çağrıları `PaynetMobile: 2` kullanır. Satış, sorgulama ve teknik iptal `Session-Key` kullanır. Test modu `https://pts-api.paynet.com.tr` adresine gider.
- iyzico checkout retrieve ve 3D callback doğrulaması artık sağlayıcı imzasını zorunlu tutar.
- iyzico `reversal()` artık standart `POST /payment/cancel` çağırır. PayPos teknik iptali `payPos('init_reversal_transaction')` üzerinde kalır.

### Düzeltildi

- İç içe veya eksik sağlayıcı payload’larının başarılı ödeme sayılma olasılığı azaltıldı.
- HTTP hata context’i sanitize edilmemiş sağlayıcı gövdesini saklamaz.

### Güvenlik

- Hassas kart ve kimlik bilgisi değerleri exception ve HTTP hata context’inden redakte edilir veya düşürülür.
- Callback ve yanıt işleme testleri eksik hash, geçersiz payload ve sanitization senaryolarını kapsar.
- Varsayılan HTTP istemcisinde TLS sertifika doğrulaması açıktır.
- Guzzle kısıtı, [GHSA-jxpx-53gf-mvvw](https://github.com/guzzle/guzzle/security/advisories/GHSA-jxpx-53gf-mvvw) için yamalı 7.19.1 veya 8.8.1 sürümlerini zorunlu kılar.
- Gitleaks aktiftir. **Gitleaks Current**, push ve pull request’te çalışma dizinini ve yeni commit’leri tarar. **Gitleaks History**, haftalık zamanlamada ve elle çalıştırmada erişilebilir Git geçmişini tarar. Her iki iş de bulguları redakte eder ve leak bildirilirse başarısız olur.
- Özel Gitleaks kuralları, `tests/` veya `example/` dizinlerini hariç tutmadan PHP dizileri, JSON, XML ve ENV atamalarındaki sabit ödeme kimlik bilgilerini tespit eder.
- iyzico örneğindeki PayPos `session_key` örneği artık `PAYPOS_SESSION_KEY_PLACEHOLDER` kullanır. Tarihî bulgu yok sayılmaz. Postman Collection eşleşmesi, tarihî değerin güvenli olduğunu kanıtlamaz.
- Tarihî NestPay `store_key` ve `password` bulguları yok sayılmaz. Doğrulanamayan bu sandbox değerleri güncel İngilizce ve Türkçe NestPay dokümanlarından kaldırıldı ve placeholder ile değiştirildi. Tarihî bulgular henüz tamamen çözümlenmedi.
- OpenSSF Scorecard bir tedarik zinciri taraması olarak yapılandırılır. PHPStan, Scorecard SAST aracı olarak tanımlanmaz. Tarihî Gitleaks bulguları Scorecard sonucunu değiştirmek için gizlenmez.

Bu notlar `main` üzerinde bulunan sıkılaştırmayı anlatır. Yayınlanmış bir güvenlik advisory’si değildir.

## [0.6.2] - 2026-12-27

GitHub Release: [v0.6.2](https://github.com/Omnider-Tech/omnipayment/releases/tag/v0.6.2). Packagist: `0.6.2`.

### Eklendi

- PHP 8.2, 8.3, 8.4 ve 8.5 için GitHub Actions CI. Workflow; Composer doğrulama, Composer audit ve PHPUnit çalıştırır.
- `README.md` üzerinde CI rozeti.

### Değiştirildi

- `composer.json` içindeki paket sürümü `0.6.1` değerinden `0.6.2` değerine güncellendi.

`v0.6.1` ile `v0.6.2` arasında gateway kaynak değişikliği yoktur.

## [0.6.1] - 2026-12-25

GitHub Release: [v0.6.1](https://github.com/Omnider-Tech/omnipayment/releases/tag/v0.6.1). Packagist: `0.6.1`. GitHub Release, Git tag’den sonra aynı UTC gününde yayınlandı.

### Değiştirildi

- Ortak PayFlex protokol sınıfları `src/Gateways/Vakifbank/` konumundan `src/Gateways/PayFlex/` konumuna taşındı.
- VakıfBank sarmalayıcısı `OmniPayment\Gateways\Vakifbank\VakifbankGateway` adından `OmniPayment\Gateways\VakifbankPayflex\VakifbankPayflexGateway` adına değiştirildi.
- Gateway ID `vakifbank`, `PaymentClient::vakifbank()` ve `PaymentClient::make('vakifbank')` korundu.
- PayFlex para birimi işleme `TRY`, `USD`, `EUR`, `GBP` ve `JPY` için `PayFlexCurrency` kullanır. `TL`, `TRY` sayılır.
- Ortak PayFlex hata metinleri tek bir banka adı yerine `PayFlex` kullanır.
- VakıfBank örneği ve dokümanı `example/vakifbank_payflex.php` ve `readme/vakifbank-payflex.md` olarak yeniden adlandırıldı.

### Düzeltildi

- Ziraat Bankası PayFlex ve İş Bankası PayFlex, VakıfBank’a özel işlemleri artık sunmaz. Kart saklama, puan, tarım kart, taksit sorgusu, mutabakat ve tekrarlayan ödeme sorgusu veya güncellemesi bu gateway ID’leri için reddedilir.

### Kaldırıldı

- `src/Gateways/Vakifbank/VakifbankGateway.php` ve `OmniPayment\Gateways\Vakifbank` gateway sınıfı.

Bu sürüm geriye dönük uyumsuz sınıf ve namespace değişiklikleri içerir. `VakifbankGateway` veya eski namespace altındaki VakıfBank PayFlex istek/yanıt sınıflarını içe aktaran kod güncellenmelidir. Public `vakifbank` gateway ID değişmedi.

## [0.6.0] - 2026-12-25

Packagist: `0.6.0`. Git tag: `v0.6.0`. Bu sürüm için GitHub Release yoktur.

### Eklendi

- Ziraat Bankası (`ziraat_payflex`) ve İş Bankası (`isbank_payflex`) PayFlex gateway’leri.
- DenizBank InterPos gateway’i (`denizbank`).
- Yapı Kredi PosNet XML gateway’i (`yapikredi`).
- Albaraka Türk PosNet V1 JSON gateway’i (`albaraka`).
- Alternatif Bank (`alternatifbank_nestpay`) ve Türkiye Finans (`turkiyefinans_nestpay`) NestPay gateway’leri.
- Paratika (`paratika`) ve Paycell (`paycell`) ödeme kuruluşu gateway’leri.
- `PaymentClient` metotları `verifyWebhook()`, `webhookAcknowledgement()` ve `webhookAcknowledgementContentType()`.
- Seçilen gateway `SupportsBinQuery` uyguladığında `PaymentClient::queryBin()` bu arayüze yönlenir.
- Recurring istek alanları `endDate`, `recurringFrequencyType`, `recurringInstallmentCount` ve `recurringTriggerDate`.

### Değiştirildi

- Ortak PayFlex, NestPay, PayFor ve Garanti akışları genişletildi. `v0.6.0` ağacında belgelenen ek 3D, döküm, BIN, recurring ve webhook davranışı buna dahildir.
- VakıfBank gateway kodu, ortak PayFlex protokolünün daha büyük kısmını `PayFlexGateway` içine taşıdı.

## [0.5.0] - 2026-12-25

Packagist: `0.5.0`. Git tag: `v0.5.0`. Bu sürüm için GitHub Release yoktur.

### Eklendi

- 3D, ortak ödeme, Non3D, taksit, iade, ön provizyon ve capture içeren Moka gateway’i (`moka`).
- `PaymentClient::moka()`.

## [0.4.0] - 2026-12-25

Packagist: `0.4.0`. Git tag: `v0.4.0`. Bu sürüm için GitHub Release yoktur.

### Eklendi

- Start yönlendirmesi ve Inquiry teyidi içeren Ticket (Edenred) yemek kartı gateway’i (`ticket`).
- `PaymentClient::ticket()`.

## [0.3.0] - 2026-12-25

Packagist: `0.3.0`. Git tag: `v0.3.0`. Bu sürüm için GitHub Release yoktur.

### Eklendi

- 3D, ortak ödeme, Non3D, taksit, iade, ön provizyon ve capture içeren Sipay gateway’i (`sipay`).
- `PaymentClient::sipay()`.

## [0.2.0] - 2026-12-25

Packagist: `0.2.0`. Git tag: `v0.2.0`. Bu sürüm için GitHub Release yoktur.

### Eklendi

- OTP satış, iade, kısmi iade ve teknik iptal içeren Pluxee yemek kartı gateway’i (`pluxee`).
- `PaymentClient::pluxee()`.
- İsteğe bağlı `PaymentRequest` alanları `phone` ve `otpCode`.

## [0.1.0] - 2026-12-25

İlk yayınlanan sürüm. GitHub Release: [v0.1.0](https://github.com/Omnider-Tech/omnipayment/releases/tag/v0.1.0). Packagist: `0.1.0`.

### Eklendi

- `PaymentClient` içeren framework bağımsız PHP 8.2+ SDK.
- VakıfBank PayFlex gateway’i (`vakifbank`).
- Yemek kartı gateway’leri: Setcard, Multinet, TokenFlex, Metropol.
- Akbank JSON POS ve Akbank, İş Bankası, Halkbank, Ziraat, TEB, QNB, ING, Şekerbank, Anadolubank NestPay gateway’leri.
- QNB, Enpara ve Ziraat Katılım PayFor gateway’leri ile `finansbank_nestpay` ve `finansbank_payfor` alias’ları.
- Garanti, Kuveyt Türk ve Vakıf Katılım gateway’leri.
- Ödeme kuruluşu gateway’leri: iyzico, PayTR, Param, Tosla.
- Bu etikette uygulanan satış, 3D Secure, ortak ödeme, ön provizyon, capture, iptal, iade, kısmi iade, sorgu ve sağlayıcıya özel ek işlemler.
- Mock HTTP testleri. Varsayılan testler canlı sağlayıcı API’sine istek göndermez.

[Yayınlanmamış]: https://github.com/Omnider-Tech/omnipayment/compare/v0.6.2...HEAD
[Unreleased]: https://github.com/Omnider-Tech/omnipayment/compare/v0.6.2...HEAD
[0.6.2]: https://github.com/Omnider-Tech/omnipayment/compare/v0.6.1...v0.6.2
[0.6.1]: https://github.com/Omnider-Tech/omnipayment/compare/v0.6.0...v0.6.1
[0.6.0]: https://github.com/Omnider-Tech/omnipayment/compare/v0.5.0...v0.6.0
[0.5.0]: https://github.com/Omnider-Tech/omnipayment/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/Omnider-Tech/omnipayment/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/Omnider-Tech/omnipayment/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/Omnider-Tech/omnipayment/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/Omnider-Tech/omnipayment/releases/tag/v0.1.0
