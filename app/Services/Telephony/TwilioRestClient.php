<?php

namespace App\Services\Telephony;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Thin wrapper over the Twilio REST API (2010-04-01) using Laravel's
 * HTTP client, so no Twilio SDK dependency is needed and tests fake it
 * with Http::fake(). Every method throws a RuntimeException with a
 * readable reason when Twilio refuses, so callers can release a
 * reservation and show the vendor why.
 */
class TwilioRestClient
{
    /**
     * Add a participant to a conference by its friendly name. Twilio
     * creates the conference when no active one has that name.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function createParticipant(string $conferenceName, array $params): array
    {
        return $this->send('post', '/Conferences/'.rawurlencode($conferenceName).'/Participants.json', $params);
    }

    /**
     * Hold/unhold, mute or re-point a participant (needs the CF... sid).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function updateParticipant(string $conferenceSid, string $callSid, array $params): array
    {
        return $this->send('post', '/Conferences/'.$conferenceSid.'/Participants/'.$callSid.'.json', $params);
    }

    /**
     * Update a live call: hang it up (Status=completed) or replace its
     * TwiML (play a message, then hang up).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function updateCall(string $callSid, array $params): array
    {
        return $this->send('post', '/Calls/'.$callSid.'.json', $params);
    }

    public function hangUp(?string $callSid): void
    {
        if (empty($callSid)) {
            return;
        }

        try {
            $this->updateCall($callSid, ['Status' => 'completed']);
        } catch (RuntimeException) {
            // Already ended on Twilio's side: nothing left to hang up.
        }
    }

    /**
     * Create a standard API Key for signing softphone tokens.
     *
     * @return array{sid: string, secret: string}
     */
    public function createApiKey(string $friendlyName): array
    {
        $response = $this->send('post', '/Keys.json', ['FriendlyName' => $friendlyName]);

        if (empty($response['sid']) || empty($response['secret'])) {
            throw new RuntimeException('Twilio did not return an API Key sid/secret.');
        }

        return ['sid' => (string) $response['sid'], 'secret' => (string) $response['secret']];
    }

    /** Point the shared DID's incoming-call webhook at this CRM. */
    public function configureIncomingNumber(string $phoneNumber, string $voiceUrl): string
    {
        $list = $this->send('get', '/IncomingPhoneNumbers.json', ['PhoneNumber' => $phoneNumber]);
        $number = $list['incoming_phone_numbers'][0] ?? null;

        if ($number === null) {
            throw new RuntimeException('The shared DID '.$phoneNumber.' was not found in this Twilio account. Buy it in the Twilio Console first.');
        }

        $this->send('post', '/IncomingPhoneNumbers/'.$number['sid'].'.json', [
            'VoiceUrl' => $voiceUrl,
            'VoiceMethod' => 'POST',
        ]);

        return (string) $number['sid'];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    protected function send(string $method, string $path, array $params = []): array
    {
        $resolved = TwilioConfig::resolve();

        if (empty($resolved['account_sid']) || empty($resolved['auth_token'])) {
            throw new RuntimeException('Twilio is not configured: add the Account SID and Auth Token in Settings > Telephony.');
        }

        try {
            $request = $this->request($resolved['account_sid'], $resolved['auth_token']);
            $url = TwilioConfig::baseUrl().$path;

            /** @var Response $response */
            $response = $method === 'get'
                ? $request->get($url, $params)
                : $request->withBody(self::encodeForm($params), 'application/x-www-form-urlencoded')->post($url);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Twilio could not be reached: '.$exception->getMessage(), 0, $exception);
        }

        if (! $response->successful()) {
            $message = $response->json('message') ?? $response->body();

            throw new RuntimeException('Twilio refused the request ('.$response->status().'): '.$message);
        }

        return (array) $response->json();
    }

    protected function request(string $accountSid, string $authToken): PendingRequest
    {
        return Http::withBasicAuth($accountSid, $authToken)
            ->timeout(15)
            ->connectTimeout(5);
    }

    /**
     * Form-encode like Twilio's helper libraries: a list value becomes a
     * repeated key (StatusCallbackEvent=ringing&StatusCallbackEvent=answered),
     * not PHP's key[0]= style, which Twilio ignores. Booleans become
     * 'true'/'false'.
     *
     * @param  array<string, mixed>  $params
     */
    public static function encodeForm(array $params): string
    {
        $pairs = [];

        foreach ($params as $key => $value) {
            foreach ((array) $value as $item) {
                if ($item === null) {
                    continue;
                }

                if (is_bool($item)) {
                    $item = $item ? 'true' : 'false';
                }

                $pairs[] = rawurlencode((string) $key).'='.rawurlencode((string) $item);
            }
        }

        return implode('&', $pairs);
    }
}
