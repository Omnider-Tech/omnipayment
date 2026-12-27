[English](../en/provider-verification.md) | Türkçe

# Sağlayıcı Doğrulama Matrisi

Bu matris `src/Config/gateways.php`, gateway sınıfları, yetenek interface'leri, PHPUnit mock testleri ve mevcut sağlayıcı dokümanlarından üretilmiştir. Alias kayıtları ayrı sağlayıcı sayılmaz.

Bir gateway'in SDK içinde bulunması veya mock testlerinin geçmesi, sandbox ya da production ortamında doğrulandığı anlamına gelmez. Kanıt yoksa sandbox ve production durumu **Doğrulanmadı**'dır. Doğrulama tarihi uydurulmamıştır; kayıtlı tarih yoksa `null` kullanılır.

Makine tarafından okunabilir kayıt: [`metadata/provider-verification.json`](../../metadata/provider-verification.json).

İşlem desteğinin kaynak tablosu [uyumluluk matrisi](compatibility.md) belgesidir. Bu belge doğrulama durumunu kaydeder; uyumluluk tablosunu tekrar etmez.

## Durum değerleri

| Değer | Anlamı |
| --- | --- |
| Doğrulandı | İstenen kanıt mevcut kaynakta vardır |
| Kısmen Doğrulandı | Sağlayıcı kayıtlıdır; mock kapsamı sarmalayıcı veya kısmi işlem testleriyle sınırlıdır |
| Doğrulanmadı | Kanıt yoktur |
| Mevcut Değil | İstenen kaynak bu depoda yoktur |
| Uygulanamaz | Bu sağlayıcı için geçerli değildir |

## İşlem durumları

| Değer | Anlamı |
| --- | --- |
| Uygulandı ve Test Edildi | Gateway metodu vardır ve ilgili mock test metodu çağırır |
| Uygulandı, Test Edilmedi | Gateway metodu vardır; bu sağlayıcı için ilgili mock test bulunamadı |
| Kısmen Uygulandı | Yetenek kısmen vardır veya bazı metotlar exception fırlatır |
| Desteklenmiyor | Uyumluluk matrisi işlemi desteklemez |
| Doğrulanmadı | Uygulama veya test kanıtı net değildir |

Webhook imza doğrulama (`verifyWebhook`) ile webhook acknowledgement (`webhookAcknowledgement`) ayrı işlemlerdir. Acknowledgement, imza doğrulaması sayılmaz.

## Envanter

- Benzersiz sağlayıcı: **38**
- Banka / sanal POS: **24**
- Ödeme kuruluşu: **8**
- Yemek kartı: **6**
- Alias: `finansbank_nestpay` → `qnb_nestpay`, `finansbank_payfor` → `qnb_payfor`

## Bankalar / sanal POS

