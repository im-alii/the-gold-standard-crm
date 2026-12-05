<?php

namespace Database\Seeders;

use App\Models\Agent;
use App\Models\AgentLicense;
use App\Models\Carrier;
use App\Models\OwnerSetting;
use App\Models\Product;
use App\Models\Team;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorUser;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class TestUsersSeeder extends Seeder
{
    public function run(): void
    {
        $carrier = Carrier::firstOrCreate(['code' => 'DEMO'], ['name' => 'Demo Carrier']);
        Product::firstOrCreate(['code' => 'DEMO-TERM'], ['carrier_id' => $carrier->id, 'name' => 'Demo Term Life']);

        $vendor = Vendor::firstOrCreate(['name' => 'Vendor A'], [
            'contact_name' => 'Vendor A Contact',
            'contact_email' => 'vendor@example.test',
        ]);

        $team = Team::firstOrCreate(['name' => 'Alpha Team']);

        $owner = User::firstOrCreate(
            ['email' => 'owner@example.test'],
            ['name' => 'Bonn Quiroz', 'password' => Hash::make('password'), 'status' => 'active']
        );
        $owner->assignRole('Owner');

        $vp = User::firstOrCreate(
            ['email' => 'vp@example.test'],
            ['name' => 'VP Lead', 'password' => Hash::make('password'), 'team_id' => $team->id, 'status' => 'active']
        );
        $vp->assignRole('VP');
        $team->update(['vp_user_id' => $vp->id]);

        $agent1 = User::firstOrCreate(
            ['email' => 'agent1@example.test'],
            ['name' => 'Agent One', 'password' => Hash::make('password'), 'team_id' => $team->id, 'status' => 'active', 'phone' => '+15551230001']
        );
        $agent1->assignRole('LOA');
        $agentRow1 = Agent::firstOrCreate(['user_id' => $agent1->id], [
            'team_id' => $team->id, 'status' => 'Available', 'queue_open' => true, 'queue_capacity' => 2,
        ]);

        $agent2 = User::firstOrCreate(
            ['email' => 'agent2@example.test'],
            ['name' => 'Agent Two', 'password' => Hash::make('password'), 'team_id' => $team->id, 'status' => 'active', 'phone' => '+15551230002']
        );
        $agent2->assignRole('LOA');
        $agentRow2 = Agent::firstOrCreate(['user_id' => $agent2->id], [
            'team_id' => $team->id, 'status' => 'Available', 'queue_open' => true, 'queue_capacity' => 2,
        ]);

        foreach ([$agentRow1, $agentRow2] as $agentRow) {
            AgentLicense::firstOrCreate(
                ['agent_id' => $agentRow->id, 'state' => 'TX', 'carrier_id' => $carrier->id],
                ['expires_at' => now()->addYear(), 'suspended' => false]
            );
        }

        $vendorUser = User::firstOrCreate(
            ['email' => 'vendor@example.test'],
            ['name' => 'Vendor User', 'password' => Hash::make('password'), 'status' => 'active', 'phone' => '+15551230003']
        );
        $vendorUser->assignRole('Vendor');
        VendorUser::firstOrCreate(['vendor_id' => $vendor->id, 'user_id' => $vendorUser->id]);

        $officer = User::firstOrCreate(
            ['email' => 'retention@example.test'],
            ['name' => 'Retention Officer', 'password' => Hash::make('password'), 'status' => 'active']
        );
        $officer->assignRole('Retention Officer');

        OwnerSetting::firstOrCreate(['key' => 'queue_capacity_default'], ['value' => '2']);
        OwnerSetting::firstOrCreate(['key' => 'queue_max_wait_minutes'], ['value' => '5']);

        // Seeded demo accounts all use the password 'password': keep their
        // password_text in sync, but never overwrite a value already set.
        User::whereNull('password_text')
            ->whereIn('email', [
                'owner@example.test', 'vp@example.test', 'agent1@example.test',
                'agent2@example.test', 'vendor@example.test', 'retention@example.test',
            ])
            ->update(['password_text' => 'password']);
    }
}
