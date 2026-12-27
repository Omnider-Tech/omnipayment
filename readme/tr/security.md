[English](../en/security.md) | Türkçe

# Güvenlik

Bu doküman, mevcut SDK kaynak kodunda bulunan güvenlik davranışını anlatır. PCI DSS sertifikasyonu veya tam PCI DSS uyumluluğu iddiasında bulunmaz.

Şüphelenilen güvenlik açıklarını depo [güvenlik politikası](../../SECURITY.tr.md) üzerinden özel olarak bildirin. Güvenlik bildirimi için herkese açık Issue veya Pull Request açmayın. Bu sayfa mevcut SDK davranışını anlatır; bildirim politikası değildir.

## SDK sorumlulukları

### SensitiveDataSanitizer

`OmniPayment\Support\SensitiveDataSanitizer` yapılandırılmış veri ve metindeki hassas değerleri redakte eder veya düşürür:

- `cvv`, `cvc`, `cv2` gibi CVV anahtarları kaldırılır
- PAN benzeri anahtarlar ve 13–19 haneli diziler `[redacted]` ile değiştirilir
- Sanitizer listesindeki şifre, store key, API key, secret ve token değerleri redakte edilir
- JSON, XML ve form gövdeleri ayrıştırılabiliyorsa sanitize edilir
- `<!DOCTYPE` veya `<!ENTITY` içeren XML reddedilir

Sanitization, exception context ve HTTP hata gövdelerine uygulanır. Genel bir uygulama logger’ı değildir.

### PAN ve CVV

Bir gateway işlemi kart istediğinde SDK PAN ve CVV almak zorundadır. Ortak ödeme akışları, sağlayıcı bu modeli destekliyorsa kartı sağlayıcı sayfasında tutar.

3D form `fields` alanları, üye işyerinin bu alanları sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. `fields`, `html` veya ham callback payload’ını loglamayın.

### Exception context sanitization

`GatewayException` context’i `SensitiveDataSanitizer::context()` üzerinden saklar. Çağıran taraf yine de secret değerleri exception mesajına koymamalıdır.

### HTTP hata gövdesi güvenliği

`HttpClient`, HTTP hata context’ine sanitize edilmiş gövde ekler. Sanitization güvenli bir gövde üretemezse gövde eklenmez.

### Hash ve imza doğrulama

Sağlayıcı protokolü tanımlıyorsa gateway’ler callback hash veya imzasını doğrular. Örnekler: NestPay `HASH`, PayFlex enrollment durumu, PayTR callback `hash` ve iyzico webhook imzaları.

Başarılı hash kontrolü, sağlayıcı dokümanı istiyorsa tutar, sipariş no ve sorgu teyidinin yerine geçmez.

### TLS sertifika doğrulama

Varsayılan `HttpClient` Guzzle istemcisi `verify` değerini `true` yapar.

### Guzzle bağımlılık sürümleri

