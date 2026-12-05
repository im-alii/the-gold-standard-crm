<?php

namespace Tests\Feature;

use App\Models\OwnerSetting;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Workstation presence, the Owner Live Call Board and the telephony
 * Settings tabs.
 */
class TelephonyScreensTest extends TestCase
{
    use InteractsWithTelephony;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTelephony(live: false);
    }

    public function test_workstation_renders_for_an_agent_and_not_for_a_vendor(): void
    {
        $agent = $this->agentModel();

        $this->actingAs($agent->user)->get('/transfers/workstation')
            ->assertOk()
            ->assertSee('Next call queued')
            ->assertSee('Incoming transfer');

        $this->actingAs(User::where('email', 'retention@example.test')->first())->get('/transfers/workstation')->assertForbidden();
    }

    public function test_heartbeat_brings_an_agent_online_and_stale_agents_read_offline(): void
    {
        $agent = $this->agentModel();
        $agent->update(['status' => 'Available', 'last_seen_at' => null, 'device_registered' => false]);

        $this->assertSame('offline', $this->actingAs($agent->user)->getJson('/transfers/workstation/state')->json('presence.state'));

        $this->actingAs($agent->user)->postJson('/transfers/workstation/heartbeat', ['device_registered' => true])->assertOk();
        $this->assertSame('available', $this->actingAs($agent->user)->getJson('/transfers/workstation/state')->json('presence.state'));

        $this->travel(2)->minutes();
        $this->assertSame('offline', $this->actingAs($agent->user)->getJson('/transfers/workstation/state')->json('presence.state'));
    }

    public function test_agent_status_buttons_and_on_call_cannot_be_overridden(): void
    {
        $agent = $this->onlineAgent();

        $this->actingAs($agent->user)->postJson('/transfers/workstation/status', ['status' => 'Break'])
            ->assertOk()->assertJsonPath('presence.state', 'break');
        $this->actingAs($agent->user)->postJson('/transfers/workstation/status', ['status' => 'On Call'])->assertStatus(422);
        $this->actingAs($agent->user)->postJson('/transfers/workstation/status', ['status' => 'Available'])->assertOk();

        $call = $this->startCall();
        $transfer = $this->transfer($call, $agent)->json('transfer.id');
        $this->actingAs($agent->user)->postJson("/transfers/workstation/{$transfer}/demo/answer")->assertOk();

        $this->actingAs($agent->user)->postJson('/transfers/workstation/status', ['status' => 'Available'])
            ->assertOk()->assertJsonPath('presence.state', 'on_call');
    }

    public function test_going_on_break_reroutes_the_agents_waiting_callers(): void
    {
        $agent = $this->onlineAgent();
        $vendorB = $this->secondVendorUser();
        $callA = $this->startCall(name: 'Client A');
        $callB = $this->startCall($vendorB, name: 'Client B');

        $this->transfer($callA, $agent)->assertCreated();
        $queued = $this->transfer($callB, $agent, 'queue', $vendorB)->json('transfer.id');

        $this->actingAs($agent->user)->postJson('/transfers/workstation/status', ['status' => 'Break'])->assertOk();

        $this->assertSame('cancelled', Transfer::find($queued)->status);
        $this->assertStringContainsString('went Break', Transfer::find($queued)->failure_reason);
        $this->assertTrue($callB->fresh()->isLive(), 'Vendor B still has the client and can pick another agent.');
    }

    public function test_owner_live_board_shows_calls_queues_and_controls(): void
    {
        $agent = $this->onlineAgent();
        $vendorB = $this->secondVendorUser();
        $callA = $this->startCall(name: 'Client A');
        $callB = $this->startCall($vendorB, name: 'Client B');
        $this->transfer($callA, $agent)->assertCreated();
        $this->transfer($callB, $agent, 'queue', $vendorB)->assertCreated();

        $this->actingAs($this->owner())->get('/telephony/live')->assertOk()->assertSee('Live Call Board')->assertSee('Waiting callers');

        $state = $this->actingAs($this->owner())->getJson('/telephony/live/state')->assertOk();
        $this->assertSame(2, $state->json('stats.live_calls'));
        $this->assertSame(1, $state->json('stats.waiting'));
        $this->assertSame('Client B', $state->json('queued.0.client'));
        $this->assertSame('Ringing', collect($state->json('agents'))->firstWhere('id', $agent->id)['label']);

        $this->actingAs($this->owner())->postJson("/telephony/live/agents/{$agent->id}", ['queue_open' => false, 'queue_capacity' => 4])->assertOk();
        $this->assertFalse($agent->fresh()->queue_open);
        $this->assertSame(4, $agent->fresh()->queue_capacity);

        $this->actingAs($this->owner())->postJson("/telephony/live/agents/{$agent->id}", ['status' => 'Offline'])->assertOk();
        $this->assertSame('Offline', $agent->fresh()->status);
    }

    public function test_live_board_permissions(): void
    {
        $vp = User::where('email', 'vp@example.test')->firstOrFail();
        $agent = $this->agentModel();

        $this->actingAs($vp)->get('/telephony/live')->assertOk();
        $this->actingAs($vp)->postJson("/telephony/live/agents/{$agent->id}", ['status' => 'Offline'])->assertForbidden();
        $this->actingAs($this->vendorUser())->get('/telephony/live')->assertForbidden();
    }

    public function test_settings_tabs_render_with_checklist(): void
    {
        $this->actingAs($this->owner())->get('/admin/settings')
            ->assertOk()
            ->assertSee('Telephony (Twilio)')
            ->assertSee('Call Routing')
            ->assertSee('Transfer Script')
            ->assertSee('Go-live checklist')
            ->assertSee('Auto-configure Twilio');
    }

    public function test_owner_saves_call_routing_and_script(): void
    {
        $this->actingAs($this->owner())->put('/admin/settings', [
            'section' => 'routing',
            'queue_capacity_default' => 3,
            'queue_max_wait_minutes' => 7,
            'ring_timeout_seconds' => 25,
            'overflow_action' => 'callback',
            'hold_message' => 'Please hold.',
            'callback_message' => 'We will call you back.',
            'record_calls' => '0',
        ])->assertRedirect('/admin/settings');

        $this->assertSame('3', OwnerSetting::get('queue_capacity_default'));
        $this->assertSame('25', OwnerSetting::get('ring_timeout_seconds'));
        $this->assertSame('callback', OwnerSetting::get('overflow_action'));
        $this->assertSame('0', OwnerSetting::get('missed_call_sets_break'), 'Unticked checkbox saves off.');

        $this->actingAs($this->owner())->put('/admin/settings', [
            'section' => 'script',
            'transfer_script' => '{agent}, meet {client} from {state}.',
        ])->assertRedirect('/admin/settings');

        $call = $this->startCall();
        $this->transfer($call, $this->onlineAgent())->assertCreated();

        $this->assertSame('Agent One, meet Betty Johnson from Texas.', $this->actingAs($this->vendorUser())->getJson('/transfers/desk/state')->json('script'));
    }

    public function test_auto_configure_creates_the_api_key_and_points_the_did_at_the_crm(): void
    {
        config(['telephony.twilio.account_sid' => 'ACtest', 'telephony.twilio.auth_token' => 'secret-token', 'telephony.twilio.phone_number' => '+15550001111']);

        $this->actingAs($this->owner())->post('/admin/settings/configure-twilio')
            ->assertRedirect('/admin/settings')
            ->assertSessionHas('success');

        $this->assertSame('SKnew', OwnerSetting::get('twilio.api_key_sid'));
        $this->assertSame('new-secret', OwnerSetting::get('twilio.api_key_secret'));

        $update = $this->twilioBodies('/IncomingPhoneNumbers/PN123.json')[0];
        $this->assertSame(['https://gold.ngrok-free.app/twilio/webhooks/voice'], $update['VoiceUrl']);
    }

    public function test_auto_configure_needs_credentials_first(): void
    {
        $this->actingAs($this->owner())->post('/admin/settings/configure-twilio')
            ->assertRedirect('/admin/settings')
            ->assertSessionHas('error');

        $this->assertSame([], $this->twilioRequests);
    }
}
