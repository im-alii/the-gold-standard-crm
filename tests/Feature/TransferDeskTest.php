<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\LiveCall;
use App\Models\OneTimeSecretRecord;
use App\Models\OwnerSetting;
use App\Models\QueueEntry;
use App\Models\Transfer;
use App\Services\Telephony\TransferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The vendor-to-agent transfer engine in demo mode (no Twilio): every
 * spec §3 / §12 telephony rule that does not depend on real audio.
 * The same engine runs with Twilio; TwilioLiveFlowTest covers that wiring.
 */
class TransferDeskTest extends TestCase
{
    use InteractsWithTelephony;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTelephony(live: false);
    }

    public function test_vendor_opens_the_desk_and_agents_cannot(): void
    {
        $this->actingAs($this->vendorUser())->get('/transfers/desk')
            ->assertOk()
            ->assertSee('Prospect intake')
            ->assertSee('Warm-transfer script')
            ->assertSee('Demo mode');

        $this->actingAs($this->agentModel()->user)->get('/transfers/desk')->assertForbidden();
    }

    public function test_intake_normalises_the_phone_and_rejects_bad_numbers(): void
    {
        $this->actingAs($this->vendorUser())->postJson('/transfers/leads', [
            'client_name' => 'Betty Johnson',
            'callback_number' => '(214) 555-0182',
            'state' => 'TX',
        ])->assertCreated();

        $this->assertDatabaseHas('leads', ['client_name' => 'Betty Johnson', 'callback_number' => '+12145550182', 'vendor_user_id' => $this->vendorUser()->id]);

        $this->actingAs($this->vendorUser())->postJson('/transfers/leads', [
            'client_name' => 'Bad Number',
            'callback_number' => '12345',
            'state' => 'TX',
        ])->assertStatus(422)->assertJsonValidationErrors('callback_number');
    }

    public function test_desk_lists_only_agents_licensed_for_the_state_with_live_presence(): void
    {
        $this->onlineAgent('agent1@example.test');
        $agent2 = $this->agentModel('agent2@example.test');
        $agent2->update(['last_seen_at' => now()->subMinutes(5), 'device_registered' => true]);
        $this->license($this->agentModel('agent1@example.test'), 'FL');

        $tx = $this->actingAs($this->vendorUser())->getJson('/transfers/desk/state?state=TX')->assertOk();
        $this->assertCount(2, $tx->json('agents'));
        $this->assertSame('available', collect($tx->json('agents'))->firstWhere('name', 'Agent One')['state']);
        $this->assertSame('offline', collect($tx->json('agents'))->firstWhere('name', 'Agent Two')['state']);

        $fl = $this->actingAs($this->vendorUser())->getJson('/transfers/desk/state?state=FL')->assertOk();
        $this->assertSame(['Agent One'], collect($fl->json('agents'))->pluck('name')->all());
    }

    public function test_full_warm_transfer_vendor_introduces_then_leaves_and_call_completes(): void
    {
        $agent = $this->onlineAgent();
        $call = $this->startCall();

        $this->assertSame('live', $call->status);
        $this->assertTrue($call->prospect_connected && $call->vendor_connected);

        $transferId = $this->transfer($call, $agent)->assertCreated()->json('transfer.id');
        $transfer = Transfer::findOrFail($transferId);
        $this->assertSame('ringing', $transfer->status);

        // Agent accepts (demo answer).
        $this->actingAs($agent->user)->postJson("/transfers/workstation/{$transfer->id}/demo/answer")->assertOk();
        $this->assertSame('joined', $transfer->fresh()->status);

        // Leaving before confirming the introduction is refused.
        $this->actingAs($this->vendorUser())->postJson("/transfers/calls/{$call->id}/leave", ['acknowledged' => false])
            ->assertStatus(422)->assertJsonPath('message', 'Confirm you completed the approved introduction before leaving.');

        $this->actingAs($this->vendorUser())->postJson("/transfers/calls/{$call->id}/leave", ['acknowledged' => true])->assertOk();

        $transfer->refresh();
        $this->assertSame('vendor_left', $transfer->status);
        $this->assertNotNull($transfer->script_acknowledged_at);
        $this->assertFalse($call->fresh()->vendor_connected);
        $this->assertTrue($call->fresh()->prospect_connected, 'Client stays connected after the vendor leaves (P0-04).');

        // Agent hangs up: transfer completed, call ended, agent free again.
        $this->actingAs($agent->user)->postJson("/transfers/workstation/{$transfer->id}/hangup")->assertOk();
        $this->assertSame('completed', $transfer->fresh()->status);
        $this->assertSame('ended', $call->fresh()->status);
        $this->assertDatabaseHas('call_logs', ['transfer_id' => $transfer->id, 'status' => 'completed']);
        $this->assertSame('transferred', $this->lead($call)->status);

        $events = $transfer->events()->pluck('event')->all();
        foreach (['reserved', 'agent_ringing', 'agent_joined', 'vendor_left', 'call_completed'] as $event) {
            $this->assertContains($event, $events);
        }
    }

    public function test_vendor_cannot_walk_away_without_a_transfer(): void
    {
        $call = $this->startCall();

        $this->actingAs($this->vendorUser())->postJson("/transfers/calls/{$call->id}/leave", ['acknowledged' => true])
            ->assertStatus(422);

        $this->assertTrue($call->fresh()->vendor_connected);
    }

    public function test_server_rejects_unlicensed_offline_and_wrong_action_agents(): void
    {
        $agent1 = $this->onlineAgent();
        $agent2 = $this->agentModel('agent2@example.test'); // offline

        $fl = $this->startCall(state: 'FL');
        $this->transfer($fl, $agent1)->assertStatus(422)->assertJsonPath('message', 'Agent Agent One is not licensed for FL.');
        $this->actingAs($this->vendorUser())->postJson("/transfers/calls/{$fl->id}/end")->assertOk();

        $tx = $this->startCall();
        $this->transfer($tx, $agent2)->assertStatus(422);
        $this->transfer($tx, $agent1, 'queue')->assertStatus(422)->assertJsonPath('message', 'Agent Agent One is free — use Transfer Now.');

        $this->assertSame(0, Transfer::count(), 'No invalid transfer can occur (P0-03).');
    }

    public function test_two_vendors_click_the_same_agent_only_one_reserves_the_other_may_queue(): void
    {
        $agent = $this->onlineAgent();
        $callA = $this->startCall();
        $vendorB = $this->secondVendorUser();
        $callB = $this->startCall($vendorB, name: 'Client B');

        $this->transfer($callA, $agent)->assertCreated();
        $this->transfer($callB, $agent, 'transfer_now', $vendorB)
            ->assertStatus(422)
            ->assertJsonPath('message', 'Agent Agent One is on a call — use Add to Queue.');

        $this->transfer($callB, $agent, 'queue', $vendorB)->assertCreated();

        $this->assertSame(1, Transfer::where('status', 'ringing')->count());
        $this->assertSame(1, QueueEntry::where('status', 'waiting')->count());
        $this->assertTrue($callB->fresh()->prospect_connected, 'Neither call is lost (P0-02).');
    }

    public function test_two_vendors_transfer_to_two_agents_at_once_without_crossing_data(): void
    {
        $agent1 = $this->onlineAgent('agent1@example.test');
        $agent2 = $this->onlineAgent('agent2@example.test');
        $vendorB = $this->secondVendorUser();

        $callA = $this->startCall(name: 'Client A');
        $callB = $this->startCall($vendorB, name: 'Client B');

        $this->transfer($callA, $agent1)->assertCreated();
        $this->transfer($callB, $agent2, 'transfer_now', $vendorB)->assertCreated();

        $popA = $this->actingAs($agent1->user)->getJson('/transfers/workstation/state')->assertOk();
        $popB = $this->actingAs($agent2->user)->getJson('/transfers/workstation/state')->assertOk();

        $this->assertSame('Client A', $popA->json('current.client_name'));
        $this->assertSame('Vendor A', $popA->json('current.vendor'));
        $this->assertSame('Client B', $popB->json('current.client_name'));
        $this->assertSame('Vendor B', $popB->json('current.vendor'));
        $this->assertSame('secret', $popA->json('current.handoff_source'));
    }

    public function test_repeated_request_id_does_not_create_a_second_transfer(): void
    {
        $agent = $this->onlineAgent();
        $call = $this->startCall();
        $payload = ['live_call_id' => $call->id, 'agent_id' => $agent->id, 'action' => 'transfer_now', 'request_id' => 'click-1'];

        $first = $this->actingAs($this->vendorUser())->postJson('/transfers', $payload)->assertCreated()->json('transfer.id');
        $second = $this->actingAs($this->vendorUser())->postJson('/transfers', $payload)->assertCreated()->json('transfer.id');

        $this->assertSame($first, $second);
        $this->assertSame(1, Transfer::count());
    }

    public function test_agent_declines_reservation_released_vendor_retries_without_a_new_lead(): void
    {
        $agent1 = $this->onlineAgent('agent1@example.test');
        $agent2 = $this->onlineAgent('agent2@example.test');
        $call = $this->startCall();

        $transferId = $this->transfer($call, $agent1)->json('transfer.id');
        $this->actingAs($agent1->user)->postJson("/transfers/workstation/{$transferId}/demo/decline")->assertOk();

        $failed = Transfer::findOrFail($transferId);
        $this->assertSame('failed', $failed->status);
        $this->assertSame('Agent declined the call.', $failed->failure_reason);
        $this->assertSame('Break', $agent1->fresh()->status, 'Owner rule: a missed call takes the agent off the line.');

        $state = $this->actingAs($this->vendorUser())->getJson('/transfers/desk/state')->json('call');
        $this->assertSame('failed', $state['transfer']['status']);
        $this->assertTrue($call->fresh()->isLive(), 'Client still with the vendor (P0-05).');

        $this->transfer($call, $agent2)->assertCreated();
        $this->assertSame(1, Lead::count());
        $this->assertSame(2, Transfer::where('live_call_id', $call->id)->count());
    }

    public function test_busy_agent_queue_is_fifo_and_back_to_back_when_the_current_call_ends(): void
    {
        $agent = $this->onlineAgent();
        $vendorB = $this->secondVendorUser();
        $vendorC = $this->extraVendorUser('vendor-c@example.test');

        $callA = $this->startCall(name: 'Client A');
        $callB = $this->startCall($vendorB, name: 'Client B');
        $callC = $this->startCall($vendorC, name: 'Client C');

        $transferA = $this->transfer($callA, $agent)->json('transfer.id');
        $this->actingAs($agent->user)->postJson("/transfers/workstation/{$transferA}/demo/answer")->assertOk();

        $transferB = $this->transfer($callB, $agent, 'queue', $vendorB)->assertCreated()->json('transfer.id');
        $transferC = $this->transfer($callC, $agent, 'queue', $vendorC)->assertCreated()->json('transfer.id');

        // Queue full at capacity 2.
        $vendorD = $this->extraVendorUser('vendor-d@example.test');
        $callD = $this->startCall($vendorD, name: 'Client D');
        $this->transfer($callD, $agent, 'queue', $vendorD)->assertStatus(422);

        $work = $this->actingAs($agent->user)->getJson('/transfers/workstation/state')->assertOk();
        $this->assertSame('Client A', $work->json('current.client_name'));
        $this->assertSame(['Client B', 'Client C'], collect($work->json('queue'))->pluck('client_name')->all());
        $this->assertSame('On Call · Queue Full', $work->json('presence.label'));

        $desk = $this->actingAs($vendorB)->getJson('/transfers/desk/state')->json('call.transfer');
        $this->assertSame(1, $desk['queue_position']);

        // Call A ends: B rings first (FIFO), C keeps waiting.
        $this->actingAs($agent->user)->postJson("/transfers/workstation/{$transferA}/hangup")->assertOk();

        $this->assertSame('ringing', Transfer::find($transferB)->status);
        $this->assertSame('queued', Transfer::find($transferC)->status);
        $this->assertSame(1, $this->actingAs($vendorC)->getJson('/transfers/desk/state')->json('call.transfer.queue_position'));

        $this->actingAs($agent->user)->postJson("/transfers/workstation/{$transferB}/demo/answer")->assertOk();
        $this->assertSame('joined', Transfer::find($transferB)->status);
        $this->assertSame($callB->vendor_id, Transfer::find($transferB)->vendor_id, 'Original vendor attribution kept (P0-17).');
    }

    public function test_queued_caller_cancel_and_caller_hang_up_are_logged(): void
    {
        $agent = $this->onlineAgent();
        $vendorB = $this->secondVendorUser();
        $callA = $this->startCall(name: 'Client A');
        $callB = $this->startCall($vendorB, name: 'Client B');

        $this->transfer($callA, $agent)->assertCreated();
        $queued = $this->transfer($callB, $agent, 'queue', $vendorB)->json('transfer.id');

        $this->actingAs($vendorB)->postJson("/transfers/{$queued}/cancel")->assertOk();
        $this->assertSame('cancelled', Transfer::find($queued)->status);
        $this->assertSame('cancelled', QueueEntry::where('transfer_id', $queued)->value('status'));

        $again = $this->transfer($callB, $agent, 'queue', $vendorB)->assertCreated()->json('transfer.id');
        app(TransferService::class)->onProspectLeg($callB->fresh(), 'completed');

        $this->assertSame('abandoned', Transfer::find($again)->status);
        $this->assertSame('ended', $callB->fresh()->status);
    }

    public function test_queue_timeout_with_vendor_gone_redirects_to_the_next_available_agent(): void
    {
        $agent1 = $this->onlineAgent('agent1@example.test');
        $vendorB = $this->secondVendorUser();
        $callA = $this->startCall(name: 'Client A');
        $callB = $this->startCall($vendorB, name: 'Client B');

        $this->transfer($callA, $agent1)->assertCreated();
        $queued = $this->transfer($callB, $agent1, 'queue', $vendorB)->json('transfer.id');

        $this->actingAs($vendorB)->postJson("/transfers/calls/{$callB->id}/leave", ['recall' => false])->assertOk();
        $this->assertTrue($callB->fresh()->prospect_on_hold, 'Caller on announced hold, not silence.');

        $agent2 = $this->onlineAgent('agent2@example.test');
        $this->travel(6)->minutes();
        $agent2->update(['last_seen_at' => now()]);
        $this->artisan('transfers:process-queue')->assertSuccessful();

        $this->assertSame('expired', Transfer::find($queued)->status);
        $redirect = Transfer::where('live_call_id', $callB->id)->latest('id')->first();
        $this->assertSame($agent2->id, $redirect->agent_id);
        $this->assertSame('ringing', $redirect->status);
    }

    public function test_overflow_callback_rule_ends_the_call_and_flags_the_lead(): void
    {
        OwnerSetting::set('overflow_action', 'callback');

        $agent = $this->onlineAgent();
        $call = $this->startCall();
        $transfer = $this->transfer($call, $agent)->json('transfer.id');

        $this->actingAs($this->vendorUser())->postJson("/transfers/calls/{$call->id}/leave", ['recall' => false])->assertOk();
        $this->actingAs($agent->user)->postJson("/transfers/workstation/{$transfer}/demo/decline")->assertOk();

        $this->assertSame('ended', $call->fresh()->status);
        $this->assertSame('callback_requested', $this->lead($call)->status);
        $this->assertNotSame('completed', Transfer::find($transfer)->status, 'Abandoned callers never count as completed transfers.');
    }

    public function test_one_time_secret_per_transfer_redeemed_once_by_the_right_agent_only(): void
    {
        $agent1 = $this->onlineAgent('agent1@example.test');
        $agent2 = $this->onlineAgent('agent2@example.test');
        $call = $this->startCall();

        $response = $this->transfer($call, $agent1)->assertCreated();
        $this->assertStringNotContainsString('onetimesecret.com', $response->getContent());
        $this->assertStringNotContainsString('secret-1', $response->getContent());

        $record = OneTimeSecretRecord::firstOrFail();
        $this->assertNotSame('secret-1', $record->getRawOriginal('secret_identifier'), 'Stored encrypted.');

        $first = $this->actingAs($agent1->user)->getJson('/transfers/workstation/state')->json('current');
        $this->assertSame('Betty Johnson', $first['client_name']);
        $this->assertSame('Prefers mornings', $first['notes']);
        $this->assertNotNull($record->fresh()->redeemed_at);

        // Polling again uses the agent's cached copy — no second redemption.
        $again = $this->actingAs($agent1->user)->getJson('/transfers/workstation/state')->json('current');
        $this->assertSame('Betty Johnson', $again['client_name']);

        // The other agent never sees it.
        $this->assertNull($this->actingAs($agent2->user)->getJson('/transfers/workstation/state')->json('current'));
        $this->actingAs($agent2->user)->postJson("/transfers/workstation/{$record->transfer_id}/hangup")->assertForbidden();

        // A queued transfer gets its own fresh secret.
        $vendorB = $this->secondVendorUser();
        $callB = $this->startCall($vendorB, name: 'Client B');
        $this->actingAs($agent1->user)->postJson("/transfers/workstation/{$record->transfer_id}/demo/answer");
        $this->transfer($callB, $agent1, 'queue', $vendorB)->assertCreated();
        $this->assertSame(2, OneTimeSecretRecord::count());
    }

    public function test_vendor_cannot_control_another_vendors_call(): void
    {
        $call = $this->startCall();
        $vendorB = $this->secondVendorUser();

        $this->actingAs($vendorB)->postJson("/transfers/calls/{$call->id}/end")->assertForbidden();
        $this->actingAs($vendorB)->postJson("/transfers/calls/{$call->id}/hold", ['hold' => true])->assertForbidden();
        $this->transfer($call, $this->onlineAgent(), 'transfer_now', $vendorB)->assertForbidden();
    }

    public function test_hold_and_end_call(): void
    {
        $call = $this->startCall();

        $this->actingAs($this->vendorUser())->postJson("/transfers/calls/{$call->id}/hold", ['hold' => true])->assertOk();
        $this->assertTrue($call->fresh()->prospect_on_hold);

        $this->actingAs($this->vendorUser())->postJson("/transfers/calls/{$call->id}/end")->assertOk();
        $this->assertSame('ended', $call->fresh()->status);
        $this->assertSame(0, LiveCall::active()->count());
    }

    public function test_one_live_call_per_vendor_user(): void
    {
        $this->startCall();

        $lead = Lead::firstOrFail();
        $this->actingAs($this->vendorUser())->postJson('/transfers/calls', ['lead_id' => $lead->id, 'mode' => 'browser'])
            ->assertStatus(422);
    }

    public function test_lead_of_another_vendor_cannot_be_dialled(): void
    {
        $this->startCall();
        $lead = Lead::firstOrFail();

        $this->actingAs($this->secondVendorUser())->postJson('/transfers/calls', ['lead_id' => $lead->id, 'mode' => 'browser'])
            ->assertForbidden();
    }
}
