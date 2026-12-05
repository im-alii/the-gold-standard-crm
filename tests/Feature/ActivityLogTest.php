<?php

namespace Tests\Feature;

use App\Models\AllowedIp;
use App\Models\LoginActivity;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TestUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(TestUsersSeeder::class);

        // Strict IP gate: the tests log in from 127.0.0.1 and 8.8.8.8.
        AllowedIp::factory()->create(['ip_address' => '127.0.0.1']);
        AllowedIp::factory()->create(['ip_address' => '8.8.8.8']);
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

    private function loginJson(array $query = []): array
    {
        $uri = '/admin/activity-log';

        if ($query !== []) {
            $uri .= '?'.http_build_query($query);
        }

        return $this->actingAs($this->owner())
            ->getJson($uri, ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json();
    }

    private function loginAsOwnerFromPublicIp(array $extra = []): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])
            ->post('/login', array_merge([
                'email' => 'owner@example.test',
                'password' => 'password',
                'geo_lat' => '31.5204',
                'geo_lng' => '74.3587',
            ], $extra))
            ->assertRedirect('/home');
    }

    public function test_login_records_activity_with_reverse_geocoded_location(): void
    {
        $this->fakeLocationServices();

        $this->loginAsOwnerFromPublicIp();

        $activity = LoginActivity::first();

        $this->assertNotNull($activity);
        $this->assertEquals($this->owner()->id, $activity->user_id);
        $this->assertEquals('8.8.8.8', $activity->ip_address);
        $this->assertEquals('Lahore Cant', $activity->city);
        $this->assertEquals('Punjab', $activity->region);
        $this->assertEquals('Pakistan', $activity->country);
        $this->assertEquals('PK', $activity->country_code);
        $this->assertEquals('Gurumangat Road, Nabipura, Gulberg, Lahore Cant, Lahore Cantonment Tehsil, Lahore District, Lahore Division, Punjab, 54660, Pakistan', $activity->address);
        $this->assertEquals('browser', $activity->location_source);
        $this->assertEquals('31.5204000', (string) $activity->latitude);
        $this->assertEquals('74.3587000', (string) $activity->longitude);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'nominatim.openstreetmap.org/reverse'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'ip-api.com'));

        $json = $this->loginJson();

        $this->assertEquals(1, $json['recordsTotal']);
        $this->assertStringContainsString('Gurumangat Road', $json['data'][0]['location']);
        $this->assertStringContainsString('Lahore Cant', $json['data'][0]['location']);
    }

    public function test_private_ip_login_still_gets_full_place_from_gps(): void
    {
        $this->fakeLocationServices();

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->post('/login', [
                'email' => 'owner@example.test',
                'password' => 'password',
                'geo_lat' => '31.5204',
                'geo_lng' => '74.3587',
            ])
            ->assertRedirect('/home');

        $activity = LoginActivity::first();

        $this->assertNotNull($activity);
        $this->assertEquals('127.0.0.1', $activity->ip_address);
        $this->assertEquals('Lahore Cant', $activity->city);
        $this->assertEquals('Punjab', $activity->region);
        $this->assertEquals('Pakistan', $activity->country);
        $this->assertEquals('PK', $activity->country_code);
        $this->assertNotNull($activity->address);
        $this->assertEquals('browser', $activity->location_source);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'ip-api.com'));
    }

    public function test_moved_login_refreshes_place_instead_of_reusing_stale_ip_place(): void
    {
        Http::fake([
            'nominatim.openstreetmap.org/*' => function ($request) {
                if ((float) ($request->data()['lat'] ?? 0) > 30) {
                    return Http::response([
                        'display_name' => 'Gurumangat Road, Nabipura, Gulberg, Lahore Cant, Punjab, 54660, Pakistan',
                        'address' => [
                            'town' => 'Lahore Cant',
                            'state' => 'Punjab',
                            'country' => 'Pakistan',
                            'country_code' => 'pk',
                        ],
                    ], 200);
                }

                return Http::response([
                    'display_name' => 'Karachi, Sindh, Pakistan',
                    'address' => [
                        'city' => 'Karachi',
                        'state' => 'Sindh',
                        'country' => 'Pakistan',
                        'country_code' => 'pk',
                    ],
                ], 200);
            },
        ]);

        $this->loginAsOwnerFromPublicIp();
        $this->post('/logout');
        $this->loginAsOwnerFromPublicIp(['geo_lat' => '24.8607', 'geo_lng' => '67.0011']);

        $activities = LoginActivity::orderBy('id')->get();

        $this->assertCount(2, $activities);
        $this->assertEquals('Lahore Cant', $activities[0]->city);
        $this->assertEquals('Karachi', $activities[1]->city);
        $this->assertEquals('Sindh', $activities[1]->region);
        $this->assertEquals('Pakistan', $activities[1]->country);
    }

    public function test_repeat_login_from_same_ip_reuses_location_without_another_lookup(): void
    {
        $this->fakeLocationServices();

        $this->loginAsOwnerFromPublicIp();
        $this->post('/logout');

        $this->loginAsOwnerFromPublicIp();

        $this->assertEquals(2, LoginActivity::count());
        Http::assertSentCount(1);
    }

    public function test_login_is_blocked_without_location(): void
    {
        $this->fakeLocationServices();

        $response = $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])
            ->post('/login', [
                'email' => 'owner@example.test',
                'password' => 'password',
            ]);

        $response->assertSessionHasErrors(['geo_lat', 'geo_lng']);
        $this->assertGuest();
        $this->assertDatabaseCount('login_activities', 0);
    }

    public function test_login_still_records_activity_when_ip_lookup_fails(): void
    {
        Http::fake([
            'ip-api.com/*' => Http::response([], 500),
            'nominatim.openstreetmap.org/*' => Http::response([
                'display_name' => 'Gurumangat Road, Nabipura, Gulberg, Lahore Cant, Punjab, 54660, Pakistan',
                'address' => [
                    'town' => 'Lahore Cant',
                    'state' => 'Punjab',
                    'country' => 'Pakistan',
                    'country_code' => 'pk',
                ],
            ], 200),
        ]);

        $this->loginAsOwnerFromPublicIp();

        $activity = LoginActivity::first();

        $this->assertNotNull($activity);
        $this->assertEquals('8.8.8.8', $activity->ip_address);
        $this->assertEquals('Lahore Cant', $activity->city);
        $this->assertEquals('Pakistan', $activity->country);
        $this->assertEquals('browser', $activity->location_source);
    }

    public function test_browser_coordinates_are_preferred_over_ip_coordinates(): void
    {
        $this->fakeLocationServices();

        $this->loginAsOwnerFromPublicIp([
            'geo_lat' => '31.5204',
            'geo_lng' => '74.3587',
        ]);

        $activity = LoginActivity::first();

        $this->assertNotNull($activity);
        $this->assertEquals('31.5204000', (string) $activity->latitude);
        $this->assertEquals('74.3587000', (string) $activity->longitude);
        $this->assertEquals('browser', $activity->location_source);
        $this->assertEquals('Lahore Cant', $activity->city);
    }

    public function test_owner_can_open_activity_log_and_vendor_cannot(): void
    {
        $this->actingAs($this->owner())->get('/admin/activity-log')
            ->assertOk()->assertSee('Activity Log');

        $this->actingAs($this->vendor())->get('/admin/activity-log')->assertForbidden();
    }

    public function test_activity_log_link_shows_for_owner_only(): void
    {
        $this->actingAs($this->owner())->get('/dashboard/owner')
            ->assertOk()->assertSee('Activity Log');

        $this->actingAs($this->vendor())->get('/dashboard/vendor')
            ->assertOk()->assertDontSee('Activity Log');
    }

    public function test_default_scope_shows_only_the_last_30_days(): void
    {
        LoginActivity::factory()->create([
            'user_id' => $this->vendor()->id,
            'created_at' => now()->subDays(40),
        ]);
        LoginActivity::factory()->create(['user_id' => $this->owner()->id]);

        $json = $this->loginJson();

        $this->assertEquals(1, $json['recordsTotal']);
        $this->assertStringContainsString('Bonn Quiroz', $json['data'][0]['user']);
        $this->assertStringNotContainsString('Vendor', json_encode($json['data']));
    }

    public function test_date_filter_searches_the_full_history(): void
    {
        LoginActivity::factory()->create([
            'user_id' => $this->vendor()->id,
            'created_at' => now()->subDays(40),
        ]);

        $json = $this->loginJson([
            'from' => now()->subDays(45)->toDateString(),
            'to' => now()->toDateString(),
        ]);

        $this->assertEquals(1, $json['recordsTotal']);
        $this->assertStringContainsString('Vendor', $json['data'][0]['user']);
    }

    public function test_user_filter_limits_rows_to_that_user(): void
    {
        LoginActivity::factory()->create(['user_id' => $this->vendor()->id]);
        LoginActivity::factory()->create(['user_id' => $this->owner()->id]);

        $json = $this->loginJson(['user_id' => $this->vendor()->id]);

        $this->assertEquals(1, $json['recordsTotal']);
        $this->assertStringContainsString('Vendor', $json['data'][0]['user']);
    }

    public function test_non_owner_with_roles_edit_cannot_grant_activity_log_view(): void
    {
        $manager = Role::create(['name' => 'Manager', 'guard_name' => 'web']);
        $manager->givePermissionTo(['roles.view', 'roles.edit']);

        $user = User::factory()->create();
        $user->assignRole('Manager');

        $response = $this->actingAs($user)->put("/admin/roles/{$manager->id}", [
            'name' => 'Manager',
            'permissions' => ['roles.view', 'roles.edit', 'activity_log.view'],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertFalse($manager->fresh()->hasPermissionTo('activity_log.view'));
    }

    public function test_owner_can_grant_activity_log_view_to_a_role(): void
    {
        $manager = Role::create(['name' => 'Manager', 'guard_name' => 'web']);

        $response = $this->actingAs($this->owner())->put("/admin/roles/{$manager->id}", [
            'name' => 'Manager',
            'permissions' => ['activity_log.view'],
        ]);

        $response->assertRedirect(route('admin.roles.index'));
        $this->assertTrue($manager->fresh()->hasPermissionTo('activity_log.view'));
    }
}
