<?php

namespace Tests\Feature;

use App\Models\OwnerSetting;
use App\Models\User;
use App\Services\Telephony\OneTimeSecretConfig;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TestUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(TestUsersSeeder::class);
    }

    private function owner(): User
    {
        return User::where('email', 'owner@example.test')->firstOrFail();
    }

    private function vendor(): User
    {
        return User::where('email', 'vendor@example.test')->firstOrFail();
    }

    public function test_owner_can_open_settings_page(): void
    {
        $response = $this->actingAs($this->owner())->get('/admin/settings');

        $response->assertOk();
        $response->assertSee('OneTimeSecret');
        $response->assertSee('api_token', false);
    }

    public function test_vendor_cannot_open_settings_page(): void
    {
        $this->actingAs($this->vendor())->get('/admin/settings')->assertForbidden();
        $this->actingAs($this->vendor())->put('/admin/settings', [])->assertForbidden();
    }

    public function test_owner_can_save_settings_and_token_is_encrypted_in_database(): void
    {
        $response = $this->actingAs($this->owner())->put('/admin/settings', [
            'username' => 'owner-test@example.test',
            'api_token' => 'test-token-value',
            'region' => 'nz',
            'ttl_seconds' => 1800,
        ]);

        $response->assertRedirect('/admin/settings');
        $response->assertSessionHas('success');

        $this->assertEquals('owner-test@example.test', OwnerSetting::get('onetime_secret.username'));
        $this->assertEquals('test-token-value', OwnerSetting::get('onetime_secret.api_token'));
        $this->assertEquals('nz', OwnerSetting::get('onetime_secret.region'));
        $this->assertEquals('1800', OwnerSetting::get('onetime_secret.ttl_seconds'));

        // The raw stored value must not be the plaintext token.
        $raw = DB::table('owner_settings')->where('key', 'onetime_secret.api_token')->value('value');
        $this->assertNotEmpty($raw);
        $this->assertNotEquals('test-token-value', $raw);
    }

    public function test_blank_token_keeps_the_saved_token(): void
    {
        OwnerSetting::set('onetime_secret.api_token', 'original-token');

        $this->actingAs($this->owner())->put('/admin/settings', [
            'username' => 'owner-test@example.test',
            'api_token' => '',
            'region' => 'eu',
            'ttl_seconds' => 3600,
        ])->assertRedirect('/admin/settings');

        $this->assertEquals('original-token', OwnerSetting::get('onetime_secret.api_token'));
    }

    public function test_invalid_region_is_rejected(): void
    {
        $this->actingAs($this->owner())->put('/admin/settings', [
            'username' => 'owner-test@example.test',
            'api_token' => 'x',
            'region' => 'xx',
            'ttl_seconds' => 3600,
        ])->assertSessionHasErrors('region');
    }

    public function test_resolver_falls_back_to_env_when_nothing_is_saved(): void
    {
        config(['telephony.onetime_secret.username' => 'env-user@example.test']);
        config(['telephony.onetime_secret.api_token' => 'env-token']);
        config(['telephony.onetime_secret.region' => 'eu']);
        config(['telephony.onetime_secret.ttl_seconds' => 3600]);

        $resolved = OneTimeSecretConfig::resolve();

        $this->assertEquals('env-user@example.test', $resolved['username']);
        $this->assertEquals('env-token', $resolved['api_token']);
        $this->assertEquals('eu', $resolved['region']);
        $this->assertEquals('https://eu.onetimesecret.com/api/v2', OneTimeSecretConfig::baseUrl());
    }

    public function test_saved_settings_override_env_values(): void
    {
        config(['telephony.onetime_secret.username' => 'env-user@example.test']);
        config(['telephony.onetime_secret.region' => 'eu']);

        OwnerSetting::set('onetime_secret.username', 'db-user@example.test');
        OwnerSetting::set('onetime_secret.region', 'nz');

        $resolved = OneTimeSecretConfig::resolve();

        $this->assertEquals('db-user@example.test', $resolved['username']);
        $this->assertEquals('nz', $resolved['region']);
        $this->assertEquals('https://nz.onetimesecret.com/api/v2', OneTimeSecretConfig::baseUrl());
    }

    public function test_test_connection_succeeds_with_valid_credentials(): void
    {
        OwnerSetting::set('onetime_secret.username', 'owner-test@example.test');
        OwnerSetting::set('onetime_secret.api_token', 'valid-token');
        OwnerSetting::set('onetime_secret.region', 'nz');

        Http::fake([
            'nz.onetimesecret.com/api/v2/secret/conceal' => Http::response([
                'record' => ['receipt' => ['identifier' => 'receipt-123']],
            ], 200),
            'nz.onetimesecret.com/api/v2/receipt/*/burn' => Http::response([], 200),
        ]);

        $response = $this->actingAs($this->owner())->post('/admin/settings/test-onetime-secret');

        $response->assertRedirect('/admin/settings');
        $response->assertSessionHas('success');
    }

    public function test_test_connection_fails_with_bad_credentials(): void
    {
        OwnerSetting::set('onetime_secret.username', 'owner-test@example.test');
        OwnerSetting::set('onetime_secret.api_token', 'bad-token');
        OwnerSetting::set('onetime_secret.region', 'nz');

        Http::fake([
            'nz.onetimesecret.com/api/v2/*' => Http::response(['error' => 'Authentication Required'], 401),
        ]);

        $response = $this->actingAs($this->owner())->post('/admin/settings/test-onetime-secret');

        $response->assertRedirect('/admin/settings');
        $response->assertSessionHas('error');
    }

    public function test_test_connection_requires_credentials(): void
    {
        config(['telephony.onetime_secret.username' => null]);
        config(['telephony.onetime_secret.api_token' => null]);

        $response = $this->actingAs($this->owner())->post('/admin/settings/test-onetime-secret');

        $response->assertRedirect('/admin/settings');
        $response->assertSessionHas('error');
    }

    public function test_test_connection_shows_ssl_hint_instead_of_crashing(): void
    {
        OwnerSetting::set('onetime_secret.username', 'owner-test@example.test');
        OwnerSetting::set('onetime_secret.api_token', 'valid-token');
        OwnerSetting::set('onetime_secret.region', 'nz');

        Http::fake(fn ($request) => throw new ConnectionException('cURL error 60: SSL certificate problem: self signed certificate in certificate chain'));

        $response = $this->actingAs($this->owner())->post('/admin/settings/test-onetime-secret');

        $response->assertRedirect('/admin/settings');
        $response->assertSessionHas('error', 'OneTimeSecret connection failed: this server could not verify the SSL certificate (cURL error 60). Install a CA bundle (cacert.pem) in PHP and set curl.cainfo in php.ini, then try again.');
        $this->assertStringContainsString('SSL certificate', OneTimeSecretConfig::$lastError ?? '');
    }

    public function test_test_connection_shows_generic_error_on_other_connection_failures(): void
    {
        OwnerSetting::set('onetime_secret.username', 'owner-test@example.test');
        OwnerSetting::set('onetime_secret.api_token', 'valid-token');
        OwnerSetting::set('onetime_secret.region', 'nz');

        Http::fake(fn ($request) => throw new ConnectionException('cURL error 7: Failed to connect'));

        $response = $this->actingAs($this->owner())->post('/admin/settings/test-onetime-secret');

        $response->assertRedirect('/admin/settings');
        $response->assertSessionHas('error', 'OneTimeSecret connection failed. Check the username, API token and region.');
    }
}
