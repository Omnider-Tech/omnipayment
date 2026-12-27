[English](../en/iyzico.md) | Türkçe

# iyzico

## Genel bakış

iyzico banka sanal POS’u değildir; harici ödeme kuruluşudur. SDK adı `iyzico`. Banka tablosuna dahil edilmez.

Ana tablo: [uyumluluk matrisi](compatibility.md). Kullanım: [`example/iyzico.php`](../../example/iyzico.php).

## Gateway ID

`iyzico`; `PaymentClient::iyzico()` veya `PaymentClient::make('iyzico')`.

## Altyapı

Independent

## Gereksinimler

PHP 8.2+, Composer ve sağlayıcının verdiği üye iş yeri kimlik bilgileri. Bkz. [test](testing.md) ve [güvenlik](security.md).

## Konfigürasyon

`api_key`, `secret_key`, `test_mode`, `timeout`, `locale` (`tr` / `en`), `client_ip`, `success_url` (`pay()` için gerekli), isteğe bağlı `error_url`, `api_base_url`, `buyer`, `billing_address`, `shipping_address`, `basket_items`, `enabled_installments`, `allow_non_secure`, `card_user_key`, `register_card`, `pricing_plan_reference_code`, `paypos_secret_key`, `paypos_base_url`, `merchant_id`.

## Kimlik doğrulama

Klasik iyzico API istekleri `IYZWSv2` HMAC-SHA256 ile imzalanır: `HMACSHA256(randomKey + uri.path + request.body, secretKey)`. `Authorization` başlığı `IYZWSv2` ve `apiKey:...&randomKey:...&signature:...` değerinin Base64 hâlidir; rastgele anahtar `x-iyzi-rnd` ile gider. Standart iyzico çağrıları yalnızca `api_key` ve `secret_key` ister. PayPos isteğe bağlıdır. PayPos agent çağrıları `paypos_secret_key` ile `Authorization: Basic` ve `PaynetMobile: 2` kullanır. PayPos satış, sorgulama ve teknik iptal `Session-Key` başlığını kullanır. Secret değerler ortak ödeme formuna konmaz.

Resmi PHP SDK `IyziAuthV2Generator` her modelin verdiği URI metnini hash’ler. Ödeme, kart saklama, blacklist, loyalty, BKM ve iade modelleri path verir. Link, raporlama, abonelik ve UCS modelleri tam URI verir; üretici sonra `/v2...` path’ini tutar ve query string’i düşürür. Aynı path, body, rastgele anahtar ve secret girdilerinde bu SDK aynı `Authorization` değerini üretir. `/v2` olmayan tam URI, path ile değiştirilemez. Resmi Checkout Form retrieve `/payment/iyzipos/checkoutform/auth/ecom/detail/` path’ini sondaki slash ile imzalar; resmi Pay with iyzico retrieve, güncel doküman ve bu SDK slash’siz path kullanır. Resmi Link oluşturma `/v2/iyzilink/products/` path’ini sondaki slash ile imzalar.

## Desteklenen işlemler

| İşlem | Destek |
| --- | --- |
| Satış (`pay`) | Evet |
| 3D Secure formu (`createThreeDForm`) | Evet |
| 3D Secure doğrulama (`verify`) | Evet |
| Ortak ödeme formu (`createPaymentForm`) | Evet |
| Ortak ödeme doğrulama (`verifyPaymentForm`) | Evet |
| Ön provizyon (`preAuth`) | Evet |
| Capture (`capture`) | Evet |
| İptal (`cancel`) | Evet |
| İade (`refund`) | Evet |
| Kısmi iade (`partialRefund`) | Evet |
| Teknik iptal (`reversal`) | Evet |
| Sorgu (`query`) | Evet |
| Detaylı sorgu (`queryDetailed`) | Evet |
| BIN sorgu (`queryBin`) | Evet |
| Taksit sorgu (`queryInstallments`) | Evet |
| Taksitli satış (`vftPay`) | Evet |
| Müşteri oluşturma (`createCustomer`) | Evet |
| Müşteri güncelleme (`updateCustomer`) | Evet |
| Kart saklama (`tokenize`) | Evet |
| Kart güncelleme (`updateCard`) | — |
| Kart listeleme (`listCards`) | Evet |
| Kart silme (`deleteCard`) | Evet |
| Kart doğrulama (`verifyCard`) | — |
| Kampanya sorgu (`queryCampaigns`) | — |
| Puan sorgu (`queryPoints`) | — |
| Puan ile satış (`payWithPoints`) | — |
| Tarım kart satışı (`agricultureSale`) | — |
| Tekrarlayan ödeme (`createRecurring`) | Evet |
| Tekrarlayan ödeme sorgu (`queryRecurring`) | Evet |
| Tekrarlayan ödeme güncelleme (`updateRecurring`) | Evet |
| Mutabakat (`settlement`) | Evet |
| OTP doğrulama (`verifyOtp`) | — |
| OTP yeniden gönderme (`resendOtp`) | — |
| Webhook imza doğrulama (`verifyWebhook`) | Evet |
| Webhook `OK` cevabı (`webhookAcknowledgement`) | — |

