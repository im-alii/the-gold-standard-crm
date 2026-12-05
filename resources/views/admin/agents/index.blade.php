@extends('layouts.app')
@section('page-title', 'Agents')
@section('content')
<div class="card card-gold card-outline shadow">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h3 class="card-title">Agents</h3>
        @can('agents.create')
            <a href="{{ route('admin.agents.create') }}" class="btn btn-gold btn-sm">New Agent</a>
        @endcan
    </div>
    <div class="card-body">
        <p class="text-muted">Agents come from this list — the Transfer Desk reads the same table, so a new agent appears there right away. Availability is live: an agent is Busy while their status is not Available or they hold a live transfer.</p>
        <div class="table-responsive">
            <table id="agents-table" class="table table-bordered table-hover table-striped" style="width:100%">
                <thead>
                    <tr><th>Agent</th><th>Team</th><th>Licensed states</th><th>Phone</th><th>Status</th><th>Queue</th><th>Actions</th></tr>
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
        $('#agents-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: '{{ route('admin.agents.index') }}',
            pageLength: 25,
            lengthMenu: [10, 25, 50, 100],
            order: [],
            columns: [
                { data: 'agent', name: 'agent', orderable: false, searchable: false },
                { data: 'team', name: 'team', orderable: false, searchable: false },
                { data: 'states', name: 'states', orderable: false, searchable: false },
                { data: 'phone', name: 'phone', orderable: false, searchable: false },
                { data: 'status', name: 'status', orderable: false, searchable: false },
                { data: 'queue', name: 'queue', orderable: false, searchable: false },
                { data: 'action', name: 'action', orderable: false, searchable: false },
            ],
        });
    });
</script>
@endpush
