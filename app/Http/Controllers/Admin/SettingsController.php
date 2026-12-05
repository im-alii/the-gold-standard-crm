<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OwnerSetting;
use App\Services\Telephony\OneTimeSecretConfig;
use App\Services\Telephony\OneTimeSecretService;
use App\Services\Telephony\PhoneNumber;
use App\Services\Telephony\TelephonySettings;
use App\Services\Telephony\TwilioConfig;
use App\Services\Telephony\TwilioRestClient;
use App\Services\Telephony\TwilioUrls;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class SettingsController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:settings.manage'),
        ];
    }

    public function edit(): View
    {
        $resolved = OneTimeSecretConfig::resolve();
        $twilio = TwilioConfig::resolve();

        return view('admin.settings.edit', [
            'username' => $resolved['username'],
            'hasToken' => ! empty($resolved['api_token']),
            'region' => $resolved['region'],
            'ttlSeconds' => $resolved['ttl_seconds'],
            'regions' => OneTimeSecretConfig::regions(),
            'fromDatabase' => [
                'username' => OwnerSetting::get('onetime_secret.username') !== null,
                'api_token' => OwnerSetting::get('onetime_secret.api_token') !== null,
                'region' => OwnerSetting::get('onetime_secret.region') !== null,
                'ttl_seconds' => OwnerSetting::get('onetime_secret.ttl_seconds') !== null,
            ],
            'twilio' => $twilio,
            'twilioHasToken' => ! empty($twilio['auth_token']),
            'twilioFromDatabase' => [
                'account_sid' => OwnerSetting::get('twilio.account_sid') !== null,
                'auth_token' => OwnerSetting::get('twilio.auth_token') !== null,
                'phone_number' => OwnerSetting::get('twilio.phone_number') !== null,
            ],
            'provider' => TwilioConfig::provider(),
            'providerFromDatabase' => OwnerSetting::get('telephony_provider') !== null,
            'twilioHasApiKey' => TwilioConfig::hasApiKey(),
            'webhookBaseUrl' => TwilioConfig::webhookBaseUrl(),
            'voiceUrl' => TwilioUrls::voice(),
            'readiness' => $this->readiness(),
            'routing' => [
                'queue_capacity_default' => TelephonySettings::queueCapacityDefault(),
                'queue_max_wait_minutes' => TelephonySettings::maxWaitMinutes(),
                'ring_timeout_seconds' => TelephonySettings::ringTimeoutSeconds(),
                'overflow_action' => TelephonySettings::overflowAction(),
                'hold_message' => TelephonySettings::holdMessage(),
                'callback_message' => TelephonySettings::callbackMessage(),
                'record_calls' => TelephonySettings::recordCalls(),
                'missed_call_sets_break' => OwnerSetting::get('missed_call_sets_break', '1') === '1',
            ],
            'transferScript' => TelephonySettings::transferScript(),
            'activeTab' => session('settings_tab', request('tab', 'telephony')),
        ]);
    }

    /**
     * Go-live checklist shown on the Telephony tab.
     *
     * @return list<array{label: string, ok: bool, hint: string}>
     */
    protected function readiness(): array
    {
        $resolved = TwilioConfig::resolve();
        $base = TwilioConfig::webhookBaseUrl();
        $publicHttps = str_starts_with($base, 'https://') && ! preg_match('/localhost|127\.0\.0\.1|\.test$/', $base);

        return [
            ['label' => 'Provider set to Twilio (live calls)', 'ok' => TwilioConfig::provider() === 'twilio', 'hint' => 'Choose "Twilio — live calls" below and save.'],
            ['label' => 'Account SID and Auth Token saved', 'ok' => ! empty($resolved['account_sid']) && ! empty($resolved['auth_token']), 'hint' => 'From the Twilio Console home page.'],
            ['label' => 'Shared DID (Twilio phone number) saved', 'ok' => ! empty($resolved['phone_number']), 'hint' => 'Buy a US local number in Twilio and enter it as +1XXXXXXXXXX.'],
            ['label' => 'Public HTTPS webhook URL', 'ok' => $publicHttps, 'hint' => 'Set TELEPHONY_WEBHOOK_BASE_URL in .env to your ngrok https URL (local) or the live domain.'],
            ['label' => 'Softphone API Key created', 'ok' => TwilioConfig::hasApiKey(), 'hint' => 'Click "Auto-configure Twilio".'],
            ['label' => 'OneTimeSecret connected (mandatory handoff)', 'ok' => OneTimeSecretService::isConfigured(), 'hint' => 'OneTimeSecret tab: username + API token.'],
        ];
    }

    /**
     * One click after the credentials are saved: create the softphone API
     * Key (if missing) and point the shared DID's voice webhook at this CRM
     * (used by vendors whose own dialer hands calls in with a code).
     */
    public function configureTwilio(TwilioRestClient $client): RedirectResponse
    {
        $resolved = TwilioConfig::resolve();
        $back = redirect()->route('admin.settings.edit')->with('settings_tab', 'telephony');

        if (empty($resolved['account_sid']) || empty($resolved['auth_token']) || empty($resolved['phone_number'])) {
            return $back->with('error', 'Save the Account SID, Auth Token and Twilio phone number first.');
        }

        $done = [];

        try {
            if (! TwilioConfig::hasApiKey()) {
                $key = $client->createApiKey('Gold Standard CRM softphones');
                OwnerSetting::set('twilio.api_key_sid', $key['sid']);
                OwnerSetting::set('twilio.api_key_secret', $key['secret']);
                $done[] = 'softphone API Key created';
            }

            $client->configureIncomingNumber($resolved['phone_number'], TwilioUrls::voice());
            $done[] = 'shared DID voice webhook set to '.TwilioUrls::voice();
        } catch (RuntimeException $exception) {
            return $back->with('error', 'Auto-configure stopped: '.$exception->getMessage().($done ? ' (done so far: '.implode(', ', $done).')' : ''));
        }

        return $back->with('success', 'Twilio configured: '.implode('; ', $done).'.');
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'username' => ['nullable', 'email', 'max:255'],
            'api_token' => ['nullable', 'string', 'max:255'],
            'region' => ['sometimes', 'required', 'string', 'in:'.implode(',', OneTimeSecretConfig::REGIONS)],
            'ttl_seconds' => ['sometimes', 'required', 'integer', 'min:60', 'max:86400'],
            'twilio_account_sid' => ['nullable', 'string', 'max:255'],
            'twilio_auth_token' => ['nullable', 'string', 'max:255'],
            'twilio_phone_number' => ['nullable', 'string', 'max:30'],
            'telephony_provider' => ['sometimes', 'required', 'string', 'in:'.implode(',', TwilioConfig::PROVIDERS)],
            'twilio_api_key_sid' => ['nullable', 'string', 'max:64'],
            'twilio_api_key_secret' => ['nullable', 'string', 'max:255'],
            'section' => ['nullable', 'string', 'in:onetime_secret,telephony,routing,script'],
            'queue_capacity_default' => ['sometimes', 'required', 'integer', 'min:1', 'max:10'],
            'queue_max_wait_minutes' => ['sometimes', 'required', 'integer', 'min:1', 'max:30'],
            'ring_timeout_seconds' => ['sometimes', 'required', 'integer', 'min:5', 'max:60'],
            'overflow_action' => ['sometimes', 'required', Rule::in(TelephonySettings::OVERFLOW_ACTIONS)],
            'hold_message' => ['sometimes', 'required', 'string', 'max:500'],
            'callback_message' => ['sometimes', 'required', 'string', 'max:500'],
            'transfer_script' => ['sometimes', 'required', 'string', 'max:1000'],
        ]);

        // Update only the keys that were actually submitted.
        if (array_key_exists('username', $validated)) {
            OwnerSetting::set('onetime_secret.username', $validated['username']);
        }

        if (array_key_exists('region', $validated)) {
            OwnerSetting::set('onetime_secret.region', $validated['region']);
        }

        if (array_key_exists('ttl_seconds', $validated)) {
            OwnerSetting::set('onetime_secret.ttl_seconds', (string) $validated['ttl_seconds']);
        }

        // A blank token keeps the saved one (or the .env fallback when none
        // is saved yet); it never wipes a working credential by accident.
        if (! empty($validated['api_token'])) {
            OwnerSetting::set('onetime_secret.api_token', $validated['api_token']);
        }

        // Twilio credentials, same pattern: saved values override .env,
        // blank token keeps the saved one. Each form on the page posts
        // only its own section, so saving the Twilio card never touches
        // the OneTimeSecret values (and vice versa).
        if (array_key_exists('twilio_account_sid', $validated)) {
            OwnerSetting::set('twilio.account_sid', $validated['twilio_account_sid']);
        }

        if (array_key_exists('twilio_phone_number', $validated)) {
            // Twilio only dials E.164: "(214) 555-0100" is saved as +12145550100.
            $did = $validated['twilio_phone_number'];
            OwnerSetting::set('twilio.phone_number', $did === null ? null : (PhoneNumber::toE164($did) ?? $did));
        }

        if (! empty($validated['twilio_auth_token'])) {
            OwnerSetting::set('twilio.auth_token', $validated['twilio_auth_token']);
        }

        if (array_key_exists('telephony_provider', $validated)) {
            OwnerSetting::set('telephony_provider', $validated['telephony_provider']);
        }

        if (array_key_exists('twilio_api_key_sid', $validated) && $validated['twilio_api_key_sid'] !== null) {
            OwnerSetting::set('twilio.api_key_sid', $validated['twilio_api_key_sid']);
        }

        if (! empty($validated['twilio_api_key_secret'])) {
            OwnerSetting::set('twilio.api_key_secret', $validated['twilio_api_key_secret']);
        }

        foreach (['queue_capacity_default', 'queue_max_wait_minutes', 'ring_timeout_seconds', 'overflow_action', 'hold_message', 'callback_message', 'transfer_script'] as $key) {
            if (array_key_exists($key, $validated)) {
                OwnerSetting::set($key, (string) $validated[$key]);
            }
        }

        // Checkboxes are absent when unticked, so only the Call Routing form
        // (which posts section=routing) may change them.
        if (($validated['section'] ?? null) === 'routing') {
            OwnerSetting::set('record_calls', $request->boolean('record_calls') ? '1' : '0');
            OwnerSetting::set('missed_call_sets_break', $request->boolean('missed_call_sets_break') ? '1' : '0');
        }

        return redirect()->route('admin.settings.edit')
            ->with('settings_tab', match ($validated['section'] ?? null) {
                'routing' => 'routing',
                'script' => 'script',
                'onetime_secret' => 'onetime-secret',
                default => array_key_exists('username', $validated) ? 'onetime-secret' : 'telephony',
            })
            ->with('success', 'Settings saved.');
    }

    public function testOneTimeSecret(): RedirectResponse
    {
        $resolved = OneTimeSecretConfig::resolve();

        if (empty($resolved['username']) || empty($resolved['api_token'])) {
            return redirect()->route('admin.settings.edit')->with('settings_tab', 'onetime-secret')
                ->with('error', 'OneTimeSecret username and API token must be set before testing.');
        }

        if (OneTimeSecretConfig::testConnection()) {
            return redirect()->route('admin.settings.edit')->with('settings_tab', 'onetime-secret')
                ->with('success', 'OneTimeSecret connection works ('.$resolved['region'].' region). Test secret created and burned.');
        }

        $message = 'OneTimeSecret connection failed. Check the username, API token and region.';

        if (OneTimeSecretConfig::$lastError !== null && str_contains(OneTimeSecretConfig::$lastError, 'SSL certificate')) {
            $message = 'OneTimeSecret connection failed: this server could not verify the SSL certificate (cURL error 60). Install a CA bundle (cacert.pem) in PHP and set curl.cainfo in php.ini, then try again.';
        }

        return redirect()->route('admin.settings.edit')->with('settings_tab', 'onetime-secret')
            ->with('error', $message);
    }

    public function testTwilio(): RedirectResponse
    {
        $resolved = TwilioConfig::resolve();

        if (empty($resolved['account_sid']) || empty($resolved['auth_token'])) {
            return redirect()->route('admin.settings.edit')
                ->with('settings_tab', 'telephony')
                ->with('error', 'Twilio Account SID and Auth Token must be set before testing.');
        }

        if (TwilioConfig::testConnection()) {
            return redirect()->route('admin.settings.edit')
                ->with('settings_tab', 'telephony')
                ->with('success', 'Twilio connection works (Account SID verified).');
        }

        $message = 'Twilio connection failed. Check the Account SID and Auth Token.';

        if (TwilioConfig::$lastError !== null && str_contains(TwilioConfig::$lastError, 'SSL certificate')) {
            $message = 'Twilio connection failed: this server could not verify the SSL certificate (cURL error 60). Install a CA bundle (cacert.pem) in PHP and set curl.cainfo in php.ini, then try again.';
        }

        return redirect()->route('admin.settings.edit')
            ->with('error', $message);
    }
}
