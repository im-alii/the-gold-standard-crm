<?php

namespace App\Services\Telephony;

use App\Models\LiveCall;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Live Twilio provider. Architecture (spec §3.3 / §3.7, M0.3-M0.8):
 *
 *  - Each live call is ONE Twilio conference named after the call.
 *  - The server adds every leg with the Participants API: the vendor
 *    (CRM softphone or their mobile), the prospect (dialled from the
 *    shared DID) and later the selected agent (softphone or phone).
 *  - The prospect and agent legs end the conference when they leave;
 *    the vendor leg does not, so the vendor can drop out after the warm
 *    introduction without disconnecting the client and agent.
 *  - A queued caller is a held participant: Twilio keeps the line open
 *    and plays the hold announcement until the agent is free.
 */
class TwilioTelephonyProvider implements TelephonyProviderInterface
{
    public function __construct(protected TwilioRestClient $client) {}

    public function isLive(): bool
    {
        return true;
    }

    public function connectVendor(LiveCall $call, User $vendorUser): void
    {
        $to = $call->vendor_mode === 'phone'
            ? PhoneNumber::toE164($vendorUser->phone)
            : 'client:'.self::identityFor($vendorUser);

        if (empty($to)) {
            throw new RuntimeException('Your profile has no valid phone number, so Twilio cannot call you back. Add it in your profile or use the browser softphone.');
        }

        $participant = $this->client->createParticipant($call->conference_name, $this->conferenceParams($call) + [
            'From' => $this->sharedDid(),
            'To' => $to,
            'Label' => 'vendor',
            'StartConferenceOnEnter' => true,
            'EndConferenceOnExit' => false,
            'Beep' => false,
            'Timeout' => 30,
            'StatusCallback' => TwilioUrls::participant($call, 'vendor'),
            'StatusCallbackMethod' => 'POST',
            'StatusCallbackEvent' => ['initiated', 'ringing', 'answered', 'completed'],
        ]);

        $call->update([
            'vendor_call_sid' => $participant['call_sid'] ?? null,
            'conference_sid' => $participant['conference_sid'] ?? $call->conference_sid,
        ]);
    }

    public function dialProspect(LiveCall $call): void
    {
        $call->loadMissing('lead');
        $to = PhoneNumber::toE164($call->lead?->callback_number);

        if (empty($to)) {
            throw new RuntimeException('The prospect phone number is not a valid US number.');
        }

        $participant = $this->client->createParticipant($call->conference_name, $this->conferenceParams($call) + [
            'From' => $this->sharedDid(),
            'To' => $to,
            'Label' => 'prospect',
            'StartConferenceOnEnter' => true,
            'EndConferenceOnExit' => true,
            'EarlyMedia' => true,
            'Beep' => false,
            'Timeout' => 45,
            'StatusCallback' => TwilioUrls::participant($call, 'prospect'),
            'StatusCallbackMethod' => 'POST',
            'StatusCallbackEvent' => ['initiated', 'ringing', 'answered', 'completed'],
        ]);

        $call->update([
            'prospect_call_sid' => $participant['call_sid'] ?? null,
            'conference_sid' => $participant['conference_sid'] ?? $call->conference_sid,
        ]);
    }

    public function connectAgent(Transfer $transfer): void
    {
        $transfer->loadMissing(['agent.user', 'liveCall']);
        $agent = $transfer->agent;
        $call = $transfer->liveCall;

        if ($agent === null || $call === null) {
            throw new RuntimeException('Transfer #'.$transfer->id.' has no agent or live call.');
        }

        $to = $agent->endpoint === 'phone'
            ? PhoneNumber::toE164($agent->user?->phone)
            : 'client:'.$agent->clientIdentity();

        if (empty($to)) {
            throw new RuntimeException('Agent '.$agent->user?->name.' rings on their phone but has no valid phone number on file.');
        }

        $participant = $this->client->createParticipant($call->conference_name, $this->conferenceParams($call) + [
            'From' => $this->sharedDid(),
            'To' => $to,
            'Label' => 'agent',
            'StartConferenceOnEnter' => true,
            'EndConferenceOnExit' => true,
            'Beep' => false,
            'Timeout' => TelephonySettings::ringTimeoutSeconds(),
            'StatusCallback' => TwilioUrls::agent($transfer),
            'StatusCallbackMethod' => 'POST',
            'StatusCallbackEvent' => ['initiated', 'ringing', 'answered', 'completed'],
        ]);

        $transfer->update([
            'agent_call_sid' => $participant['call_sid'] ?? null,
            'external_call_id' => $participant['call_sid'] ?? $transfer->external_call_id,
        ]);

        if (! empty($participant['conference_sid']) && $call->conference_sid !== $participant['conference_sid']) {
            $call->update(['conference_sid' => $participant['conference_sid']]);
        }
    }

