# Param

Param (Türk Elektronik Para) banka sanal POS’u değildir; harici ödeme kuruluşudur. SDK adı `param`. Banka tablosuna dahil edilmez. SOAP API ile 3D Host aynı gateway’dedir.

Ana tablo: [`README.md`](../README.md). Kullanım: [`example/param.php`](../example/param.php).

## Config

`merchant_id` (`CLIENT_CODE`), `username`, `password`, `guid` (`secret_key`), `test_mode`, `timeout`, `client_ip`, `success_url` (`pay()` için gerekli), `error_url`, `terminal_id` (3D Host için gerekli), isteğe bağlı `gsm`, `sanalpos_id`, `card_alias`, `merchant_uid`, `talimat_veri`, `api_base_url`, `ks_url`, `talimat_url`, `host_api_url`, `host_url`, `allow_non_secure`.

## Tahsilat

- Tutar SDK’da minor unit’tir. Satış tutarı virgüllü gider: `14990` → `"149,90"`. İptal ve iade noktalı gider: `"149.90"`.
- Para birimi istekte `currency` ile verilir: `TRY`, `USD`, `EUR`, `GBP`. Verilmezse `TRY` gider. `TL`, `TRY` sayılır. Döviz satışında `Doviz_Kodu` gider: USD `1001`, EUR `1002`, GBP `1003`.
- Taksit `1` tek çekimdir. `2`–`12` taksit sayısıdır.
- `pay()` kart yoksa 3D Host formunu açar. Kart varsa Non3D satış yapılır; bunun için `allow_non_secure` gerekir. `panCode` (`KS_GUID`) ve `customerNumber` (`KK_Islem_ID`) verilirse `KS_Tahsilat` ile saklı karttan tahsilat yapılır.
- Kart saklama `tokenize()` `KS_Kart_Ekle`, liste `listCards()` `KS_Kart_Liste`, silme `deleteCard()` `KS_Kart_Sil` kullanır. Param’da ayrı müşteri servisi yoktur; `createCustomer()` ve `updateCustomer()` yerel başarı döner. `updateCard()` desteklenmez. Taksitli satış `vftPay()` ile de `pay()` üzerinden gider.
- BIN `queryBin()` `BIN_SanalPos`, taksit `queryInstallments()` / `installmentRates()` `TP_Ozel_Oran_SK_Liste`, firma oranları `companyRates()` `TP_Ozel_Oran_Liste`, özel oran güncelleme `updateSpecialRates()` `TP_Ozel_Oran_SK_Guncelle` kullanır.
- Eski satış uçları `payLegacy()` `TP_Islem_Odeme`, `payPosOdeme()` `Pos_Odeme`, `payWns()` `TP_Islem_Odeme_WNS` olarak durur. Varsayılan Non3D satış `TP_WMD_UCD` kalır.
- Dekont ile sorgu `queryByReceipt()` `TP_Islem_Sorgulama`, izleme `transactionHistory()` `TP_Islem_Izleme`, dekont e-posta `sendReceipt()` `TP_Islem_Dekont_Gonder` kullanır. Eski iptal/iade `cancelByReceipt()` `TP_Islem_Iptal_Iade` ve `refundByReceipt()` `TP_Islem_Iptal_Iade_Kismi` ile Dekont_ID üzerinden gider. Varsayılan iptal/iade `TP_Islem_Iptal_Iade_Kismi2` kalır.
- ETS `etsKontrol()`, ortak ödeme formu `createSharedPaymentForm()` `TO_Pre_Encrypting_OrtakOdeme`, liste `sharedPaymentList()`, host dekont `sendHostReceipt()` `TO_Dekont_Islem` kullanır.
- Talimat `instructionPreview()`, `instructionSave()`, `instructionList()`, `instructionDetail()`, `instructionActivate()`, `instructionDeactivate()` `Veri` ve `M_UID` ister. Kart şifreleme `encryptInstructionCard()` `Param_Talimat_KartNo_Sifrele` çağırır.
- 3D Model `createThreeDForm()` `TP_WMD_UCD` çağırır ve `UCD_HTML` döner. `verify()` `mdStatus=1` ve `islemHash` doğrular. Tahsilat `pay()` ile `mpiTransactionId` (`islemGUID`) ve `cavv` (`md`) üzerinden `TP_WMD_Pay` ile tamamlanır.
- 3D Host callback `TURKPOS_RETVAL_*` alanlarını kullanır. `verifyPaymentForm()` bu hash’i doğrular.
- Aynı `order.id` (`Siparis_ID`) ikinci kez kullanılmamalıdır.
- İptal `Durum=IPTAL`, iade `Durum=IADE` ile `TP_Islem_Iptal_Iade_Kismi2` çağrılır. Ön provizyon `TP_Islem_Odeme_OnProv_WMD`, kapama `TP_Islem_Odeme_OnProv_Kapa` kullanır.

İstek hash SHA-1 + Base64’tür; metin ISO-8859-9’a çevrilir. TRY satış hash: `CLIENT_CODE + GUID + Taksit + Islem_Tutar + Toplam_Tutar + Siparis_ID`.

## Uçlar

| Ortam | SOAP | Kart saklama | Talimat | 3D Host API | 3D Host sayfa |
|-------|------|--------------|---------|-------------|---------------|
| Test | `https://test-dmz.param.com.tr/turkpos.ws/service_turkpos_test.asmx` | `https://test-dmz.param.com.tr/out.ws/service_ks.asmx` | `https://test-dmz.param.com.tr/param.ws/service_talimat.asmx` | `https://test-pos.param.com.tr/to.ws/Service_Odeme.asmx` | `https://test-pos.param.com.tr/default.aspx` |
| Canlı | `https://posws.param.com.tr/turkpos.ws/service_turkpos_prod.asmx` | `https://posws.param.com.tr/out.ws/service_ks.asmx` | `https://posws.param.com.tr/param.ws/service_talimat.asmx` | `https://pos.param.com.tr/Tahsilat/to.ws/Service_Odeme.asmx` | `https://pos.param.com.tr/Tahsilat/Default.aspx` |

## Test ortamı

`test_mode` açıkken istekler Param test ortamına gider, para çekilmez. Kimlik bilgileri Param panelinden alınır.
