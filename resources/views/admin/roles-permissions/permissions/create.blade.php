@extends('layouts.app')
@section('page-title', 'New Permission')
@section('content')
<div class="card card-gold">
    <div class="card-header"><h3 class="card-title">New Permission</h3></div>
    <div class="card-body">
        @if ($errors->any())
            <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        <form method="POST" action="{{ route('admin.permissions.store') }}">
            @csrf
            <div class="mb-3">
                <label for="name" class="form-label">Permission name</label>
                <input type="text" name="name" id="name" class="form-control @error('name') is-invalid @enderror"
                       value="{{ old('name') }}" required maxlength="255" placeholder="e.g. policies.view.team">
                <div class="form-text">Lowercase, dotted, e.g. policies.view.team</div>
                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <button type="submit" class="btn btn-gold">Create Permission</button>
            <a href="{{ route('admin.permissions.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </form>
    </div>
</div>
@endsection
