<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name', 'The Gold Standard') }}</title>
    {{-- Bootstrap 5.3 + AdminLTE 4 (free, MIT) via CDN; Gold Standard theme below. --}}
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4/dist/css/adminlte.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap">
    <style>
        :root { --gs-gold: #c9a227; --gs-gold-dark: #a8861d; }
        body { font-family: 'Outfit', system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; font-size: 1.05rem; background-color: #eff2f8 !important; }
        .permissions-heading { font-family: 'Outfit', system-ui, sans-serif; font-weight: 700; }
        .brand-text { color: var(--gs-gold-dark) !important; font-weight: 700; letter-spacing: .02em; }
        .app-sidebar { background-color: #fff; background-image: linear-gradient(180deg, #faf0cd 0%, #ffffff 55%); }
        .app-sidebar .sidebar-menu > .nav-item > .nav-link.active { background-color: var(--gs-gold) !important; color: #1a1a1a !important; border-radius: .375rem; }
        .app-sidebar .nav-treeview .nav-link.active { background-color: #f7ecd2 !important; color: #1a1a1a !important; border-radius: .375rem; }
        .app-sidebar .nav-link { font-weight: 500; font-size: .95rem; }
        .sidebar-brand .brand-link { display: flex; align-items: center; gap: .5rem; }
        .sidebar-brand .brand-link img { height: 2.25rem; width: auto; }
        .btn-gold { background-color: var(--gs-gold); border-color: var(--gs-gold-dark); color: #1a1a1a; font-weight: 600; }
        .btn-gold:hover { background-color: var(--gs-gold-dark); color: #fff; }
        .btn-outline-gold { --bs-btn-color: var(--gs-gold-dark); --bs-btn-border-color: var(--gs-gold); --bs-btn-hover-bg: var(--gs-gold); --bs-btn-hover-border-color: var(--gs-gold); --bs-btn-hover-color: #1a1a1a; --bs-btn-active-bg: var(--gs-gold); --bs-btn-active-border-color: var(--gs-gold); --bs-btn-active-color: #1a1a1a; --bs-btn-disabled-color: var(--gs-gold); --bs-btn-disabled-border-color: var(--gs-gold); font-weight: 600; }
        .text-gold { color: var(--gs-gold) !important; }
        .text-bg-gold { background-color: var(--gs-gold) !important; color: #1a1a1a !important; }
        .badge-status { display: inline-flex; align-items: center; gap: .45em; border-radius: 999px; padding: .45em .9em; font-size: .85em; font-weight: 700; line-height: 1; white-space: nowrap; border: 1px solid currentColor; }
        .badge-status::before { content: ""; width: .55em; height: .55em; border-radius: 50%; background-color: currentColor; flex: none; }
        .badge-status-active { background-color: #d7f1ea; color: #06b577; }
        .badge-status-warning { background-color: #fef3c7; color: #b45309; }
        .badge-status-danger { background-color: #fee2e2; color: #dc2626; }
        .badge-status-muted { background-color: #e5e7eb; color: #6b7280; }
        .badge-status-info { background-color: #dbeafe; color: #2563eb; }
        .badge-status-orange { background-color: #fceede; color: #ffa40b; }
        .card-gold { border-top: 3px solid var(--gs-gold); }
        .card { background-color: #fff; border: 1px solid #c9d0de99; border-top: 3px solid var(--gs-gold); border-radius: .5rem; box-shadow: 0 1px 2px rgba(16, 24, 40, .04), 0 4px 16px rgba(16, 24, 40, .06); margin-bottom: 1.25rem; }
        /* Gold top line on outline cards too: AdminLTE's .card.card-outline
           (two classes) beats the .card rule above and its gold variant var
           is unset, so outline cards lost the line. Same specificity, later
           in the file, so this wins — every current and future outline card
           gets the line automatically. Stat cards and auth cards untouched. */
        .card.card-outline { border-top: 3px solid var(--gs-gold); }
        /* Same gold theme on the user-menu dropdown: Bootstrap's default
           active dropdown item is blue. Hover is the light-gold sub-tab
           tint, click/active is solid gold — like the sidebar. */
        .dropdown-item:hover, .dropdown-item:focus { background-color: #f7ecd2; color: #1a1a1a; }
        .dropdown-item.active, .dropdown-item:active { background-color: var(--gs-gold); color: #1a1a1a; }
        /* Content links follow the theme too (gold-dark for readability).
           Buttons, badges, pagination and dropdown items keep their own. */
        .app-content a:not(.btn):not(.badge):not(.dropdown-item):not(.page-link) { color: var(--gs-gold-dark); }
        .app-content a:not(.btn):not(.badge):not(.dropdown-item):not(.page-link):hover { color: #8a6d1a; }
        .card-header { background-color: transparent; border-bottom: 0; padding: 1.25rem 1.25rem 0; }
        .card-title { font-size: 1.15rem; font-weight: 600; }
        .card-body { padding: 1.25rem; }
        .pagination { flex-wrap: wrap; }
        .pagination .page-item.active .page-link { background-color: var(--gs-gold); border-color: var(--gs-gold-dark); color: #1a1a1a; }
        .pagination .page-link { color: var(--gs-gold-dark); }
        .form-control:focus, .form-select:focus { border-color: var(--gs-gold); box-shadow: 0 0 0 .25rem rgba(201, 162, 39, .25); }
        .stat-card { --stat-accent: var(--gs-gold); --stat-tint: #f7ecd2; background-color: #fff; border: 1px solid #c9d0de99; border-radius: .5rem; box-shadow: 0 1px 2px rgba(16, 24, 40, .04), 0 4px 16px rgba(16, 24, 40, .06); padding: 1.25rem; display: flex; gap: 1rem; height: 100%; }
        .stat-card[data-accent="blue"] { --stat-accent: #2563eb; --stat-tint: #dbeafe; }
        .stat-card[data-accent="green"] { --stat-accent: #16a34a; --stat-tint: #dcfce7; }
        .stat-card[data-accent="amber"] { --stat-accent: #f59e0b; --stat-tint: #fef3c7; }
        .stat-card[data-accent="teal"] { --stat-accent: #0891b2; --stat-tint: #cffafe; }
        .stat-main { flex: 1; min-width: 0; }
        .stat-label { display: flex; align-items: center; gap: .5rem; color: #495057; font-size: 1rem; font-weight: 600; }
        .stat-icon { display: inline-flex; align-items: center; justify-content: center; width: 1.75rem; height: 1.75rem; border-radius: .5rem; background-color: var(--stat-tint); color: var(--stat-accent); font-size: 1rem; flex-shrink: 0; }
        .stat-value { font-size: 2rem; font-weight: 700; color: #212529; line-height: 1.2; margin-top: 1rem; }
        .stat-sub { color: #6c757d; font-size: .85rem; margin-top: .25rem; }
        .stat-chart { display: flex; align-items: flex-end; gap: 4px; height: 4.5rem; flex-shrink: 0; padding-bottom: 2px; }
        .stat-bar { width: 7px; border-radius: 4px; background-color: var(--stat-tint); }
        .stat-bar-solid { background-color: var(--stat-accent); }
        .alert-gold { --bs-alert-bg: #fdf9ec; --bs-alert-border-color: #eadfc0; --bs-alert-color: #5c4a12; }
        a.badge { text-decoration: none; }
        button.badge { cursor: pointer; }
    </style>
    @stack('styles')
</head>
<body class="layout-fixed sidebar-expand-lg">
<div class="app-wrapper">
    <nav class="app-header navbar navbar-expand bg-body">
        <div class="container-fluid">
            <ul class="navbar-nav">
                <li class="nav-item">
                    <a class="nav-link" data-lte-toggle="sidebar" href="#" role="button">
                        <i class="bi bi-list"></i>
                    </a>
                </li>
                <li class="nav-item d-none d-md-block">
                    <a href="{{ route('home') }}" class="nav-link">Home</a>
                </li>
            </ul>
            <ul class="navbar-nav ms-auto">
                @guest
                    @if (Route::has('login'))
                        <li class="nav-item"><a class="nav-link" href="{{ route('login') }}">Login</a></li>
                    @endif
                @else
                    <li class="nav-item dropdown user-menu">
                        <a href="#" class="nav-link dropdown-toggle d-flex align-items-center gap-2" data-bs-toggle="dropdown">
                            <img src="{{ Auth::user()->profilePhotoUrl() }}" alt="" class="rounded-circle" style="width: 2rem; height: 2rem; object-fit: cover;">
                            <span class="d-none d-md-inline text-start" style="line-height: 1.1;">
                                <span class="d-block">{{ Auth::user()->name }}</span>
                                <small class="d-block text-muted">{{ Auth::user()->getRoleNames()->first() ?? '—' }}</small>
                            </span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li class="dropdown-header d-flex align-items-center gap-2">
                                <img src="{{ Auth::user()->profilePhotoUrl() }}" alt="" class="rounded-circle" style="width: 2.5rem; height: 2.5rem; object-fit: cover;">
                                <span>
                                    <span class="d-block fw-semibold">{{ Auth::user()->name }}</span>
                                    <small class="text-muted">{{ Auth::user()->getRoleNames()->first() ?? '—' }}</small>
                                </span>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <a class="dropdown-item" href="{{ route('profile.edit') }}">
                                    <i class="bi bi-person me-2"></i>Profile
                                </a>
                            </li>
                            @can('settings.manage')
                                <li>
                                    <a class="dropdown-item" href="{{ route('admin.settings.edit') }}">
                                        <i class="bi bi-gear me-2"></i>Settings
                                    </a>
                                </li>
                            @endcan
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <a class="dropdown-item" href="{{ route('logout') }}"
                                   onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                                    <i class="bi bi-box-arrow-right me-2"></i>Logout
                                </a>
                                <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
                                    @csrf
                                </form>
                            </li>
                        </ul>
                    </li>
                @endguest
            </ul>
        </div>
    </nav>

    <aside class="app-sidebar shadow" data-bs-theme="light">
        <div class="sidebar-brand">
            <a href="{{ route('home') }}" class="brand-link">
                <img src="{{ asset('images/logo.png') }}" alt="The Gold Standard">
                <span class="brand-text">The Gold Standard</span>
            </a>
        </div>
        <div class="sidebar-wrapper">
            @auth
                <div class="d-flex align-items-center gap-2 px-3 py-3">
                    <img src="{{ Auth::user()->profilePhotoUrl() }}" alt="" class="rounded-circle flex-shrink-0" style="width: 2.25rem; height: 2.25rem; object-fit: cover;">
                    <div class="min-w-0">
                        <div class="text-dark fw-semibold text-truncate">{{ Auth::user()->name }}</div>
                        <small class="text-secondary">{{ Auth::user()->getRoleNames()->first() }}</small>
                    </div>
                </div>
            @endauth
            <nav class="mt-2">
                <ul class="nav sidebar-menu flex-column" data-lte-toggle="treeview" role="menu">
                    <li class="nav-item">
                        <a href="{{ route('home') }}" class="nav-link {{ request()->routeIs('home') || request()->is('dashboard/*') ? 'active' : '' }}">
                            <i class="nav-icon bi bi-speedometer2"></i>
                            <p>Dashboard</p>
                        </a>
                    </li>
                    @auth
                        @role('Owner')
                            <li class="nav-header">OWNER</li>
                            <li class="nav-item">
                                <a href="{{ route('dashboard.owner') }}" class="nav-link {{ request()->routeIs('dashboard.owner') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-grid"></i>
                                    <p>Command Center</p>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('telephony.live') }}" class="nav-link {{ request()->routeIs('telephony.live') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-broadcast"></i>
                                    <p>Live Call Board</p>
                                </a>
                            </li>
                        @endrole
                        @canany(['users.view', 'roles.view', 'permissions.view', 'agents.view'])
                            <li class="nav-header">ADMINISTRATION</li>
                            <li class="nav-item {{ request()->is('admin/roles*', 'admin/permissions*', 'admin/users*') ? 'menu-open' : '' }}">
                                <a href="#" class="nav-link {{ request()->is('admin/roles*', 'admin/permissions*', 'admin/users*') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-shield-lock"></i>
                                    <p>Roles &amp; Permissions <i class="nav-arrow bi bi-chevron-right"></i></p>
                                </a>
                                <ul class="nav nav-treeview">
                                    @can('roles.view')
                                        <li class="nav-item">
                                            <a href="{{ route('admin.roles.index') }}" class="nav-link {{ request()->is('admin/roles*') ? 'active' : '' }}">
                                                <i class="nav-icon bi bi-person-gear"></i>
                                                <p>Roles</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('permissions.view')
                                        <li class="nav-item">
                                            <a href="{{ route('admin.permissions.index') }}" class="nav-link {{ request()->is('admin/permissions*') ? 'active' : '' }}">
                                                <i class="nav-icon bi bi-key"></i>
                                                <p>Permissions</p>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('users.view')
                                        <li class="nav-item">
                                            <a href="{{ route('admin.users.index') }}" class="nav-link {{ request()->is('admin/users*') ? 'active' : '' }}">
                                                <i class="nav-icon bi bi-people"></i>
                                                <p>Users</p>
                                            </a>
                                        </li>
                                    @endcan
                                </ul>
                            </li>
                            @can('agents.view')
                                <li class="nav-item">
                                    <a href="{{ route('admin.agents.index') }}" class="nav-link {{ request()->is('admin/agents*') ? 'active' : '' }}">
                                        <i class="nav-icon bi bi-headset"></i>
                                        <p>Agents</p>
                                    </a>
                                </li>
                            @endcan
                        @endcanany
                        @can('transfers.create')
                            <li class="nav-header">VENDOR</li>
                            <li class="nav-item">
                                <a href="{{ route('transfers.desk') }}" class="nav-link {{ request()->routeIs('transfers.desk') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-telephone-outbound"></i>
                                    <p>Transfer Desk</p>
                                </a>
                            </li>
                        @endcan
                        @can('transfers.view.own')
                            <li class="nav-header">CLOSER</li>
                            <li class="nav-item">
                                <a href="{{ route('transfers.workstation') }}" class="nav-link {{ request()->routeIs('transfers.workstation') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-headset"></i>
                                    <p>Workstation</p>
                                </a>
                            </li>
                        @endcan
                        @can('allowed_ips.view')
                            <li class="nav-item">
                                <a href="{{ route('admin.allowed-ips.index') }}" class="nav-link {{ request()->is('admin/allowed-ips*') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-shield-lock"></i>
                                    <p>Allowed IPs</p>
                                </a>
                            </li>
                        @endcan
                        @can('activity_log.view')
                            <li class="nav-item">
                                <a href="{{ route('admin.activity-log.index') }}" class="nav-link {{ request()->is('admin/activity-log*') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-clock-history"></i>
                                    <p>Activity Log</p>
                                </a>
                            </li>
                        @endcan
                        @can('settings.manage')
                            <li class="nav-item">
                                <a href="{{ route('admin.settings.edit') }}" class="nav-link {{ request()->is('admin/settings*') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-gear"></i>
                                    <p>Settings</p>
                                </a>
                            </li>
                        @endcan
                        @role('VP')
                            <li class="nav-header">TEAM LEAD</li>
                            <li class="nav-item">
                                <a href="{{ route('dashboard.vp') }}" class="nav-link {{ request()->routeIs('dashboard.vp') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-people"></i>
                                    <p>Team Desk</p>
                                </a>
                            </li>
                            @can('transfers.view.all')
                                <li class="nav-item">
                                    <a href="{{ route('telephony.live') }}" class="nav-link {{ request()->routeIs('telephony.live') ? 'active' : '' }}">
                                        <i class="nav-icon bi bi-broadcast"></i>
                                        <p>Live Call Board</p>
                                    </a>
                                </li>
                            @endcan
                        @endrole
                        @role('Retention Officer')
                            <li class="nav-header">RETENTION</li>
                            <li class="nav-item">
                                <a href="{{ route('dashboard.retention') }}" class="nav-link {{ request()->routeIs('dashboard.retention') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-telephone-inbound"></i>
                                    <p>Retention Queue
                                        @if (($openRetentionCases ?? null) > 0)
                                            <span class="nav-badge badge text-bg-danger">{{ $openRetentionCases }}</span>
                                        @endif
                                    </p>
                                </a>
                            </li>
                        @endrole
                    @endauth
                </ul>
            </nav>
        </div>
    </aside>

    <main class="app-main">
        <div class="app-content-header">
            <div class="container-fluid">
                <div class="row">
                    <div class="col-sm-6"><h3 class="mb-0">@yield('page-title', 'Dashboard')</h3></div>
                </div>
            </div>
        </div>
        <div class="app-content">
            <div class="container-fluid">
                @if (session('success'))
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        {{ session('success') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif
                @if (session('error'))
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        {{ session('error') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif
                @yield('content')
            </div>
        </div>
    </main>

    <footer class="app-footer">
        <strong>The Gold Standard</strong> — Insurance Sales CRM, Phase 1.
        <div class="float-end d-none d-sm-inline">Laravel {{ app()->version() }}</div>
    </footer>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/admin-lte@4/dist/js/adminlte.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    document.addEventListener('submit', function (event) {
        const form = event.target.closest('.js-delete-form');
        if (!form) {
            return;
        }
        event.preventDefault();
        Swal.fire({
            title: 'Are you sure?',
            text: form.dataset.deleteMessage || 'This cannot be undone.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#0d6efd',
            confirmButtonText: 'Yes, delete it!'
        }).then(function (result) {
            if (result.isConfirmed) {
                form.submit();
            }
        });
    });

    // Sidebar treeview: show the submenu on hover too (AdminLTE only toggles on click).
    // The menu stays open while a sub-tab is active, even after the mouse leaves.
    // Hover handlers only run on devices with a real hover capability, so touch
    // devices keep AdminLTE's click-to-toggle behaviour.
    if (window.matchMedia('(hover: hover)').matches) {
        document.querySelectorAll('.sidebar-menu .nav-item').forEach(function (item) {
            const submenu = item.querySelector(':scope > .nav-treeview');
            if (!submenu) {
                return;
            }
            const link = item.querySelector(':scope > .nav-link');
            item.addEventListener('mouseenter', function () {
                item.classList.add('menu-open');
                submenu.style.display = 'block';
                link?.setAttribute('aria-expanded', 'true');
            });
            item.addEventListener('mouseleave', function () {
                if (item.querySelector('.nav-treeview .nav-link.active')) {
                    return;
                }
                item.classList.remove('menu-open');
                submenu.style.display = 'none';
                link?.setAttribute('aria-expanded', 'false');
            });
        });
    }
</script>
@stack('scripts')
</body>
</html>
