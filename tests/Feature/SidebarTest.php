<?php

namespace Tests\Feature;

use App\Models\Policy;
use App\Models\RetentionCase;
use App\Models\User;
use App\Models\Vendor;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TestUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(TestUsersSeeder::class);
    }

    public function test_owner_sees_roles_permissions_treeview_expanded_on_admin_pages(): void
    {
        $owner = User::where('email', 'owner@example.test')->firstOrFail();

        $response = $this->actingAs($owner)->get('/admin/roles');

        $response->assertOk();
        $response->assertSee('<ul class="nav nav-treeview">', false);
        $response->assertSee('nav-item menu-open', false);
        $response->assertSee(route('admin.roles.index'), false);
        $response->assertSee(route('admin.permissions.index'), false);
        $response->assertSee(route('admin.users.index'), false);
        $response->assertSee('Bonn Quiroz');
        $response->assertSee('Owner');
    }

    public function test_vendor_does_not_see_administration_treeview(): void
    {
        $vendor = User::where('email', 'vendor@example.test')->firstOrFail();

        $response = $this->actingAs($vendor)->get('/dashboard/vendor');

        $response->assertOk();
        $response->assertDontSee('<ul class="nav nav-treeview">', false);
        $response->assertDontSee('Roles &amp; Permissions', false);
        $response->assertSee('My recent leads');
    }

    public function test_retention_officer_sees_open_cases_badge(): void
    {
        $officer = User::where('email', 'retention@example.test')->firstOrFail();
        $vendor = Vendor::create(['name' => 'Test Vendor']);

        for ($i = 0; $i < 2; $i++) {
            $policy = Policy::create(['vendor_id' => $vendor->id]);
            RetentionCase::create(['policy_id' => $policy->id, 'officer_id' => $officer->id, 'status' => 'open']);
        }

        $closedPolicy = Policy::create(['vendor_id' => $vendor->id]);
        RetentionCase::create(['policy_id' => $closedPolicy->id, 'officer_id' => $officer->id, 'status' => 'closed']);

        $response = $this->actingAs($officer)->get('/dashboard/retention');

        $response->assertOk();
        $response->assertSee('nav-badge badge text-bg-danger">2<', false);
    }

    public function test_retention_officer_without_open_cases_sees_no_badge(): void
    {
        $officer = User::where('email', 'retention@example.test')->firstOrFail();

        $response = $this->actingAs($officer)->get('/dashboard/retention');

        $response->assertOk();
        $response->assertDontSee('nav-badge', false);
    }

    public function test_admin_pages_no_longer_show_sub_tabs(): void
    {
        $owner = User::where('email', 'owner@example.test')->firstOrFail();

        foreach (['/admin/roles', '/admin/permissions', '/admin/users'] as $url) {
            $this->actingAs($owner)->get($url)->assertOk()->assertDontSee('nav-tabs', false);
        }
    }

    public function test_sidebar_treeview_stays_open_on_every_admin_sub_tab(): void
    {
        $owner = User::where('email', 'owner@example.test')->firstOrFail();

        foreach (['/admin/roles', '/admin/permissions', '/admin/users'] as $url) {
            $this->actingAs($owner)->get($url)->assertOk()->assertSee('nav-item menu-open', false);
        }
    }

    public function test_sidebar_treeview_is_closed_on_non_admin_pages(): void
    {
        $owner = User::where('email', 'owner@example.test')->firstOrFail();

        $response = $this->actingAs($owner)->get('/dashboard/owner');

        $response->assertOk();
        $response->assertSee('<ul class="nav nav-treeview">', false);
        $response->assertDontSee('nav-item menu-open', false);
    }

    public function test_sidebar_treeview_children_use_related_icons_and_hover_script_is_present(): void
    {
        $owner = User::where('email', 'owner@example.test')->firstOrFail();

        $response = $this->actingAs($owner)->get('/admin/roles');

        $response->assertOk();
        $response->assertSee('bi bi-person-gear', false);
        $response->assertSee('bi bi-key', false);
        $response->assertSee('bi bi-people', false);
        $response->assertDontSee('bi bi-circle', false);
        $response->assertSee('(hover: hover)', false);
        $response->assertSee('mouseenter', false);
        $response->assertSee('mouseleave', false);
    }

    public function test_sidebar_font_is_bolder(): void
    {
        $owner = User::where('email', 'owner@example.test')->firstOrFail();

        $response = $this->actingAs($owner)->get('/dashboard/owner');

        $response->assertOk();
        $response->assertSee('.app-sidebar .nav-link { font-weight: 500; font-size: .95rem; }', false);
    }

    public function test_stat_card_value_has_margin_below_the_label_row(): void
    {
        $owner = User::where('email', 'owner@example.test')->firstOrFail();

        $response = $this->actingAs($owner)->get('/dashboard/owner');

        $response->assertOk();
        $response->assertSee('margin-top: 1rem', false);
    }

    public function test_status_badges_have_a_sharp_border(): void
    {
        $owner = User::where('email', 'owner@example.test')->firstOrFail();

        $response = $this->actingAs($owner)->get('/dashboard/owner');

        $response->assertOk();
        $response->assertSee('border: 1px solid currentColor', false);
    }

    public function test_sidebar_brand_text_is_sharp(): void
    {
        $owner = User::where('email', 'owner@example.test')->firstOrFail();

        $response = $this->actingAs($owner)->get('/dashboard/owner');

        $response->assertOk();
        $response->assertSee('.brand-text { color: var(--gs-gold-dark) !important; font-weight: 700; letter-spacing: .02em; }', false);
    }

    public function test_parent_tab_is_gold_and_sub_tab_is_light_gold_when_active(): void
    {
        $owner = User::where('email', 'owner@example.test')->firstOrFail();

        $response = $this->actingAs($owner)->get('/admin/roles');

        $response->assertOk();
        $response->assertSee('nav-link active', false);
        $response->assertSee('.app-sidebar .sidebar-menu > .nav-item > .nav-link.active', false);
        $response->assertSee('background-color: var(--gs-gold)', false);
        $response->assertSee('.app-sidebar .nav-treeview .nav-link.active', false);
        $response->assertSee('background-color: #f7ecd2', false);
        $response->assertDontSee('.app-sidebar .nav-link.active { background-color: #f7ecd2', false);
    }

    public function test_user_menu_dropdown_and_content_links_follow_gold_theme(): void
    {
        // The Profile/Settings/Logout dropdown flashed Bootstrap blue on
        // click; content links and info banners were blue too. All follow
        // the gold theme now, like the sidebar.
        $owner = User::where('email', 'owner@example.test')->firstOrFail();

        $this->actingAs($owner)->get('/dashboard/owner')
            ->assertOk()
            ->assertSee('.dropdown-item:hover, .dropdown-item:focus { background-color: #f7ecd2;', false)
            ->assertSee('.dropdown-item.active, .dropdown-item:active { background-color: var(--gs-gold);', false)
            ->assertSee('.app-content a:not(.btn):not(.badge):not(.dropdown-item):not(.page-link) { color: var(--gs-gold-dark); }', false);

        $vendor = User::where('email', 'vendor@example.test')->firstOrFail();

        $this->actingAs($vendor)->get('/dashboard/vendor')
            ->assertOk()
            ->assertSee('card card-gold', false)
            ->assertDontSee('alert alert-info', false);
    }
}
