@extends('layouts.app')
@section('page-title', 'Vendor Transfer Desk')
@section('content')
<div class="alert alert-gold alert-dismissible fade show">
    <i class="bi bi-info-circle"></i> Calls and transfers run from the <a href="{{ route('transfers.desk') }}">Transfer Desk</a>: enter the prospect, dial from your softphone, then pick an eligible agent and Transfer Now or Add to Queue.
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<div class="card card-gold">
    <div class="card-header">
        <h3 class="card-title"><i class="bi bi-people"></i> My recent leads</h3>
        <div class="card-tools">
            <button type="button" class="btn btn-tool" data-lte-toggle="card-collapse"><i data-lte-icon="expand" class="bi bi-plus-lg"></i><i data-lte-icon="collapse" class="bi bi-dash-lg"></i></button>
        </div>
    </div>
    <div class="card-body p-0">
        <table class="table table-hover table-striped mb-0">
            <thead><tr><th>Client</th><th>State</th><th>Coverage</th><th>Status</th></tr></thead>
            <tbody>
                @forelse($myLeads as $lead)
                    <tr>
                        <td><strong>{{ $lead->client_name }}</strong></td>
                        <td><span class="badge text-bg-secondary">{{ $lead->state }}</span></td>
                        <td>{{ $lead->coverage_amount }}</td>
                        <td><span class="badge text-bg-gold">{{ $lead->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-muted py-3">No leads yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="card card-gold">
    <div class="card-header">
        <h3 class="card-title"><i class="bi bi-telephone-outbound"></i> My recent transfers</h3>
        <div class="card-tools">
            <button type="button" class="btn btn-tool" data-lte-toggle="card-collapse"><i data-lte-icon="expand" class="bi bi-plus-lg"></i><i data-lte-icon="collapse" class="bi bi-dash-lg"></i></button>
        </div>
    </div>
    <div class="card-body p-0">
        <table class="table table-hover table-striped mb-0">
            <thead><tr><th>ID</th><th>Status</th><th>Created</th></tr></thead>
            <tbody>
                @forelse($myTransfers as $t)
                    <tr><td>{{ $t->id }}</td><td><span class="badge text-bg-gold">{{ $t->status }}</span></td><td>{{ $t->created_at }}</td></tr>
                @empty
                    <tr><td colspan="3" class="text-center text-muted py-3">No transfers yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