| Sağlayıcı | Gateway ID | Sınıf | Altyapı | Protokol | Birim test | Mock HTTP | Sandbox | Production | Resmi doküman |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| VakıfBank | `vakifbank` | `VakifbankPayflexGateway` | PayFlex | XML, Form | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Ziraat Bankası PayFlex | `ziraat_payflex` | `ZiraatPayflexGateway` | PayFlex | XML, Form | Kısmen Doğrulandı | Kısmen Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| İş Bankası PayFlex | `isbank_payflex` | `IsbankPayflexGateway` | PayFlex | XML, Form | Kısmen Doğrulandı | Kısmen Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Akbank JSON | `akbank` | `AkbankGateway` | Independent | JSON, REST, Form | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Akbank NestPay | `akbank_nestpay` | `AkbankNestpayGateway` | NestPay | XML, Form | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| İş Bankası NestPay | `isbank_nestpay` | `IsbankNestpayGateway` | NestPay | XML, Form | Kısmen Doğrulandı | Kısmen Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Halkbank | `halkbank_nestpay` | `HalkbankNestpayGateway` | NestPay | XML, Form | Kısmen Doğrulandı | Kısmen Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Ziraat NestPay | `ziraat_nestpay` | `ZiraatNestpayGateway` | NestPay | XML, Form | Kısmen Doğrulandı | Kısmen Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| TEB | `teb_nestpay` | `TebNestpayGateway` | NestPay | XML, Form | Kısmen Doğrulandı | Kısmen Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| QNB NestPay | `qnb_nestpay` | `QnbNestpayGateway` | NestPay | XML, Form | Kısmen Doğrulandı | Kısmen Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| ING | `ingbank_nestpay` | `IngbankNestpayGateway` | NestPay | XML, Form | Kısmen Doğrulandı | Kısmen Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Şekerbank | `sekerbank_nestpay` | `SekerbankNestpayGateway` | NestPay | XML, Form | Kısmen Doğrulandı | Kısmen Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Anadolubank | `anadolubank_nestpay` | `AnadolubankNestpayGateway` | NestPay | XML, Form | Kısmen Doğrulandı | Kısmen Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Alternatif Bank | `alternatifbank_nestpay` | `AlternatifbankNestpayGateway` | NestPay | XML, Form | Kısmen Doğrulandı | Kısmen Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Türkiye Finans | `turkiyefinans_nestpay` | `TurkiyefinansNestpayGateway` | NestPay | XML, Form | Kısmen Doğrulandı | Kısmen Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| QNB PayFor | `qnb_payfor` | `QnbPayforGateway` | PayFor | XML, Form | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Enpara | `enpara_payfor` | `EnparaPayforGateway` | PayFor | XML, Form | Kısmen Doğrulandı | Kısmen Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Ziraat Katılım | `ziraat_katilim_payfor` | `ZiraatKatilimPayforGateway` | PayFor | XML, Form | Kısmen Doğrulandı | Kısmen Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Garanti BBVA | `garanti` | `GarantiGateway` | Independent | XML, Form | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| DenizBank | `denizbank` | `DenizbankGateway` | Independent | Form, XML | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Yapı Kredi | `yapikredi` | `YapikrediGateway` | PosNet | XML, Form | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Albaraka Türk | `albaraka` | `AlbarakaGateway` | PosNet V1 | JSON, REST, Form | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Kuveyt Türk | `kuveyt` | `KuveytGateway` | Independent | XML, Form | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Vakıf Katılım | `vakif_katilim` | `VakifKatilimGateway` | Independent | XML, Form | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |

### Operasyon doğrulama

| Sağlayıcı | Ödeme | 3D Secure | Ön Provizyon | Capture | İade | Kısmi İade | İptal | İşlem Sorgu | Taksit Sorgu | BIN Sorgu | Tekrarlayan Ödeme | Kart Saklama | Kayıtlı Kart ile Ödeme | Ödeme Linki | Webhook / Callback Doğrulama | Sadakat / Puan |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `vakifbank` | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi |
| `ziraat_payflex` | Uygulandı ve Test Edildi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Kısmen Uygulandı | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor |
| `isbank_payflex` | Uygulandı ve Test Edildi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Kısmen Uygulandı | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor |
| `akbank` | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor |
| `akbank_nestpay` | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor |
| `isbank_nestpay` | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor |
| `halkbank_nestpay` | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor |
| `ziraat_nestpay` | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor |
| `teb_nestpay` | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor |
| `qnb_nestpay` | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor |
| `ingbank_nestpay` | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor |
| `sekerbank_nestpay` | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor |
| `anadolubank_nestpay` | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor |
| `alternatifbank_nestpay` | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor |
| `turkiyefinans_nestpay` | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor |
| `qnb_payfor` | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor |
| `enpara_payfor` | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor |
| `ziraat_katilim_payfor` | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Uygulandı, Test Edilmedi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı, Test Edilmedi | Desteklenmiyor |
| `garanti` | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor |
| `denizbank` | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor |
| `yapikredi` | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor |
| `albaraka` | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor |
| `kuveyt` | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Uygulandı, Test Edilmedi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor |
| `vakif_katilim` | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı, Test Edilmedi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor |

## Ödeme kuruluşları

| Sağlayıcı | Gateway ID | Sınıf | Altyapı | Protokol | Birim test | Mock HTTP | Sandbox | Production | Resmi doküman |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| iyzico | `iyzico` | `IyzicoGateway` | Independent | JSON, REST | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulandı |
| PayTR | `paytr` | `PayTrGateway` | Independent | Form, REST | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Param | `param` | `ParamGateway` | Independent | SOAP, Form | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Tosla | `tosla` | `ToslaGateway` | Independent | JSON, REST | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Sipay | `sipay` | `SipayGateway` | Independent | JSON, REST | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Moka | `moka` | `MokaGateway` | Independent | JSON, REST | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Paratika | `paratika` | `ParatikaGateway` | Independent | JSON, REST, Form | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Paycell | `paycell` | `PaycellGateway` | Independent | JSON, REST | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |

