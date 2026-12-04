<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AllowedIp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class AllowedIpController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:allowed_ips.view', only: ['index']),
            new Middleware('permission:allowed_ips.create', only: ['create', 'store']),
            new Middleware('permission:allowed_ips.edit', only: ['edit', 'update', 'toggleStatus']),
            new Middleware('permission:allowed_ips.delete', only: ['destroy']),
        ];
    }

    /** Allowed IPs admin: server-side table + the admin's own current IP. */
    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax()) {
            $query = AllowedIp::query()
                ->select(['id', 'ip_address', 'label', 'is_active', 'created_by', 'created_at'])
                ->with('createdBy:id,name');

            return DataTables::of($query)
                ->editColumn('ip_address', fn (AllowedIp $allowedIp): string => '<strong>'.e($allowedIp->ip_address).'</strong>')
                ->editColumn('label', fn (AllowedIp $allowedIp): string => e($allowedIp->label ?? '—'))
                ->addColumn('status', fn (AllowedIp $allowedIp): string => $allowedIp->is_active
                    ? '<span class="badge badge-status badge-status-active">Active</span>'
                    : '<span class="badge badge-status badge-status-muted">Inactive</span>')
                ->addColumn('added_by', fn (AllowedIp $allowedIp): string => e($allowedIp->createdBy?->name ?? '—'))
                ->editColumn('created_at', fn (AllowedIp $allowedIp): ?string => $allowedIp->created_at?->format('Y-m-d'))
                ->addColumn('action', function (AllowedIp $allowedIp): string {
                    $actions = [];

                    if (auth()->user()->can('allowed_ips.edit')) {
                        $actions[] = '<a href="'.route('admin.allowed-ips.edit', $allowedIp).'" class="badge text-bg-gold rounded-pill">Edit</a>';
                        $actions[] = '<form method="POST" action="'.route('admin.allowed-ips.toggle-status', $allowedIp).'" class="d-inline">'.csrf_field().method_field('PATCH').'<button type="submit" class="badge text-bg-warning rounded-pill border-0">'.($allowedIp->is_active ? 'Deactivate' : 'Activate').'</button></form>';
                    }

                    if (auth()->user()->can('allowed_ips.delete')) {
                        $actions[] = '<form method="POST" action="'.route('admin.allowed-ips.destroy', $allowedIp).'" class="d-inline js-delete-form" data-delete-message="Delete IP '.e($allowedIp->ip_address).'?">'.csrf_field().method_field('DELETE').'<button type="submit" class="badge text-bg-danger rounded-pill border-0">Delete</button></form>';
                    }

                    return implode(' ', $actions);
                })
                ->rawColumns(['ip_address', 'status', 'action'])
                ->make(true);
        }

        return view('admin.allowed-ips.index', [
            'currentIp' => $request->ip(),
            'hasActiveIp' => AllowedIp::where('is_active', true)->exists(),
        ]);
    }

    public function create(): View
    {
        return view('admin.allowed-ips.create');
    }

    /** Save a new whitelisted IP; it takes effect on the very next login. */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ip_address' => ['required', 'ip', 'unique:allowed_ips,ip_address'],
            'label' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        AllowedIp::create([
            'ip_address' => $validated['ip_address'],
            'label' => $validated['label'] ?? null,
            'is_active' => $request->boolean('is_active', true),
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('admin.allowed-ips.index')
            ->with('success', "IP {$validated['ip_address']} added — only whitelisted IPs can log in now.");
    }

    public function edit(AllowedIp $allowedIp): View
    {
        return view('admin.allowed-ips.edit', ['allowedIp' => $allowedIp]);
    }

    public function update(Request $request, AllowedIp $allowedIp): RedirectResponse
    {
        $validated = $request->validate([
            'ip_address' => ['required', 'ip', 'unique:allowed_ips,ip_address,'.$allowedIp->id],
            'label' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $allowedIp->update([
            'ip_address' => $validated['ip_address'],
            'label' => $validated['label'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('admin.allowed-ips.index')
            ->with('success', "IP {$validated['ip_address']} updated.");
    }

    /** Flip an IP active/inactive without deleting it. */
    public function toggleStatus(AllowedIp $allowedIp): RedirectResponse
    {
        $allowedIp->update(['is_active' => ! $allowedIp->is_active]);

        $message = $allowedIp->is_active
            ? "IP {$allowedIp->ip_address} activated."
            : "IP {$allowedIp->ip_address} deactivated.".(AllowedIp::where('is_active', true)->exists()
                ? ''
                : ' No active IP is left, so NOBODY can log in until you add one.');

        return redirect()->route('admin.allowed-ips.index')
            ->with('success', $message);
    }

    public function destroy(AllowedIp $allowedIp): RedirectResponse
    {
        $ip = $allowedIp->ip_address;
        $allowedIp->delete();

        $message = "IP {$ip} deleted.";

        if (! AllowedIp::where('is_active', true)->exists()) {
            $message .= ' No active IP is left, so NOBODY can log in until you add one.';
        }

        return redirect()->route('admin.allowed-ips.index')
            ->with('success', $message);
    }
}
