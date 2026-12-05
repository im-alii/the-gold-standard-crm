<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Telephony provider
    |--------------------------------------------------------------------------
    |
    | 'null'   = demo mode only: simulates the transfer legs in the
    |            database, no real voice call is placed.
    | 'twilio' = live provider: warm transfers are placed through the
    |            Twilio Calls API from the shared DID.
    |
    | A value saved in Admin > Settings wins over this .env value.
    */
    'provider' => env('TELEPHONY_PROVIDER', 'null'),

    'shared_did' => env('TELEPHONY_SHARED_DID', ''),

    'twilio' => [
        'account_sid' => env('TWILIO_ACCOUNT_SID'),
        'auth_token' => env('TWILIO_AUTH_TOKEN'),
        'phone_number' => env('TWILIO_PHONE_NUMBER'),
        // API Key (SK...) + secret sign the browser softphone tokens.
        // Settings > Telephony > "Auto-configure" creates them for you.
        'api_key_sid' => env('TWILIO_API_KEY_SID'),
        'api_key_secret' => env('TWILIO_API_KEY_SECRET'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook base URL
    |--------------------------------------------------------------------------
    |
    | Twilio calls back into this app when a call hits the shared DID and
    | when a call leg changes state. It must be a public URL Twilio can
    | reach: set TELEPHONY_WEBHOOK_BASE_URL to the ngrok https URL while
    | demoing from a local machine (e.g. https://abc123.ngrok-free.app),
    | otherwise APP_URL is used. Never hardcode a URL here.
    */
    'webhook_base_url' => env('TELEPHONY_WEBHOOK_BASE_URL', env('APP_URL')),

    // OneTimeSecret (one fresh secret per transfer; metadata only is stored).
    // Region pins the API host (eu, us, ca, uk, nz) — the account's region.
    // Values saved in Admin > Settings override these .env values, so
    // swapping accounts (test now, company later) needs no .env edit.
    'onetime_secret' => [
        'username' => env('ONETIMESECRET_USERNAME'),
        'api_token' => env('ONETIMESECRET_API_TOKEN'),
        'ttl_seconds' => env('ONETIMESECRET_TTL', 3600),
        'region' => env('ONETIMESECRET_REGION', 'eu'),
    ],

    // Owner-editable defaults (Settings > Call Routing). Proposed values
    // from spec §3.7, not hardcoded limits.
    'queue' => [
        'capacity_default' => (int) env('QUEUE_CAPACITY_DEFAULT', 2),
        'max_wait_minutes' => (int) env('QUEUE_MAX_WAIT_MINUTES', 5),
    ],

    'routing' => [
        // Seconds the agent's endpoint rings before the transfer fails over.
        'ring_timeout_seconds' => (int) env('TELEPHONY_RING_TIMEOUT', 20),
        // What happens to a queued caller whose agent never picks up and
        // whose vendor already left: next_available | callback.
        'overflow_action' => env('TELEPHONY_OVERFLOW_ACTION', 'next_available'),
        'hold_message' => env('TELEPHONY_HOLD_MESSAGE', 'Thank you for holding. A licensed agent will be with you shortly. Please stay on the line.'),
        'callback_message' => env('TELEPHONY_CALLBACK_MESSAGE', 'All of our licensed agents are busy right now. An agent will call you back shortly. Thank you, goodbye.'),
        // Keep OFF until the owner approves the recording/consent policy (M4.3).
        'record_calls' => (bool) env('TELEPHONY_RECORD_CALLS', false),
        // A browser softphone with no heartbeat for this long reads as Offline.
        'presence_timeout_seconds' => (int) env('TELEPHONY_PRESENCE_TIMEOUT', 45),
        'hold_music_url' => env('TELEPHONY_HOLD_MUSIC_URL', 'https://com.twilio.music.classical.s3.amazonaws.com/BusyStrings.mp3'),
    ],

    // Owner-approved warm-transfer script (spec §3.6). Placeholders:
    // {agent}, {client}, {coverage}, {state}.
    'transfer_script' => env('TELEPHONY_TRANSFER_SCRIPT', '{agent}, I have {client} on the line from {state}. They are interested in approximately {coverage} in life insurance. Can you take it from here?'),
];