### Operasyon doğrulama

| Sağlayıcı | Ödeme | 3D Secure | Ön Provizyon | Capture | İade | Kısmi İade | İptal | İşlem Sorgu | Taksit Sorgu | BIN Sorgu | Tekrarlayan Ödeme | Kart Saklama | Kayıtlı Kart ile Ödeme | Ödeme Linki | Webhook / Callback Doğrulama | Sadakat / Puan |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `iyzico` | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi |
| `paytr` | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor |
| `param` | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor |
| `tosla` | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı, Test Edilmedi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor |
| `sipay` | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı, Test Edilmedi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı, Test Edilmedi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor |
| `moka` | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı, Test Edilmedi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı, Test Edilmedi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor |
| `paratika` | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı, Test Edilmedi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor |
| `paycell` | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı, Test Edilmedi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor |

## Yemek kartları

| Sağlayıcı | Gateway ID | Sınıf | Altyapı | Protokol | Birim test | Mock HTTP | Sandbox | Production | Resmi doküman |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Setcard | `setcard` | `SetcardGateway` | Independent | REST, Form | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Multinet | `multinet` | `MultinetGateway` | Independent | REST, Form | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| TokenFlex | `tokenflex` | `TokenFlexGateway` | Independent | JSON, REST | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Metropol | `metropol` | `MetropolGateway` | Independent | JSON, REST | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Pluxee | `pluxee` | `PluxeeGateway` | Independent | SOAP | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |
| Ticket (Edenred) | `ticket` | `TicketGateway` | Independent | JSON, REST, Form | Doğrulandı | Doğrulandı | Doğrulanmadı | Doğrulanmadı | Doğrulanmadı |

### Operasyon doğrulama

| Sağlayıcı | Ödeme | 3D Secure | Ön Provizyon | Capture | İade | Kısmi İade | İptal | İşlem Sorgu | Taksit Sorgu | BIN Sorgu | Tekrarlayan Ödeme | Kart Saklama | Kayıtlı Kart ile Ödeme | Ödeme Linki | Webhook / Callback Doğrulama | Sadakat / Puan |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `setcard` | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor |
| `multinet` | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor |
| `tokenflex` | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor |
| `metropol` | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor |
| `pluxee` | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor |
| `ticket` | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Desteklenmiyor | Uygulandı ve Test Edildi | Desteklenmiyor |

## Sağlayıcı notları

### VakıfBank (`vakifbank`)

- Gateway sınıfı: `OmniPayment\Gateways\VakifbankPayflex\VakifbankPayflexGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/VakifbankPayflex/VakifbankPayflexGatewayTest.php`, `tests/PayFlex/PayFlexBanksTest.php`
- Sağlayıcı dokümanı: [readme/tr/vakifbank-payflex.md](vakifbank-payflex.md)
- 3D callback doğrulaması uygulanmış ve mock test edilmiştir. Webhook imza doğrulaması desteklenmez.
- PayFlex capture pozitif tutar ister.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Ziraat Bankası PayFlex (`ziraat_payflex`)

- Gateway sınıfı: `OmniPayment\Gateways\ZiraatPayflex\ZiraatPayflexGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/PayFlex/PayFlexBanksTest.php`
- Sağlayıcı dokümanı: [readme/tr/ziraat-payflex.md](ziraat-payflex.md)
- 3D callback doğrulaması ortak PayFlex gateway'inde vardır. Ziraat'e özel verify() mock kapsamı bulunamadı.
- queryRecurring() ve updateRecurring() exception fırlatır; yalnızca createRecurring() kullanılabilir.
- Bankaya özel mock testler şu anda satış, 3D form oluşturma ve VakıfBank'a özel desteklenmeyen işlemleri kapsar. Ziraat'e özel verify() mock kapsamı bulunamadı.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### İş Bankası PayFlex (`isbank_payflex`)

