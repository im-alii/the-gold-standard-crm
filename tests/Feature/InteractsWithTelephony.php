<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentLicense;
use App\Models\Lead;
use App\Models\LiveCall;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorUser;
use App\Services\Telephony\TwilioTelephonyProvider;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TestUsersSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/**
 * Shared setup for the telephony feature tests: seeded users, online
 * agents, a second vendor, and a recording Twilio / OneTimeSecret fake.
 * No real call or secret is ever created.
 */
trait InteractsWithTelephony
{
    /** @var list<Request> */
    protected array $twilioRequests = [];

    protected int $participantCounter = 0;

    /** Status the faked Twilio API answers with (tests flip it to 400). */
    protected int $twilioStatus = 201;

    protected function setUpTelephony(bool $live = false, bool $secrets = true): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(TestUsersSeeder::class);

        config(['telephony.provider' => $live ? 'twilio' : 'null']);
        config(['telephony.webhook_base_url' => 'https://gold.ngrok-free.app']);

        if ($live) {
            config([
                'telephony.twilio.account_sid' => 'ACtest',
                'telephony.twilio.auth_token' => 'secret-token',
                'telephony.twilio.phone_number' => '+15550001111',
                'telephony.twilio.api_key_sid' => 'SKtest',
                'telephony.twilio.api_key_secret' => 'key-secret',
            ]);
        }

        if ($secrets) {
            config([
                'telephony.onetime_secret.username' => 'ots@example.test',
                'telephony.onetime_secret.api_token' => 'ots-token',
                'telephony.onetime_secret.region' => 'us',
                'telephony.onetime_secret.ttl_seconds' => 3600,
            ]);
        }

        $concealed = [];

