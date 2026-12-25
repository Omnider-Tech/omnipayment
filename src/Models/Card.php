<?php

declare(strict_types=1);

namespace OmniPayment\Models;

final class Card
{
    public function __construct(
        public readonly string $number,
        public readonly string $expireMonth,
        public readonly string $expireYear,
        public readonly ?string $cvv = null,
        public readonly ?string $holderName = null,
    ) {
    }

    public function expiryYyMm(): string
    {
        return $this->normalizedYear2() . $this->normalizedMonth();
    }

    public function expiryYyyyMm(): string
    {
        return $this->normalizedYear4() . $this->normalizedMonth();
    }

    public function brandCode(): string
    {
        $pan = preg_replace('/\D+/', '', $this->number) ?? '';

        if (str_starts_with($pan, '4')) {
            return '100';
        }

        if (preg_match('/^5[1-5]/', $pan) === 1 || preg_match('/^2(2[2-9]|[3-6]|7[01])/', $pan) === 1) {
            return '200';
        }

        if (str_starts_with($pan, '9792') || str_starts_with($pan, '65')) {
            return '300';
        }

        if (str_starts_with($pan, '34') || str_starts_with($pan, '37')) {
            return '400';
        }

        return '100';
    }

    private function normalizedMonth(): string
    {
        return str_pad((string) ((int) $this->expireMonth), 2, '0', STR_PAD_LEFT);
    }

    private function normalizedYear2(): string
    {
        $year = preg_replace('/\D+/', '', $this->expireYear) ?? '';

        return strlen($year) === 4 ? substr($year, -2) : str_pad($year, 2, '0', STR_PAD_LEFT);
    }

    private function normalizedYear4(): string
    {
        $year = preg_replace('/\D+/', '', $this->expireYear) ?? '';

        return strlen($year) === 2 ? '20' . $year : $year;
    }
}
