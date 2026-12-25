<?php

declare(strict_types=1);

namespace OmniPayment\Support\Hash;

final class PayTrHash
{
    public function token(string $plain, string $merchantSalt, string $merchantKey): string
    {
        return base64_encode(hash_hmac('sha256', $plain . $merchantSalt, $merchantKey, true));
    }

    public function iframeToken(
        string $merchantId,
        string $userIp,
        string $merchantOid,
        string $email,
        string $paymentAmount,
        string $userBasket,
        string $noInstallment,
        string $maxInstallment,
        string $currency,
        string $testMode,
        string $merchantSalt,
        string $merchantKey,
    ): string {
        return $this->token(
            $merchantId . $userIp . $merchantOid . $email . $paymentAmount . $userBasket . $noInstallment . $maxInstallment . $currency . $testMode,
            $merchantSalt,
            $merchantKey,
        );
    }

    public function eftToken(
        string $merchantId,
        string $userIp,
        string $merchantOid,
        string $email,
        string $paymentAmount,
        string $paymentType,
        string $testMode,
        string $merchantSalt,
        string $merchantKey,
    ): string {
        return $this->token(
            $merchantId . $userIp . $merchantOid . $email . $paymentAmount . $paymentType . $testMode,
            $merchantSalt,
            $merchantKey,
        );
    }

    public function directToken(
        string $merchantId,
        string $userIp,
        string $merchantOid,
        string $email,
        string $paymentAmount,
        string $paymentType,
        string $installmentCount,
        string $currency,
        string $testMode,
        string $non3d,
        string $merchantSalt,
        string $merchantKey,
    ): string {
        return $this->token(
            $merchantId . $userIp . $merchantOid . $email . $paymentAmount . $paymentType . $installmentCount . $currency . $testMode . $non3d,
            $merchantSalt,
            $merchantKey,
        );
    }

    public function bkmToken(
        string $merchantId,
        string $userIp,
        string $merchantOid,
        string $email,
        string $paymentAmount,
        string $paymentType,
        string $installmentCount,
        string $testMode,
        string $installmentOptions,
        string $merchantSalt,
        string $merchantKey,
    ): string {
        return $this->token(
            $merchantId . $userIp . $merchantOid . $email . $paymentAmount . $paymentType . $installmentCount . $testMode . $installmentOptions,
            $merchantSalt,
            $merchantKey,
        );
    }

    public function refundToken(
        string $merchantId,
        string $merchantOid,
        string $returnAmount,
        string $merchantSalt,
        string $merchantKey,
    ): string {
        return $this->token($merchantId . $merchantOid . $returnAmount, $merchantSalt, $merchantKey);
    }

    public function statusToken(
        string $merchantId,
        string $merchantOid,
        string $merchantSalt,
        string $merchantKey,
    ): string {
        return $this->token($merchantId . $merchantOid, $merchantSalt, $merchantKey);
    }

    public function callback(
        string $merchantOid,
        string $status,
        string $totalAmount,
        string $merchantSalt,
        string $merchantKey,
    ): string {
        return base64_encode(hash_hmac('sha256', $merchantOid . $merchantSalt . $status . $totalAmount, $merchantKey, true));
    }

    public function linkCallback(
        string $id,
        string $merchantOid,
        string $status,
        string $totalAmount,
        string $merchantSalt,
        string $merchantKey,
    ): string {
        return base64_encode(hash_hmac('sha256', $id . $merchantOid . $merchantSalt . $status . $totalAmount, $merchantKey, true));
    }

    public function verify(string $given, string $expected): bool
    {
        if ($given === '') {
            return false;
        }

        return hash_equals($expected, $given);
    }
}
