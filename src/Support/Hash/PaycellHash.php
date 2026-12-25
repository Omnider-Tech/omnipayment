<?php

declare(strict_types=1);

namespace OmniPayment\Support\Hash;

final class PaycellHash
{
    public function hashData(
        string $applicationName,
        string $applicationPwd,
        string $transactionId,
        string $transactionDateTime,
        string $secureCode,
    ): string {
        $securityData = $this->digest(strtoupper($applicationPwd . $applicationName));

        return $this->digest(strtoupper(
            $applicationName . $transactionId . $transactionDateTime . $secureCode . strtoupper($securityData),
        ));
    }

    private function digest(string $plain): string
    {
        return base64_encode(hash('sha256', $plain, true));
    }
}
