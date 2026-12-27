English | [Türkçe](../tr/security.md)

# Security

This document describes security behavior that exists in the current SDK source. It does not claim PCI DSS certification or full PCI DSS compliance.

Report suspected vulnerabilities privately through the repository [security policy](../../SECURITY.md). Do not open a public Issue or Pull Request for a security report. This page describes current SDK behavior; it is not the disclosure policy.

## SDK responsibilities

### SensitiveDataSanitizer

`OmniPayment\Support\SensitiveDataSanitizer` redacts or drops sensitive values in structured data and text:

- CVV keys such as `cvv`, `cvc`, `cv2` are removed
- PAN-like keys and 13–19 digit sequences are replaced with `[redacted]`
- Passwords, store keys, API keys, secrets, and tokens listed in the sanitizer are redacted
- JSON, XML, and form bodies are sanitized when they can be parsed
- XML containing `<!DOCTYPE` or `<!ENTITY` is rejected

Sanitization is applied to exception context and HTTP error bodies. It is not a general application logger.

### PAN and CVV

The SDK must receive PAN and CVV when a gateway operation requires a card. Hosted-payment flows keep the card on the provider page when the provider supports that model.

3D form `fields` can contain card data because the merchant must POST those fields to the provider. Do not log `fields`, `html`, or raw callback payloads.

### Exception context sanitization

`GatewayException` stores context through `SensitiveDataSanitizer::context()`. Callers should still avoid putting secrets into exception messages.

### HTTP error body safety

`HttpClient` attaches a sanitized body to HTTP error context. If sanitization cannot produce a safe body, the body is omitted.

### Hash and signature verification

Provider gateways verify callback hashes or signatures where the provider protocol defines them. Examples include NestPay `HASH`, PayFlex enrollment status, PayTR callback `hash`, and iyzico webhook signatures.

A successful hash check is not a substitute for amount, order ID, and query confirmation when the provider document requires those checks.

### TLS certificate verification

The default `HttpClient` Guzzle client sets `verify` to `true`.

### XML and JSON response validation

Shared XML parsers used by several gateways load documents with `LIBXML_NONET`. Invalid JSON responses are rejected by `HttpClient::postJson()` and by provider JSON helpers.

### Amount validation

Gateway operations reject non-positive sale amounts. Capture `amount=0` is a full-capture sentinel on iyzico, NestPay, Garanti, PosNet, PosNet V1, DenizBank, and PayFor. PayFlex capture requires a positive amount.

### Callback security

`verify()` and `verifyPaymentForm()` validate provider callback fields before a payment is treated as successful. Some gateways then confirm the result with a follow-up query.

Webhook signature verification (`verifyWebhook`) and webhook acknowledgement (`webhookAcknowledgement`) are separate:

- iyzico implements `SupportsWebhookVerification`
- PayTR and Moka implement `SupportsWebhookAcknowledgement` and return `OK`

### Safe error handling

Failed operations throw `GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`. Do not echo raw provider bodies to end users.

## Application responsibilities

The integrating application must:

- Keep merchant secrets out of source control and client-side code
- Serve callback URLs over HTTPS
- Verify callbacks with the SDK before fulfilling an order
- Store only the identifiers required for refund, cancel, and query
- Avoid logging PAN, CVV, passwords, tokens, or raw callback payloads
- Apply authorization so one merchant cannot query another merchant’s payments
- Implement idempotency for order creation and fulfillment
- Protect callback and webhook endpoints against replay

## Current limitations

- The SDK does not provide idempotency keys.
- The SDK does not persist callback or webhook events for replay detection.
- PayTR and Moka acknowledgement helpers return `OK`; they do not verify a webhook signature.
- iyzico webhook verification requires the signature feature to be enabled on the iyzico account.
- Sanitization covers exception and HTTP error context. Exception messages are not sanitized.
- `HttpClient` attaches the original Guzzle exception as `previous`; that object can still expose the request.
- Successful response `raw` arrays are not uniformly sanitized. Some gateways strip secrets on selected operations; others, including iyzico, Akbank, and Kuveyt, return the provider payload as received. NestPay, PayFor, and Garanti sanitize payment `raw`, but several follow-up mappings still keep the unsanitized parsed array.
- 3D form `fields` and HTML can contain PAN/CVV when the merchant must POST them to the provider.
- This project does not claim PCI DSS certification.
