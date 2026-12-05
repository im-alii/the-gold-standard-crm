<?php

namespace App\Services\Telephony;

/**
 * E.164 normalisation for US numbers typed by people: "(214) 555-0182",
 * "214.555.0182" and "1 214 555 0182" all become +12145550182. Twilio
 * only dials E.164.
 */
class PhoneNumber
{
    public static function toE164(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }

        $trimmed = trim($input);
        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';

        if (str_starts_with($trimmed, '+') && strlen($digits) >= 8 && strlen($digits) <= 15) {
            return '+'.$digits;
        }

        if (strlen($digits) === 10) {
            return '+1'.$digits;
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            return '+'.$digits;
        }

        return null;
    }

    /** "+12145550182" -> "(214) 555-0182"; anything else is returned as given. */
    public static function display(?string $e164): string
    {
        if ($e164 !== null && preg_match('/^\+1(\d{3})(\d{3})(\d{4})$/', $e164, $match) === 1) {
            return '('.$match[1].') '.$match[2].'-'.$match[3];
        }

        return (string) $e164;
    }
}
