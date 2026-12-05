<?php

namespace App\Services\Telephony;

use App\Models\OwnerSetting;

/**
 * Owner-editable call-routing settings (Settings > Call Routing and
 * Transfer Script). A value saved in Settings wins over the .env /
 * config default, the same pattern as TwilioConfig.
 */
class TelephonySettings
{
    public const OVERFLOW_ACTIONS = ['next_available', 'callback'];

    public static function queueCapacityDefault(): int
    {
        return max(1, (int) (OwnerSetting::get('queue_capacity_default') ?? config('telephony.queue.capacity_default', 2)));
    }

    public static function maxWaitMinutes(): int
    {
        return max(1, (int) (OwnerSetting::get('queue_max_wait_minutes') ?? config('telephony.queue.max_wait_minutes', 5)));
    }

    public static function ringTimeoutSeconds(): int
    {
        return min(60, max(5, (int) (OwnerSetting::get('ring_timeout_seconds') ?? config('telephony.routing.ring_timeout_seconds', 20))));
    }

    public static function overflowAction(): string
    {
        $value = OwnerSetting::get('overflow_action') ?? config('telephony.routing.overflow_action', 'next_available');

        return in_array($value, self::OVERFLOW_ACTIONS, true) ? $value : 'next_available';
    }

    public static function holdMessage(): string
    {
        return (string) (OwnerSetting::get('hold_message') ?? config('telephony.routing.hold_message'));
    }

    public static function callbackMessage(): string
    {
        return (string) (OwnerSetting::get('callback_message') ?? config('telephony.routing.callback_message'));
    }

    public static function recordCalls(): bool
    {
        $saved = OwnerSetting::get('record_calls');

        return $saved !== null ? $saved === '1' : (bool) config('telephony.routing.record_calls', false);
    }

    public static function presenceTimeoutSeconds(): int
    {
        return (int) config('telephony.routing.presence_timeout_seconds', 45);
    }

    public static function holdMusicUrl(): string
    {
        return (string) config('telephony.routing.hold_music_url');
    }

    public static function transferScript(): string
    {
        return (string) (OwnerSetting::get('transfer_script') ?? config('telephony.transfer_script'));
    }

    /**
     * The owner's script with this call's names filled in.
     *
     * @param  array{agent?: ?string, client?: ?string, coverage?: ?string, state?: ?string}  $values
     */
    public static function renderScript(array $values): string
    {
        return strtr(self::transferScript(), [
            '{agent}' => $values['agent'] ?? 'the agent',
            '{client}' => $values['client'] ?? 'the client',
            '{coverage}' => $values['coverage'] ?? 'the requested amount',
            '{state}' => $values['state'] ?? 'their state',
        ]);
    }

    /**
     * Seconds a transfer secret must live: the whole permitted queue wait
     * plus ring time and a buffer, so a queued call's preview can still be
     * redeemed when it reaches the agent (spec §3.3).
     */
    public static function secretLifetimeSeconds(int $configuredTtl): int
    {
        return max($configuredTtl, self::maxWaitMinutes() * 60 + self::ringTimeoutSeconds() + 600);
    }
}
