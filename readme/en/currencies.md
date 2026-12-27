English | [Türkçe](../tr/currencies.md)

# Currencies

Public request amounts are integers in **minor units**. For two-decimal currencies, `1050` means `10.50`.

Shared helpers live in `OmniPayment\Support\Currency`:

| ISO 4217 | Numeric |
| --- | --- |
| `TRY` | `949` |
| `USD` | `840` |
| `EUR` | `978` |
| `GBP` | `826` |
| `JPY` | `392` |

`Currency::toDecimal()` always divides by 100 and formats two decimal places. `Currency::toMinor()` always multiplies by 100. **JPY is therefore converted as if it had two decimal places.** Provider enums may accept `JPY`, but the shared conversion does not implement ISO 4217 zero-decimal JPY behavior. This documentation task does not change currency source code.

`TL` is treated as `TRY` by the provider enums listed below. Param also accepts `TRL`. Paycell also accepts `99`.

## Provider support

| Provider | Gateway ID | Enum | Accepted codes | Sent to provider |
| --- | --- | --- | --- | --- |
| Shared helper | — | `Currency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY` | ISO alpha or numeric as used by the caller |
| VakıfBank / Ziraat PayFlex / İş Bank PayFlex | `vakifbank`, `ziraat_payflex`, `isbank_payflex` | `PayFlexCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`; `TL` → `TRY` | Numeric `949`, `840`, `978`, `826`, `392` |
| NestPay banks | `*_nestpay` | `NestPayCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`; `TL` → `TRY` | Numeric `949`, `840`, `978`, `826`, `392`, `643` |
| PayFor banks | `*_payfor` | `PayForCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`; `TL` → `TRY` | Numeric `949`, `840`, `978`, `826`, `392`, `643` |
| Akbank JSON | `akbank` | `AkbankCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`; `TL` → `TRY` | Numeric `949`, `840`, `978`, `826`, `392` |
| Garanti BBVA | `garanti` | `GarantiCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`; empty or `TL` → `TRY` | Numeric `949`, `840`, `978`, `826`, `392`, `810` |
| DenizBank | `denizbank` | `DenizbankCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`; `TL` → `TRY` | Numeric `949`, `840`, `978`, `826`, `392` |
| Yapı Kredi | `yapikredi` | `PosNetCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`; `TL` → `TRY` | Bank codes `TL`, `US`, `EU`, `GB`, `JP` |
| Albaraka Türk | `albaraka` | `PosNetV1Currency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`; `TL` → `TRY` | Bank codes `TL`, `US`, `EU`, `GB`, `JP` |
| Kuveyt Türk | `kuveyt` | `KuveytCurrency` | `TRY`, `USD`, `EUR`; empty or `TL` → `TRY` | 4-digit `0949`, `0840`, `0978` |
| Vakıf Katılım | `vakif_katilim` | `VakifKatilimCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`; empty or `TL` → `TRY` | 4-digit `0949`, `0840`, `0978`, `0826`, `0392`, `0810` |
| iyzico | `iyzico` | `IyzicoCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `CHF`, `NOK`, `RUB`; `TL` → `TRY` | ISO alpha. No `JPY` |
| PayTR | `paytr` | `PayTrCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `RUB`; `TL` → `TRY` | `TRY` is sent as `TL` |
| Param | `param` | `ParamCurrency` | `TRY`, `USD`, `EUR`, `GBP`; `TL` or `TRL` → `TRY` | Provider codes `1000`, `1001`, `1002`, `1003` |
| Tosla | `tosla` | `ToslaCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`; `TL` → `TRY` | Numeric `949`, `840`, `978`, `826`, `392`, `643` |
| Sipay | `sipay` | `SipayCurrency` | `TRY`, `USD`, `EUR`; empty or `TL` → `TRY` | ISO alpha |
| Moka | `moka` | `MokaCurrency` | `TRY`, `USD`, `EUR`, `GBP`; empty, `TL`, or `TRY` → `TL` | `TRY` is sent as `TL` |
| Paratika | `paratika` | `ParatikaCurrency` | `TRY`, `USD`, `EUR`, `GBP`, `JPY`; empty or `TL` → `TRY` | ISO alpha |
| Paycell | `paycell` | `PaycellCurrency` | `TRY`, `USD`, `EUR`, `GBP`; empty, `TL`, or `99` → `TRY` | ISO alpha |
| Meal cards | `setcard`, `multinet`, `tokenflex`, `metropol`, `pluxee`, `ticket` | — | `TRY` only | Provider-specific amount encoding; see the provider document |

## Amount encoding notes

- NestPay, PayFlex, PayFor, Garanti, DenizBank, iyzico, and several PSPs send a decimal string derived from the minor-unit integer.
- PosNet, PosNet V1, Kuveyt Türk, and PayTR iFrame send minor units.
- Meal-card encodings differ: Setcard uses a decimal string, Multinet uses `1000TRY`, TokenFlex OAS uses minor units. See the provider document.

## JPY limitation

ISO 4217 defines JPY with 0 minor units. OmniPayment public amounts are still integers, and `Currency::toDecimal(1050)` returns `10.50` even when the request currency is `JPY`. Do not assume yen amounts are passed through unchanged.
