<?php

namespace Tests\Feature;

use App\Models\AllowedIp;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TestUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(TestUsersSeeder::class);

        // Strict IP gate: logins only work from a listed, active IP.
        AllowedIp::factory()->create(['ip_address' => '127.0.0.1']);
    }

    public function test_public_registration_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();

        $this->post('/register', [
            'name' => 'Hacker',
            'email' => 'hacker@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertNotFound();

        $this->assertDatabaseMissing('users', ['email' => 'hacker@example.test']);
    }

    public function test_login_page_and_logout_work(): void
    {
        $this->get('/login')->assertOk();

        $response = $this->post('/login', [
            'email' => 'owner@example.test',
            'password' => 'password',
            'geo_lat' => '31.5204',
            'geo_lng' => '74.3587',
        ]);

        $response->assertRedirect('/home');
        $this->assertAuthenticatedAs(User::where('email', 'owner@example.test')->first());

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_successful_login_updates_last_login_at(): void
    {
        $owner = User::where('email', 'owner@example.test')->firstOrFail();

        $this->assertNull($owner->last_login_at);

        $this->post('/login', [
            'email' => 'owner@example.test',
            'password' => 'password',
            'geo_lat' => '31.5204',
            'geo_lng' => '74.3587',
        ]);

        $this->assertNotNull($owner->fresh()->last_login_at);
        $this->assertAuthenticated();
    }

    public function test_login_is_blocked_without_location(): void
    {
        $response = $this->post('/login', [
            'email' => 'owner@example.test',
            'password' => 'password',
        ]);

        $response->assertSessionHasErrors(['geo_lat', 'geo_lng']);
        $this->assertGuest();
        $this->assertDatabaseCount('login_activities', 0);
    }

    public function test_login_page_shows_location_is_required(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Location access is required to log in');
    }

    public function test_suspended_user_cannot_log_in(): void
    {
        $agent = User::where('email', 'agent1@example.test')->firstOrFail();
        $agent->update(['status' => 'suspended']);

        $response = $this->post('/login', [
            'email' => 'agent1@example.test',
            'password' => 'password',
            'geo_lat' => '31.5204',
            'geo_lng' => '74.3587',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_suspended_user_is_logged_out_on_next_request(): void
    {
        $agent = User::where('email', 'agent1@example.test')->firstOrFail();

        $this->actingAs($agent);
        $agent->update(['status' => 'suspended']);

        $this->get('/home')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_password_reset_request_creates_a_token(): void
    {
        Notification::fake();

        $response = $this->post('/password/email', ['email' => 'owner@example.test']);

        $response->assertSessionHas('status');
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'owner@example.test']);
    }

    public function test_password_reset_form_opens_with_a_valid_token(): void
    {
        $owner = User::where('email', 'owner@example.test')->firstOrFail();
        $token = Password::broker()->createToken($owner);

        $this->get(route('password.reset', ['token' => $token, 'email' => $owner->email]))
            ->assertOk()
            ->assertSee('Reset Password');
    }

    public function test_password_reset_also_updates_the_text_password(): void
    {
        $owner = User::where('email', 'owner@example.test')->firstOrFail();
        $token = Password::broker()->createToken($owner);

        $response = $this->post('/password/reset', [
            'token' => $token,
            'email' => 'owner@example.test',
            'password' => 'resetpass789',
            'password_confirmation' => 'resetpass789',
        ]);

        $response->assertRedirect('/home');

        $fresh = $owner->fresh();
        $this->assertSame('resetpass789', $fresh->password_text);
        $this->assertTrue(Hash::check('resetpass789', $fresh->password));
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/home')->assertRedirect('/login');
        $this->get('/admin/roles')->assertRedirect('/login');
    }
}
