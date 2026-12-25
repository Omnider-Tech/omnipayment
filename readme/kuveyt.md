# Kuveyt Türk

Kuveyt POS sanal POS’udur. SDK adı `kuveyt`. 3D Model kullanır: `createThreeDForm()` kart ister; banka HTML döner.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/kuveyt.php`](../example/kuveyt.php).

## Config

`merchant_id`, `customer_id`, `username`, `password`, `test_mode`, `timeout`, `client_ip`, isteğe bağlı fatura / e-posta / telefon alanları, `allow_non_secure`, `payment_url`, `query_url`.

## Tahsilat

- Tutar SDK’da minor unit’tir: `14990`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`. `KuveytCurrency` değerini alır; verilmezse `TRY` gider. `TL`, `TRY` sayılır. Bankaya 4 haneli kod gider: `0949`, `0840`, `0978`.
- Hash SHA-1 + Base64’tür; `password` XML’e konmaz.
- `createThreeDForm()` bankanın HTML’ini döner.
- Callback `AuthenticationResponse` altındadır.
- `verify()` `AuthenticationResponse` hash’ini doğrular ve MD döner.
- Tahsilat `pay()` ile `mpiTransactionId` üzerinden tamamlanır.
- Non-secure satış `allow_non_secure` ister.
- İade, iptal ve sorgu SOAP kullanır.

## Uçlar

| Ortam | Ödeme | SOAP |
|-------|-------|------|
| Test | `https://boatest.kuveytturk.com.tr/boa.virtualpos.services/Home` | `https://boatest.kuveytturk.com.tr/BOA.Integration.WCFService/BOA.Integration.VirtualPos/VirtualPosService.svc/Basic` |
| Canlı | `https://sanalpos.kuveytturk.com.tr/ServiceGateWay/Home` | `https://boa.kuveytturk.com.tr/BOA.Integration.WCFService/BOA.Integration.VirtualPos/VirtualPosService.svc/Basic` |

## Test ortamı

`test_mode` açıkken istekler Kuveyt Türk’ün test ortamına gider, para çekilmez. Kart üye iş yeri 3D formunda girilir.

| Alan | Değer |
|------|--------|
| Mağaza no (`merchant_id`) | `496` |
| Müşteri no (`customer_id`) | `400235` |
| API kullanıcısı (`username`) | `apitest` |
| API şifresi (`password`) | `api123` |
| Test kartı | `5188 9619 3919 2544`, son kullanma `06/25`, CVV `929`, 3D şifresi `123456` |
