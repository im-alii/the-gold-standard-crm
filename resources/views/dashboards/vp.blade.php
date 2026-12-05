@extends('layouts.app')
@section('page-title', 'VP Team Desk')
@section('content')
<div class="alert alert-gold alert-dismissible fade show">
    <i class="bi bi-info-circle"></i> Phase 0 shell: team production, team retention and your authorised compensation arrive in M2–M3. You only ever see your own team.
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<div class="card card-gold">
    <div class="card-header">
        <h3 class="card-title"><i class="bi bi-people"></i> Team policies</h3>
        <div class="card-tools">
            <button type="button" class="btn btn-tool" data-lte-toggle="card-collapse"><i data-lte-icon="expand" class="bi bi-plus-lg"></i><i data-lte-icon="collapse" class="bi bi-dash-lg"></i></button>
        </div>
    </div>
    <div class="card-body p-0">
        <table class="table table-hover table-striped mb-0">
            <thead><tr><th>ID</th><th>Carrier</th><th>AP</th><th>Status</th></tr></thead>
            <tbody>
                @forelse($teamPolicies as $p)
                    <tr>
                        <td>{{ $p->id }}</td>
                        <td>{{ $p->carrier_name }}</td>
                        <td>{{ $p->calculated_ap }}</td>
                        <td><span class="badge {{ $p->policy_status === 'Paid In Force' ? 'badge-status badge-status-active' : ($p->policy_status === 'Lapsed' || $p->policy_status === 'Cancelled' ? 'badge-status badge-status-danger' : 'badge-status badge-status-info') }}">{{ $p->policy_status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-muted py-3">No team policies yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="card card-gold">
    <div class="card-header">
        <h3 class="card-title"><i class="bi bi-telephone-outbound"></i> Team transfers</h3>
        <div class="card-tools">
            <button type="button" class="btn btn-tool" data-lte-toggle="card-collapse"><i data-lte-icon="expand" class="bi bi-plus-lg"></i><i data-lte-icon="collapse" class="bi bi-dash-lg"></i></button>
        </div>
    </div>
    <div class="card-body p-0">
        <table class="table table-hover table-striped mb-0">
            <thead><tr><th>ID</th><th>Status</th><th>Created</th></tr></thead>
            <tbody>
                @forelse($teamTransfers as $t)
                    <tr><td>{{ $t->id }}</td><td><span class="badge badge-status {{ $t->statusBadgeClass() }}">{{ $t->status }}</span></td><td>{{ $t->created_at }}</td></tr>
                @empty
                    <tr><td colspan="3" class="text-center text-muted py-3">No team transfers yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