Tam liste için [uyumluluk matrisi](compatibility.md).

## Ödeme akışı

- Tutar SDK’da minor unit’tir. iyzico’ya ondalık gider: `14990` → `"149.90"`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `CHF`, `NOK`, `RUB`. Verilmezse `TRY` gider. `TL`, `TRY` sayılır.
- `pay()` kart yoksa Checkout Form açar. Kart veya saklı kart token’ı varsa Non3D satış yapılır; bunun için `allow_non_secure` gerekir.
- 3D için `createThreeDForm()` / `verify()` kullanılır, ardından `pay()` `mpiTransactionId` ile tamamlanır.
- `buyer` zorunludur; istekte veya config içinde verilir.
- Aynı `order.id` ikinci kez kullanılmamalıdır.
- İade, iptal, sorgu ve capture `paymentId` ister. Kalem iadesi `transactionId` olarak `paymentTransactionId` alır.
- `verifyPaymentForm()` callback `token` ile Checkout Form sonucunu alır; callback yoksa boş `payload` ile `payment/detail` sorgusuna düşer.
- Taksitte müşteri iyzico sayfasında vade farkı öder. Sepet tutarı `price` ile kayıtlı tutara eşit olmalıdır; tahsil edilen `paidPrice` sepetten büyük olabilir. Fark `surchargeAmount`, taksitli toplam `vftAmount` olarak döner.

## 3D Secure / ortak ödeme

`createThreeDForm()` / `verify()` desteklenir. `createPaymentForm()` / `verifyPaymentForm()` desteklenir.

## Callback ve webhook doğrulama

Ödemeyi başarılı saymadan önce callback’i sağlayıcı hash veya imzasıyla doğrulayın. Checkout Form retrieve ve 3D callback sağlayıcı `signature` değerini zorunlu tutar. Resmi yanıt imzası dokümanı her iki değeri listeler, resmi Checkout Form retrieve örneği `paymentStatus:paymentId:currency:basketId:conversationId:paidPrice:price:token` doğrular, resmi 3D callback örneği `conversationData:conversationId:mdStatus:paymentId:status` doğrular. Checkout Form retrieve şeması `signature` alanını yanıt nesnesinde isteğe bağlı gösterir; doğrulama bu alan olmadan çalışmadığı için bu SDK eksik imzayı yine reddeder. Webhook imza doğrulama ile webhook acknowledgement ayrı yeteneklerdir.

## İade ve iptal

`refund()` desteklenir. `partialRefund()` desteklenir. `cancel()` desteklenir. `reversal()` standart iyzico iptal ucu `POST /payment/cancel` ile `paymentId` kullanır. PayPos teknik iptali `payPos('init_reversal_transaction')` üzerinde kalır ve `session_key` ister.

## İşlem sorgulama

`query()` desteklenir. `queryDetailed()` de desteklenir.

## Sağlayıcıya özel işlemler

