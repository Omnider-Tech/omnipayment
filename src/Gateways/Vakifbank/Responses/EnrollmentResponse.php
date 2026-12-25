<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank\Responses;

use OmniPayment\Models\Response\ThreeDFormResponse;
use OmniPayment\Support\ThreeDFormBuilder;

final class EnrollmentResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromMpi(array $raw, string $fallbackVerifyId, ThreeDFormBuilder $formBuilder): ThreeDFormResponse
    {
        $veres = self::veres($raw);
        $status = self::string($veres['Status'] ?? $raw['Status'] ?? '');
        $acsUrl = self::nullable($veres['ACSUrl'] ?? $veres['AcsUrl'] ?? $raw['ACSUrl'] ?? null);
        $paReq = self::nullable($veres['PaReq'] ?? $veres['PAReq'] ?? $veres['Pareq'] ?? $raw['PaReq'] ?? null);
        $termUrl = self::nullable($veres['TermUrl'] ?? $veres['TermURL'] ?? $raw['TermUrl'] ?? null);
        $md = self::nullable($veres['MD'] ?? $raw['MD'] ?? null);
        $verifyId = self::string($raw['VerifyEnrollmentRequestId'] ?? $fallbackVerifyId);
        $enrolled = $status === 'Y' && $acsUrl !== null && $paReq !== null && $termUrl !== null;

        $fields = [];
        $html = '';
        if ($enrolled) {
            $fields = [
                'PaReq' => $paReq,
                'TermUrl' => $termUrl,
                'MD' => (string) $md,
            ];
            $html = $formBuilder->build($acsUrl, $fields);
        }

        return new ThreeDFormResponse(
            enrolled: $enrolled,
            status: $status,
            acsUrl: $acsUrl,
            paReq: $paReq,
            md: $md,
            verifyEnrollmentRequestId: $verifyId !== '' ? $verifyId : $fallbackVerifyId,
            html: $html,
            fields: $fields,
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private static function veres(array $raw): array
    {
        $message = $raw['Message'] ?? null;
        if (is_array($message) && isset($message['VERes']) && is_array($message['VERes'])) {
            return $message['VERes'];
        }

        if (isset($raw['VERes']) && is_array($raw['VERes'])) {
            return $raw['VERes'];
        }

        return $raw;
    }

    private static function string(mixed $value): string
    {
        if (is_array($value)) {
            return '';
        }

        return trim((string) $value);
    }

    private static function nullable(mixed $value): ?string
    {
        $text = self::string($value);

        return $text === '' ? null : $text;
    }
}
