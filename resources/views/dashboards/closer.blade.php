@extends('layouts.app')
@section('page-title', 'Closer Workstation')
@section('content')
<div class="alert alert-gold alert-dismissible fade show">
    <i class="bi bi-info-circle"></i> Live calls and your queue now run from the <a href="{{ route('transfers.workstation') }}">Workstation</a>: incoming-call screen-pop and FIFO queue. Record Submitted Policy arrives in M2.
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<div class="card card-gold">
    <div class="card-header">
        <h3 class="card-title"><i class="bi bi-headset"></i> My recent transfers</h3>
        <div class="card-tools">
            <button type="button" class="btn btn-tool" data-lte-toggle="card-collapse"><i data-lte-icon="expand" class="bi bi-plus-lg"></i><i data-lte-icon="collapse" class="bi bi-dash-lg"></i></button>
        </div>
    </div>
    <div class="card-body p-0">
        <table class="table table-hover table-striped mb-0">
            <thead><tr><th>ID</th><th>Status</th><th>Created</th></tr></thead>
            <tbody>
                @forelse($myTransfers as $t)
                    <tr><td>{{ $t->id }}</td><td><span class="badge badge-status {{ $t->statusBadgeClass() }}">{{ $t->status }}</span></td><td>{{ $t->created_at }}</td></tr>
                @empty
                    <tr><td colspan="3" class="text-center text-muted py-3">No calls yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="card card-gold">
    <div class="card-header">
        <h3 class="card-title"><i class="bi bi-file-earmark-text"></i> My policies</h3>
        <div class="card-tools">
            <button type="button" class="btn btn-tool" data-lte-toggle="card-collapse"><i data-lte-icon="expand" class="bi bi-plus-lg"></i><i data-lte-icon="collapse" class="bi bi-dash-lg"></i></button>
        </div>
    </div>
    <div class="card-body p-0">
        <table class="table table-hover table-striped mb-0">
            <thead><tr><th>ID</th><th>Carrier</th><th>AP</th><th>Status</th></tr></thead>
            <tbody>
                @forelse($myPolicies as $p)
                    <tr>
                        <td>{{ $p->id }}</td>
                        <td>{{ $p->carrier_name }}</td>
                        <td>{{ $p->calculated_ap }}</td>
                        <td><span class="badge {{ $p->policy_status === 'Paid In Force' ? 'badge-status badge-status-active' : ($p->policy_status === 'Lapsed' || $p->policy_status === 'Cancelled' ? 'badge-status badge-status-danger' : 'badge-status badge-status-info') }}">{{ $p->policy_status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-muted py-3">No policies yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
