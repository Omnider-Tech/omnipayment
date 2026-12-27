[English](../en/currencies.md) | Türkçe

# Para birimleri

Public istek tutarları **minor unit** tamsayıdır. İki ondalıklı para birimlerinde `1050`, `10.50` anlamına gelir.

Ortak yardımcılar `OmniPayment\Support\Currency` içindedir:

| ISO 4217 | Numeric |
| --- | --- |
| `TRY` | `949` |
| `USD` | `840` |
| `EUR` | `978` |
| `GBP` | `826` |
| `JPY` | `392` |

`Currency::toDecimal()` her zaman 100’e böler ve iki ondalık üretir. `Currency::toMinor()` her zaman 100 ile çarpar. **JPY bu nedenle iki ondalıklı gibi dönüştürülür.** Sağlayıcı enum’ları `JPY` kabul edebilir; ortak dönüşüm ISO 4217 sıfır ondalıklı JPY davranışını uygulamaz. Bu dokümantasyon görevi currency kaynak kodunu değiştirmez.

Aşağıdaki sağlayıcı enum’ları `TL` değerini `TRY` sayar. Param ayrıca `TRL` kabul eder. Paycell ayrıca `99` kabul eder.

## Sağlayıcı desteği

| Sağlayıcı | Gateway ID | Enum | Kabul edilen kodlar | Sağlayıcıya giden |
| --- | --- | --- | --- | --- |
| Ortak yardımcı | — | `Currency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY` | Çağıranın kullandığı ISO alpha veya numeric |
| VakıfBank / Ziraat PayFlex / İş Bankası PayFlex | `vakifbank`, `ziraat_payflex`, `isbank_payflex` | `PayFlexCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`; `TL` → `TRY` | Numeric `949`, `840`, `978`, `826`, `392` |
| NestPay bankaları | `*_nestpay` | `NestPayCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`; `TL` → `TRY` | Numeric `949`, `840`, `978`, `826`, `392`, `643` |
| PayFor bankaları | `*_payfor` | `PayForCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`; `TL` → `TRY` | Numeric `949`, `840`, `978`, `826`, `392`, `643` |
| Akbank JSON | `akbank` | `AkbankCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`; `TL` → `TRY` | Numeric `949`, `840`, `978`, `826`, `392` |
| Garanti BBVA | `garanti` | `GarantiCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`; boş veya `TL` → `TRY` | Numeric `949`, `840`, `978`, `826`, `392`, `810` |
| DenizBank | `denizbank` | `DenizbankCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`; `TL` → `TRY` | Numeric `949`, `840`, `978`, `826`, `392` |
| Yapı Kredi | `yapikredi` | `PosNetCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`; `TL` → `TRY` | Banka kodları `TL`, `US`, `EU`, `GB`, `JP` |
| Albaraka Türk | `albaraka` | `PosNetV1Currency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`; `TL` → `TRY` | Banka kodları `TL`, `US`, `EU`, `GB`, `JP` |
| Kuveyt Türk | `kuveyt` | `KuveytCurrency` | `TRY`, `USD`, `EUR`; boş veya `TL` → `TRY` | 4 haneli `0949`, `0840`, `0978` |
| Vakıf Katılım | `vakif_katilim` | `VakifKatilimCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`; boş veya `TL` → `TRY` | 4 haneli `0949`, `0840`, `0978`, `0826`, `0392`, `0810` |
| iyzico | `iyzico` | `IyzicoCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `CHF`, `NOK`, `RUB`; `TL` → `TRY` | ISO alpha. `JPY` yok |
| PayTR | `paytr` | `PayTrCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `RUB`; `TL` → `TRY` | `TRY`, `TL` olarak gider |
| Param | `param` | `ParamCurrency` | `TRY`, `USD`, `EUR`, `GBP`; `TL` veya `TRL` → `TRY` | Sağlayıcı kodları `1000`, `1001`, `1002`, `1003` |
| Tosla | `tosla` | `ToslaCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`; `TL` → `TRY` | Numeric `949`, `840`, `978`, `826`, `392`, `643` |
| Sipay | `sipay` | `SipayCurrency` | `TRY`, `USD`, `EUR`; boş veya `TL` → `TRY` | ISO alpha |
| Moka | `moka` | `MokaCurrency` | `TRY`, `USD`, `EUR`, `GBP`; boş, `TL` veya `TRY` → `TL` | `TRY`, `TL` olarak gider |
| Paratika | `paratika` | `ParatikaCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`; boş veya `TL` → `TRY` | ISO alpha |
| Paycell | `paycell` | `PaycellCurrency` | `TRY`, `USD`, `EUR`, `GBP`; boş, `TL` veya `99` → `TRY` | ISO alpha |
| Yemek kartları | `setcard`, `multinet`, `tokenflex`, `metropol`, `pluxee`, `ticket` | — | Yalnızca `TRY` | Sağlayıcıya özel tutar kodlaması; sağlayıcı dokümanına bakın |

## Tutar kodlama notları

- NestPay, PayFlex, PayFor, Garanti, DenizBank, iyzico ve bazı ödeme kuruluşları minor unit tamsayıdan türetilmiş ondalık string gönderir.
- PosNet, PosNet V1, Kuveyt Türk ve PayTR iFrame minor unit gönderir.
- Yemek kartı kodlamaları farklıdır: Setcard ondalık string, Multinet `1000TRY`, TokenFlex OAS minor unit kullanır. Sağlayıcı dokümanına bakın.

## JPY sınırlaması

ISO 4217, JPY için 0 minor unit tanımlar. OmniPayment public tutarları yine tamsayıdır ve istek para birimi `JPY` olsa bile `Currency::toDecimal(1050)` değeri `10.50` döner. Yen tutarlarının değişmeden iletildiğini varsaymayın.
