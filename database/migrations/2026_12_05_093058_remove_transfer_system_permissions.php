<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * The Transfer Desk / Agents / Workstation system was removed, so its
     * permissions and saved telephony settings go with it. Existing
     * databases keep the (now unused) transfer tables; only the
     * permission rows and settings keys are cleaned up here.
     */
    private const REMOVED_PERMISSIONS = [
        'transfers.create', 'transfers.view.own', 'transfers.view.all',
        'queue.manage',
        'agents.view', 'agents.create', 'agents.edit', 'agents.delete',
        'settings.manage',
    ];

    private const REMOVED_SETTING_KEYS = [
        'telephony_provider',
        'twilio.account_sid', 'twilio.auth_token', 'twilio.phone_number',
        'onetime_secret.username', 'onetime_secret.api_token',
        'onetime_secret.region', 'onetime_secret.ttl_seconds',
        'queue_capacity_default', 'queue_max_wait_minutes',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Permission::whereIn('name', self::REMOVED_PERMISSIONS)->delete();

        DB::table('owner_settings')
            ->whereIn('key', self::REMOVED_SETTING_KEYS)
            ->delete();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (self::REMOVED_PERMISSIONS as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
