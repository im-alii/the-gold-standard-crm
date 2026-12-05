<?php

namespace App\Services\Telephony;

use RuntimeException;

/**
 * Short-lived Twilio Access Token (JWT, HS256) for the browser
 * softphone. It only allows INCOMING calls: every call leg in this CRM is
 * placed by the server through the Participants API, so a browser can
 * never dial anyone by itself. Built by hand to avoid a new dependency;
 * the format matches Twilio's helper libraries.
 */
class TwilioAccessToken
{
    public const DEFAULT_TTL_SECONDS = 3600;

    public static function forIdentity(string $identity, int $ttlSeconds = self::DEFAULT_TTL_SECONDS): string
    {
        $resolved = TwilioConfig::resolve();

        if (! TwilioConfig::hasApiKey()) {
            throw new RuntimeException('Twilio API Key is missing: open Settings > Telephony and click "Auto-configure Twilio".');
        }

        $now = time();

        $header = ['typ' => 'JWT', 'alg' => 'HS256', 'cty' => 'twilio-fpa;v=1'];

        $payload = [
            'jti' => $resolved['api_key_sid'].'-'.$now,
            'iss' => $resolved['api_key_sid'],
            'sub' => $resolved['account_sid'],
            'nbf' => $now - 5,
            'exp' => $now + $ttlSeconds,
            'grants' => [
                'identity' => $identity,
                'voice' => [
                    'incoming' => ['allow' => true],
                ],
            ],
        ];

        $segments = [
            self::base64Url((string) json_encode($header)),
            self::base64Url((string) json_encode($payload)),
        ];

        $signature = hash_hmac('sha256', implode('.', $segments), (string) $resolved['api_key_secret'], true);

        $segments[] = self::base64Url($signature);

        return implode('.', $segments);
    }

    protected static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
