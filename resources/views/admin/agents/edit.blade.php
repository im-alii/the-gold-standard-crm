@extends('layouts.app')
@section('page-title', 'Edit Agent')
@section('content')
<div class="card card-gold card-outline shadow">
    <div class="card-header"><h3 class="card-title">Edit Agent — {{ $agent->user?->name }}</h3></div>
    <div class="card-body">
        @if ($errors->any())
            <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        <form method="POST" action="{{ route('admin.agents.update', $agent) }}">
            @csrf
            @method('PUT')
            @include('admin.agents._form', ['agent' => $agent])
            <button type="submit" class="btn btn-gold">Save Agent</button>
            <a href="{{ route('admin.agents.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </form>
    </div>
</div>
@endsection
