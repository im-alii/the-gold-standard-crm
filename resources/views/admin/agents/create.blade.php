@extends('layouts.app')
@section('page-title', 'New Agent')
@section('content')
<div class="card card-gold card-outline shadow">
    <div class="card-header"><h3 class="card-title">New Agent</h3></div>
    <div class="card-body">
        @if ($errors->any())
            <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        @if ($users->isEmpty())
            <div class="alert alert-warning">No LOA user is left without an agent row. Create a user with the LOA role first (Admin &gt; Users), then come back here.</div>
        @endif
        <form method="POST" action="{{ route('admin.agents.store') }}">
            @csrf
            @include('admin.agents._form', ['agent' => null])
            <button type="submit" class="btn btn-gold">Create Agent</button>
            <a href="{{ route('admin.agents.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </form>
    </div>
</div>
@endsection
