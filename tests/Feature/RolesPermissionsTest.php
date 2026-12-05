<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TestUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolesPermissionsTest extends TestCase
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

    public function test_seeder_creates_five_roles_and_thirty_four_permissions(): void
    {
        $this->assertEquals(5, Role::count());
        $this->assertEquals(34, Permission::count());
        $this->assertTrue($this->owner()->hasPermissionTo('roles.view'));
        $this->assertTrue($this->owner()->hasPermissionTo('roles.create'));
        $this->assertTrue($this->owner()->hasPermissionTo('roles.edit'));
        $this->assertTrue($this->owner()->hasPermissionTo('roles.delete'));
        $this->assertTrue($this->owner()->hasPermissionTo('permissions.view'));
        $this->assertTrue($this->owner()->hasPermissionTo('users.delete'));
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(RoleSeeder::class);

        $this->assertEquals(5, Role::count());
        $this->assertEquals(34, Permission::count());
    }

    public function test_owner_can_open_all_three_admin_tabs(): void
    {
        $this->actingAs($this->owner());

        $this->get('/admin/roles')->assertOk()->assertSee('Roles');
        $this->get('/admin/permissions')->assertOk()->assertSee('Permissions');
        $this->get('/admin/users')->assertOk()->assertSee('Users');
        $this->get('/admin')->assertRedirect('/admin/roles');
    }

    public function test_permissions_table_shows_role_names_as_gold_badges(): void
    {
        Permission::create(['name' => 'reports.view.unassigned', 'guard_name' => 'web']);

        $response = $this->actingAs($this->owner())->get('/admin/permissions');

        $response->assertOk();
        $response->assertSee('<span class="badge text-bg-gold">Owner</span>', false);

        // The unassigned permission sorts onto page 2 now, so search for it.
        $search = $this->actingAs($this->owner())->get('/admin/permissions?search=reports.view.unassigned');

        $search->assertOk();
        $search->assertSee('<span class="text-muted">—</span>', false);
    }

    public function test_owner_passes_any_permission_check_without_assignment(): void
    {
        $owner = $this->owner();

        Permission::create(['name' => 'reports.view.custom', 'guard_name' => 'web']);

        $this->assertTrue($owner->can('reports.view.custom'));
        $this->assertTrue($owner->can('users.delete'));
    }

    public function test_non_owner_does_not_get_the_super_admin_bypass(): void
    {
        $vendor = $this->vendor();

        $this->assertFalse($vendor->can('reports.view.custom'));
        $this->assertFalse($vendor->can('users.delete'));
    }

    public function test_owner_bypass_works_through_route_middleware_even_without_the_permission(): void
    {
        $owner = $this->owner();

        Role::findByName('Owner')->revokePermissionTo('users.view');
        $this->assertFalse($owner->fresh()->hasPermissionTo('users.view'));

        $this->actingAs($owner)->get('/admin/users')->assertOk();
    }

    public function test_non_owner_gets_403_on_admin_pages(): void
    {
        $this->actingAs($this->vendor());

        $this->get('/admin/roles')->assertForbidden();
        $this->get('/admin/permissions')->assertForbidden();
        $this->get('/admin/users')->assertForbidden();
    }

    public function test_loa_gets_403_on_admin_pages(): void
    {
        $loa = User::where('email', 'agent1@example.test')->firstOrFail();

        $this->actingAs($loa)->get('/admin/users')->assertForbidden();
    }

    public function test_owner_can_create_role_and_sync_permissions_from_db(): void
    {
        $response = $this->actingAs($this->owner())->post('/admin/roles', [
            'name' => 'Team Lead',
            'permissions' => ['policies.view.team', 'commissions.view.team'],
        ]);

        $response->assertRedirect('/admin/roles');

        $role = Role::where('name', 'Team Lead')->firstOrFail();
        $this->assertTrue($role->hasPermissionTo('policies.view.team'));
        $this->assertTrue($role->hasPermissionTo('commissions.view.team'));
        $this->assertFalse($role->hasPermissionTo('commissions.view.all'));
    }

    public function test_core_role_delete_is_blocked(): void
    {
        $ownerRole = Role::where('name', 'Owner')->firstOrFail();

        $response = $this->actingAs($this->owner())->delete("/admin/roles/{$ownerRole->id}");

        $response->assertRedirect('/admin/roles');
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('roles', ['name' => 'Owner']);
    }

    public function test_custom_role_with_users_cannot_be_deleted(): void
    {
        $owner = $this->owner();
        $role = Role::create(['name' => 'Auditor', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        $this->actingAs($owner)->delete("/admin/roles/{$role->id}")
            ->assertSessionHas('error');

        $this->assertDatabaseHas('roles', ['name' => 'Auditor']);
    }

    public function test_custom_role_without_users_can_be_deleted(): void
    {
        $role = Role::create(['name' => 'Auditor', 'guard_name' => 'web']);

        $this->actingAs($this->owner())->delete("/admin/roles/{$role->id}")
            ->assertRedirect('/admin/roles');

        $this->assertDatabaseMissing('roles', ['name' => 'Auditor']);
    }

    public function test_owner_can_create_and_delete_a_custom_permission(): void
    {
        $this->actingAs($this->owner())->post('/admin/permissions', [
            'name' => 'reports.view.custom',
        ])->assertRedirect('/admin/permissions');

        $permission = Permission::where('name', 'reports.view.custom')->firstOrFail();

        // Detaches cleanly from roles: give it to a role first, then delete.
        $role = Role::where('name', 'VP')->firstOrFail();
        $role->givePermissionTo($permission);

        $this->actingAs($this->owner())->delete("/admin/permissions/{$permission->id}")
            ->assertRedirect('/admin/permissions');

        $this->assertDatabaseMissing('permissions', ['name' => 'reports.view.custom']);
        $this->assertFalse($role->fresh()->permissions->contains('name', 'reports.view.custom'));
    }

    public function test_core_permission_delete_is_blocked(): void
    {
        $permission = Permission::where('name', 'policies.create')->firstOrFail();

        $response = $this->actingAs($this->owner())->delete("/admin/permissions/{$permission->id}");

        $response->assertRedirect('/admin/permissions');
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('permissions', ['name' => 'policies.create']);
    }

    public function test_core_permission_rename_is_blocked(): void
    {
        $permission = Permission::where('name', 'policies.create')->firstOrFail();

        $response = $this->actingAs($this->owner())->put("/admin/permissions/{$permission->id}", [
            'name' => 'policies.renamed',
        ]);

        $response->assertRedirect('/admin/permissions');
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('permissions', ['name' => 'policies.create']);
        $this->assertDatabaseMissing('permissions', ['name' => 'policies.renamed']);
    }

    public function test_owner_can_create_user_with_roles_from_db(): void
    {
        $response = $this->actingAs($this->owner())->post('/admin/users', [
            'name' => 'New Agent',
            'email' => 'newagent@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'status' => 'active',
            'roles' => ['LOA'],
        ]);

        $response->assertRedirect('/admin/users');

        $user = User::where('email', 'newagent@example.test')->firstOrFail();
        $this->assertTrue($user->hasRole('LOA'));
    }

    public function test_creating_a_user_saves_the_text_password(): void
    {
        $response = $this->actingAs($this->owner())->post('/admin/users', [
            'name' => 'New Agent',
            'email' => 'textpass@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'status' => 'active',
            'roles' => ['LOA'],
        ]);

        $response->assertRedirect('/admin/users');

        $user = User::where('email', 'textpass@example.test')->firstOrFail();
        $this->assertSame('password123', $user->password_text);
        $this->assertTrue(Hash::check('password123', $user->password));
    }

    public function test_updating_a_user_without_a_password_keeps_the_text_password(): void
    {
        $agent = User::where('email', 'agent1@example.test')->firstOrFail();

        $this->actingAs($this->owner())->put("/admin/users/{$agent->id}", [
            'name' => 'Agent One',
            'email' => 'agent1@example.test',
            'status' => 'active',
            'roles' => ['LOA'],
        ])->assertRedirect('/admin/users');

        $this->assertSame('password', $agent->fresh()->password_text);
    }

    public function test_updating_a_user_with_a_new_password_updates_the_text_password(): void
    {
        $agent = User::where('email', 'agent1@example.test')->firstOrFail();

        $this->actingAs($this->owner())->put("/admin/users/{$agent->id}", [
            'name' => 'Agent One',
            'email' => 'agent1@example.test',
            'password' => 'newpass456',
            'password_confirmation' => 'newpass456',
            'status' => 'active',
            'roles' => ['LOA'],
        ])->assertRedirect('/admin/users');

        $fresh = $agent->fresh();
        $this->assertSame('newpass456', $fresh->password_text);
        $this->assertTrue(Hash::check('newpass456', $fresh->password));
    }

    public function test_user_cannot_be_created_without_a_role(): void
    {
        $response = $this->actingAs($this->owner())->post('/admin/users', [
            'name' => 'Roleless',
            'email' => 'roleless@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'status' => 'active',
            'roles' => [],
        ]);

        $response->assertSessionHasErrors('roles');
        $this->assertDatabaseMissing('users', ['email' => 'roleless@example.test']);
    }

    public function test_user_cannot_be_updated_without_a_role(): void
    {
        $agent = User::where('email', 'agent1@example.test')->firstOrFail();

        $response = $this->actingAs($this->owner())->put("/admin/users/{$agent->id}", [
            'name' => 'Agent One',
            'email' => 'agent1@example.test',
            'status' => 'active',
            'roles' => [],
        ]);

        $response->assertSessionHasErrors('roles');
        $this->assertTrue($agent->fresh()->hasRole('LOA'));
    }

    public function test_user_create_form_blocks_submit_without_a_role(): void
    {
        $this->actingAs($this->owner())->get('/admin/users/create')
            ->assertOk()
            ->assertSee('Roles (at least one required)')
            ->assertSee('id="roles-required-error"', false);
    }

    public function test_non_owner_cannot_assign_owner_role_to_themselves(): void
    {
        $vp = User::where('email', 'vp@example.test')->firstOrFail();
        $vp->givePermissionTo('users.edit');

        $response = $this->actingAs($vp)->put("/admin/users/{$vp->id}", [
            'name' => 'VP Lead',
            'email' => 'vp@example.test',
            'status' => 'active',
            'roles' => ['VP', 'Owner'],
        ]);

        $response->assertSessionHas('error');
        $this->assertFalse($vp->fresh()->hasRole('Owner'));
    }

    public function test_non_owner_cannot_assign_owner_role_to_another_user(): void
    {
        $vp = User::where('email', 'vp@example.test')->firstOrFail();
        $vp->givePermissionTo('users.create');

        $response = $this->actingAs($vp)->post('/admin/users', [
            'name' => 'Sneaky Owner',
            'email' => 'sneaky@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'status' => 'active',
            'roles' => ['Owner'],
        ]);

        $response->assertSessionHas('error');
        $this->assertDatabaseMissing('users', ['email' => 'sneaky@example.test']);
    }

    public function test_non_owner_cannot_remove_owner_role(): void
    {
        $vp = User::where('email', 'vp@example.test')->firstOrFail();
        $vp->givePermissionTo('users.edit');
        $owner = $this->owner();

        $response = $this->actingAs($vp)->put("/admin/users/{$owner->id}", [
            'name' => 'Bonn Quiroz',
            'email' => 'owner@example.test',
            'status' => 'active',
            'roles' => ['VP'],
        ]);

        $response->assertSessionHas('error');
        $this->assertTrue($owner->fresh()->hasRole('Owner'));
    }

    public function test_owner_can_assign_owner_role(): void
    {
        $response = $this->actingAs($this->owner())->post('/admin/users', [
            'name' => 'Second Owner',
            'email' => 'owner2@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'status' => 'active',
            'roles' => ['Owner'],
        ]);

        $response->assertRedirect('/admin/users');

        $user = User::where('email', 'owner2@example.test')->firstOrFail();
        $this->assertTrue($user->hasRole('Owner'));
    }

    public function test_owner_cannot_delete_themselves_or_the_seeded_owner(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->delete("/admin/users/{$owner->id}")
            ->assertSessionHas('error');

        $this->assertDatabaseHas('users', ['email' => 'owner@example.test']);
    }

    public function test_owner_can_suspend_and_reactivate_a_user(): void
    {
        $agent = User::where('email', 'agent1@example.test')->firstOrFail();

        $this->actingAs($this->owner())->patch("/admin/users/{$agent->id}/toggle-status")
            ->assertRedirect('/admin/users');
        $this->assertTrue($agent->fresh()->isSuspended());

        $this->actingAs($this->owner())->patch("/admin/users/{$agent->id}/toggle-status")
            ->assertRedirect('/admin/users');
        $this->assertFalse($agent->fresh()->isSuspended());
    }

    public function test_permissions_pagination_uses_bootstrap_markup(): void
    {
        // 'zzz.*' sorts last alphabetically, so it lands on page 2 (25 per page).
        Permission::create(['name' => 'zzz.pagination', 'guard_name' => 'web']);

        $this->actingAs($this->owner())->get('/admin/permissions')
            ->assertOk()
            ->assertSee('class="pagination"', false)
            ->assertDontSee('Pagination Navigation', false);

        $this->actingAs($this->owner())->get('/admin/permissions?page=2')
            ->assertOk()
            ->assertSee('zzz.pagination');
    }

    private function datatablesParams(string $search, int $orderColumn = 0): array
    {
        return [
            'draw' => '1',
            'start' => '0',
            'length' => '10',
            'search' => ['value' => $search, 'regex' => 'false'],
            'order' => [['column' => (string) $orderColumn, 'dir' => 'asc']],
        ];
    }

    private function datatablesColumns(array $columns): array
    {
        $out = [];

        // Each entry: [column name, searchable, orderable] — mirrors the JS config.
        foreach ($columns as [$name, $searchable, $orderable]) {
            $out[] = [
                'data' => $name,
                'name' => $name,
                'searchable' => $searchable ? 'true' : 'false',
                'orderable' => $orderable ? 'true' : 'false',
                'search' => ['value' => '', 'regex' => 'false'],
            ];
        }

        return $out;
    }

    private function datatablesGet(string $uri, array $params): array
    {
        $response = $this->actingAs($this->owner())->call(
            'GET',
            $uri,
            $params,
            [],
            [],
            ['HTTP_X-Requested-With' => 'XMLHttpRequest']
        );

        $response->assertOk();

        return $response->json();
    }

    public function test_roles_datatables_server_side_json(): void
    {
        $params = $this->datatablesParams('Owner');
        $params['columns'] = $this->datatablesColumns([
            ['name', true, true],
            ['users', false, false],
            ['created_at', true, true],
            ['action', false, false],
        ]);

        $json = $this->datatablesGet('/admin/roles', $params);

        $this->assertEquals(5, $json['recordsTotal']);
        $this->assertEquals(1, $json['recordsFiltered']);
        $this->assertStringContainsString('Owner', strip_tags($json['data'][0]['name']));
        $this->assertStringContainsString('Bonn Quiroz', $json['data'][0]['users']);
        $this->assertStringContainsString('badge-status badge-status-orange', $json['data'][0]['users']);
        $this->assertStringContainsString('Edit', $json['data'][0]['action']);
        $this->assertStringContainsString('Delete', $json['data'][0]['action']);
    }

    public function test_users_datatables_server_side_json_and_role_filter(): void
    {
        $params = $this->datatablesParams('agent1');
        $params['columns'] = $this->datatablesColumns([
            ['name', true, true],
            ['email', true, true],
            ['roles', false, false],
            ['status', false, false],
            ['team', false, false],
            ['last_login_at', true, true],
            ['action', false, false],
        ]);

        $json = $this->datatablesGet('/admin/users', $params);

        $this->assertEquals(6, $json['recordsTotal']);
        $this->assertEquals(1, $json['recordsFiltered']);
        $this->assertStringContainsString('agent1@example.test', $json['data'][0]['email']);

        $params = $this->datatablesParams('');
        $params['columns'] = $this->datatablesColumns([
            ['name', true, true],
            ['email', true, true],
            ['roles', false, false],
            ['status', false, false],
            ['team', false, false],
            ['last_login_at', true, true],
            ['action', false, false],
        ]);
        $params['role'] = 'Owner';

        $json = $this->datatablesGet('/admin/users', $params);

        $this->assertEquals(1, $json['recordsFiltered']);
        $this->assertStringContainsString('owner@example.test', $json['data'][0]['email']);
    }

    public function test_roles_and_users_pages_render_datatables_tables(): void
    {
        $this->actingAs($this->owner())->get('/admin/roles')
            ->assertOk()
            ->assertSee('id="roles-table"', false)
            ->assertSee('DataTable', false);

        $this->actingAs($this->owner())->get('/admin/users')
            ->assertOk()
            ->assertSee('id="users-table"', false)
            ->assertSee('role-filter', false);
    }

    public function test_manage_permissions_were_replaced_by_crud_permissions(): void
    {
        $this->assertDatabaseMissing('permissions', ['name' => 'users.manage']);
        $this->assertDatabaseMissing('permissions', ['name' => 'roles.manage']);
        $this->assertDatabaseMissing('permissions', ['name' => 'permissions.manage']);

        foreach (['users.view', 'users.create', 'users.edit', 'users.delete',
            'roles.view', 'roles.create', 'roles.edit', 'roles.delete',
            'permissions.view', 'permissions.create', 'permissions.edit', 'permissions.delete'] as $name) {
            $this->assertDatabaseHas('permissions', ['name' => $name]);
        }

        $this->assertTrue($this->owner()->hasPermissionTo('users.delete'));
        $this->assertTrue($this->owner()->hasPermissionTo('roles.create'));
    }

    private function userWithPermissions(string ...$permissions): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    public function test_view_only_user_can_list_users_but_cannot_create_edit_or_delete(): void
    {
        $viewer = $this->userWithPermissions('users.view');
        $agent = User::where('email', 'agent1@example.test')->firstOrFail();

        $this->actingAs($viewer)->get('/admin/users')->assertOk();

        $this->actingAs($viewer)->post('/admin/users', [
            'name' => 'Nope',
            'email' => 'nope@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'status' => 'active',
            'roles' => ['LOA'],
        ])->assertForbidden();

        $this->actingAs($viewer)->put("/admin/users/{$agent->id}", [
            'name' => 'Agent One',
            'email' => 'agent1@example.test',
            'status' => 'active',
            'roles' => ['LOA'],
        ])->assertForbidden();

        $this->actingAs($viewer)->patch("/admin/users/{$agent->id}/toggle-status")->assertForbidden();
        $this->actingAs($viewer)->delete("/admin/users/{$agent->id}")->assertForbidden();

        $this->assertDatabaseHas('users', ['email' => 'agent1@example.test']);
    }

    public function test_user_with_users_edit_can_update_but_not_delete(): void
    {
        $editor = $this->userWithPermissions('users.edit');
        $agent = User::where('email', 'agent1@example.test')->firstOrFail();

        // No users.view, so even the list is closed to them.
        $this->actingAs($editor)->get('/admin/users')->assertForbidden();

        $this->actingAs($editor)->get("/admin/users/{$agent->id}/edit")->assertOk();

        $this->actingAs($editor)->put("/admin/users/{$agent->id}", [
            'name' => 'Agent One',
            'email' => 'agent1@example.test',
            'status' => 'active',
            'roles' => ['LOA'],
        ])->assertRedirect('/admin/users');

        $this->actingAs($editor)->delete("/admin/users/{$agent->id}")->assertForbidden();

        $this->assertDatabaseHas('users', ['email' => 'agent1@example.test']);
    }

    public function test_suspend_button_is_a_badge_and_changes_with_status(): void
    {
        $agent = User::where('email', 'agent1@example.test')->firstOrFail();

        $params = $this->datatablesParams('Agent One');
        $params['columns'] = $this->datatablesColumns([
            ['name', true, true], ['email', true, true], ['roles', false, false],
            ['status', false, false], ['team', false, false], ['last_login_at', true, true],
            ['action', false, false],
        ]);

        $json = $this->datatablesGet('/admin/users', $params);
        $this->assertStringContainsString('badge text-bg-warning rounded-pill', $json['data'][0]['action']);
        $this->assertStringContainsString('>Suspend<', $json['data'][0]['action']);

        $this->actingAs($this->owner())->patch("/admin/users/{$agent->id}/toggle-status");

        $json = $this->datatablesGet('/admin/users', $params);
        $this->assertStringContainsString('badge text-bg-gold rounded-pill', $json['data'][0]['action']);
        $this->assertStringContainsString('>Reactivate<', $json['data'][0]['action']);
    }

    public function test_active_user_status_uses_pill_badge(): void
    {
        $params = $this->datatablesParams('Agent One');
        $params['columns'] = $this->datatablesColumns([
            ['name', true, true], ['email', true, true], ['roles', false, false],
            ['status', false, false], ['team', false, false], ['last_login_at', true, true],
            ['action', false, false],
        ]);

        $json = $this->datatablesGet('/admin/users', $params);

        $this->assertStringContainsString('badge-status badge-status-active', $json['data'][0]['status']);
        $this->assertStringContainsString('>active<', $json['data'][0]['status']);
    }

    public function test_suspended_user_status_uses_danger_pill_badge(): void
    {
        $agent = User::where('email', 'agent1@example.test')->firstOrFail();
        $agent->update(['status' => 'suspended']);

        $params = $this->datatablesParams('Agent One');
        $params['columns'] = $this->datatablesColumns([
            ['name', true, true], ['email', true, true], ['roles', false, false],
            ['status', false, false], ['team', false, false], ['last_login_at', true, true],
            ['action', false, false],
        ]);

        $json = $this->datatablesGet('/admin/users', $params);

        $this->assertStringContainsString('badge-status badge-status-danger', $json['data'][0]['status']);
        $this->assertStringContainsString('>suspended<', $json['data'][0]['status']);
    }

    public function test_view_only_user_sees_no_action_buttons_in_users_table(): void
    {
        $viewer = $this->userWithPermissions('users.view');

        $params = $this->datatablesParams('');
        $params['columns'] = $this->datatablesColumns([
            ['name', true, true], ['email', true, true], ['roles', false, false],
            ['status', false, false], ['team', false, false], ['last_login_at', true, true],
            ['action', false, false],
        ]);

        $response = $this->actingAs($viewer)->call(
            'GET',
            '/admin/users',
            $params,
            [],
            [],
            ['HTTP_X-Requested-With' => 'XMLHttpRequest']
        );

        $response->assertOk();

        $json = $response->json();
        $this->assertNotEmpty($json['data']);
        $this->assertSame('', $json['data'][0]['action']);
    }

    public function test_view_only_user_sees_no_new_role_button(): void
    {
        $viewer = $this->userWithPermissions('roles.view');

        $this->actingAs($viewer)->get('/admin/roles')
            ->assertOk()
            ->assertDontSee('New Role');
    }

    public function test_view_only_user_sees_no_edit_or_delete_on_permissions_page(): void
    {
        $viewer = $this->userWithPermissions('permissions.view');

        $this->actingAs($viewer)->get('/admin/permissions')
            ->assertOk()
            ->assertDontSee('New Permission')
            ->assertDontSee('>Edit<', false)
            ->assertDontSee('>Delete<', false);
    }

    public function test_gold_top_line_covers_outline_cards(): void
    {
        // Regression: AdminLTE's .card.card-outline (two classes) beat the
        // global .card rule and its gold variant var is unset, so the inner
        // group cards (permissions) lost the gold top line.
        $this->actingAs($this->owner())->get('/admin/permissions')
            ->assertOk()
            ->assertSee('card card-gold card-outline', false)
            ->assertSee('.card.card-outline { border-top: 3px solid var(--gs-gold); }', false);
    }
}
