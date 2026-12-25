<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Pluxee\Support;

use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;

final class PluxeeCrypto
{
    public static function encryptOtp(string $otp, string $paymentKey, string $exponent = 'AQAB'): string
    {
        $otp = trim($otp);
        if ($otp === '') {
            throw new PaymentException('Pluxee OTP is required.');
        }
        $publicKey = openssl_pkey_get_public(self::publicKeyPem($paymentKey, $exponent));
        if ($publicKey === false) {
            throw new GatewayException('Pluxee payment_key could not be loaded.');
        }
        $plain = mb_convert_encoding($otp, 'UTF-16LE', 'UTF-8');
        $encrypted = '';
        if (!openssl_public_encrypt($plain, $encrypted, $publicKey, OPENSSL_PKCS1_OAEP_PADDING)) {
            throw new PaymentException('Pluxee OTP could not be encrypted.');
        }

        return base64_encode($encrypted);
    }

    public static function requestSignature(string $externalRrn, string $hmacKey): string
    {
        return base64_encode(hash_hmac('sha256', $externalRrn, $hmacKey, true));
    }

    public static function publicKeyPem(string $paymentKey, string $exponent = 'AQAB'): string
    {
        $paymentKey = trim($paymentKey);
        if (str_contains($paymentKey, 'BEGIN PUBLIC KEY')) {
            return $paymentKey;
        }
        $modulus = base64_decode($paymentKey, true);
        $exp = base64_decode(trim($exponent), true);
        if ($modulus === false || $modulus === '' || $exp === false || $exp === '') {
            throw new GatewayException('Pluxee payment_key is invalid.');
        }
        $rsaPublicKey = self::derEncode(0x30, self::derInteger($modulus) . self::derInteger($exp));
        $algorithm = self::derEncode(0x30, "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00");
        $spki = self::derEncode(0x30, $algorithm . self::derEncode(0x03, "\x00" . $rsaPublicKey));

        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    private static function derInteger(string $bytes): string
    {
        $bytes = ltrim($bytes, "\x00");
        if ($bytes === '') {
            $bytes = "\x00";
        }
        if ((ord($bytes[0]) & 0x80) !== 0) {
            $bytes = "\x00" . $bytes;
        }

        return self::derEncode(0x02, $bytes);
    }

    private static function derEncode(int $tag, string $value): string
    {
        return chr($tag) . self::derLength(strlen($value)) . $value;
    }

    private static function derLength(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }
        $bytes = '';
        while ($length > 0) {
            $bytes = chr($length & 0xff) . $bytes;
            $length >>= 8;
        }

        return chr(0x80 | strlen($bytes)) . $bytes;
    }
}
