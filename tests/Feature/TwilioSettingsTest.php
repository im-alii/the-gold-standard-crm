<?php

namespace Tests\Feature;

use App\Models\OwnerSetting;
use App\Models\User;
use App\Services\Telephony\TwilioConfig;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TestUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TwilioSettingsTest extends TestCase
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

    public function test_owner_can_save_twilio_credentials_and_token_is_encrypted(): void
    {
        $response = $this->actingAs($this->owner())->put('/admin/settings', [
            'twilio_account_sid' => 'ACtest123',
            'twilio_auth_token' => 'twilio-token-value',
            'twilio_phone_number' => '+15550001111',
        ]);

        $response->assertRedirect('/admin/settings');
        $response->assertSessionHas('success');

        $this->assertEquals('ACtest123', OwnerSetting::get('twilio.account_sid'));
        $this->assertEquals('twilio-token-value', OwnerSetting::get('twilio.auth_token'));
        $this->assertEquals('+15550001111', OwnerSetting::get('twilio.phone_number'));

        $raw = DB::table('owner_settings')->where('key', 'twilio.auth_token')->value('value');
        $this->assertNotEmpty($raw);
        $this->assertNotEquals('twilio-token-value', $raw);
    }

    public function test_blank_twilio_token_keeps_the_saved_token(): void
    {
        OwnerSetting::set('twilio.auth_token', 'original-token');

        $this->actingAs($this->owner())->put('/admin/settings', [
            'twilio_account_sid' => 'ACtest123',
            'twilio_auth_token' => '',
            'twilio_phone_number' => '+15550001111',
        ])->assertRedirect('/admin/settings');

        $this->assertEquals('original-token', OwnerSetting::get('twilio.auth_token'));
    }

    public function test_saving_twilio_does_not_touch_onetime_secret_settings(): void
    {
        OwnerSetting::set('onetime_secret.username', 'ots-user@example.test');
        OwnerSetting::set('onetime_secret.region', 'nz');

        $this->actingAs($this->owner())->put('/admin/settings', [
            'twilio_account_sid' => 'ACtest123',
            'twilio_auth_token' => 'twilio-token-value',
            'twilio_phone_number' => '+15550001111',
        ])->assertRedirect('/admin/settings');

        $this->assertEquals('ots-user@example.test', OwnerSetting::get('onetime_secret.username'));
        $this->assertEquals('nz', OwnerSetting::get('onetime_secret.region'));
        $this->assertEquals('ACtest123', OwnerSetting::get('twilio.account_sid'));
    }

    public function test_vendor_cannot_test_twilio_connection(): void
    {
        $this->actingAs($this->vendor())->post('/admin/settings/test-twilio')->assertForbidden();
    }

    public function test_twilio_resolver_falls_back_to_env_when_nothing_is_saved(): void
    {
        config(['telephony.twilio.account_sid' => 'ACenv123']);
        config(['telephony.twilio.auth_token' => 'env-token']);
        config(['telephony.twilio.phone_number' => '+15550002222']);

        $resolved = TwilioConfig::resolve();

        $this->assertEquals('ACenv123', $resolved['account_sid']);
        $this->assertEquals('env-token', $resolved['auth_token']);
        $this->assertEquals('+15550002222', $resolved['phone_number']);
        $this->assertTrue(TwilioConfig::isConfigured());
        $this->assertEquals('https://api.twilio.com/2010-04-01/Accounts/ACenv123', TwilioConfig::baseUrl());
    }

    public function test_twilio_connection_succeeds_with_valid_credentials(): void
    {
        OwnerSetting::set('twilio.account_sid', 'ACtest123');
        OwnerSetting::set('twilio.auth_token', 'valid-token');

        Http::fake([
            'api.twilio.com/*' => Http::response(['sid' => 'ACtest123', 'status' => 'active'], 200),
        ]);

        $response = $this->actingAs($this->owner())->post('/admin/settings/test-twilio');

        $response->assertRedirect('/admin/settings');
        $response->assertSessionHas('success');
    }

    public function test_twilio_connection_fails_with_bad_credentials(): void
    {
        OwnerSetting::set('twilio.account_sid', 'ACtest123');
        OwnerSetting::set('twilio.auth_token', 'bad-token');

        Http::fake([
            'api.twilio.com/*' => Http::response(['message' => 'Authenticate'], 401),
        ]);

        $response = $this->actingAs($this->owner())->post('/admin/settings/test-twilio');

        $response->assertRedirect('/admin/settings');
        $response->assertSessionHas('error');
    }

    public function test_twilio_connection_requires_credentials(): void
    {
        config(['telephony.twilio.account_sid' => null]);
        config(['telephony.twilio.auth_token' => null]);

        $response = $this->actingAs($this->owner())->post('/admin/settings/test-twilio');

        $response->assertRedirect('/admin/settings');
        $response->assertSessionHas('error');
    }
}
