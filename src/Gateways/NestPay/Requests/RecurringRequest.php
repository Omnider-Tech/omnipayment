<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\NestPay\Requests;

use OmniPayment\Exceptions\RecurringException;
use OmniPayment\Models\Request\RecurringRequest as RecurringRequestModel;

final class RecurringRequest
{
    /** @var array<string, string> */
    private const FREQUENCY_TYPES = [
        'd' => 'D',
        'day' => 'D',
        'w' => 'W',
        'week' => 'W',
        'm' => 'M',
        'month' => 'M',
        'y' => 'Y',
        'year' => 'Y',
    ];

    /**
     * @return array<string, string>
     */
    public static function pbOrder(RecurringRequestModel $request): array
    {
        $cycle = self::FREQUENCY_TYPES[strtolower(trim($request->frequencyType))] ?? null;
        if ($cycle === null) {
            throw new RecurringException('NestPay recurring frequencyType must be Day, Week, Month or Year.');
        }

        if ($request->frequency < 1 || $request->frequency > 99) {
            throw new RecurringException('NestPay recurring frequency must be between 1 and 99.');
        }

        if ($request->installmentCount < 1 || $request->installmentCount > 121) {
            throw new RecurringException('NestPay recurring installmentCount must be between 1 and 121.');
        }

        if ($request->amount <= 0) {
            throw new RecurringException('NestPay recurring amount must be greater than 0.');
        }

        return [
            'OrderType' => '0',
            'TotalNumberPayments' => (string) $request->installmentCount,
            'OrderFrequencyCycle' => $cycle,
            'OrderFrequencyInterval' => (string) $request->frequency,
        ];
    }
}
