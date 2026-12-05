@extends('layouts.app')
@section('page-title', 'Edit User')
@section('content')
<div class="card card-gold">
    <div class="card-header"><h3 class="card-title">Edit User: {{ $user->name }}</h3></div>
    <div class="card-body">
        @if ($errors->any())
            <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        <form method="POST" action="{{ route('admin.users.update', $user) }}" id="user-form" enctype="multipart/form-data">
            @csrf
            @method('PUT')
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="name" class="form-label">Name</label>
                    <input type="text" name="name" id="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $user->name) }}" required maxlength="255">
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6 mb-3">
                    <label for="email" class="form-label">Email</label>
                    <input type="email" name="email" id="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $user->email) }}" required maxlength="255">
                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="phone" class="form-label">Phone (optional)</label>
                    <input type="tel" name="phone" id="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone', $user->phone) }}" maxlength="30" placeholder="+1...">
                    @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">The user's contact number.</div>
                </div>
            </div>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="profile_photo" class="form-label">Profile photo (optional)</label>
                    <div class="mb-2"><img src="{{ $user->profilePhotoUrl() }}" alt="Current profile photo" class="rounded-circle" style="width: 4rem; height: 4rem; object-fit: cover;"></div>
                    <input type="file" name="profile_photo" id="profile_photo" class="form-control @error('profile_photo') is-invalid @enderror" accept="image/jpeg,image/png,image/webp">
                    @error('profile_photo')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    <div class="form-text">Leave empty to keep the current photo. No photo? The default gold avatar shows.</div>
                </div>
            </div>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="password" class="form-label">Password (leave blank to keep current)</label>
                    <input type="password" name="password" id="password" class="form-control @error('password') is-invalid @enderror" minlength="8" autocomplete="new-password">
                    @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6 mb-3">
                    <label for="password_confirmation" class="form-label">Confirm password</label>
                    <input type="password" name="password_confirmation" id="password_confirmation" class="form-control" minlength="8" autocomplete="new-password">
                </div>
            </div>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="status" class="form-label">Status</label>
                    <select name="status" id="status" class="form-select">
                        <option value="active" {{ old('status', $user->status) === 'active' ? 'selected' : '' }}>active</option>
                        <option value="suspended" {{ old('status', $user->status) === 'suspended' ? 'selected' : '' }}>suspended</option>
                    </select>
                    @error('status')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6 mb-3">
                    <label for="team_id" class="form-label">Team (optional)</label>
                    <select name="team_id" id="team_id" class="form-select">
                        <option value="">— No team —</option>
                        @foreach ($teams as $team)
                            <option value="{{ $team->id }}" {{ (string) old('team_id', $user->team_id) === (string) $team->id ? 'selected' : '' }}>{{ $team->name }}</option>
                        @endforeach
                    </select>
                    @error('team_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label">Roles (at least one required)</label>
                @foreach ($roles as $role)
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="roles[]" value="{{ $role->name }}"
                               id="role-{{ $role->id }}" {{ in_array($role->name, old('roles', $userRoles), true) ? 'checked' : '' }}>
                        <label class="form-check-label" for="role-{{ $role->id }}">{{ $role->name }}</label>
                    </div>
                @endforeach
                @error('roles')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                <div id="roles-required-error" class="invalid-feedback d-block" style="display: none;">Please select at least one role.</div>
            </div>
            <button type="submit" class="btn btn-gold">Save User</button>
            <a href="{{ route('admin.users.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.getElementById('user-form').addEventListener('submit', function (event) {
        if (!document.querySelectorAll('input[name="roles[]"]:checked').length) {
            event.preventDefault();
            document.getElementById('roles-required-error').style.display = 'block';
        }
    });
    document.querySelectorAll('input[name="roles[]"]').forEach(function (checkbox) {
        checkbox.addEventListener('change', function () {
            if (document.querySelectorAll('input[name="roles[]"]:checked').length) {
                document.getElementById('roles-required-error').style.display = 'none';
            }
        });
    });
</script>
@endpush