    public function setProspectHold(LiveCall $call, bool $hold): void
    {
        if (empty($call->conference_sid) || empty($call->prospect_call_sid)) {
            throw new RuntimeException('The prospect is not connected to the call yet.');
        }

        $this->client->updateParticipant($call->conference_sid, $call->prospect_call_sid, $hold
            ? ['Hold' => true, 'HoldUrl' => TwilioUrls::hold(), 'HoldMethod' => 'POST']
            : ['Hold' => false]);
    }

    public function removeVendor(LiveCall $call): void
    {
        $this->client->hangUp($call->vendor_call_sid);
    }

    public function hangUpAgent(Transfer $transfer): void
    {
        $this->client->hangUp($transfer->agent_call_sid);
    }

    public function endLiveCall(LiveCall $call, ?string $prospectMessage = null): void
    {
        if ($prospectMessage !== null && ! empty($call->prospect_call_sid)) {
            try {
                $this->client->updateCall($call->prospect_call_sid, [
                    'Twiml' => '<Response><Say>'.e($prospectMessage).'</Say><Hangup/></Response>',
                ]);
            } catch (RuntimeException) {
                $this->client->hangUp($call->prospect_call_sid);
            }
        } else {
            $this->client->hangUp($call->prospect_call_sid);
        }

        $this->client->hangUp($call->vendor_call_sid);
    }

    public function supportsDialerBridge(): bool
    {
        return true;
    }

    /** Twilio client identity for any CRM user's softphone. */
    public static function identityFor(User $user): string
    {
        return 'gs_user_'.$user->id;
    }

    /**
     * Conference-wide callbacks and recording, sent with every participant
     * (whichever participant starts the conference sets them).
     *
     * @return array<string, mixed>
     */
    protected function conferenceParams(LiveCall $call): array
    {
        $params = [
            'ConferenceStatusCallback' => TwilioUrls::conference($call),
            'ConferenceStatusCallbackMethod' => 'POST',
            'ConferenceStatusCallbackEvent' => ['start', 'end', 'join', 'leave', 'hold'],
            'WaitUrl' => TwilioUrls::hold(),
            'WaitMethod' => 'POST',
        ];

        if (TelephonySettings::recordCalls()) {
            $params['ConferenceRecord'] = 'record-from-start';
            $params['ConferenceRecordingStatusCallback'] = TwilioUrls::recording($call);
            $params['ConferenceRecordingStatusCallbackMethod'] = 'POST';
        }

        return $params;
    }

    protected function sharedDid(): string
    {
        $did = TwilioConfig::sharedDid();

        if (empty($did)) {
            throw new RuntimeException('No shared DID: add the Twilio phone number in Settings > Telephony.');
        }

        return $did;
    }

    /**
     * Verify Twilio's X-Twilio-Signature: HMAC-SHA1 of the public URL
     * Twilio called plus the sorted POST parameters. The URL is rebuilt
     * from the configured webhook base URL (the ngrok/public address), not
     * from the request, because behind ngrok or a proxy the app sees a
     * different host/scheme than Twilio signed.
     */
    public function isValidRequest(Request $request): bool
    {
        $token = TwilioConfig::resolve()['auth_token'];

        if (empty($token)) {
            // Nothing to verify against: only acceptable in demo mode.
            return TwilioConfig::provider() !== 'twilio';
        }

        $signature = (string) $request->header('X-Twilio-Signature', '');

        if ($signature === '') {
            return false;
        }

        return hash_equals(self::signature($token, TwilioConfig::webhookBaseUrl().$request->getRequestUri(), $request->request->all()), $signature);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public static function signature(string $token, string $url, array $params): string
    {
        ksort($params);

        $data = $url;

        foreach ($params as $key => $value) {
            $data .= $key.(is_array($value) ? implode('', $value) : $value);
        }

        return base64_encode(hash_hmac('sha1', $data, $token, true));
    }
}
