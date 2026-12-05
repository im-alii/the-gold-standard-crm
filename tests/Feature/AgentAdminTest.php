<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TestUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AgentAdminTest extends TestCase
{
    use InteractsWithTelephony;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(TestUsersSeeder::class);

        config(['telephony.onetime_secret.username' => 'test@example.test']);
        config(['telephony.onetime_secret.api_token' => 'test-token']);
        config(['telephony.onetime_secret.region' => 'eu']);
        config(['telephony.onetime_secret.ttl_seconds' => 3600]);

        Http::fake([
            'eu.onetimesecret.com/api/v2/secret/conceal' => Http::response([
                'record' => [
                    'secret' => ['identifier' => 'secret-test'],
                    'receipt' => ['identifier' => 'receipt-test'],
                ],
            ], 200),
        ]);
    }

    private function vp(): User
    {
        return User::where('email', 'vp@example.test')->firstOrFail();
    }

    private function vendor(): User
    {
        return $this->vendorUser();
    }

    private function agent(string $email = 'agent1@example.test'): Agent
    {
        return $this->onlineAgent($email);
    }

    public function test_seeder_and_migration_create_forty_three_permissions(): void
    {
        $this->assertEquals(43, Permission::count());
        $this->assertTrue($this->owner()->hasPermissionTo('agents.create'));
        $this->assertTrue($this->vp()->hasPermissionTo('agents.view'));
        $this->assertFalse($this->vp()->hasPermissionTo('agents.create'));
        $this->assertFalse($this->vendor()->hasPermissionTo('agents.view'));
    }

    public function test_owner_can_open_agents_index(): void
    {
        $this->actingAs($this->owner())->get('/admin/agents')->assertOk()->assertSee('Agents');
    }

    public function test_agents_index_ajax_lists_seeded_agents(): void
    {
        $this->onlineAgent('agent1@example.test');

        $response = $this->actingAs($this->owner())
            ->getJson('/admin/agents', ['X-Requested-With' => 'XMLHttpRequest']);

        $response->assertOk();
        $this->assertEquals(2, $response->json('recordsTotal'));
        $this->assertStringContainsString('Agent One', $response->getContent());
        $this->assertStringContainsString('badge-status badge-status-active', $response->getContent());
    }

    public function test_vp_can_view_but_cannot_create_agents(): void
    {
        $this->actingAs($this->vp())->get('/admin/agents')->assertOk();
        $this->actingAs($this->vp())->get('/admin/agents/create')->assertForbidden();
    }

    public function test_vendor_cannot_open_agents_admin(): void
    {
        $this->actingAs($this->vendor())->get('/admin/agents')->assertForbidden();
    }

    public function test_owner_can_create_an_agent_and_it_appears_on_the_desk(): void
    {
        $loa = User::factory()->create();
        $loa->assignRole('LOA');

        $response = $this->actingAs($this->owner())->post('/admin/agents', [
            'user_id' => $loa->id,
            'team_id' => null,
            'status' => 'Available',
            'queue_open' => '1',
            'queue_capacity' => 2,
            'phone' => '+1 555 010 9999',
            'endpoint' => 'browser',
            'licensed_states_submitted' => '1',
            'licensed_states' => ['TX', 'FL'],
        ]);

        $response->assertRedirect('/admin/agents');
        $this->assertDatabaseHas('agents', ['user_id' => $loa->id, 'endpoint' => 'browser']);
        $this->assertEquals('+1 555 010 9999', $loa->fresh()->phone);
        $this->assertEqualsCanonicalizing(['TX', 'FL'], $loa->agent->licenses()->pluck('state')->all());

        $names = collect($this->actingAs($this->vendor())->getJson('/transfers/desk/state?state=FL')->json('agents'))->pluck('name');
        $this->assertTrue($names->contains($loa->name));
    }

    public function test_create_rejects_a_user_who_already_has_an_agent_row(): void
    {
        $agent1 = User::where('email', 'agent1@example.test')->firstOrFail();

        $this->actingAs($this->owner())->post('/admin/agents', [
            'user_id' => $agent1->id,
            'team_id' => null,
            'status' => 'Available',
            'queue_capacity' => 2,
        ])->assertSessionHasErrors('user_id');
    }

    public function test_agent_with_a_live_transfer_shows_ringing_on_the_desk(): void
    {
        $agent = $this->agent();
        $call = $this->startCall($this->vendor());

        $this->transfer($call, $agent, 'transfer_now', $this->vendor())->assertCreated();

        $this->assertDatabaseHas('transfers', ['agent_id' => $agent->id, 'status' => 'ringing']);

        $row = collect($this->actingAs($this->vendor())->getJson('/transfers/desk/state')->json('agents'))->firstWhere('id', $agent->id);
        $this->assertSame('Ringing', $row['label']);
        $this->assertSame('badge-status-warning', $row['badge']);
    }

    public function test_delete_is_blocked_while_agent_holds_a_live_transfer(): void
    {
        $agent = $this->agent();
        $call = $this->startCall($this->vendor());
        $this->transfer($call, $agent, 'transfer_now', $this->vendor())->assertCreated();

        $this->actingAs($this->owner())->delete('/admin/agents/'.$agent->id)
            ->assertRedirect('/admin/agents');

        $this->assertDatabaseHas('agents', ['id' => $agent->id]);
    }

    public function test_editing_licensed_states_replaces_them(): void
    {
        $agent = $this->agentModel();

        $this->actingAs($this->owner())->put('/admin/agents/'.$agent->id, [
            'status' => 'Break',
            'queue_capacity' => 3,
            'queue_open' => '1',
            'endpoint' => 'phone',
            'licensed_states_submitted' => '1',
            'licensed_states' => ['GA'],
        ])->assertRedirect('/admin/agents');

        $agent->refresh();
        $this->assertSame(['GA'], $agent->licenses()->pluck('state')->all());
        $this->assertSame('phone', $agent->endpoint);
        $this->assertSame('Break', $agent->status);
    }

    public function test_owner_can_delete_an_agent_with_no_live_transfer(): void
    {
        $agent = $this->agent('agent2@example.test');

        $this->actingAs($this->owner())->delete('/admin/agents/'.$agent->id)
            ->assertRedirect('/admin/agents');

        $this->assertDatabaseMissing('agents', ['id' => $agent->id]);
        $this->assertDatabaseHas('users', ['email' => 'agent2@example.test']);
    }
}
