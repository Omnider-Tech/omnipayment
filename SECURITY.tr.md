[English](SECURITY.md) | Türkçe

# Güvenlik Politikası

Bu doküman, OmniPayment PHP SDK (`omnipayment/php`) için güvenlik açığı bildirim politikasıdır.

Mevcut kaynak koddaki teknik güvenlik davranışı [readme/tr/security.md](readme/tr/security.md) içinde belgelenir. Bu politika; desteklenen sürümleri, özel bildirimi, sorumlu açıklamayı, kapsamı, uygulanmış pratikleri, bilinen sınırlamaları, üye iş yeri sorumluluklarını ve güvenlik güncellemelerini kapsar.

OmniPayment, PCI DSS sertifikasyonu veya PCI DSS uyumluluğu iddiasında bulunmaz.

## Desteklenen Sürümler

27 Aralık 2026 tarihinde GitHub Releases, Git etiketleri, Packagist ve `composer.json` üzerinden kontrol edilmiştir.

| Sürüm | GitHub Release | Packagist | Güvenlik güncellemesi |
| --- | --- | --- | --- |
| 0.6.2 | [v0.6.2](https://github.com/Omnider-Tech/omnipayment/releases/tag/v0.6.2) | [0.6.2](https://packagist.org/packages/omnipayment/php#0.6.2) | Evet |
| 0.6.1 | [v0.6.1](https://github.com/Omnider-Tech/omnipayment/releases/tag/v0.6.1) | Yayınlandı | Hayır |
| 0.6.0 | Yalnızca etiket | Yayınlandı | Hayır |
| 0.5.0 | Yalnızca etiket | Yayınlandı | Hayır |
| 0.4.0 | Yalnızca etiket | Yayınlandı | Hayır |
| 0.3.0 | Yalnızca etiket | Yayınlandı | Hayır |
| 0.2.0 | Yalnızca etiket | Yayınlandı | Hayır |
| 0.1.0 | [v0.1.0](https://github.com/Omnider-Tech/omnipayment/releases/tag/v0.1.0) | Yayınlandı | Hayır |

Güvenlik güncellemeleri yalnızca yayınlanmış en son kararlı sürüm için sağlanır. Şu anda desteklenen sürüm **0.6.2**’dir.

`0.2.0` ile `0.6.0` Git etiketi ve Packagist sürümü olarak vardır. Bu sürümlerin şu anda GitHub Release kaydı yoktur.

`main` üzerindeki yayınlanmamış commit’ler, `dev-main` ve Packagist’te yayınlanmamış herhangi bir sürüm bu destek tablosunun dışındadır.

Bu proje şu anda eski sürümler için uzun vadeli destek penceresi, bakım dalı veya backport garantisi tanımlamaz. Güvenlik düzeltmelerini almak için yayınlanmış en son sürüme geçin.

## Güvenlik Açığı Bildirme

Şüphelenilen güvenlik açıklarını GitHub Private Vulnerability Reporting üzerinden özel olarak bildirin:

[https://github.com/Omnider-Tech/omnipayment/security/advisories/new](https://github.com/Omnider-Tech/omnipayment/security/advisories/new)

GitHub bu formu açmak için oturum açılmış bir hesap ister. Oturum açıldıktan sonra bildirim, bildiren kişi ile depo bakımcılarına özel kalır.

Şüphelenilen bir güvenlik açığı için herkese açık GitHub Issue veya Pull Request açmayın. Exploit ayrıntısını, örnek saldırı kodunu veya ödeme kimlik bilgilerini herkese açık kanallarda paylaşmayın.

Mümkün olduğunca şu bilgileri ekleyin:

- Etkilenen SDK sürümü
- Etkilenen gateway veya bileşen
- Güvenlik açığının açıklaması
- Tekrar üretme adımları
- Potansiyel etki
- Varsa güvenli örnek kod

Sandbox değerleri, yer tutucular veya redakte edilmiş veri kullanın. Gerçek kart numarası, CVV, üye iş yeri kimliği, API anahtarı, store key, şifre, access token veya production credential eklemeyin.

Bir bildirim yanlışlıkla secret içeriyorsa, bakımcıların bu değeri ele geçirilmiş kabul edebilmesi için aynı özel advisory içinde bunu belirtin.

## Sorumlu Açıklama

Herhangi bir kamuya açık tartışmadan önce bakımcılara inceleme ve düzeltme hazırlığı için özel bir fırsat verin.

Yararlı bildirimler, etkilenen SDK sürümü ve asgari tekrar üretme ile sınırlı kalır. Canlı üye iş yeri hesapları, gerçek kartlar veya üçüncü taraf production sistemleri üzerinde test bu politikanın dışındadır.

Bakımcılar özel bildirimleri inceler, gerektiğinde eksik ayrıntı ister ve düzeltme veya azaltma hazır olduktan sonra açıklamayı koordine eder. Bildiren kişi isterse GitHub Security Advisory içinde kredi verilebilir.

Bu politika bug bounty, ödeme, ödül programı veya garantili yanıt ya da düzeltme süresi sunmaz. Yayınlanmış bir güvenlik e-posta adresi yoktur.

## Güvenlik Açığı Kapsamı

### Kapsam içi

Bildirimler; bu depodaki SDK kodunu, varsayılan HTTP istemci davranışını, hash veya imza doğrulamayı, sanitization işlemini, XML veya JSON işlemeyi, tutar doğrulamayı veya belgelenmiş güvenlik kontrollerini etkilediğinde kapsam içindedir.

Örnekler:

- SDK’nın, belgelenmiş sınırlamaların ötesinde log, exception veya yanıtlarda hassas kart veya kimlik bilgisi açığa çıkarması
- Varsayılan SDK HTTP istemcisinde TLS sertifika doğrulamasının kapatılması veya atlatılması
- SDK’nın doğruladığını belirttiği bir yolda sahte callback kabul eden hash veya imza doğrulaması
- SDK parser’larında XML external entity işleme
- Geçersiz sağlayıcı yanıtını başarılı sayan ödeme, iade veya capture yolu
- Mevcut gateway’in reddettiği belgelenen bir tutarı kabul eden tutar doğrulaması

### Kapsam dışı

- Banka, ödeme kuruluşu, yemek kartı sağlayıcısı veya başka bir üçüncü taraf sistemdeki güvenlik açıkları
- Üye iş yeri uygulama hataları, barındırma yapılandırması veya entegre eden uygulamanın PCI DSS kapsamı
- Bu politikanın ve [readme/tr/security.md](readme/tr/security.md) dosyasının mevcut sınırlama olarak listelediği eksik kontroller
- Gerçek production kimlik bilgisi, gerçek kart sahibi verisi veya başka bir üye iş yerinin hesabına erişim gerektiren bildirimler
- Sosyal mühendislik, fiziksel saldırı veya üçüncü taraf sağlayıcılara yönelik hizmet dışı bırakma
- Gösterilmiş güvenlik etkisi olmayan en iyi pratik önerileri

Sağlayıcı protokol sorunları sağlayıcıya bildirilmelidir. Sağlayıcı yanıtını hatalı işleyen SDK eşleme veya doğrulama hataları bu depo için kapsam içindedir.

## Güvenlik Pratikleri

Burada yalnızca mevcut depoda bulunan kontroller listelenir. Uygulama ayrıntısı [readme/tr/security.md](readme/tr/security.md) içindedir.

- **SensitiveDataSanitizer.** Exception context ve HTTP hata gövdelerinden PAN, CVV, şifre, token ve ilgili secret değerleri redakte eder veya düşürür.
- **TLS sertifika doğrulama.** Varsayılan `HttpClient` Guzzle istemcisi `verify` değerini `true` yapar.
- **Hash ve imza doğrulama.** Sağlayıcı protokolü tanımlıyorsa gateway’ler callback hash veya imzasını doğrular. Mevcut hash yardımcılarında karşılaştırmalar `hash_equals` kullanır.
- **XML/XXE koruması.** Birçok gateway’in kullandığı ortak XML parser’lar `DOCTYPE`/`ENTITY` reddeder ve belgeleri `LIBXML_NONET` ile yükler.
- **JSON yanıt doğrulama.** Nesne beklenen yerde JSON listesi dahil geçersiz JSON, `HttpClient::postJson()` ve sağlayıcı JSON yardımcıları tarafından reddedilir.
- **Tutar doğrulama.** Gateway işlemleri pozitif olmayan satış tutarlarını reddeder. Capture `amount=0`, seçili sağlayıcılarda belgelenmiş tam capture anlamına gelmeye devam eder.
- **Composer Audit.** `composer audit`, GitHub Actions içinde PHP 8.2, 8.3, 8.4 ve 8.5 üzerinde çalışır.
- **Dependabot.** Haftalık Composer ve GitHub Actions sürüm güncellemeleri yapılandırılmıştır. Depoda Dependabot security updates açıktır.
- **PHPUnit güvenlik testleri.** Suite; `tests/Security/CallbackSecurityTest.php` ve `tests/Security/ResponseSecurityTest.php` dosyalarını, ayrıca tutar, hash ve HTTP hata kapsamını içerir.
- **PHPStan Level 8.** Statik analiz `src/` üzerinde level 8 olarak çalışır.
- **GitHub Actions.** CI; Composer doğrulama, Composer audit, PHPUnit ve PHPStan çalıştırır. Depoda secret scanning ve push protection açıktır.
- **Codecov.** PHP 8.2 Coverage işinin coverage sonuçları Codecov’a yüklenir. Codecov bir coverage raporlama servisidir. Güvenlik tarama aracı değildir.

Bu pratikler riski azaltır. SDK’yı veya entegre eden uygulamayı PCI DSS sertifikalı hale getirmez.

## Bilinen Güvenlik Sınırlamaları

Kaynak kod değişene kadar çözülmemiş konular listede kalır. Ayrıntılar: [readme/tr/security.md](readme/tr/security.md).

- **SDK genelinde idempotency yoktur.** SDK idempotency anahtarı, istek tekilleştirme veya kalıcı ödeme durumu saklama uygulamaz. `pay()`, `refund()` veya `capture()` yeniden denemesinin güvenli olduğu garanti edilmez.
- **Kalıcı callback replay koruması yoktur.** SDK, replay tespiti için callback veya webhook olaylarını saklamaz.
- **Webhook doğrulama sağlayıcıya özeldir.** iyzico imza doğrulamayı uygular. PayTR ve Moka acknowledgement (`OK`) döner ve webhook imzası doğrulamaz. Diğer gateway’ler ortak bir webhook doğrulama API’si sunmaz.
- **Başarılı raw yanıt sanitization işlemi eksiktir.** Başarılı sağlayıcı `raw` payload’ları tekdüze sanitize edilmez. Bazı gateway’ler seçili işlemlerde secret değerleri ayıklar. iyzico, Akbank ve Kuveyt dahil bazıları sağlayıcı payload’ını geldiği gibi döner. NestPay, PayFor ve Garanti ödeme `raw` değerini sanitize eder, ancak bazı takip eşlemeleri sanitize edilmemiş ayrıştırılmış diziyi tutar.
- **Previous exception ve exception mesajları risk olmaya devam eder.** Exception mesajları sanitize edilmez. `HttpClient`, orijinal Guzzle exception’ını `previous` olarak ekler; bu nesne isteği hâlâ açığa çıkarabilir.
- **3D Secure form alanları hassas kart verisi içerebilir.** Sağlayıcı, üye işyerinin kart alanlarını POST etmesini istediğinde 3D form `fields` ve HTML alanları PAN ve CVV içerebilir.

Bu sınırlamaları giderilmiş kabul etmeyin.

## Üye İş Yeri ve Geliştirici Sorumlulukları

Entegre eden uygulama kendi ödeme güvenliğinden sorumludur. OmniPayment bir SDK’dır; PCI DSS sertifikalı bir hizmet değildir.

- Üye iş yeri ortamı için geçerli **PCI DSS** yükümlülüklerini belirleyin ve karşılayın. Kart verisinin üye iş yeri sunucularından geçip geçemeyeceği buna dahildir.
- Ayrı değerlendirilmiş bir PCI DSS kontrol seti izin vermedikçe PAN, CVV veya diğer hassas kimlik doğrulama verilerini **saklamayın**. Sağlayıcı bu modeli destekliyorsa kart saklama veya ortak ödemeyi tercih edin.
- Üye iş yeri kimlik bilgilerini, API anahtarlarını, store key değerlerini ve şifreleri secret saklama alanında tutun. Kaynak kontrolünden, istemci kodundan, ticket’lardan ve herkese açık bildirimlerden uzak tutun.
- Siparişi yerine getirmeden önce callback ve webhook’ları SDK ile **doğrulayın**. Sağlayıcı dokümanı istiyorsa tutar, sipariş no ve sağlayıcı sorgu sonucunu teyit edin. Callback uçlarını uygulamada replay’e karşı koruyun.
- Uygulamada **yinelenen ödeme koruması** uygulayın. Sipariş fulfillment işleminin idempotent olması buna dahildir.
- **Güvenli loglama** yapın. PAN, CVV, şifre, token, ham callback payload’ı, 3D form `fields` veya sanitize edilmemiş `raw` yanıtlarını loglamayın.
- Ödeme, callback ve webhook URL’lerini **HTTPS** üzerinden sunun.

Mevcut SDK ve uygulama ayrımı için [readme/tr/security.md](readme/tr/security.md) dosyasına bakın.

## Güvenlik Güncellemeleri

Güvenlik düzeltmeleri bu depoda hazırlanır ve bir sürüm yayınlandığında yeni bir Packagist sürümü olarak yayımlanır. Bakımcılar yayınladığında GitHub Releases ve GitHub Security Advisories kullanılır.

Yayınlanan güncellemeler için [GitHub Releases](https://github.com/Omnider-Tech/omnipayment/releases), [Packagist](https://packagist.org/packages/omnipayment/php) ve [GitHub Security Advisories](https://github.com/Omnider-Tech/omnipayment/security/advisories) sayfalarını izleyin.

Bu politika, yukarıda listelenen yayınlanmış en son sürümün ötesinde bir yayın tarihi, backport veya destek süresi vaat etmez.
