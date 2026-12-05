<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    /** Roles seeded by Phase 0 — protected from deletion in the admin. */
    public const CORE_ROLES = ['Owner', 'VP', 'LOA', 'Vendor', 'Retention Officer'];

    /** Permissions seeded by Phase 0 — protected from rename/delete in the admin. */
    public const CORE_PERMISSIONS = [
        'transfers.create', 'transfers.view.own', 'transfers.view.all',
        'queue.manage',
        'policies.create', 'policies.view.own', 'policies.view.team', 'policies.view.all', 'policies.edit.own',
        'retention.view.assigned', 'retention.call', 'retention.view.all',
        'recovery.attempt', 'recovery.verify',
        'commissions.view.own', 'commissions.view.team', 'commissions.view.all',
        'commissions.configure', 'commissions.record_payment',
        'users.view', 'users.create', 'users.edit', 'users.delete',
        'roles.view', 'roles.create', 'roles.edit', 'roles.delete',
        'permissions.view', 'permissions.create', 'permissions.edit', 'permissions.delete',
        'agents.view', 'agents.create', 'agents.edit', 'agents.delete',
        'allowed_ips.view', 'allowed_ips.create', 'allowed_ips.edit', 'allowed_ips.delete',
        'activity_log.view',
        'settings.manage', 'vendors.manage', 'reports.export',
    ];

    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (self::CORE_PERMISSIONS as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $owner = Role::firstOrCreate(['name' => 'Owner', 'guard_name' => 'web']);
        $owner->givePermissionTo(Permission::all());

        $vp = Role::firstOrCreate(['name' => 'VP', 'guard_name' => 'web']);
        $vp->givePermissionTo([
            'policies.view.team', 'policies.view.own', 'policies.create',
            'commissions.view.team', 'commissions.view.own',
            'retention.view.all', 'transfers.view.all', 'reports.export', 'agents.view',
        ]);

        $loa = Role::firstOrCreate(['name' => 'LOA', 'guard_name' => 'web']);
        $loa->givePermissionTo([
            'transfers.view.own', 'policies.create', 'policies.view.own', 'policies.edit.own',
            'commissions.view.own',
        ]);

        $vendor = Role::firstOrCreate(['name' => 'Vendor', 'guard_name' => 'web']);
        $vendor->givePermissionTo([
            'transfers.create', 'transfers.view.own',
        ]);

        $retention = Role::firstOrCreate(['name' => 'Retention Officer', 'guard_name' => 'web']);
        $retention->givePermissionTo([
            'retention.view.assigned', 'retention.call', 'recovery.attempt',
        ]);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
