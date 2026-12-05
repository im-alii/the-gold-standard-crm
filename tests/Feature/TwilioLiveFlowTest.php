<?php

namespace Tests\Feature;

use App\Models\LiveCall;
use App\Models\OwnerSetting;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Twilio wiring: which REST requests the engine sends and how signed
 * webhooks drive it. Twilio is faked — nothing is dialled.
 */
class TwilioLiveFlowTest extends TestCase
{
    use InteractsWithTelephony;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTelephony(live: true);
    }

    /** Vendor answered, prospect answered: the call is live. */
    private function liveCall(?LiveCall $call = null): LiveCall
    {
        $call ??= $this->startCall();

        $this->twilioWebhook("/twilio/webhooks/participant/{$call->id}/vendor", ['CallSid' => $call->vendor_call_sid, 'CallStatus' => 'in-progress'])->assertNoContent();
        $call->refresh();
        $this->twilioWebhook("/twilio/webhooks/participant/{$call->id}/prospect", ['CallSid' => $call->prospect_call_sid, 'CallStatus' => 'in-progress'])->assertNoContent();

        return $call->fresh();
    }

    public function test_browser_call_rings_the_vendor_softphone_then_dials_the_prospect(): void
    {
        $call = $this->startCall();

        $this->assertSame('dialing_vendor', $call->status);
        $vendor = $this->twilioBodies('/Participants.json')[0];
        $this->assertSame(['client:gs_user_'.$this->vendorUser()->id], $vendor['To']);
        $this->assertSame(['+15550001111'], $vendor['From']);
        $this->assertSame(['vendor'], $vendor['Label']);
        $this->assertSame(['false'], $vendor['EndConferenceOnExit']);
        $this->assertSame(['initiated', 'ringing', 'answered', 'completed'], $vendor['StatusCallbackEvent'], 'Repeated keys, Twilio style.');
        $this->assertSame(["https://gold.ngrok-free.app/twilio/webhooks/participant/{$call->id}/vendor"], $vendor['StatusCallback']);
        $this->assertStringContainsString('/Conferences/'.$call->conference_name.'/Participants.json', $this->twilioRequests[0]->url());

        $call = $this->liveCall($call);

        $prospect = $this->twilioBodies('/Participants.json')[1];
        $this->assertSame(['+12145550182'], $prospect['To']);
        $this->assertSame(['prospect'], $prospect['Label']);
        $this->assertSame(['true'], $prospect['EndConferenceOnExit']);
        $this->assertSame('live', $call->status);
        $this->assertSame('CF00000000000000000000000000000001', $call->conference_sid);
    }

    public function test_phone_mode_calls_the_vendor_mobile_first(): void
    {
        $call = $this->startCall(mode: 'phone');

        $this->assertSame(['+15551230003'], $this->twilioBodies('/Participants.json')[0]['To']);
        $this->assertSame('phone', $call->vendor_mode);
    }

    public function test_transfer_now_rings_the_agent_softphone_and_warm_handoff_completes(): void
    {
        $agent = $this->onlineAgent();
        $call = $this->liveCall();

        $transferId = $this->transfer($call, $agent)->assertCreated()->json('transfer.id');
        $transfer = Transfer::findOrFail($transferId);

        $agentLeg = $this->twilioBodies('/Participants.json')[2];
        $this->assertSame(['client:gs_user_'.$agent->user_id], $agentLeg['To']);
        $this->assertSame(['agent'], $agentLeg['Label']);
        $this->assertSame(['20'], $agentLeg['Timeout']);
        $this->assertSame(["https://gold.ngrok-free.app/twilio/webhooks/agent/{$transfer->id}"], $agentLeg['StatusCallback']);
        $this->assertSame('ringing', $transfer->status);

        $this->twilioWebhook("/twilio/webhooks/agent/{$transfer->id}", ['CallSid' => $transfer->agent_call_sid, 'CallStatus' => 'in-progress'])->assertNoContent();
        $this->assertSame('joined', $transfer->fresh()->status);

        $this->actingAs($this->vendorUser())->postJson("/transfers/calls/{$call->id}/leave", ['acknowledged' => true])->assertOk();
        $hangUps = $this->twilioBodies('/Calls/'.$call->vendor_call_sid.'.json');
        $this->assertSame(['completed'], $hangUps[0]['Status']);
        $this->assertSame('vendor_left', $transfer->fresh()->status);

        // Twilio reports the vendor leg gone afterwards: nothing changes.
        $this->twilioWebhook("/twilio/webhooks/participant/{$call->id}/vendor", ['CallSid' => $call->vendor_call_sid, 'CallStatus' => 'completed'])->assertNoContent();
        $this->assertSame('vendor_left', $transfer->fresh()->status);

        $this->twilioWebhook("/twilio/webhooks/agent/{$transfer->id}", ['CallSid' => $transfer->agent_call_sid, 'CallStatus' => 'completed', 'CallDuration' => '312'])->assertNoContent();
        $this->assertSame('completed', $transfer->fresh()->status);
        $this->assertDatabaseHas('call_logs', ['transfer_id' => $transfer->id, 'duration_seconds' => 312]);

        $this->twilioWebhook("/twilio/webhooks/participant/{$call->id}/prospect", ['CallSid' => $call->prospect_call_sid, 'CallStatus' => 'completed'])->assertNoContent();
        $this->assertSame('ended', $call->fresh()->status);
        $this->assertSame(3, $call->callLegs()->distinct('leg')->count('leg'));
    }

    public function test_duplicate_webhooks_are_harmless(): void
    {
        $agent = $this->onlineAgent();
        $call = $this->liveCall();
        $transfer = Transfer::findOrFail($this->transfer($call, $agent)->json('transfer.id'));

        foreach ([1, 2] as $attempt) {
            $this->twilioWebhook("/twilio/webhooks/agent/{$transfer->id}", ['CallSid' => $transfer->agent_call_sid, 'CallStatus' => 'in-progress'])->assertNoContent();
        }

        $this->assertSame(1, $transfer->events()->where('event', 'agent_joined')->count());
    }

    public function test_agent_no_answer_releases_the_agent_and_tells_the_vendor_why(): void
    {
        $agent = $this->onlineAgent();
        $call = $this->liveCall();
        $transfer = Transfer::findOrFail($this->transfer($call, $agent)->json('transfer.id'));

        $this->twilioWebhook("/twilio/webhooks/agent/{$transfer->id}", ['CallSid' => $transfer->agent_call_sid, 'CallStatus' => 'no-answer'])->assertNoContent();

        $this->assertSame('failed', $transfer->fresh()->status);
        $this->assertSame('Agent did not answer within 20 seconds.', $transfer->fresh()->failure_reason);
        $this->assertSame('Break', $agent->fresh()->status);
        $this->assertTrue($call->fresh()->isLive());
    }

    public function test_missed_call_rule_can_be_switched_off(): void
    {
        OwnerSetting::set('missed_call_sets_break', '0');
        $agent = $this->onlineAgent();
        $call = $this->liveCall();
        $transfer = Transfer::findOrFail($this->transfer($call, $agent)->json('transfer.id'));

        $this->twilioWebhook("/twilio/webhooks/agent/{$transfer->id}", ['CallSid' => $transfer->agent_call_sid, 'CallStatus' => 'busy'])->assertNoContent();

        $this->assertSame('Available', $agent->fresh()->status);
    }

    public function test_twilio_refusal_releases_the_reservation_with_a_clear_reason(): void
    {
        $agent = $this->onlineAgent();
        $call = $this->liveCall();

        $this->twilioStatus = 400;
        $this->transfer($call, $agent)->assertStatus(422)->assertJsonPath('message', 'Twilio refused the request (400): Twilio said no');

        $this->assertSame('failed', Transfer::firstOrFail()->status);
        $this->assertSame('available', $this->actingAs($this->vendorUser())->getJson('/transfers/desk/state')->json('agents.0.state'));
    }

    public function test_hold_puts_the_prospect_participant_on_announced_hold(): void
    {
        $call = $this->liveCall();

        $this->actingAs($this->vendorUser())->postJson("/transfers/calls/{$call->id}/hold", ['hold' => true])->assertOk();

        $hold = $this->twilioBodies('/Participants/'.$call->prospect_call_sid.'.json')[0];
        $this->assertSame(['true'], $hold['Hold']);
        $this->assertSame(['https://gold.ngrok-free.app/twilio/webhooks/hold'], $hold['HoldUrl']);

        $twiml = $this->twilioWebhook('/twilio/webhooks/hold', [])->assertOk()->getContent();
        $this->assertStringContainsString('<Say>Thank you for holding.', $twiml);
        $this->assertStringContainsString('<Play loop="0">', $twiml);
    }

    public function test_prospect_no_answer_fails_the_call(): void
    {
        $call = $this->startCall();
        $this->twilioWebhook("/twilio/webhooks/participant/{$call->id}/vendor", ['CallSid' => $call->vendor_call_sid, 'CallStatus' => 'in-progress']);
        $call->refresh();

        $this->twilioWebhook("/twilio/webhooks/participant/{$call->id}/prospect", ['CallSid' => $call->prospect_call_sid, 'CallStatus' => 'no-answer']);

        $this->assertSame('failed', $call->fresh()->status);
        $this->assertSame('Prospect did not answer.', $call->fresh()->failure_reason);
    }

    public function test_webhooks_require_a_valid_signature_for_the_public_url(): void
    {
        $call = $this->startCall();
        $params = ['CallSid' => 'CAx', 'CallStatus' => 'in-progress'];

        $this->withHeader('X-Twilio-Signature', 'forged')->post("/twilio/webhooks/participant/{$call->id}/vendor", $params)->assertForbidden();
        $this->post('/twilio/webhooks/voice', [])->assertForbidden();

        // Signed for the ngrok URL Twilio called, even though the app runs on localhost.
        $this->twilioWebhook("/twilio/webhooks/participant/{$call->id}/vendor", $params)->assertNoContent();
    }

    public function test_vendor_dialer_hands_the_prospect_in_with_the_transfer_code(): void
    {
        $call = $this->startCall(mode: 'dialer');
        $this->assertSame('awaiting_dialer', $call->status);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $call->transfer_code);
        $this->assertSame([], $this->twilioRequests, 'Nothing is dialled for a dialer hand-in.');

        $this->twilioWebhook('/twilio/webhooks/voice', ['CallSid' => 'CAinbound', 'From' => '+13125550000'])
            ->assertOk()->assertSee('<Gather', false);

        $this->twilioWebhook('/twilio/webhooks/voice/code', ['CallSid' => 'CAinbound', 'Digits' => '000000'])
            ->assertOk()->assertSee('not active', false);

        $twiml = $this->twilioWebhook('/twilio/webhooks/voice/code', ['CallSid' => 'CAinbound', 'Digits' => $call->transfer_code])
            ->assertOk()->getContent();

        $this->assertStringContainsString('>'.$call->conference_name.'</Conference>', $twiml);
        $this->assertSame('live', $call->fresh()->status);
        $this->assertSame('CAinbound', $call->fresh()->prospect_call_sid);

        $this->twilioWebhook("/twilio/webhooks/conference/{$call->id}", ['StatusCallbackEvent' => 'participant-leave', 'CallSid' => 'CAinbound', 'ConferenceSid' => 'CF1'])->assertNoContent();
        $this->assertSame('ended', $call->fresh()->status);
    }

    public function test_queued_call_is_promoted_with_unhold_and_vendor_recall(): void
    {
        $agent = $this->onlineAgent();
        $callA = $this->liveCall();
        $transferA = Transfer::findOrFail($this->transfer($callA, $agent)->json('transfer.id'));
        $this->twilioWebhook("/twilio/webhooks/agent/{$transferA->id}", ['CallSid' => $transferA->agent_call_sid, 'CallStatus' => 'in-progress']);

        $vendorB = $this->secondVendorUser();
        $callB = $this->startCall($vendorB, name: 'Client B');
        $this->twilioWebhook("/twilio/webhooks/participant/{$callB->id}/vendor", ['CallSid' => $callB->vendor_call_sid, 'CallStatus' => 'in-progress']);
        $callB->refresh();
        $this->twilioWebhook("/twilio/webhooks/participant/{$callB->id}/prospect", ['CallSid' => $callB->prospect_call_sid, 'CallStatus' => 'in-progress']);

        $queued = Transfer::findOrFail($this->transfer($callB->fresh(), $agent, 'queue', $vendorB)->assertCreated()->json('transfer.id'));
        $this->actingAs($vendorB)->postJson("/transfers/calls/{$callB->id}/leave", ['recall' => true])->assertOk();
        $this->assertTrue($callB->fresh()->prospect_on_hold);
        $this->assertTrue($callB->fresh()->recall_vendor);

        $before = count($this->twilioRequests);
        $this->twilioWebhook("/twilio/webhooks/agent/{$transferA->id}", ['CallSid' => $transferA->agent_call_sid, 'CallStatus' => 'completed', 'CallDuration' => '60']);

        $this->assertSame('ringing', $queued->fresh()->status);
        $after = array_slice($this->twilioRequests, $before);
        $urls = array_map(fn ($request) => $request->url(), $after);

        $this->assertTrue(collect($urls)->contains(fn ($url) => str_contains($url, '/Participants/'.$callB->prospect_call_sid.'.json')), 'Caller taken off hold.');
        $newLegs = array_values(array_filter($after, fn ($request) => str_contains($request->url(), '/Participants.json')));
        $this->assertCount(2, $newLegs, 'Agent rung and vendor recalled for the intro.');
        $this->assertFalse($callB->fresh()->prospect_on_hold);
    }

    public function test_softphone_token_is_an_incoming_only_jwt_for_the_user(): void
    {
        $agent = $this->onlineAgent();
        $response = $this->actingAs($agent->user)->getJson('/telephony/token')->assertOk();

        [$header, $payload, $signature] = explode('.', $response->json('token'));
        $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
        $head = json_decode(base64_decode(strtr($header, '-_', '+/')), true);

        $this->assertSame('twilio-fpa;v=1', $head['cty']);
        $this->assertSame('SKtest', $claims['iss']);
        $this->assertSame('ACtest', $claims['sub']);
        $this->assertSame('gs_user_'.$agent->user_id, $claims['grants']['identity']);
        $this->assertTrue($claims['grants']['voice']['incoming']['allow']);
        $this->assertArrayNotHasKey('outgoing', $claims['grants']['voice']);

        $expected = rtrim(strtr(base64_encode(hash_hmac('sha256', $header.'.'.$payload, 'key-secret', true)), '+/', '-_'), '=');
        $this->assertSame($expected, $signature);

        $this->actingAs(User::where('email', 'retention@example.test')->first())->getJson('/telephony/token')->assertForbidden();
    }
}
