<?php

namespace App\Services\Telephony;

use App\Models\OwnerSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class TwilioConfig
{
    public static ?string $lastError = null;

    /** Providers the container binding understands ('null' = demo mode). */
    public const PROVIDERS = ['null', 'twilio'];

    /** Effective provider: a value saved in Settings wins, else .env. */
    public static function provider(): string
    {
        $saved = OwnerSetting::get('telephony_provider');

        if (in_array($saved, self::PROVIDERS, true)) {
            return $saved;
        }

        $configured = (string) config('telephony.provider', 'null');

        return in_array($configured, self::PROVIDERS, true) ? $configured : 'null';
    }

    /**
     * Effective Twilio credentials: a value saved in Admin > Settings
     * wins; otherwise the .env / config value is used. Same pattern as
     * OneTimeSecretConfig, so swapping accounts needs no code change.
     *
     * @return array{account_sid: ?string, auth_token: ?string, phone_number: ?string, api_key_sid: ?string, api_key_secret: ?string}
     */
    public static function resolve(): array
    {
        $config = config('telephony.twilio');

        return [
            'account_sid' => OwnerSetting::get('twilio.account_sid') ?? $config['account_sid'],
            'auth_token' => OwnerSetting::get('twilio.auth_token') ?? $config['auth_token'],
            'phone_number' => OwnerSetting::get('twilio.phone_number') ?? $config['phone_number'],
            'api_key_sid' => OwnerSetting::get('twilio.api_key_sid') ?? ($config['api_key_sid'] ?? null),
            'api_key_secret' => OwnerSetting::get('twilio.api_key_secret') ?? ($config['api_key_secret'] ?? null),
        ];
    }

    /** True when browser softphone tokens can be signed (API Key + secret). */
    public static function hasApiKey(): bool
    {
        $resolved = static::resolve();

        return ! empty($resolved['account_sid']) && ! empty($resolved['api_key_sid']) && ! empty($resolved['api_key_secret']);
    }

    /** Live mode: Twilio selected AND credentials + DID present. */
    public static function isLive(): bool
    {
        return static::provider() === 'twilio';
    }

    public static function isConfigured(): bool
    {
        $resolved = static::resolve();

        return ! empty($resolved['account_sid']) && ! empty($resolved['auth_token']) && ! empty($resolved['phone_number']);
    }

    /** Shared DID the system dials from (Twilio number, else TELEPHONY_SHARED_DID). */
    public static function sharedDid(): ?string
    {
        return static::resolve()['phone_number'] ?? config('telephony.shared_did') ?: null;
    }

    public static function baseUrl(): string
    {
        return 'https://api.twilio.com/2010-04-01/Accounts/'.static::resolve()['account_sid'];
    }

    /**
     * Public base URL Twilio calls back to. TELEPHONY_WEBHOOK_BASE_URL
     * (ngrok https URL while demoing locally) wins, otherwise APP_URL.
     */
    public static function webhookBaseUrl(): string
    {
        // An empty TELEPHONY_WEBHOOK_BASE_URL= line in .env yields '' rather
        // than the APP_URL default, so fall back explicitly.
        $base = (string) config('telephony.webhook_base_url');

        return rtrim($base !== '' ? $base : (string) config('app.url'), '/');
    }

    /**
     * Prove the SID + token work: GET the account resource. A network/SSL
     * failure returns false instead of throwing, like OneTimeSecretConfig.
     */
    public static function testConnection(): bool
    {
        static::$lastError = null;

        $resolved = static::resolve();

        if (empty($resolved['account_sid']) || empty($resolved['auth_token'])) {
            return false;
        }

        try {
            $response = Http::withBasicAuth($resolved['account_sid'], $resolved['auth_token'])
                ->get(static::baseUrl().'.json');

            return $response->successful();
        } catch (ConnectionException $exception) {
            static::$lastError = $exception->getMessage();

            return false;
        }
    }
}
