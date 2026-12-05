<?php

namespace App\Services\Telephony;

use App\Models\OwnerSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class OneTimeSecretConfig
{
    /**
     * The last connection error message, if the latest testConnection()
     * call failed to reach the API at all (network/SSL). The controller
     * uses it to show a useful hint instead of a generic failure.
     */
    public static ?string $lastError = null;

    public const REGIONS = ['ca', 'eu', 'nz', 'uk', 'us'];

    /**
     * @return array<string, string>
     */
    public static function regions(): array
    {
        return [
            'ca' => 'Canada',
            'eu' => 'Europe',
            'nz' => 'New Zealand',
            'uk' => 'United Kingdom',
            'us' => 'United States',
        ];
    }

    /**
     * Effective OneTimeSecret credentials: a value saved in Admin > Settings
     * wins; otherwise the .env / config value is used.
     *
     * @return array{username: ?string, api_token: ?string, ttl_seconds: int, region: string}
     */
    public static function resolve(): array
    {
        $config = config('telephony.onetime_secret');

        return [
            'username' => OwnerSetting::get('onetime_secret.username') ?? $config['username'],
            'api_token' => OwnerSetting::get('onetime_secret.api_token') ?? $config['api_token'],
            'ttl_seconds' => (int) (OwnerSetting::get('onetime_secret.ttl_seconds') ?? $config['ttl_seconds']),
            'region' => OwnerSetting::get('onetime_secret.region') ?? $config['region'],
        ];
    }

    public static function baseUrl(?string $region = null): string
    {
        $region ??= static::resolve()['region'];

        return 'https://'.$region.'.onetimesecret.com/api/v2';
    }

    /**
     * Create a throwaway secret with the effective credentials and burn it
     * again, proving the account, region and token all work together.
     * A network/SSL failure returns false instead of throwing, so the
     * settings page can report it instead of crashing with a 500.
     */
    public static function testConnection(): bool
    {
        static::$lastError = null;

        $resolved = static::resolve();

        if (empty($resolved['username']) || empty($resolved['api_token'])) {
            return false;
        }

        try {
            $base = static::baseUrl($resolved['region']);

            $conceal = Http::withBasicAuth($resolved['username'], $resolved['api_token'])
                ->post($base.'/secret/conceal', [
                    'secret' => [
                        'secret' => 'Gold Standard settings test — no real data',
                        'ttl' => $resolved['ttl_seconds'],
                    ],
                ]);

            if (! $conceal->successful()) {
                return false;
            }

            $receipt = $conceal->json('record.receipt.identifier');

            if (! $receipt) {
                return false;
            }

            $burn = Http::withBasicAuth($resolved['username'], $resolved['api_token'])
                ->post($base.'/receipt/'.$receipt.'/burn', ['continue' => true]);

            return $burn->successful();
        } catch (ConnectionException $exception) {
            static::$lastError = $exception->getMessage();

            return false;
        }
    }
}
