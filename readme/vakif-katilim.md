# Vakıf Katılım

Vakıf Katılım sanal POS’udur. SDK adı `vakif_katilim`. 3D Model API’de kart üye işyerinde alınır; ortak ödeme sayfasında kart banka formunda alınır.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/vakif_katilim.php`](../example/vakif_katilim.php).

## Config

`merchant_id`, `customer_id`, `username`, `password`, isteğe bağlı `sub_merchant_id`, `test_mode`, `timeout`, `client_ip`, `success_url` / `error_url` (3D Model / ortak ödeme `pay()` ve 3D provizyon için gerekli), isteğe bağlı `payment_url` / `api_base_url`, `allow_non_secure`, `mail_order`, `payment_type` (`1` satış, `2` fatura), `identity_tax_number` (sigorta mail order).

## Tahsilat

- Tutar SDK’da minor unit’tir: `14990`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`. `VakifKatilimCurrency` değerini alır; verilmezse `TRY` gider. `TL`, `TRY` sayılır. Bankaya 4 haneli kod gider: `0949`, `0840`, `0978`, `0826`, `0392`, `0810`.
- `createThreeDForm()` kart ister; XML `ThreeDModelPayGate` adresine gider ve banka HTML döner.
- `verify()` 3D dönüşünü doğrular ve `MD` değerini `mpiTransactionId` olarak verir. Tahsilat `pay()` ile `mpiTransactionId` gönderilerek `ThreeDModelProvisionGate` üzerinden tamamlanır.
- Kart yoksa `pay()` ve `createPaymentForm()` ortak ödeme formunu üretir.
- Kart ile `pay()` varsayılan olarak 3D Model form üretir. `mail_order` açıksa açık kart `MailOrderSale` (`TransactionSecurity=1`) kullanılır. `allow_non_secure` açıksa `Non3DPayGate` (`TransactionSecurity=5`) kullanılır. İkisi birden açıksa mail order seçilir.
- Sigorta mail order: kart numarası `123456*7890` biçimindeyse `MailOrderSale` gider; `identity_tax_number` TCKN/VKN olarak `IdentityTaxNumber` alanına yazılır.
- Fatura ödemesi için `payment_type` `2` gönderilir. İptalde `PaymentType` `3` olur. Bu uçlar yetkili üye işyerleri içindir.
- Ortak ödeme formunda `HashPassword`, `HashData` ve `TransactionSecurity=3` gider; açık `password` konmaz.
- `verifyPaymentForm()` callback’i doğrular; MD varsa provizyon alır, ardından sipariş sorgular. `MerchantOrderId` ve varsa `HashData` doğrulanır.
- `query()` sipariş numarasıyla `SelectOrderByMerchantOrderId` çağırır. `startDate` ve `endDate` verilirse `SelectOrder` kullanılır; aralık en fazla 90 gündür. `amount` alt/üst limit, `authCode` `ProvNumber`, `orderId` `OrderNo` olur. Birden fazla `OrderContract` `transactions` listesine yazılır.
- `queryDetailed()` sipariş numarasıyla `SelectOrder` çağırır ve hareket satırlarını okur. `LastOrderStatus=5` veya `DrawbackAmount` iade, `LastOrderStatus=6` iptaldir.
- Sorgu tutarı `FirstAmount` ondalık TL gelir; SDK bunu minor unit’e çevirir.
- `preAuth()` kart ile `PreAuthorizaten` çağırır. Capture tutarı yetkili tutara eşitse `PreAuthorizationClose`, küçükse `PreAuthorizationPartialClose` kullanır.
- Sorgu durumu `authorized` ise `cancel()` `PreAuthorizationReversal`, `refund()` `PreAuthorizationDrawBack` çağırır. Satış iptali `SaleReversal`, iade `DrawBack` kullanır.
- İptal, iade ve capture önce sorgu yapıp `OrderId` alır.
- Kart saklama: `tokenize()` `CardSave` ile `CardGuid` alır (`panCode`). `listCards()` `CardSelectAll` kullanır; `panCode` verilirse `CardSelect` çağrılır. `deleteCard()` `CardDelete` çağırır. Bankada müşteri oluşturma ve kart güncelleme yoktur.
- Kayıtlı kart satışı `pay()` ile `panCode` (`CardGuid`) gönderilince `MailOrderSale` üzerinden yapılır.

## Uçlar

| Yüzey | Uç |
|-------|-----|
| Ortak ödeme | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/CommonPaymentPage/CommonPaymentPage` |
| 3D Model | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/ThreeDModelPayGate` |
| 3D provizyon | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/ThreeDModelProvisionGate` |
| Non3D satış | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/Non3DPayGate` |
| Mail order | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/MailOrderSale` |
| Ön provizyon | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/PreAuthorizaten` |
| Ön provizyon kapama | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/PreAuthorizationClose` |
| Ön provizyon kısmi kapama | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/PreAuthorizationPartialClose` |
| Ön provizyon iptali | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/PreAuthorizationReversal` |
| Ön provizyon iadesi | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/PreAuthorizationDrawBack` |
| Satış iptali | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/SaleReversal` |
| İade | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/DrawBack` |
| Kısmi iade | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/PartialDrawBack` |
| Tarih aralıklı sipariş listesi | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/SelectOrder` |
| Sipariş sorgu | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/SelectOrderByMerchantOrderId` |
| Sipariş hareket dökümü | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/SelectOrder` |
| Kart saklama | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/CardSave` |
| Kart sorgulama | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/CardSelect` |
| Kart listeleme | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/CardSelectAll` |
| Kart silme | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/CardDelete` |
| Kayıtlı kart satış | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/MailOrderSale` |
| API | `https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home` |

Bankanın herkese açık test hesabı yoktur; test mağazası bankadan istenir.
