<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * The rebuilt telephony module (Transfer Desk, Workstation, Live Call
     * Board, Agents admin, Settings) brings back the permissions removed by
     * 2026_12_05_093058 and grants them to the same roles as RoleSeeder.
     * Roles that do not exist yet are skipped (RoleSeeder grants them).
     */
    private const GRANTS = [
        'Vendor' => ['transfers.create', 'transfers.view.own'],
        'LOA' => ['transfers.view.own'],
        'VP' => ['transfers.view.all', 'agents.view'],
    ];

    private const PERMISSIONS = [
        'transfers.create', 'transfers.view.own', 'transfers.view.all',
        'queue.manage',
        'agents.view', 'agents.create', 'agents.edit', 'agents.delete',
        'settings.manage',
    ];

    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        // The Owner already passes every check via Gate::before; the explicit
        // grant keeps the role matrix in Roles & Permissions accurate.
        Role::where('name', 'Owner')->where('guard_name', 'web')->first()?->givePermissionTo(self::PERMISSIONS);

        foreach (self::GRANTS as $roleName => $permissions) {
            Role::where('name', $roleName)->where('guard_name', 'web')->first()?->givePermissionTo($permissions);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', self::PERMISSIONS)->delete();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
