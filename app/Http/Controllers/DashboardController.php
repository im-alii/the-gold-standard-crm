<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\Policy;
use App\Models\RetentionCase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /** Land each role on its own dashboard shell. */
    public function index(): RedirectResponse
    {
        $user = Auth::user();

        return match (true) {
            $user->hasRole('Owner') => redirect()->route('dashboard.owner'),
            $user->hasRole('VP') => redirect()->route('dashboard.vp'),
            $user->hasRole('LOA') => redirect()->route('dashboard.closer'),
            $user->hasRole('Vendor') => redirect()->route('dashboard.vendor'),
            $user->hasRole('Retention Officer') => redirect()->route('dashboard.retention'),
            default => redirect()->route('dashboard.owner'),
        };
    }

    /** Owner Command Center (Phase 0 shell: live counts, money KPIs land in M3). */
    public function owner(): View
    {
        return view('dashboards.owner', [
            'policiesToday' => Policy::whereDate('created_at', today())->count(),
            'leadsToday' => Lead::whereDate('created_at', today())->count(),
            'openRetentionCases' => RetentionCase::where('status', 'open')->count(),
            'policiesSeries' => $this->dailyCounts(Policy::class),
            'leadsSeries' => $this->dailyCounts(Lead::class),
            'retentionSeries' => $this->dailyCounts(RetentionCase::class),
        ]);
    }

    /** Daily created counts for the last 7 days, oldest first (mini chart series). */
    private function dailyCounts(string $model): array
    {
        $counts = $model::where('created_at', '>=', today()->subDays(6)->startOfDay())
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        return collect(range(6, 0))
            ->map(fn ($daysAgo) => (int) ($counts[today()->subDays($daysAgo)->toDateString()] ?? 0))
            ->all();
    }

    /** Vendor desk shell. Query is scoped to this vendor's own leads. */
    public function vendor(): View
    {
        $vendorIds = Auth::user()->vendorUsers()->pluck('vendor_id');

        return view('dashboards.vendor', [
            'myLeads' => Lead::whereIn('vendor_id', $vendorIds)->latest()->take(10)
                ->get(['id', 'client_name', 'state', 'coverage_amount', 'status']),
        ]);
    }

    /** LOA Closer desk shell. Policies arrive in M2; no agent link exists yet. */
    public function closer(): View
    {
        return view('dashboards.closer', [
            'myPolicies' => collect(),
        ]);
    }

    /** VP Team Desk shell. Only this VP's team (policies carry the VP id). */
    public function vp(): View
    {
        return view('dashboards.vp', [
            'teamPolicies' => Policy::where('vp_id', Auth::id())
                ->latest()->take(10)->get(['id', 'carrier_name', 'calculated_ap', 'policy_status']),
        ]);
    }

    /** Retention Queue shell. Only cases assigned to this officer. */
    public function retention(): View
    {
        return view('dashboards.retention', [
            'myCases' => RetentionCase::where('officer_id', Auth::id())
                ->with(['policy', 'tasks'])
                ->latest()->take(10)->get(),
        ]);
    }
}