- Gateway sınıfı: `OmniPayment\Gateways\IsbankPayflex\IsbankPayflexGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/PayFlex/PayFlexBanksTest.php`
- Sağlayıcı dokümanı: [readme/tr/isbank-payflex.md](isbank-payflex.md)
- 3D callback doğrulaması ortak PayFlex gateway'inde vardır. İş Bankası'na özel verify() mock kapsamı bulunamadı.
- queryRecurring() ve updateRecurring() exception fırlatır; yalnızca createRecurring() kullanılabilir.
- Bankaya özel mock testler şu anda satış, sorgu ve desteklenmeyen taksit sorgusunu kapsar.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Akbank JSON (`akbank`)

- Gateway sınıfı: `OmniPayment\Gateways\Akbank\AkbankGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/Akbank/AkbankGatewayTest.php`, `tests/AkbankHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/akbank.md](akbank.md)
- Ortak ödeme callback doğrulaması uygulanmış ve mock test edilmiştir. Webhook imza doğrulaması desteklenmez.
- Kart ve 3D Secure, Akbank ortak ödeme sayfasında alınır. createThreeDForm() desteklenmez.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Akbank NestPay (`akbank_nestpay`)

- Gateway sınıfı: `OmniPayment\Gateways\AkbankNestpay\AkbankNestpayGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/AkbankNestpay/AkbankNestpayGatewayTest.php`, `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/akbank-nestpay.md](akbank-nestpay.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmıştır. Ayrı mock kapsamı Akbank NestPay için vardır. Diğer NestPay sarmalayıcılarında şu anda tam callback doğrulama testi değil, ortak form testleri vardır.
- İade, iptal, sorgu, capture, Non3D ve tekrarlayan ödeme XML API kullanıcısı ister.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### İş Bankası NestPay (`isbank_nestpay`)

- Gateway sınıfı: `OmniPayment\Gateways\IsbankNestpay\IsbankNestpayGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/isbank-nestpay.md](isbank-nestpay.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmıştır. Ayrı mock kapsamı Akbank NestPay için vardır. Diğer NestPay sarmalayıcılarında şu anda tam callback doğrulama testi değil, ortak form testleri vardır.
- Bu sarmalayıcı ortak NestPay protokolünü kullanır. Ayrı mock testler şu anda kayıt, endpoint ve ortak ödeme formu oluşturmayı kapsar.
- Ortak NestPay işlem testleri şu anda Akbank NestPay üzerinde çalışır.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Halkbank (`halkbank_nestpay`)

- Gateway sınıfı: `OmniPayment\Gateways\HalkbankNestpay\HalkbankNestpayGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/halkbank-nestpay.md](halkbank-nestpay.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmıştır. Ayrı mock kapsamı Akbank NestPay için vardır. Diğer NestPay sarmalayıcılarında şu anda tam callback doğrulama testi değil, ortak form testleri vardır.
- Bu sarmalayıcı ortak NestPay protokolünü kullanır. Ayrı mock testler şu anda kayıt, endpoint ve ortak ödeme formu oluşturmayı kapsar.
- Ortak NestPay işlem testleri şu anda Akbank NestPay üzerinde çalışır.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Ziraat NestPay (`ziraat_nestpay`)

- Gateway sınıfı: `OmniPayment\Gateways\ZiraatNestpay\ZiraatNestpayGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/ziraat-nestpay.md](ziraat-nestpay.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmıştır. Ayrı mock kapsamı Akbank NestPay için vardır. Diğer NestPay sarmalayıcılarında şu anda tam callback doğrulama testi değil, ortak form testleri vardır.
- Bu sarmalayıcı ortak NestPay protokolünü kullanır. Ayrı mock testler şu anda kayıt, endpoint ve ortak ödeme formu oluşturmayı kapsar.
- Ortak NestPay işlem testleri şu anda Akbank NestPay üzerinde çalışır.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### TEB (`teb_nestpay`)

- Gateway sınıfı: `OmniPayment\Gateways\TebNestpay\TebNestpayGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/teb-nestpay.md](teb-nestpay.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmıştır. Ayrı mock kapsamı Akbank NestPay için vardır. Diğer NestPay sarmalayıcılarında şu anda tam callback doğrulama testi değil, ortak form testleri vardır.
- Bu sarmalayıcı ortak NestPay protokolünü kullanır. Ayrı mock testler şu anda kayıt, endpoint ve ortak ödeme formu oluşturmayı kapsar.
- Ortak NestPay işlem testleri şu anda Akbank NestPay üzerinde çalışır.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### QNB NestPay (`qnb_nestpay`)

- Gateway sınıfı: `OmniPayment\Gateways\QnbNestpay\QnbNestpayGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/qnb-nestpay.md](qnb-nestpay.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmıştır. Ayrı mock kapsamı Akbank NestPay için vardır. Diğer NestPay sarmalayıcılarında şu anda tam callback doğrulama testi değil, ortak form testleri vardır.
- Bu sarmalayıcı ortak NestPay protokolünü kullanır. Ayrı mock testler şu anda kayıt, endpoint ve ortak ödeme formu oluşturmayı kapsar.
- Ortak NestPay işlem testleri şu anda Akbank NestPay üzerinde çalışır.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.
- Alias kayıtları: `finansbank_nestpay`

### ING (`ingbank_nestpay`)

- Gateway sınıfı: `OmniPayment\Gateways\IngbankNestpay\IngbankNestpayGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/ingbank-nestpay.md](ingbank-nestpay.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmıştır. Ayrı mock kapsamı Akbank NestPay için vardır. Diğer NestPay sarmalayıcılarında şu anda tam callback doğrulama testi değil, ortak form testleri vardır.
- Bu sarmalayıcı ortak NestPay protokolünü kullanır. Ayrı mock testler şu anda kayıt, endpoint ve ortak ödeme formu oluşturmayı kapsar.
- Ortak NestPay işlem testleri şu anda Akbank NestPay üzerinde çalışır.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Şekerbank (`sekerbank_nestpay`)

- Gateway sınıfı: `OmniPayment\Gateways\SekerbankNestpay\SekerbankNestpayGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/sekerbank-nestpay.md](sekerbank-nestpay.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmıştır. Ayrı mock kapsamı Akbank NestPay için vardır. Diğer NestPay sarmalayıcılarında şu anda tam callback doğrulama testi değil, ortak form testleri vardır.
- Bu sarmalayıcı ortak NestPay protokolünü kullanır. Ayrı mock testler şu anda kayıt, endpoint ve ortak ödeme formu oluşturmayı kapsar.
- Ortak NestPay işlem testleri şu anda Akbank NestPay üzerinde çalışır.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Anadolubank (`anadolubank_nestpay`)

- Gateway sınıfı: `OmniPayment\Gateways\AnadolubankNestpay\AnadolubankNestpayGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/anadolubank-nestpay.md](anadolubank-nestpay.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmıştır. Ayrı mock kapsamı Akbank NestPay için vardır. Diğer NestPay sarmalayıcılarında şu anda tam callback doğrulama testi değil, ortak form testleri vardır.
- Bu sarmalayıcı ortak NestPay protokolünü kullanır. Ayrı mock testler şu anda kayıt, endpoint ve ortak ödeme formu oluşturmayı kapsar.
- Ortak NestPay işlem testleri şu anda Akbank NestPay üzerinde çalışır.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Alternatif Bank (`alternatifbank_nestpay`)

- Gateway sınıfı: `OmniPayment\Gateways\AlternatifbankNestpay\AlternatifbankNestpayGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/alternatifbank-nestpay.md](alternatifbank-nestpay.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmıştır. Ayrı mock kapsamı Akbank NestPay için vardır. Diğer NestPay sarmalayıcılarında şu anda tam callback doğrulama testi değil, ortak form testleri vardır.
- Bu sarmalayıcı ortak NestPay protokolünü kullanır. Ayrı mock testler şu anda kayıt, endpoint ve ortak ödeme formu oluşturmayı kapsar.
- Ortak NestPay işlem testleri şu anda Akbank NestPay üzerinde çalışır.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Türkiye Finans (`turkiyefinans_nestpay`)

- Gateway sınıfı: `OmniPayment\Gateways\TurkiyefinansNestpay\TurkiyefinansNestpayGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/NestPay/NestPayBanksTest.php`, `tests/NestPayHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/turkiyefinans-nestpay.md](turkiyefinans-nestpay.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmıştır. Ayrı mock kapsamı Akbank NestPay için vardır. Diğer NestPay sarmalayıcılarında şu anda tam callback doğrulama testi değil, ortak form testleri vardır.
- Bu sarmalayıcı ortak NestPay protokolünü kullanır. Ayrı mock testler şu anda kayıt, endpoint ve ortak ödeme formu oluşturmayı kapsar.
- Ortak NestPay işlem testleri şu anda Akbank NestPay üzerinde çalışır.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### QNB PayFor (`qnb_payfor`)

- Gateway sınıfı: `OmniPayment\Gateways\QnbPayfor\QnbPayforGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/QnbPayfor/QnbPayforGatewayTest.php`, `tests/PayFor/PayForBanksTest.php`, `tests/PayForHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/qnb-payfor.md](qnb-payfor.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmıştır. Ayrı mock kapsamı QNB PayFor için vardır.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.
- Alias kayıtları: `finansbank_payfor`

### Enpara (`enpara_payfor`)

- Gateway sınıfı: `OmniPayment\Gateways\EnparaPayfor\EnparaPayforGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/PayFor/PayForBanksTest.php`, `tests/PayForHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/enpara-payfor.md](enpara-payfor.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmıştır. Ayrı mock kapsamı QNB PayFor için vardır.
- Bu sarmalayıcı ortak PayFor protokolünü kullanır. Ayrı mock testler şu anda kayıt, endpoint ve ortak ödeme formu oluşturmayı kapsar.
- Ortak PayFor işlem testleri şu anda QNB PayFor üzerinde çalışır.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Ziraat Katılım (`ziraat_katilim_payfor`)

- Gateway sınıfı: `OmniPayment\Gateways\ZiraatKatilimPayfor\ZiraatKatilimPayforGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/PayFor/PayForBanksTest.php`, `tests/PayForHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/ziraat-katilim-payfor.md](ziraat-katilim-payfor.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmıştır. Ayrı mock kapsamı QNB PayFor için vardır.
- Bu sarmalayıcı ortak PayFor protokolünü kullanır. Ayrı mock testler şu anda kayıt, endpoint ve ortak ödeme formu oluşturmayı kapsar.
- Ortak PayFor işlem testleri şu anda QNB PayFor üzerinde çalışır.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Garanti BBVA (`garanti`)

- Gateway sınıfı: `OmniPayment\Gateways\Garanti\GarantiGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/Garanti/GarantiGatewayTest.php`, `tests/GarantiHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/garanti.md](garanti.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmış ve mock test edilmiştir. Webhook imza doğrulaması desteklenmez.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### DenizBank (`denizbank`)

- Gateway sınıfı: `OmniPayment\Gateways\Denizbank\DenizbankGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/Denizbank/DenizbankGatewayTest.php`, `tests/InterPosHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/denizbank.md](denizbank.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmış ve mock test edilmiştir. Webhook imza doğrulaması desteklenmez.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Yapı Kredi (`yapikredi`)

- Gateway sınıfı: `OmniPayment\Gateways\Yapikredi\YapikrediGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/Yapikredi/YapikrediGatewayTest.php`, `tests/PosNetHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/yapikredi.md](yapikredi.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmış ve mock test edilmiştir. Webhook imza doğrulaması desteklenmez.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Albaraka Türk (`albaraka`)

- Gateway sınıfı: `OmniPayment\Gateways\Albaraka\AlbarakaGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/Albaraka/AlbarakaGatewayTest.php`
- Sağlayıcı dokümanı: [readme/tr/albaraka.md](albaraka.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmış ve mock test edilmiştir. Webhook imza doğrulaması desteklenmez.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Kuveyt Türk (`kuveyt`)

- Gateway sınıfı: `OmniPayment\Gateways\Kuveyt\KuveytGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/Kuveyt/KuveytGatewayTest.php`, `tests/KuveytHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/kuveyt.md](kuveyt.md)
- 3D callback doğrulaması uygulanmış ve mock test edilmiştir. Webhook imza doğrulaması desteklenmez.
- partialRefund() uygulanmıştır. Kuveyt için ayrı bir kısmi iade mock testi bulunamadı.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Vakıf Katılım (`vakif_katilim`)

- Gateway sınıfı: `OmniPayment\Gateways\VakifKatilim\VakifKatilimGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/VakifKatilim/VakifKatilimGatewayTest.php`, `tests/VakifKatilimHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/vakif-katilim.md](vakif-katilim.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmış ve mock test edilmiştir. Webhook imza doğrulaması desteklenmez.
- createCustomer(), updateCustomer() ve updateCard() exception fırlatır.
- partialRefund() uygulanmıştır. Vakıf Katılım için ayrı bir kısmi iade mock testi bulunamadı.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### iyzico (`iyzico`)

- Gateway sınıfı: `OmniPayment\Gateways\Iyzico\IyzicoGateway`
- Resmi dokümantasyon URL: https://docs.iyzico.com
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/Iyzico/IyzicoGatewayTest.php`, `tests/Iyzico/IyzicoServicesTest.php`, `tests/IyzicoHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/iyzico.md](iyzico.md)
- verifyWebhook() X-IYZ-SIGNATURE-V3 değerini doğrular ve mock test edilmiştir. 3D ve Checkout Form callback imzaları da doğrulanır. webhookAcknowledgement() desteklenmez.
- updateCard() exception fırlatır.
- Resmi İngilizce Link dokümanı PATCH ve DELETE kullanır. Resmi Türkçe Link sayfaları hâlâ eski POST varyantlarını gösterir. Bu SDK İngilizce dokümanı ve resmi PHP SDK'yı izler.
- reversal() POST /payment/cancel uç noktasına gider. PayPos teknik iptali payPos('init_reversal_transaction') kullanır.
- Refund to Balance, UCS, Cross Booking ve Basic BKM henüz uygulanmamıştır.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### PayTR (`paytr`)

- Gateway sınıfı: `OmniPayment\Gateways\PayTr\PayTrGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/PayTr/PayTrGatewayTest.php`
- Sağlayıcı dokümanı: [readme/tr/paytr.md](paytr.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmış ve mock test edilmiştir. webhookAcknowledgement() OK döner. PayTR verifyWebhook() imza doğrulaması uygulamaz.
- webhookAcknowledgement() OK döner; webhook imza doğrulaması değildir.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Param (`param`)

- Gateway sınıfı: `OmniPayment\Gateways\Param\ParamGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/Param/ParamGatewayTest.php`
- Sağlayıcı dokümanı: [readme/tr/param.md](param.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmış ve mock test edilmiştir. Webhook imza doğrulaması desteklenmez.
- updateCard() exception fırlatır.
- createCustomer() ve updateCustomer() yerel başarı döner.
- queryBin() ParamGateway üzerinde SupportsBinQuery yerine SupportsParamServices ile uygulanır.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Tosla (`tosla`)

- Gateway sınıfı: `OmniPayment\Gateways\Tosla\ToslaGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/Tosla/ToslaGatewayTest.php`
- Sağlayıcı dokümanı: [readme/tr/tosla.md](tosla.md)
- 3D ve ortak ödeme callback doğrulaması uygulanmış ve mock test edilmiştir. Webhook imza doğrulaması desteklenmez.
- preAuth() uygulanmıştır. Tosla için ayrı bir ön provizyon mock testi bulunamadı.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Sipay (`sipay`)

- Gateway sınıfı: `OmniPayment\Gateways\Sipay\SipayGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/Sipay/SipayGatewayTest.php`
- Sağlayıcı dokümanı: [readme/tr/sipay.md](sipay.md)
- 3D callback ve satış webhook hash doğrulaması verify() üzerinden uygulanmış ve mock test edilmiştir. verifyWebhook() desteklenmez.
- preAuth() ve partialRefund() uygulanmıştır. Bu iki işlem için ayrı Sipay mock testleri bulunamadı.
- verify() mock testleri satış webhook hash değerini de kapsar. Bu, ayrı bir verifyWebhook() API'si değil callback hash doğrulamasıdır.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Moka (`moka`)

- Gateway sınıfı: `OmniPayment\Gateways\Moka\MokaGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/Moka/MokaGatewayTest.php`
- Sağlayıcı dokümanı: [readme/tr/moka.md](moka.md)
- 3D callback doğrulaması uygulanmış ve mock test edilmiştir. webhookAcknowledgement() OK döner. Moka verifyWebhook() imza doğrulaması uygulamaz.
- preAuth() ve partialRefund() uygulanmıştır. Bu iki işlem için ayrı Moka mock testleri bulunamadı.
- verifyPaymentForm() uygulanmıştır. Ayrı bir ortak form doğrulama mock testi bulunamadı.
- webhookAcknowledgement() OK döner; webhook imza doğrulaması değildir.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Paratika (`paratika`)

- Gateway sınıfı: `OmniPayment\Gateways\Paratika\ParatikaGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/Paratika/ParatikaGatewayTest.php`, `tests/ParatikaHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/paratika.md](paratika.md)
- 3D callback doğrulaması uygulanmış ve mock test edilmiştir. Webhook imza doğrulaması desteklenmez.
- partialRefund() uygulanmıştır. Paratika için ayrı bir kısmi iade mock testi bulunamadı.
- verifyPaymentForm() uygulanmıştır. Ayrı bir ortak form doğrulama mock testi bulunamadı.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Paycell (`paycell`)

- Gateway sınıfı: `OmniPayment\Gateways\Paycell\PaycellGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/Paycell/PaycellGatewayTest.php`
- Sağlayıcı dokümanı: [readme/tr/paycell.md](paycell.md)
- 3D callback doğrulaması uygulanmış ve mock test edilmiştir. Webhook imza doğrulaması desteklenmez.
- Paycell müşteriyi msisdn ile tanımladığı için createCustomer() ve updateCustomer() yerel başarı döner.
- partialRefund() uygulanmıştır. Paycell için ayrı bir kısmi iade mock testi bulunamadı.
- tokenize() uygulanmıştır. pay() hâlâ kart PAN ister; daha önce alınan cardToken ile kayıtlı kart ödemesi desteklenmez.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Setcard (`setcard`)

- Gateway sınıfı: `OmniPayment\Gateways\Setcard\SetcardGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/Setcard/SetcardGatewayTest.php`, `tests/SetcardHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/setcard.md](setcard.md)
- Ortak ödeme callback hash doğrulaması uygulanmış ve mock test edilmiştir. Webhook imza doğrulaması desteklenmez.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Multinet (`multinet`)

- Gateway sınıfı: `OmniPayment\Gateways\Multinet\MultinetGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/Multinet/MultinetGatewayTest.php`, `tests/MultinetHashTest.php`
- Sağlayıcı dokümanı: [readme/tr/multinet.md](multinet.md)
- Ortak ödeme callback doğrulaması uygulanmış ve mock test edilmiştir. Webhook imza doğrulaması desteklenmez.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### TokenFlex (`tokenflex`)

- Gateway sınıfı: `OmniPayment\Gateways\TokenFlex\TokenFlexGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/TokenFlex/TokenFlexGatewayTest.php`
- Sağlayıcı dokümanı: [readme/tr/tokenflex.md](tokenflex.md)
- Webhook veya callback imza doğrulaması desteklenmez.
- cancel() Confirm öncesinde Rollback yapar.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Metropol (`metropol`)

- Gateway sınıfı: `OmniPayment\Gateways\Metropol\MetropolGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/Metropol/MetropolGatewayTest.php`
- Sağlayıcı dokümanı: [readme/tr/metropol.md](metropol.md)
- Webhook veya callback imza doğrulaması desteklenmez.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Pluxee (`pluxee`)

- Gateway sınıfı: `OmniPayment\Gateways\Pluxee\PluxeeGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/Pluxee/PluxeeGatewayTest.php`
- Sağlayıcı dokümanı: [readme/tr/pluxee.md](pluxee.md)
- Webhook veya callback imza doğrulaması desteklenmez.
- Müşteri, Pluxee mobil uygulamasında kayıtlı GSM ve mobil ödeme kodu ile öder.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.

### Ticket (Edenred) (`ticket`)

- Gateway sınıfı: `OmniPayment\Gateways\Ticket\TicketGateway`
- Resmi dokümantasyon URL: null
- Son doğrulama tarihi: null
- Kanıt testleri: `tests/Ticket/TicketGatewayTest.php`
- Sağlayıcı dokümanı: [readme/tr/ticket.md](ticket.md)
- Ortak ödeme callback doğrulaması uygulanmış ve mock test edilmiştir. Webhook imza doğrulaması desteklenmez.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Doğrulanmadı'dır.
- Mock HTTP testleri sandbox veya production doğrulaması değildir.
