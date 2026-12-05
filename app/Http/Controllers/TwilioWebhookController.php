<?php

namespace App\Http\Controllers;

use App\Models\LiveCall;
use App\Models\Transfer;
use App\Services\Telephony\TelephonySettings;
use App\Services\Telephony\TransferService;
use App\Services\Telephony\TwilioRestClient;
use App\Services\Telephony\TwilioTelephonyProvider;
use App\Services\Telephony\TwilioUrls;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Public Twilio webhooks (no login — Twilio calls these, not a user).
 * Every request must carry a valid X-Twilio-Signature. The handlers only
 * translate Twilio's events into TransferService calls, which are
 * idempotent: Twilio may deliver an event twice.
 */
class TwilioWebhookController extends Controller
{
    /**
     * Inbound call to the shared DID: a vendor's own dialer handing a
     * prospect in (spec Q3 fallback). The vendor keys in the 6-digit
     * transfer code shown on their desk.
     */
    public function voice(Request $request): Response
    {
        $this->ensureValidSignature($request);

        return $this->twiml(
            '<Gather input="dtmf" numDigits="6" timeout="10" action="'.e(TwilioUrls::voiceCode()).'" method="POST">'
            .'<Say>Please enter the six digit transfer code.</Say>'
            .'</Gather>'
            .'<Say>No transfer code was received. Goodbye.</Say><Hangup/>'
        );
    }

    /** The code was keyed in: join the caller to that vendor's live call. */
    public function voiceCode(Request $request, TransferService $service): Response
    {
        $this->ensureValidSignature($request);

        $code = preg_replace('/\D/', '', (string) $request->input('Digits', ''));
        $call = $code === '' ? null : LiveCall::where('status', 'awaiting_dialer')
            ->where('transfer_code', $code)
            ->latest('id')
            ->first();

        if ($call === null) {
            return $this->twiml('<Say>That transfer code is not active. Goodbye.</Say><Hangup/>');
        }

        $service->attachDialerProspect($call, (string) $request->input('CallSid'));

        return $this->twiml(
            '<Dial><Conference beep="false" startConferenceOnEnter="true" endConferenceOnExit="true"'
            .' participantLabel="prospect"'
            .' waitUrl="'.e(TwilioUrls::hold()).'" waitMethod="POST"'
            .' statusCallback="'.e(TwilioUrls::conference($call)).'" statusCallbackMethod="POST"'
            .' statusCallbackEvent="start end join leave hold"'
            .(TelephonySettings::recordCalls() ? ' record="record-from-start" recordingStatusCallback="'.e(TwilioUrls::recording($call)).'"' : '')
            .'>'.e($call->conference_name).'</Conference></Dial>'
        );
    }

    /** Announced hold / wait music (spec §3.7: never a silent hold). */
    public function hold(Request $request): Response
    {
        $this->ensureValidSignature($request);

        return $this->twiml(
            '<Say>'.e(TelephonySettings::holdMessage()).'</Say>'
            .'<Play loop="0">'.e(TelephonySettings::holdMusicUrl()).'</Play>'
        );
    }

    /** Status of the vendor or prospect leg. */
    public function participant(Request $request, TransferService $service, LiveCall $liveCall, string $leg): Response
    {
        $this->ensureValidSignature($request);

        $status = (string) $request->input('CallStatus', '');
        $callSid = $request->input('CallSid');

        if ($leg === 'vendor') {
            $service->onVendorLeg($liveCall, $status, $callSid);
        } else {
            $service->onProspectLeg($liveCall, $status, $callSid);
        }

        return response('', 204);
    }

    /** Status of an agent leg. */
    public function agent(Request $request, TransferService $service, Transfer $transfer): Response
    {
        $this->ensureValidSignature($request);

        $duration = $request->input('CallDuration');

        $service->onAgentLeg(
            $transfer,
            (string) $request->input('CallStatus', ''),
            $request->input('CallSid'),
            $duration === null ? null : (int) $duration,
        );

        return response('', 204);
    }

    /**
     * Conference events. Keeps the conference sid and, as a safety net,
     * closes legs that left without their own status callback (a dialer
     * hand-in has no participant callback).
     */
    public function conference(Request $request, TransferService $service, LiveCall $liveCall): Response
    {
        $this->ensureValidSignature($request);

        $event = (string) $request->input('StatusCallbackEvent', '');
        $callSid = (string) $request->input('CallSid', '');

        $service->onConferenceEvent($liveCall, $event, $request->input('ConferenceSid'));

        if ($event === 'participant-leave' && $callSid !== '') {
            $liveCall->refresh();

            if ($callSid === $liveCall->prospect_call_sid) {
                $service->onProspectLeg($liveCall, 'completed', $callSid);
            } elseif ($callSid === $liveCall->vendor_call_sid) {
                $service->onVendorLeg($liveCall, 'completed', $callSid);
            }
        }

        return response('', 204);
    }

    /** Recording finished (only when recording is switched on in Settings). */
    public function recording(Request $request, LiveCall $liveCall): Response
    {
        $this->ensureValidSignature($request);

        if ($request->input('RecordingStatus') === 'completed' && $request->filled('RecordingUrl')) {
            $liveCall->update(['recording_url' => (string) $request->input('RecordingUrl')]);
        }

        return response('', 204);
    }

    protected function twiml(string $inner): Response
    {
        return response(
            '<?xml version="1.0" encoding="UTF-8"?><Response>'.$inner.'</Response>',
            200,
            ['Content-Type' => 'text/xml']
        );
    }

    protected function ensureValidSignature(Request $request): void
    {
        $provider = new TwilioTelephonyProvider(new TwilioRestClient);

        if (! $provider->isValidRequest($request)) {
            abort(403, 'Invalid Twilio signature.');
        }
    }
}
