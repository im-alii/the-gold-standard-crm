@extends('layouts.app')
@section('page-title', 'Edit Permission')
@section('content')
<div class="card card-gold">
    <div class="card-header"><h3 class="card-title">Edit Permission: {{ $permission->name }}</h3></div>
    <div class="card-body">
        @if ($isCore)
            <div class="alert alert-warning">This is a core seeded permission. It cannot be renamed or deleted — only permissions created here in the admin can be edited.</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        <form method="POST" action="{{ route('admin.permissions.update', $permission) }}">
            @csrf
            @method('PUT')
            <div class="mb-3">
                <label for="name" class="form-label">Permission name</label>
                <input type="text" name="name" id="name" class="form-control @error('name') is-invalid @enderror"
                       value="{{ old('name', $permission->name) }}" required maxlength="255" {{ $isCore ? 'disabled' : '' }}>
                <div class="form-text">Lowercase, dotted, e.g. policies.view.team</div>
                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <button type="submit" class="btn btn-gold" {{ $isCore ? 'disabled' : '' }}>Save Permission</button>
            <a href="{{ route('admin.permissions.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </form>
    </div>
</div>
@endsection
