<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\AllowedIpController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('home')
        : redirect()->route('login');
});

// Public registration is disabled: users are created by the Owner in
// Admin > Roles & Permissions > Users. Password reset stays enabled.
Auth::routes(['register' => false, 'verify' => false]);

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/home', [DashboardController::class, 'index'])->name('home');

    // Own profile (name + photo). Any authenticated user, no permission.
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('/dashboard/owner', [DashboardController::class, 'owner'])
        ->middleware('role:Owner')->name('dashboard.owner');
    Route::get('/dashboard/vendor', [DashboardController::class, 'vendor'])
        ->middleware('role:Vendor')->name('dashboard.vendor');
    Route::get('/dashboard/closer', [DashboardController::class, 'closer'])
        ->middleware('role:LOA')->name('dashboard.closer');
    Route::get('/dashboard/vp', [DashboardController::class, 'vp'])
        ->middleware('role:VP')->name('dashboard.vp');
    Route::get('/dashboard/retention', [DashboardController::class, 'retention'])
        ->middleware('role:Retention Officer')->name('dashboard.retention');

    // Roles & Permissions admin (Owner only in practice — Owner holds
    // every CRUD permission). The group gate only needs any one admin
    // permission; each controller enforces the exact action.
    Route::middleware('permission:users.view|users.create|users.edit|users.delete|roles.view|roles.create|roles.edit|roles.delete|permissions.view|permissions.create|permissions.edit|permissions.delete|allowed_ips.view|allowed_ips.create|allowed_ips.edit|allowed_ips.delete')
        ->prefix('admin')->name('admin.')->group(function () {
            Route::get('/', fn () => redirect()->route('admin.roles.index'))->name('index');
            Route::resource('roles', RoleController::class)->except(['show']);
            Route::resource('permissions', PermissionController::class)->except(['show']);
            Route::resource('users', UserController::class)->except(['show']);
            Route::resource('allowed-ips', AllowedIpController::class)->except(['show']);
            Route::get('activity-log', [ActivityLogController::class, 'index'])->name('activity-log.index');
            Route::patch('users/{user}/toggle-status', [UserController::class, 'toggleStatus'])
                ->name('users.toggle-status');
            Route::patch('allowed-ips/{allowed_ip}/toggle-status', [AllowedIpController::class, 'toggleStatus'])
                ->name('allowed-ips.toggle-status');
        });
});
