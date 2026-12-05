<?php

namespace App\Services\Telephony;

use App\Models\LiveCall;
use App\Models\Transfer;

/**
 * Public webhook URLs handed to Twilio. Every id lives in the URL path,
 * never the query string: the signature check rebuilds the exact URL,
 * and a normalized query string would break it.
 */
class TwilioUrls
{
    public static function participant(LiveCall $call, string $leg): string
    {
        return self::absolute(route('twilio.webhooks.participant', ['liveCall' => $call->id, 'leg' => $leg], false));
    }

    public static function agent(Transfer $transfer): string
    {
        return self::absolute(route('twilio.webhooks.agent', ['transfer' => $transfer->id], false));
    }

    public static function conference(LiveCall $call): string
    {
        return self::absolute(route('twilio.webhooks.conference', ['liveCall' => $call->id], false));
    }

    public static function recording(LiveCall $call): string
    {
        return self::absolute(route('twilio.webhooks.recording', ['liveCall' => $call->id], false));
    }

    public static function hold(): string
    {
        return self::absolute(route('twilio.webhooks.hold', [], false));
    }

    public static function voice(): string
    {
        return self::absolute(route('twilio.webhooks.voice', [], false));
    }

    public static function voiceCode(): string
    {
        return self::absolute(route('twilio.webhooks.voice-code', [], false));
    }

    protected static function absolute(string $path): string
    {
        return TwilioConfig::webhookBaseUrl().$path;
    }
}
