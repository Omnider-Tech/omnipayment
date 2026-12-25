# iyzico

iyzico banka sanal POS’u değildir; harici ödeme kuruluşudur. SDK adı `iyzico`. Banka tablosuna dahil edilmez.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/iyzico.php`](../example/iyzico.php).

## Config

`api_key`, `secret_key`, `test_mode`, `timeout`, `locale` (`tr` / `en`), `client_ip`, `success_url` (`pay()` için gerekli), isteğe bağlı `error_url`, `api_base_url`, `buyer`, `billing_address`, `shipping_address`, `basket_items`, `enabled_installments`, `allow_non_secure`, `card_user_key`, `register_card`, `pricing_plan_reference_code`, `paypos_secret_key`, `paypos_base_url`, `merchant_id`.

## Tahsilat

- Tutar SDK’da minor unit’tir. iyzico’ya ondalık gider: `14990` → `"149.90"`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `CHF`, `NOK`, `RUB`. Verilmezse `TRY` gider. `TL`, `TRY` sayılır.
- `pay()` kart yoksa Checkout Form açar. Kart veya saklı kart token’ı varsa Non3D satış yapılır; bunun için `allow_non_secure` gerekir.
- 3D için `createThreeDForm()` / `verify()` kullanılır, ardından `pay()` `mpiTransactionId` ile tamamlanır.
- `buyer` zorunludur; istekte veya config içinde verilir.
- Aynı `order.id` ikinci kez kullanılmamalıdır.
- İade, iptal, sorgu ve capture `paymentId` ister. Kalem iadesi `transactionId` olarak `paymentTransactionId` alır.
- `verifyPaymentForm()` callback `token` ile Checkout Form sonucunu alır; callback yoksa boş `payload` ile `payment/detail` sorgusuna düşer.
- Taksitte müşteri iyzico sayfasında vade farkı öder. Sepet tutarı `price` ile kayıtlı tutara eşit olmalıdır; tahsil edilen `paidPrice` sepetten büyük olabilir. Fark `surchargeAmount`, taksitli toplam `vftAmount` olarak döner.

## Ek işlemler

Kart saklama `tokenize()` / `listCards()` / `deleteCard()` ile `/cardstorage` uçlarına gider. Taksit `queryInstallments()`, BIN `queryBin()` ile sorgulanır. Pay with iyzico `createPayWithIyzicoForm()`, Link / pazaryeri / raporlama / abonelik / PayPos / health check `PaymentClient` üzerindeki iyzico metotlarıyla çağrılır. PayPos, iyzico koleksiyonundaki Paynet SoftPOS uçlarıdır ve ayrı `paypos_secret_key` ister. `updateCard` desteklenmez.

İstekler `IYZWSv2` HMAC-SHA256 ile imzalanır; `secret_key` forma konmaz. Initialize cevabı `conversationId:token`, retrieve cevabı `paymentStatus:paymentId:currency:basketId:conversationId:paidPrice:price:token`, 3D callback `conversationData:conversationId:mdStatus:paymentId:status` ile doğrulanır.

Webhook `X-IYZ-SIGNATURE-V3` başlığı `verifyWebhook()` ile doğrulanır. Direct format `secretKey + iyziEventType + paymentId + paymentConversationId + status`, HPP format `secretKey + iyziEventType + iyziPaymentId + token + paymentConversationId + status`, abonelik `merchantId + secretKey + iyziEventType + subscriptionReferenceCode + orderReferenceCode + customerReferenceCode` kullanır. Abonelik bildiriminde `merchantId` yoksa config `merchant_id` gerekir. İmza özelliği iyzico hesabında açık olmalıdır. İptal ayrı `/payment/cancel` ucudur.

## Test ortamı

`test_mode` açıkken istekler iyzico sandbox ortamına gider, para çekilmez. API anahtarları sandbox panelinden alınır; herkese açık ortak anahtar yoktur. Checkout Form’da kart sayfada girilir. Non3D ve 3D API satışında test kartı istekte verilir.

| Alan | Değer |
|------|--------|
| API (`api_base_url`) | `https://sandbox-api.iyzipay.com` |
| Sandbox paneli | `https://sandbox-merchant.iyzipay.com` |
| Test kartı | `5528 7900 0000 0008`, son kullanma ileri bir tarih, CVV `123`, 3D şifresi `283126` |

Canlı API: `https://api.iyzipay.com`.