Kart saklama `tokenize()` / `listCards()` / `deleteCard()` ile `/cardstorage` uçlarına gider. Blacklist `addBlacklistedCard()`, `retrieveBlacklistedCard()` ve `removeBlacklistedCard()` kullanır. Loyalty sorgusu `inquireLoyalty()` kullanır; resmi loyalty servisi yalnızca sorgulama olduğu için `queryPoints()` / `payWithPoints()` desteklenmez. Taksit `queryInstallments()`, BIN `queryBin()` ile sorgulanır. Pay with iyzico `createPayWithIyzicoForm()` kullanır. BKM `initializeBkm()` (`POST /payment/bkm/initialize`) ve `retrieveBkm()` (`POST /payment/bkm/auth/detail`) ile çağrılır. Link / pazaryeri / raporlama / abonelik / PayPos / health check `PaymentClient` üzerindeki iyzico metotlarıyla çağrılır. Link güncelleme `PUT`, durum `PATCH /v2/iyzilink/products/{token}/status/{status}`, silme `DELETE /v2/iyzilink/products/{token}` kullanır. PayPos, Paynet App2App uçlarını kullanır. `get_auth_key` ve `logout` için `paypos_secret_key` gerekir. Satış, sorgulama ve PayPos teknik iptali `session_key` ister. `updateCard` desteklenmez.

İstekler `IYZWSv2` HMAC-SHA256 ile imzalanır; `secret_key` forma konmaz. Initialize cevabı `conversationId:token`, retrieve cevabı `paymentStatus:paymentId:currency:basketId:conversationId:paidPrice:price:token`, 3D callback `conversationData:conversationId:mdStatus:paymentId:status` ile doğrulanır. Eksik retrieve veya 3D callback imzası reddedilir.

Webhook `X-IYZ-SIGNATURE-V3` başlığı `verifyWebhook()` ile doğrulanır. Direct format `secretKey + iyziEventType + paymentId + paymentConversationId + status`, HPP format `secretKey + iyziEventType + iyziPaymentId + token + paymentConversationId + status`, abonelik `merchantId + secretKey + iyziEventType + subscriptionReferenceCode + orderReferenceCode + customerReferenceCode` kullanır. Abonelik bildiriminde `merchantId` yoksa config `merchant_id` gerekir. İmza özelliği iyzico hesabında açık olmalıdır. İptal ayrı `/payment/cancel` ucudur.

## Desteklenen para birimleri

TRY, USD, EUR, GBP, CHF, NOK, RUB (`IyzicoCurrency`). Bkz. [para birimleri](currencies.md). Ortak dönüşüm JPY dahil şu anda iki ondalık kullanır.

## Hata yönetimi

Hatalar `OmniPayment\Exceptions\GatewayException` veya işleme özel alt sınıf fırlatır. `getMessage()` ve sanitize edilmiş `context()` incelenir.

## Güvenlik notları

PAN, CVV, şifre veya ham callback payload’ını loglamayın. 3D form `fields` alanları, üye işyerinin sağlayıcıya POST etmesi gerektiği için kart verisi içerebilir. Bkz. [güvenlik](security.md).

## Sandbox ve production

`test_mode` açıkken istekler iyzico sandbox ortamına gider, para çekilmez. API anahtarları sandbox panelinden alınır; herkese açık ortak anahtar yoktur. Checkout Form’da kart sayfada girilir. Non3D ve 3D API satışında test kartı istekte verilir.

| Alan | Değer |
|------|--------|
| API (`api_base_url`) | `https://sandbox-api.iyzipay.com` |
| Sandbox paneli | `https://sandbox-merchant.iyzipay.com` |
| Test kartı | `5528 7900 0000 0008`, son kullanma ileri bir tarih, CVV `123`, 3D şifresi `283126` |

Canlı API: `https://api.iyzipay.com`.

PayPos test API: `https://pts-api.paynet.com.tr`. PayPos canlı API: `https://api.paynet.com.tr`.

## PHP örnekleri

[`example/iyzico.php`](../../example/iyzico.php)

## Test ve doğrulama durumu

| Durum | Değer |
| --- | --- |
| Implemented | Yes |
| Mock Tested | Yes |
| Sandbox Verified | Not Verified |
| Production Verified | Not Verified |

Mock HTTP testleri sandbox veya production doğrulaması anlamına gelmez.

## Resmi API dokümantasyonu

