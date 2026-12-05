<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\Policy;
use App\Models\RetentionCase;
use App\Models\Transfer;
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
            'transfersToday' => Transfer::whereDate('created_at', today())->count(),
            'policiesToday' => Policy::whereDate('created_at', today())->count(),
            'leadsToday' => Lead::whereDate('created_at', today())->count(),
            'openRetentionCases' => RetentionCase::where('status', 'open')->count(),
            'transfersSeries' => $this->dailyCounts(Transfer::class),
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

    /** Vendor Transfer Desk shell. Query is scoped to this vendor's own leads. */
    public function vendor(): View
    {
        $vendorIds = Auth::user()->vendorUsers()->pluck('vendor_id');

        return view('dashboards.vendor', [
            'myLeads' => Lead::whereIn('vendor_id', $vendorIds)->latest()->take(10)
                ->get(['id', 'client_name', 'state', 'coverage_amount', 'status']),
            'myTransfers' => Transfer::whereIn('vendor_id', $vendorIds)->latest()->take(10)
                ->get(['id', 'status', 'created_at']),
        ]);
    }

    /** LOA Closer Workstation shell. Only this agent's own calls and policies. */
    public function closer(): View
    {
        $agentId = Auth::user()->agent?->id;

        return view('dashboards.closer', [
            'myTransfers' => Transfer::where('agent_id', $agentId)->latest()->take(10)
                ->get(['id', 'status', 'created_at']),
            'myPolicies' => Policy::where('agent_id', $agentId)->latest()->take(10)
                ->get(['id', 'carrier_name', 'calculated_ap', 'policy_status']),
        ]);
    }

    /** VP Team Desk shell. Only this VP's team. */
    public function vp(): View
    {
        $teamId = Auth::user()->team_id;

        return view('dashboards.vp', [
            'teamPolicies' => Policy::whereHas('agent', fn ($q) => $q->where('team_id', $teamId))
                ->latest()->take(10)->get(['id', 'carrier_name', 'calculated_ap', 'policy_status']),
            'teamTransfers' => Transfer::whereHas('agent', fn ($q) => $q->where('team_id', $teamId))
                ->latest()->take(10)->get(['id', 'status', 'created_at']),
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
