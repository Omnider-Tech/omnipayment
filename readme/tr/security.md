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
