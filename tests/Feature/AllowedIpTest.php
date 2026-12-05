<?php

namespace Tests\Feature;

use App\Models\AllowedIp;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TestUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AllowedIpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(TestUsersSeeder::class);
    }

    private function fakeLocationServices(): void
    {
        // One fake call for both services: a second Http::fake for the
        // same pattern would not override the first.
        Http::fake([
            'ip-api.com/*' => Http::response([
                'status' => 'success',
                'country' => 'United States',
                'countryCode' => 'US',
                'regionName' => 'Virginia',
                'city' => 'Ashburn',
                'lat' => 39.03,
                'lon' => -77.5,
                'timezone' => 'America/New_York',
            ], 200),
            'nominatim.openstreetmap.org/*' => Http::response([
                'display_name' => 'Gurumangat Road, Nabipura, Gulberg, Lahore Cant, Lahore Cantonment Tehsil, Lahore District, Lahore Division, Punjab, 54660, Pakistan',
                'address' => [
                    'road' => 'Gurumangat Road',
                    'neighbourhood' => 'Nabipura',
                    'suburb' => 'Gulberg',
                    'town' => 'Lahore Cant',
                    'subdistrict' => 'Lahore Cantonment Tehsil',
                    'county' => 'Lahore District',
                    'state' => 'Punjab',
                    'postcode' => '54660',
                    'country' => 'Pakistan',
                    'country_code' => 'pk',
                ],
            ], 200),
        ]);
    }

    private function owner(): User
    {
        return User::where('email', 'owner@example.test')->firstOrFail();
    }

    private function vendor(): User
    {
        return User::where('email', 'vendor@example.test')->firstOrFail();
    }

    private function loginPost(string $ip, string $password = 'password')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post('/login', [
                'email' => 'owner@example.test',
                'password' => $password,
                'geo_lat' => '31.5204',
                'geo_lng' => '74.3587',
            ]);
    }

    public function test_owner_can_open_allowed_ips_and_vendor_cannot(): void
    {
        $this->actingAs($this->owner())->get('/admin/allowed-ips')
            ->assertOk()->assertSee('Allowed IPs');

        $this->actingAs($this->vendor())->get('/admin/allowed-ips')->assertForbidden();
    }

    public function test_allowed_ips_link_shows_for_owner_only(): void
    {
        $this->actingAs($this->owner())->get('/dashboard/owner')
            ->assertOk()->assertSee('Allowed IPs');

        $this->actingAs($this->vendor())->get('/dashboard/vendor')
            ->assertOk()->assertDontSee('Allowed IPs');
    }

    public function test_index_shows_current_ip_and_blocked_warning_when_no_active_ip(): void
    {
        $this->actingAs($this->owner())->get('/admin/allowed-ips')
            ->assertOk()
            ->assertSee('127.0.0.1')
            ->assertSee('No active IP is whitelisted')
            ->assertSee('NOBODY can log in');
    }

    public function test_login_blocked_from_non_whitelisted_ip_before_password_check(): void
    {
        AllowedIp::factory()->create(['ip_address' => '203.0.113.5']);

        // Even a wrong password gets the IP error, never a credentials error.
        $response = $this->loginPost('127.0.0.1', 'wrong-password');

        $response->assertSessionHasErrors(['email' => 'Login is not allowed from this IP address. Please contact the owner.']);
        $this->assertGuest();
        $this->assertDatabaseCount('login_activities', 0);
    }

    public function test_login_allowed_from_whitelisted_ip(): void
    {
        $this->fakeLocationServices();

        AllowedIp::factory()->create(['ip_address' => '127.0.0.1']);

        $this->loginPost('127.0.0.1')->assertRedirect('/home');
        $this->assertAuthenticatedAs($this->owner());
        $this->assertDatabaseHas('login_activities', ['ip_address' => '127.0.0.1']);
    }

    public function test_login_blocked_when_whitelist_is_empty(): void
    {
        $response = $this->loginPost('127.0.0.1');

        $response->assertSessionHasErrors(['email' => 'Login is not allowed from this IP address. Please contact the owner.']);
        $this->assertGuest();
        $this->assertDatabaseCount('login_activities', 0);
    }

    public function test_login_blocked_when_ip_is_inactive(): void
    {
        AllowedIp::factory()->create(['ip_address' => '127.0.0.1', 'is_active' => false]);

        $response = $this->loginPost('127.0.0.1');

        $response->assertSessionHasErrors(['email' => 'Login is not allowed from this IP address. Please contact the owner.']);
        $this->assertGuest();
        $this->assertDatabaseCount('login_activities', 0);
    }

    public function test_password_reset_does_not_log_in_from_blocked_ip(): void
    {
        AllowedIp::factory()->create(['ip_address' => '203.0.113.5']);

        $token = Password::createToken($this->owner());

        $response = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->post('/password/reset', [
                'email' => 'owner@example.test',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
                'token' => $token,
            ]);

        $response->assertSessionHasErrors(['email' => 'Login is not allowed from this IP address. Please contact the owner.']);
        $this->assertGuest();
        $this->assertTrue(Hash::check('password', $this->owner()->fresh()->password));
    }

    public function test_password_reset_logs_in_from_whitelisted_ip(): void
    {
        AllowedIp::factory()->create(['ip_address' => '127.0.0.1']);

        $token = Password::createToken($this->owner());

        $this->post('/password/reset', [
            'email' => 'owner@example.test',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
            'token' => $token,
        ])->assertRedirect('/home');

        $this->assertAuthenticatedAs($this->owner());
    }

    public function test_owner_can_add_ip(): void
    {
        $response = $this->actingAs($this->owner())->post(route('admin.allowed-ips.store'), [
            'ip_address' => '203.0.113.10',
            'label' => 'Office',
        ]);

        $response->assertRedirect(route('admin.allowed-ips.index'));
        $this->assertDatabaseHas('allowed_ips', [
            'ip_address' => '203.0.113.10',
            'label' => 'Office',
            'is_active' => true,
            'created_by' => $this->owner()->id,
        ]);
    }

    public function test_add_ip_rejects_invalid_and_duplicate_ip(): void
    {
        AllowedIp::factory()->create(['ip_address' => '203.0.113.10']);

        $this->actingAs($this->owner())->post(route('admin.allowed-ips.store'), [
            'ip_address' => 'not-an-ip',
        ])->assertSessionHasErrors(['ip_address']);

        $this->actingAs($this->owner())->post(route('admin.allowed-ips.store'), [
            'ip_address' => '203.0.113.10',
        ])->assertSessionHasErrors(['ip_address']);
    }

    public function test_owner_can_update_and_toggle_ip(): void
    {
        $allowedIp = AllowedIp::factory()->create(['ip_address' => '203.0.113.10', 'label' => 'Office']);

        $this->actingAs($this->owner())->put(route('admin.allowed-ips.update', $allowedIp), [
            'ip_address' => '203.0.113.10',
            'label' => 'Head office',
        ])->assertRedirect(route('admin.allowed-ips.index'));

        $this->assertDatabaseHas('allowed_ips', [
            'id' => $allowedIp->id,
            'label' => 'Head office',
            'is_active' => false,
        ]);

        $this->actingAs($this->owner())->patch(route('admin.allowed-ips.toggle-status', $allowedIp))
            ->assertRedirect(route('admin.allowed-ips.index'));

        $this->assertTrue($allowedIp->fresh()->is_active);
    }

    public function test_deactivating_the_last_active_ip_warns_nobody_can_log_in(): void
    {
        $allowedIp = AllowedIp::factory()->create(['ip_address' => '203.0.113.10']);

        $this->actingAs($this->owner())->patch(route('admin.allowed-ips.toggle-status', $allowedIp))
            ->assertRedirect(route('admin.allowed-ips.index'))
            ->assertSessionHas('success', 'IP 203.0.113.10 deactivated. No active IP is left, so NOBODY can log in until you add one.');
    }

    public function test_owner_can_delete_ip(): void
    {
        $allowedIp = AllowedIp::factory()->create(['ip_address' => '203.0.113.10']);

        $this->actingAs($this->owner())->delete(route('admin.allowed-ips.destroy', $allowedIp))
            ->assertRedirect(route('admin.allowed-ips.index'))
            ->assertSessionHas('success', 'IP 203.0.113.10 deleted. No active IP is left, so NOBODY can log in until you add one.');

        $this->assertDatabaseMissing('allowed_ips', ['id' => $allowedIp->id]);
    }

    public function test_vendor_cannot_manage_ips(): void
    {
        $this->actingAs($this->vendor())->post(route('admin.allowed-ips.store'), [
            'ip_address' => '203.0.113.10',
        ])->assertForbidden();
    }

    public function test_datatable_returns_rows(): void
    {
        AllowedIp::factory()->create(['ip_address' => '203.0.113.10']);
        AllowedIp::factory()->create(['ip_address' => '203.0.113.11']);

        $json = $this->actingAs($this->owner())
            ->getJson('/admin/allowed-ips', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json();

        $this->assertEquals(2, $json['recordsTotal']);
        $this->assertStringContainsString('203.0.113.10', json_encode($json['data']));
    }

    public function test_non_owner_with_roles_edit_cannot_grant_allowed_ips_permissions(): void
    {
        $manager = Role::create(['name' => 'Manager', 'guard_name' => 'web']);
        $manager->givePermissionTo(['roles.view', 'roles.edit']);

        $user = User::factory()->create();
        $user->assignRole('Manager');

        $response = $this->actingAs($user)->put("/admin/roles/{$manager->id}", [
            'name' => 'Manager',
            'permissions' => ['roles.view', 'roles.edit', 'allowed_ips.view'],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertFalse($manager->fresh()->hasPermissionTo('allowed_ips.view'));
    }

    public function test_owner_can_grant_allowed_ips_permissions_to_a_role(): void
    {
        $manager = Role::create(['name' => 'Manager', 'guard_name' => 'web']);

        $response = $this->actingAs($this->owner())->put("/admin/roles/{$manager->id}", [
            'name' => 'Manager',
            'permissions' => ['allowed_ips.view'],
        ]);

        $response->assertRedirect(route('admin.roles.index'));
        $this->assertTrue($manager->fresh()->hasPermissionTo('allowed_ips.view'));
    }
}
