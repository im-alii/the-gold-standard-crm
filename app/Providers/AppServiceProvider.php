<?php

namespace App\Providers;

use App\Models\RetentionCase;
use App\Models\User;
use App\Services\Telephony\NullTelephonyProvider;
use App\Services\Telephony\TelephonyProviderInterface;
use App\Services\Telephony\TwilioConfig;
use App\Services\Telephony\TwilioRestClient;
use App\Services\Telephony\TwilioTelephonyProvider;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The provider is resolved lazily (at first use), so tests can
        // flip it with config(['telephony.provider' => 'twilio']) or an
        // OwnerSetting saved in Admin > Settings.
        $this->app->bind(TelephonyProviderInterface::class, function () {
            return match (TwilioConfig::provider()) {
                'twilio' => new TwilioTelephonyProvider(new TwilioRestClient),
                default => new NullTelephonyProvider,
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // AdminLTE/Bootstrap 5 app: Laravel's default pagination views are
        // Tailwind-styled and render broken without Tailwind CSS loaded.
        Paginator::useBootstrapFive();

        // Super admin bypass: the Owner passes every permission check —
        // including permissions created later — without assignment.
        Gate::before(function (?User $user): ?bool {
            return $user?->hasRole('Owner') ? true : null;
        });

        // Sidebar badge: the Retention Queue shows the officer's own open
        // retention cases. One indexed count query, retention officers only.
        View::composer('layouts.app', function ($view): void {
            $user = Auth::user();
            $openRetentionCases = null;

            if ($user !== null && $user->hasRole('Retention Officer')) {
                $openRetentionCases = RetentionCase::query()
                    ->where('officer_id', $user->id)
                    ->where('status', 'open')
                    ->count();
            }

            $view->with('openRetentionCases', $openRetentionCases);
        });
    }
}
