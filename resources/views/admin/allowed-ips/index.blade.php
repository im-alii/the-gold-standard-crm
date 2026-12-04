@extends('layouts.app')
@section('page-title', 'Allowed IPs')
@section('content')
<div class="card card-gold card-outline shadow">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h3 class="card-title">Allowed IPs</h3>
        @can('allowed_ips.create')
            <a href="{{ route('admin.allowed-ips.create') }}" class="btn btn-gold btn-sm">New IP</a>
        @endcan
    </div>
    <div class="card-body">
        <div class="alert alert-gold">Your current IP address is <strong>{{ $currentIp }}</strong> — add it here so you can keep logging in from this device.</div>
        @if (! $hasActiveIp)
            <div class="alert alert-warning">No active IP is whitelisted — NOBODY can log in until you add an active IP.</div>
        @else
            <p class="text-muted">Only the active IPs below can log in. A correct password from any other IP is refused before it is even checked — including the password-reset login.</p>
        @endif
        <div class="table-responsive">
            <table id="allowed-ips-table" class="table table-bordered table-hover table-striped" style="width:100%">
                <thead>
                    <tr><th>IP Address</th><th>Label</th><th>Status</th><th>Added By</th><th>Created</th><th>Actions</th></tr>
                </thead>
            </table>
        </div>
    </div>
</div>
@endsection

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/datatables.net-bs5@2/css/dataTables.bootstrap5.min.css">
@endpush

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/datatables.net@2/js/dataTables.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/datatables.net-bs5@2/js/dataTables.bootstrap5.min.js"></script>
<script>
    $(function () {
        $('#allowed-ips-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: '{{ route('admin.allowed-ips.index') }}',
            pageLength: 25,
            lengthMenu: [10, 25, 50, 100],
            order: [[4, 'desc']],
            columns: [
                { data: 'ip_address', name: 'ip_address' },
                { data: 'label', name: 'label' },
                { data: 'status', name: 'status', orderable: false, searchable: false },
                { data: 'added_by', name: 'added_by', orderable: false, searchable: false },
                { data: 'created_at', name: 'created_at' },
                { data: 'action', name: 'action', orderable: false, searchable: false },
            ],
        });
    });
</script>
@endpush
