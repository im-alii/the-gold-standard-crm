@extends('layouts.app')
@section('page-title', 'Settings')
@push('styles')
<style>
    .nav-tabs .nav-link { color: var(--gs-gold-dark); font-weight: 600; }
    .nav-tabs .nav-link.active { color: #1a1a1a; border-top: 3px solid var(--gs-gold); }
</style>
@endpush
@section('content')
@php($tab = in_array($activeTab, ['telephony', 'routing', 'script', 'onetime-secret'], true) ? $activeTab : 'telephony')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item" role="presentation"><button class="nav-link {{ $tab === 'telephony' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-telephony" type="button" role="tab"><i class="bi bi-telephone"></i> Telephony (Twilio)</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link {{ $tab === 'routing' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-routing" type="button" role="tab"><i class="bi bi-signpost-split"></i> Call Routing &amp; Queue</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link {{ $tab === 'script' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-script" type="button" role="tab"><i class="bi bi-chat-quote"></i> Transfer Script</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link {{ $tab === 'onetime-secret' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-onetime-secret" type="button" role="tab"><i class="bi bi-shield-lock"></i> OneTimeSecret</button></li>
</ul>

<div class="tab-content">
    {{-- Telephony --}}
    <div class="tab-pane fade {{ $tab === 'telephony' ? 'show active' : '' }}" id="tab-telephony" role="tabpanel">
        <div class="row g-3">
            <div class="col-xl-8">
                <div class="card card-gold card-outline shadow">
                    <div class="card-header"><h3 class="card-title">Twilio</h3></div>
                    <div class="card-body">
                        <p class="text-muted">Account SID + Auth Token from the Twilio Console home page, and the Twilio phone number that acts as the shared DID. Values saved here override <code>.env</code>. Secrets are stored encrypted and never shown in full. Never paste credentials in chat — enter them here.</p>
                        <form method="POST" action="{{ route('admin.settings.update') }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="section" value="telephony">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="telephony_provider" class="form-label">Telephony provider</label>
                                    <select name="telephony_provider" id="telephony_provider" class="form-select">
                                        <option value="null" {{ old('telephony_provider', $provider) === 'null' ? 'selected' : '' }}>Demo mode — no live calls</option>
                                        <option value="twilio" {{ old('telephony_provider', $provider) === 'twilio' ? 'selected' : '' }}>Twilio — live warm transfers</option>
                                    </select>
                                    @error('telephony_provider')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                    @if (! $providerFromDatabase)<div class="form-text">Currently from <code>.env</code> (TELEPHONY_PROVIDER).</div>@endif
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="twilio_phone_number" class="form-label">Twilio phone number (shared DID)</label>
                                    <input type="text" name="twilio_phone_number" id="twilio_phone_number" class="form-control @error('twilio_phone_number') is-invalid @enderror" value="{{ old('twilio_phone_number', $twilio['phone_number']) }}" maxlength="30" autocomplete="off" placeholder="+12145550100">
                                    @error('twilio_phone_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    @if (! $twilioFromDatabase['phone_number'])<div class="form-text">Currently from <code>.env</code>.</div>@endif
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="twilio_account_sid" class="form-label">Account SID</label>
                                    <input type="text" name="twilio_account_sid" id="twilio_account_sid" class="form-control @error('twilio_account_sid') is-invalid @enderror" value="{{ old('twilio_account_sid', $twilio['account_sid']) }}" maxlength="255" autocomplete="off" placeholder="AC…">
                                    @error('twilio_account_sid')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    @if (! $twilioFromDatabase['account_sid'])<div class="form-text">Currently from <code>.env</code>.</div>@endif
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="twilio_auth_token" class="form-label">Auth Token</label>
                                    <input type="password" name="twilio_auth_token" id="twilio_auth_token" class="form-control @error('twilio_auth_token') is-invalid @enderror" value="" maxlength="255" autocomplete="new-password" placeholder="{{ $twilioHasToken ? '•••••••• — leave blank to keep the saved token' : 'Paste the Auth Token from the Twilio Console' }}">
                                    @error('twilio_auth_token')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    @if (! $twilioFromDatabase['auth_token'])<div class="form-text">Currently from <code>.env</code>.</div>@endif
                                </div>
                            </div>
                            <details class="mb-3">
                                <summary class="text-muted">Softphone API Key (filled in by Auto-configure)</summary>
                                <div class="row mt-2">
                                    <div class="col-md-6 mb-3">
                                        <label for="twilio_api_key_sid" class="form-label">API Key SID</label>
                                        <input type="text" name="twilio_api_key_sid" id="twilio_api_key_sid" class="form-control" value="{{ old('twilio_api_key_sid', $twilio['api_key_sid']) }}" maxlength="64" autocomplete="off" placeholder="SK…">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="twilio_api_key_secret" class="form-label">API Key secret</label>
                                        <input type="password" name="twilio_api_key_secret" id="twilio_api_key_secret" class="form-control" value="" maxlength="255" autocomplete="new-password" placeholder="{{ $twilioHasApiKey ? '•••••••• — leave blank to keep' : 'Created by Auto-configure' }}">
                                    </div>
                                </div>
                            </details>
                            <div class="mb-3">
                                <label class="form-label">Webhook base URL</label>
                                <input type="text" class="form-control" value="{{ $webhookBaseUrl }}" disabled>
                                <div class="form-text">Twilio calls back here. Set <code>TELEPHONY_WEBHOOK_BASE_URL</code> in <code>.env</code> to your ngrok https URL when testing locally (otherwise <code>APP_URL</code>). Shared DID voice URL: <code>{{ $voiceUrl }}</code></div>
                            </div>
                            <button type="submit" class="btn btn-gold">Save Telephony Settings</button>
                        </form>
                        <hr>
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <form method="POST" action="{{ route('admin.settings.test-twilio') }}">
                                @csrf
                                <button type="submit" class="btn btn-outline-gold"><i class="bi bi-plug"></i> Test Twilio Connection</button>
                            </form>
                            <form method="POST" action="{{ route('admin.settings.configure-twilio') }}">
                                @csrf
                                <button type="submit" class="btn btn-gold"><i class="bi bi-magic"></i> Auto-configure Twilio</button>
                            </form>
                            <span class="text-muted small">Auto-configure creates the softphone API Key and points the shared DID at this CRM. No call is placed.</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-4">
                <div class="card card-gold card-outline shadow">
                    <div class="card-header"><h3 class="card-title">Go-live checklist</h3></div>
                    <div class="card-body">
                        <ul class="list-unstyled mb-3">
                            @foreach ($readiness as $item)
                                <li class="d-flex gap-2 mb-2">
                                    <i class="bi {{ $item['ok'] ? 'bi-check-circle-fill text-success' : 'bi-x-circle-fill text-danger' }} mt-1"></i>
                                    <div><div class="fw-semibold">{{ $item['label'] }}</div>@unless ($item['ok'])<div class="small text-muted">{{ $item['hint'] }}</div>@endunless</div>
                                </li>
                            @endforeach
                        </ul>
                        <div class="small text-muted">Keep the scheduler running (<code>php artisan schedule:work</code> locally): it expires stale queued calls every minute.</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Call routing --}}
    <div class="tab-pane fade {{ $tab === 'routing' ? 'show active' : '' }}" id="tab-routing" role="tabpanel">
        <div class="card card-gold card-outline shadow">
            <div class="card-header"><h3 class="card-title">Call routing &amp; back-to-back queue</h3></div>
            <div class="card-body">
                <p class="text-muted">Proposed defaults from the spec (2 waiting calls per agent, 5 minutes). Change them any time; per-agent capacity is set under Agents or on the Live Call Board.</p>
                <form method="POST" action="{{ route('admin.settings.update') }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="section" value="routing">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="queue_capacity_default" class="form-label">Default queue capacity (waiting calls per agent)</label>
                            <input type="number" class="form-control" name="queue_capacity_default" id="queue_capacity_default" min="1" max="10" value="{{ old('queue_capacity_default', $routing['queue_capacity_default']) }}" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="queue_max_wait_minutes" class="form-label">Maximum wait in queue (minutes)</label>
                            <input type="number" class="form-control" name="queue_max_wait_minutes" id="queue_max_wait_minutes" min="1" max="30" value="{{ old('queue_max_wait_minutes', $routing['queue_max_wait_minutes']) }}" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="ring_timeout_seconds" class="form-label">Agent ring timeout (seconds)</label>
                            <input type="number" class="form-control" name="ring_timeout_seconds" id="ring_timeout_seconds" min="5" max="60" value="{{ old('ring_timeout_seconds', $routing['ring_timeout_seconds']) }}" required>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="overflow_action" class="form-label">When a caller cannot reach their agent and the vendor already left</label>
                            <select class="form-select" name="overflow_action" id="overflow_action">
                                <option value="next_available" {{ old('overflow_action', $routing['overflow_action']) === 'next_available' ? 'selected' : '' }}>Ring the next available licensed agent, else request a callback</option>
                                <option value="callback" {{ old('overflow_action', $routing['overflow_action']) === 'callback' ? 'selected' : '' }}>Play the callback message and record a callback request</option>
                            </select>
                            <div class="form-text">If the vendor is still on the line they always choose the next agent themselves.</div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label d-block">Agent rejection / no answer</label>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="missed_call_sets_break" id="missed_call_sets_break" value="1" {{ old('missed_call_sets_break', $routing['missed_call_sets_break']) ? 'checked' : '' }}>
                                <label class="form-check-label" for="missed_call_sets_break">Set the agent to Break after a missed or declined transfer (their waiting callers are re-routed)</label>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="hold_message" class="form-label">Hold announcement (caller hears this while waiting)</label>
                            <textarea class="form-control" name="hold_message" id="hold_message" rows="3" maxlength="500" required>{{ old('hold_message', $routing['hold_message']) }}</textarea>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="callback_message" class="form-label">Callback message (no agent available)</label>
                            <textarea class="form-control" name="callback_message" id="callback_message" rows="3" maxlength="500" required>{{ old('callback_message', $routing['callback_message']) }}</textarea>
                        </div>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="record_calls" id="record_calls" value="1" {{ old('record_calls', $routing['record_calls']) ? 'checked' : '' }}>
                        <label class="form-check-label" for="record_calls">Record calls</label>
                        <div class="form-text text-danger">Keep OFF until the recording / consent policy for your operating states is approved (spec M4.3).</div>
                    </div>
                    <button type="submit" class="btn btn-gold">Save Call Routing</button>
                </form>
            </div>
        </div>
    </div>

    {{-- Transfer script --}}
    <div class="tab-pane fade {{ $tab === 'script' ? 'show active' : '' }}" id="tab-script" role="tabpanel">
        <div class="card card-gold card-outline shadow">
            <div class="card-header"><h3 class="card-title">Warm-transfer script</h3></div>
            <div class="card-body">
                <p class="text-muted">Shown on every vendor's Transfer Desk; the vendor must confirm they delivered it before leaving the call. Placeholders: <code>{agent}</code>, <code>{client}</code>, <code>{coverage}</code>, <code>{state}</code>. Never imply coverage is approved or quote an undetermined price.</p>
                <form method="POST" action="{{ route('admin.settings.update') }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="section" value="script">
                    <textarea class="form-control mb-3" name="transfer_script" rows="4" maxlength="1000" required>{{ old('transfer_script', $transferScript) }}</textarea>
                    <button type="submit" class="btn btn-gold">Save Script</button>
                </form>
            </div>
        </div>
    </div>

    {{-- OneTimeSecret --}}
    <div class="tab-pane fade {{ $tab === 'onetime-secret' ? 'show active' : '' }}" id="tab-onetime-secret" role="tabpanel">
        <div class="card card-gold card-outline shadow">
            <div class="card-header"><h3 class="card-title">OneTimeSecret</h3></div>
            <div class="card-body">
                <p class="text-muted">One fresh secret is created per transfer and redeemed once by the receiving agent inside the CRM. Values saved here override the matching <code>.env</code> values, so switching accounts (test now, company later) needs no <code>.env</code> edit. The API token is stored encrypted and is never shown in full.</p>
                <form method="POST" action="{{ route('admin.settings.update') }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="section" value="onetime_secret">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="username" class="form-label">Username (account email)</label>
                            <input type="email" name="username" id="username" class="form-control @error('username') is-invalid @enderror" value="{{ old('username', $username) }}" maxlength="255" autocomplete="off">
                            @error('username')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            @if (! $fromDatabase['username'])<div class="form-text">Currently from <code>.env</code>.</div>@endif
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="api_token" class="form-label">API token</label>
                            <input type="password" name="api_token" id="api_token" class="form-control @error('api_token') is-invalid @enderror" value="" maxlength="255" autocomplete="new-password" placeholder="{{ $hasToken ? '•••••••• — leave blank to keep the saved token' : 'Paste the API token from OneTimeSecret settings' }}">
                            @error('api_token')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            @if (! $fromDatabase['api_token'])<div class="form-text">Currently from <code>.env</code>.</div>@endif
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="region" class="form-label">Region</label>
                            <select name="region" id="region" class="form-select @error('region') is-invalid @enderror">
                                @foreach ($regions as $code => $label)
                                    <option value="{{ $code }}" {{ old('region', $region) === $code ? 'selected' : '' }}>{{ $label }} ({{ $code }})</option>
                                @endforeach
                            </select>
                            @error('region')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            @if (! $fromDatabase['region'])<div class="form-text">Currently from <code>.env</code>.</div>@endif
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="ttl_seconds" class="form-label">Secret lifetime (seconds)</label>
                            <input type="number" name="ttl_seconds" id="ttl_seconds" class="form-control @error('ttl_seconds') is-invalid @enderror" value="{{ old('ttl_seconds', $ttlSeconds) }}" min="60" max="86400" required>
                            @error('ttl_seconds')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="form-text">Automatically extended to cover the maximum queue wait.@if (! $fromDatabase['ttl_seconds']) Currently from <code>.env</code>.@endif</div>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-gold">Save Settings</button>
                </form>
                <hr>
                <form method="POST" action="{{ route('admin.settings.test-onetime-secret') }}">
                    @csrf
                    <button type="submit" class="btn btn-outline-gold">Test OneTimeSecret Connection</button>
                    <span class="text-muted ms-2">Creates and immediately burns a throwaway secret.</span>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
