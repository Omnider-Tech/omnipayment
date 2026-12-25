<?php

declare(strict_types=1);

namespace OmniPayment\Support\Hash;

final class MokaHash
{
    public function checkKey(string $dealerCode, string $username, string $password): string
    {
        return hash('sha256', $dealerCode . 'MK' . $username . 'PD' . $password);
    }

    public function callback(string $codeForHash, bool $success): string
    {
        return hash('sha256', strtoupper($codeForHash) . ($success ? 'T' : 'F'));
    }

    public function verifyCallback(string $codeForHash, string $hashValue): ?bool
    {
        $received = strtolower(trim($hashValue));
        if ($received === '' || preg_match('/^[0-9a-f]{64}$/', $received) !== 1) {
            return null;
        }
        if (hash_equals($this->callback($codeForHash, true), $received)) {
            return true;
        }
        if (hash_equals($this->callback($codeForHash, false), $received)) {
            return false;
        }

        return null;
    }
}