Resmi PHP SDK: [https://github.com/iyzico/iyzipay-php](https://github.com/iyzico/iyzipay-php). Resmi dokümantasyon: [https://docs.iyzico.com](https://docs.iyzico.com). Postman koleksiyonu tek başına kapsam kaynağı değildir. Bir servis yalnızca resmi PHP SDK ve güncel doküman birlikte güncel, kullanılabilir bir ödeme işlemi gösterdiğinde eklenir.

## Resmi PHP SDK karşılaştırması

| Servis | Endpoint | HTTP metodu | Resmi SDK | OmniPayment | Test durumu | Eklenmeme gerekçesi |
| --- | --- | --- | --- | --- | --- | --- |
| BIN kontrol | `/payment/bin/check` | POST | Evet | Evet | Mock Tested | |
| Taksit | `/payment/iyzipos/installment` | POST | Evet | Evet | Mock Tested | |
| Non-3DS ödeme | `/payment/auth` | POST | Evet | Evet | Mock Tested | |
| Ödeme detayı | `/payment/detail` | POST | Evet | Evet | Mock Tested | |
| 3DS başlatma | `/payment/3dsecure/initialize` | POST | Evet | Evet | Mock Tested | |
| 3DS auth | `/payment/3dsecure/auth` | POST | Evet | Evet, tamamlama `/payment/v2/3dsecure/auth` kullanır | Mock Tested | |
| 3DS v2 auth | `/payment/v2/3dsecure/auth` | POST | Evet | Evet | Mock Tested | |
| Ön provizyon | `/payment/preauth` | POST | Evet | Evet | Mock Tested | |
| 3DS ön provizyon başlatma | `/payment/3dsecure/initialize/preauth` | POST | Evet | Evet | Mock Tested | |
| Capture | `/payment/postauth` | POST | Evet | Evet | Mock Tested | |
| Checkout Form başlatma | `/payment/iyzipos/checkoutform/initialize/auth/ecom` | POST | Evet | Evet | Mock Tested | |
| Checkout Form ön provizyon başlatma | `/payment/iyzipos/checkoutform/initialize/preauth/ecom` | POST | Evet | Evet | Mock Tested | |
| Checkout Form sorgulama | `/payment/iyzipos/checkoutform/auth/ecom/detail` | POST | Evet | Evet | Mock Tested | |
| Pay with iyzico başlatma | `/payment/pay-with-iyzico/initialize` | POST | Evet | Evet | Mock Tested | |
| İptal | `/payment/cancel` | POST | Evet | Evet | Mock Tested | |
| Kalem iadesi | `/payment/refund` | POST | Evet | Evet | Mock Tested | |
| Tutar bazlı iade | `/v2/payment/refund` | POST | Evet | Evet | Mock Tested | |
| Kart saklama oluşturma | `/cardstorage/card` | POST | Evet | Evet | Mock Tested | |
| Kart saklama listeleme | `/cardstorage/cards` | POST | Evet | Evet | Mock Tested | |
| Kart saklama silme | `/cardstorage/card` | DELETE | Evet | Evet | Mock Tested | |
| Blacklist ekleme | `/cardstorage/blacklist/card` | POST | Evet | Evet | Mock Tested | |
| Blacklist sorgulama | `/cardstorage/blacklist/card/retrieve` | POST | Evet | Evet | Mock Tested | |
| Blacklist kaldırma | `/cardstorage/blacklist/card/inactive` | POST | Evet | Evet | Mock Tested | |
| Loyalty sorgulama | `/payment/loyalty/inquire` | POST | Evet | Evet | Mock Tested | |
| BKM başlatma | `/payment/bkm/initialize` | POST | Evet | Evet | Mock Tested | |
| BKM sorgulama | `/payment/bkm/auth/detail` | POST | Evet | Evet | Mock Tested | |
| Alt üye işyeri oluşturma | `/onboarding/submerchant` | POST | Evet | Evet | Mock Tested | |
| Alt üye işyeri güncelleme | `/onboarding/submerchant` | PUT | Evet | Evet | Mock Tested | |
| Alt üye işyeri sorgulama | `/onboarding/submerchant/detail` | POST | Evet | Evet | Mock Tested | |
| Pazaryeri onay | `/payment/iyzipos/item/approve` | POST | Evet | Evet | Mock Tested | |
| Pazaryeri red | `/payment/iyzipos/item/disapprove` | POST | Evet | Evet | Mock Tested | |
| Ödeme kalemi güncelleme | `/payment/item` | PUT | Evet | Evet | Mock Tested | |
| Link oluşturma | `/v2/iyzilink/products` | POST | Evet | Evet | Mock Tested | |
| Hızlı Link oluşturma | `/v2/iyzilink/fast-link/products` | POST | Evet | Evet | Mock Tested | |
| Link güncelleme | `/v2/iyzilink/products/{token}` | PUT | Evet | Evet | Mock Tested | |
| Link durumu | `/v2/iyzilink/products/{token}/status/{status}` | PATCH | Evet | Evet | Mock Tested | |
| Link arama | `/v2/iyzilink/products` | GET | Evet | Evet | Mock Tested | |
| Link sorgulama | `/v2/iyzilink/products/{token}` | GET | Evet | Evet | Mock Tested | |
| Link silme | `/v2/iyzilink/products/{token}` | DELETE | Evet | Evet | Mock Tested | |
| Rapor detayı | `/v2/reporting/payment/details` | GET | Evet | Evet | Mock Tested | |
| Rapor işlemleri | `/v2/reporting/payment/transactions` | GET | Evet | Evet | Mock Tested | |
| Rapor scroll | `/v2/reporting/payment/scroll-transactions` | GET | Evet | Evet | Mock Tested | |
| Tamamlanan ödemeler | `/reporting/settlement/payoutcompleted` | POST | Evet | Evet | Mock Tested | |
| Geri dönen ödemeler | `/reporting/settlement/bounced` | POST | Evet | Evet | Mock Tested | |
| Abonelik API | `/v2/subscription/...` | GET/POST/PUT/DELETE | Evet | Evet, `subscriptionRequest()` | Mock Tested | |
| Health check | `/payment/test` | GET | Evet | Evet | Mock Tested | |
| Refund to Balance | `/payment/refund-to-balance/init` | POST | Evet | Hayır | Eklenmedi | Güncel doküman `/payment/iyzipos/item/approve` yazar; bu pazaryeri onay ucudur. SDK ucu güncel dokümanla doğrulanamaz. |
| Cross booking send | `/crossbooking/send` | POST | Evet | Hayır | Eklenmedi | Güncel doküman ve limit tablosu bu ucu listelemez. |
| Cross booking receive | `/crossbooking/receive` | POST | Evet | Hayır | Eklenmedi | Güncel doküman ve limit tablosu bu ucu listelemez. |
| UCS initialize | `/v2/ucs/init` | POST | Evet | Hayır | Eklenmedi | Güncel doküman bu ucu listelemez. |
| Basic BKM başlatma | `/payment/bkm/initialize/basic` | POST | Evet | Hayır | Eklenmedi | Güncel doküman yalnızca standart BKM listeler. |
| Basic BKM sorgulama | `/payment/bkm/auth/detail/basic` | POST | Evet | Hayır | Eklenmedi | Güncel doküman yalnızca standart BKM listeler. |
| Basic ödeme | `/payment/auth/basic` | POST | Evet | Hayır | Eklenmedi | Connector/basic akışı güncel ödeme dokümanında yoktur. |
| Basic ön provizyon | `/payment/preauth/basic` | POST | Evet | Hayır | Eklenmedi | Connector/basic akışı güncel ödeme dokümanında yoktur. |
| Basic capture | `/payment/postauth/basic` | POST | Evet | Hayır | Eklenmedi | Connector/basic akışı güncel ödeme dokümanında yoktur. |
| Basic 3DS başlatma | `/payment/3dsecure/initialize/basic` | POST | Evet | Hayır | Eklenmedi | Connector/basic akışı güncel ödeme dokümanında yoktur. |
| Basic 3DS ön provizyon başlatma | `/payment/3dsecure/initialize/preauth/basic` | POST | Evet | Hayır | Eklenmedi | Connector/basic akışı güncel ödeme dokümanında yoktur. |
| Basic 3DS auth | `/payment/3dsecure/auth/basic` | POST | Evet | Hayır | Eklenmedi | Connector/basic akışı güncel ödeme dokümanında yoktur. |
| APM başlatma | `/payment/apm/initialize` | POST | Evet | Hayır | Eklenmedi | Bu SDK’nın kullandığı güncel kart/checkout ödeme yüzeyinde yoktur. |
| APM sorgulama | `/payment/apm/retrieve` | POST | Evet | Hayır | Eklenmedi | Bu SDK’nın kullandığı güncel kart/checkout ödeme yüzeyinde yoktur. |
| Üye işyeri karşılamalı iade | `/payment/iyzipos/refund/merchant/charge` | POST | Evet | Hayır | Eklenmedi | Pazaryeri merchant-charge iadesi mevcut OmniPayment iade metotlarının dışındadır. |
| Settlement to balance | `/payment/settlement-to-balance/init` | POST | Evet | Hayır | Eklenmedi | Güncel doküman bu ucu listelemez. |
| C2C alt üye işyeri | `/onboarding/settlement-to-balance/submerchant` | POST | Evet | Hayır | Eklenmedi | Güncel doküman bu ucu listelemez. |
| C2C alt üye işyeri doğrulama | `/onboarding/settlement-to-balance/submerchant/verify` | POST | Evet | Hayır | Eklenmedi | Güncel doküman bu ucu listelemez. |
| Plus taksit | `/payment/auth` | POST | Evet | Hayır | Eklenmedi | Mevcut auth ucunu Plus’a özel payload ile kullanır; ayrı güncel servis olarak belgelenmez. |
| Pay with iyzico widget | `/v1/pay-with-iyzico/widget/init` | POST | Evet | Hayır | Eklenmedi | Güncel doküman Pay with iyzico initialize’ı kapsar, widget uçlarını kapsamaz. |
| Pay with iyzico widget plan | `/v1/pay-with-iyzico/widget/credit/payment-plan` | POST | Evet | Hayır | Eklenmedi | Güncel doküman bu ucu listelemez. |
| Iyziup form başlatma | `/v1/iyziup/form/initialize` | POST | Evet | Hayır | Eklenmedi | Eski Iyziup akışı; güncel doküman Checkout Form kullanır. |
| Iyziup form sorgulama | `/v1/iyziup/form/order/retrieve` | POST | Evet | Hayır | Eklenmedi | Eski Iyziup akışı; güncel doküman Checkout Form kullanır. |
| Protected overlay script | `/v1/iyziup/protected/shop/detail/overlay-script` | POST | Evet | Hayır | Eklenmedi | Eski protected-shop yardımcısıdır; ödeme işlemi değildir. |
| Taksit HTML | `/payment/iyzipos/installment/html/horizontal` | POST | Evet | Hayır | Eklenmedi | HTML yardımcısıdır; taksit oranları zaten `/payment/iyzipos/installment` kullanır. |
| Webhook bildirim güncelleme | `/payment/notification/update` | POST | Evet | Hayır | Eklenmedi | Hesap webhook URL güncellemesi ödeme yürütmesinin dışındadır. |
| Universal Card Storage consumer | resmi SDK consumer uçları | POST | Evet | Hayır | Eklenmedi | Güncel doküman UCS/consumer kart saklama uçlarını listelemez. |

## Bilinen sınırlamalar

- Yetenek desteği yukarıdaki tabloyla sınırlıdır.
- Ortak tutar dönüşümü JPY dahil her para biriminde iki ondalık kullanır.
- SDK idempotency anahtarı veya kalıcı callback replay koruması sağlamaz.
- Sandbox ve production doğrulama durumu Not Verified’dır.
- Resmi İngilizce Link dokümanı `PATCH` ve `DELETE` kullanır. Resmi Türkçe Link sayfaları hâlâ eski `POST` varyantlarını gösterir. Bu SDK İngilizce dokümanı ve resmi PHP SDK’yı izler.
- `reversal()` artık standart iyzico `POST /payment/cancel` ucuna gider. PayPos teknik iptali `payPos('init_reversal_transaction')` kullanır.
- Resmi PHP SDK Checkout Form retrieve path’ini sondaki slash ile imzalar. Bu SDK güncel dokümandaki slash’siz path’i izler.
- Refund to Balance, UCS, Cross Booking ve Basic BKM karşılaştırma tablosundaki gerekçelerle eklenmedi.