`composer.json`, `guzzlehttp/guzzle` için `^7.19.1 || ^8.8.1` ister. Bu minimumlar [GHSA-jxpx-53gf-mvvw](https://github.com/guzzle/guzzle/security/advisories/GHSA-jxpx-53gf-mvvw) için yamalı sürümlerdir. Guzzle 7.0.0–7.19.0 ve 8.0.0–8.8.0, CLI üzerindeki `Proxy` istek başlığını `HTTP_PROXY` olarak kullanabilir. Composer audit bu açık sürümlere izin vermez. Varsayılan HTTP istemcisi proxy seçimini Guzzle’a bırakmaya devam eder.

### XML ve JSON yanıt doğrulama

Birçok gateway’in kullandığı ortak XML parser’lar belgeleri `LIBXML_NONET` ile yükler. Geçersiz JSON yanıtları `HttpClient::postJson()` ve sağlayıcı JSON yardımcıları tarafından reddedilir.

### Tutar doğrulama

Gateway işlemleri pozitif olmayan satış tutarlarını reddeder. Capture `amount=0`, iyzico, NestPay, Garanti, PosNet, PosNet V1, DenizBank ve PayFor üzerinde tam capture anlamına gelir. PayFlex capture pozitif tutar ister.

### Callback güvenliği

`verify()` ve `verifyPaymentForm()`, ödeme başarılı sayılmadan önce sağlayıcı callback alanlarını doğrular. Bazı gateway’ler sonucu ardından sorgu ile teyit eder.

Webhook imza doğrulama (`verifyWebhook`) ile webhook acknowledgement (`webhookAcknowledgement`) ayrıdır:

- iyzico `SupportsWebhookVerification` uygular
- PayTR ve Moka `SupportsWebhookAcknowledgement` uygular ve `OK` döner

### Güvenli hata yönetimi

Başarısız işlemler `GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir. Ham sağlayıcı gövdelerini son kullanıcıya yazdırmayın.

### Secret tarama

`.github/workflows/gitleaks.yml` MIT lisanslı Gitleaks CLI’yi çalıştırır. Gitleaks Action, lisans anahtarı veya depo secret’ı kullanmaz. Workflow sabitlenen CLI arşiv checksum’unu doğrular, varsayılan kurallar ve OmniPayment kimlik bilgisi kurallarını kullanır, bulguları redakte eder ve leak bildirilirse başarısız olur.

**Gitleaks Current** push, pull request ve elle çalıştırmada çalışır. Çalışma dizinini ve yeni commit’leri tarar. Varsayılan dalın ilk push’unda yeni uçtan erişilebilen tüm commit’ler taranır. Yeni bir dal, varsayılan dalda olmayan commit’leri tarar.

**Gitleaks History** haftalık zamanlamada ve elle çalıştırmada çalışır. `--log-opts="--all"` ile erişilebilir Git geçmişinin tamamını tarar ve tarihî bulguları raporlar. Tarihî bulgular gizlenmez.

`.gitleaks.toml` varsayılan kuralları genişletir ve PHP dizileri, JSON, XML ve ENV dosyalarındaki sabit kimlik bilgileri için ödemeye özel tespit ekler. Özel kurallar `store_key`, `merchant_secret`, `client_secret`, `access_token`, banka ve yemek kartı şifreleri, sağlayıcı secret’ları, salt değerleri, merchant key’ler, PayPos `session_key` ve Param `guid` alanlarını snake_case, camelCase, PascalCase ve ENV önekleriyle kapsar. Kurallar boş değerleri, ortam veya PHP değişken referanslarını, kimlik bilgisi alan adlarını, DTO property tanımlarını, getter/setter metotlarını ve açık placeholder değerlerini yok sayar. Şifre ve store key tespiti yüksek entropy gerektirmez.

`.gitleaksignore` yalnızca onaylanmış bulgu fingerprint’lerini içerir:

- `tests/IyzicoHashTest.php` satır 120: yalnızca iyzico webhook HMAC assertion’ları için kullanılan UUID fixture; aynı fixture’ın tarihî fingerprint’i `d68155e` commit’inde satır 57 olarak kalır
- `f579421` commit’indeki tarihî `README.md` satır 212: Akbank’ın herkese açık yayımladığı sandbox `secret_key`; hem `generic-api-key` hem `omnipayment-provider-secret` için

Testlerde zaten bulunan doğrulanmış dummy kimlik bilgileri `.gitleaks.toml` içindeki kurala özel allowlist’lerle yönetilir. Her allowlist şu koşulların tümünü ister: ilgili Gitleaks kuralı, listelenen test dosyası yolları ve tam dummy değer. `tests/` taranmaya devam eder. Aynı test dosyasındaki farklı bir secret, aynı dummy değerin `src/` veya `example/` içinde kullanılması, bilinmeyen secret içeren yeni bir test dosyası ve bu listelenen fixture’ların dışındaki düşük entropy’li bir banka şifresi yine raporlanır. `123456` gibi düşük entropy değerleri depo genelinde allowlist’e eklenmez.

Bu istisnalar `tests/`, `example/`, Akbank gateway dosyaları veya Akbank dokümantasyonunu tarama dışında bırakmaz. Dizin taramaları izlenmeyen `vendor/` dizinini atlayabilir. Git geçmişi taramaları genel bir `vendor/` istisnası kullanmaz.

`example/iyzico.php` içindeki tarihî PayPos `session_key` bulgusunun istisnası yoktur. Güncel örnek `PAYPOS_SESSION_KEY_PLACEHOLDER` kullanır. Tarihî değer iyzico Postman Collection ile eşleşti, ancak bu eşleşme değerin güvenli olduğunu kanıtlamaz. Resmi PayPos dokümanı `session_key` değerini `get_auth_key` ile üretilen bir token olarak tanımlar; yayımlanmış sabit bir sandbox kimlik bilgisi olarak tanımlamaz. Tarihî değeri yazdırmayın.

`README.md` içindeki tarihî NestPay `store_key` ve `password` bulguları açık kalır. Bu değerler güncel İngilizce ve Türkçe NestPay dokümanlarında da vardı. Bu sandbox değerlerinin banka veya Payten tarafından resmi olarak yayımlandığı doğrulanamadı; bu yüzden güncel NestPay dokümanları artık placeholder kullanır. Tarihî bulgular Git geçmişinde kalır ve yok sayılmaz.

Yeni testlerde mümkün olduğunca açıkça sentetik kimlik bilgisi değerleri kullanılmalıdır.

GitHub Actions doğrulaması: **Gitleaks Current** başarılı oldu. **Gitleaks History**, üç tarihî bulgu açık kaldığı için hâlâ başarısız olur. Yerel tarama bu kontrolün yerine geçmez.

Gitleaks bir secret tarayıcıdır. Tüm gerçek secret’ları yakalama garantisi vermez ve GitHub secret scanning, push protection veya özel güvenlik açığı bildiriminin yerine geçmez.

### OpenSSF Scorecard

`.github/workflows/scorecard.yml` resmi OpenSSF Scorecard Action’ı varsayılan dalda ve haftalık zamanlamada çalıştırır. Workflow sonuçları yayımlar, SARIF raporu üretir ve bu raporu GitHub Code Scanning’e yükler. PAT, API anahtarı veya depo secret’ı kullanmaz. Scorecard Action bu tetikleyiciyi deneysel saydığı ve yayımlanan sonuçlar desteklenen workflow kısıtlarını istediği için `workflow_dispatch` eklenmez.

İlk başarılı yayın `https://api.scorecard.dev/projects/github.com/Omnider-Tech/omnipayment` adresinde doğrulandı. Rozet: `https://api.scorecard.dev/projects/github.com/Omnider-Tech/omnipayment/badge`. Sonuç görüntüleyici: `https://scorecard.dev/viewer/?uri=github.com/Omnider-Tech/omnipayment`.

Scorecard depo tedarik zinciri pratiklerini ölçer. Ödeme güvenliği sertifikasyonu değildir ve Gitleaks, Composer audit veya özel güvenlik açığı bildiriminin yerine geçmez. PHPStan, `src/` için statik analizdir. Scorecard SAST aracı değildir. Codecov coverage raporlamasıdır. Gitleaks secret taramasıdır. Tarihî Gitleaks bulguları açık kalır ve Scorecard sonucunu yükseltmek için gizlenmez.

## Uygulama sorumlulukları

Entegre eden uygulama:

- Üye iş yeri secret’larını kaynak kontrolünden ve istemci kodundan uzak tutmalıdır
- Callback URL’lerini HTTPS üzerinden sunmalıdır
- Siparişi yerine getirmeden önce callback’i SDK ile doğrulamalıdır
- Yalnızca iade, iptal ve sorgu için gereken kimlikleri saklamalıdır
- PAN, CVV, şifre, token veya ham callback payload’ını loglamamalıdır
- Bir üye işyerinin başka bir üye işyerinin ödemesini sorgulayamaması için yetkilendirme uygulamalıdır
- Sipariş oluşturma ve fulfillment için idempotency uygulamalıdır
- Callback ve webhook uçlarını replay’e karşı korumalıdır

## Mevcut sınırlamalar

- SDK idempotency anahtarı sağlamaz.
- SDK, replay tespiti için callback veya webhook olaylarını kalıcı olarak saklamaz.
- PayTR ve Moka acknowledgement yardımcıları `OK` döner; webhook imzası doğrulamaz.
- iyzico webhook doğrulaması, iyzico hesabında imza özelliğinin açık olmasını ister.
- Sanitization, exception ve HTTP hata context’ini kapsar. Exception mesajları sanitize edilmez.
- `HttpClient`, orijinal Guzzle exception’ını `previous` olarak ekler; bu nesne isteği hâlâ açığa çıkarabilir.
- Başarılı yanıt `raw` dizileri tekdüze sanitize edilmez. Bazı gateway’ler seçili işlemlerde secret değerleri ayıklar; iyzico, Akbank ve Kuveyt dahil bazıları sağlayıcı payload’ını geldiği gibi döner. NestPay, PayFor ve Garanti ödeme `raw` değerini sanitize eder, ancak bazı takip eşlemeleri sanitize edilmemiş ayrıştırılmış diziyi tutar.
- Üye işyerinin sağlayıcıya POST etmesi gerektiğinde 3D form `fields` ve HTML alanları PAN/CVV içerebilir.
- Bu proje PCI DSS sertifikasyonu iddiasında bulunmaz.