        Http::fake(function (Request $request) use (&$concealed) {
            $url = $request->url();

            if (str_contains($url, 'api.twilio.com')) {
                $this->twilioRequests[] = $request;

                if ($this->twilioStatus >= 400) {
                    return Http::response(['message' => 'Twilio said no'], $this->twilioStatus);
                }

                if (str_contains($url, '/Participants.json')) {
                    $this->participantCounter++;

                    return Http::response([
                        'call_sid' => 'CA'.str_pad((string) $this->participantCounter, 32, '0', STR_PAD_LEFT),
                        'conference_sid' => 'CF00000000000000000000000000000001',
                    ], 201);
                }

                if (str_contains($url, '/Keys.json')) {
                    return Http::response(['sid' => 'SKnew', 'secret' => 'new-secret'], 201);
                }

                if (str_contains($url, '/IncomingPhoneNumbers.json')) {
                    return Http::response(['incoming_phone_numbers' => [['sid' => 'PN123']]], 200);
                }

                return Http::response(['sid' => 'OK'], 200);
            }

            if (str_contains($url, '/secret/conceal')) {
                $payload = $request->data()['secret']['secret'] ?? '';
                $id = 'secret-'.(count($concealed) + 1);
                $concealed[$id] = $payload;

                return Http::response(['record' => [
                    'secret' => ['identifier' => $id],
                    'receipt' => ['identifier' => 'receipt-'.(count($concealed))],
                ]], 200);
            }

            if (preg_match('#/secret/(secret-\d+)/reveal#', $url, $match)) {
                $value = $concealed[$match[1]] ?? null;
                unset($concealed[$match[1]]);

                return $value === null
                    ? Http::response(['message' => 'Unknown secret'], 404)
                    : Http::response(['record' => ['secret_value' => $value]], 200);
            }

            return Http::response([], 404);
        });
    }

    protected function owner(): User
    {
        return User::where('email', 'owner@example.test')->firstOrFail();
    }

    protected function vendorUser(): User
    {
        return User::where('email', 'vendor@example.test')->firstOrFail();
    }

    /** A second vendor company + user (for concurrency tests). */
    protected function secondVendorUser(): User
    {
        $vendor = Vendor::firstOrCreate(['name' => 'Vendor B']);
        $user = User::firstOrCreate(['email' => 'vendor-b@example.test'], [
            'name' => 'Vendor B User', 'password' => 'password', 'status' => 'active', 'phone' => '+15551230009',
        ]);
        $user->assignRole('Vendor');
        VendorUser::firstOrCreate(['vendor_id' => $vendor->id, 'user_id' => $user->id]);

        return $user;
    }

    /** Another user of Vendor B (one live call per vendor user). */
    protected function extraVendorUser(string $email): User
    {
        $vendorId = $this->secondVendorUser()->vendorUsers()->value('vendor_id');
        $user = User::create(['email' => $email, 'name' => $email, 'password' => 'password', 'status' => 'active']);
        $user->assignRole('Vendor');
        VendorUser::create(['vendor_id' => $vendorId, 'user_id' => $user->id]);

        return $user;
    }

    protected function agentModel(string $email = 'agent1@example.test'): Agent
    {
        return Agent::whereHas('user', fn ($query) => $query->where('email', $email))->with('user')->firstOrFail();
    }

    /** Agent with a registered softphone that just sent a heartbeat. */
    protected function onlineAgent(string $email = 'agent1@example.test'): Agent
    {
        $agent = $this->agentModel($email);
        $agent->update(['status' => 'Available', 'device_registered' => true, 'last_seen_at' => now()]);

        return $agent->fresh(['user']);
    }

    protected function license(Agent $agent, string $state): void
    {
        AgentLicense::firstOrCreate(['agent_id' => $agent->id, 'state' => $state], ['suspended' => false]);
    }

    /** Vendor enters the intake and dials (demo: instantly live). */
    protected function startCall(?User $vendor = null, string $state = 'TX', string $mode = 'browser', string $name = 'Betty Johnson'): LiveCall
    {
        $vendor ??= $this->vendorUser();

        $lead = $this->actingAs($vendor)->postJson('/transfers/leads', [
            'client_name' => $name,
            'callback_number' => '(214) 555-0182',
            'state' => $state,
            'coverage_amount' => 10000,
            'lead_source' => 'Facebook',
            'notes' => 'Prefers mornings',
        ])->assertCreated()->json('lead');

        $this->actingAs($vendor)->postJson('/transfers/calls', ['lead_id' => $lead['id'], 'mode' => $mode])->assertCreated();

        return LiveCall::where('vendor_user_id', $vendor->id)->latest('id')->firstOrFail();
    }

    protected function transfer(LiveCall $call, Agent $agent, string $action = 'transfer_now', ?User $vendor = null): TestResponse
    {
        return $this->actingAs($vendor ?? $this->vendorUser())->postJson('/transfers', [
            'live_call_id' => $call->id,
            'agent_id' => $agent->id,
            'action' => $action,
        ]);
    }

    /** POST a Twilio webhook with a valid signature for the public (ngrok) URL. */
    protected function twilioWebhook(string $path, array $params): TestResponse
    {
        $signature = TwilioTelephonyProvider::signature('secret-token', 'https://gold.ngrok-free.app'.$path, $params);

        return $this->withHeader('X-Twilio-Signature', $signature)->post($path, $params);
    }

    /** @return list<array<string, list<string>>> Form bodies of Twilio requests matching a URL fragment. */
    protected function twilioBodies(string $urlFragment): array
    {
        $bodies = [];

        foreach ($this->twilioRequests as $request) {
            if (str_contains($request->url(), $urlFragment) && $request->method() === 'POST') {
                $fields = [];

                foreach (explode('&', $request->body()) as $pair) {
                    if ($pair === '') {
                        continue;
                    }

                    [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
                    $fields[rawurldecode($key)][] = rawurldecode($value);
                }

                $bodies[] = $fields;
            }
        }

        return $bodies;
    }

    protected function lead(LiveCall $call): Lead
    {
        return $call->lead()->firstOrFail();
    }
}
