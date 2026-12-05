@extends('layouts.app')
@section('page-title', 'Closer Workstation')
@include('telephony._styles')
@include('telephony._softphone')
@section('content')
@if (! $agent)
    <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i> Your user has no agent profile yet. Ask the Owner to add you under <strong>Agents</strong> (with your licensed states).</div>
@else
<div class="tel-header">
    <div>
        <div class="tel-eyebrow">Closer · Licensed in {{ $agent->licenses()->pluck('state')->unique()->sort()->implode(', ') ?: 'no states yet' }}</div>
        <div class="fs-4 fw-bold">{{ Auth::user()->name }}</div>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="tel-pill" id="softphone-pill"><span class="tel-dot"></span>Softphone…</span>
        <span class="badge badge-status badge-status-muted fs-6" id="presence-badge">…</span>
        <div class="btn-group" role="group" aria-label="My status">
            <button type="button" class="btn btn-outline-success" data-status="Available"><i class="bi bi-check-circle"></i> Available</button>
            <button type="button" class="btn btn-outline-warning" data-status="Break"><i class="bi bi-cup-hot"></i> Break</button>
            <button type="button" class="btn btn-outline-secondary" data-status="Offline"><i class="bi bi-power"></i> Offline</button>
        </div>
    </div>
</div>

@if (! $twilioLive)
    <div class="alert tel-demo-banner"><i class="bi bi-cone-striped"></i> <strong>Demo mode.</strong> Transfers "ring" here with Accept / Decline buttons; no real audio. Switch to Twilio in Settings for real calls.</div>
@elseif ($agent->endpoint === 'browser' && ! $softphoneReady)
    <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i> The browser softphone is not set up yet (Twilio API Key missing) — you will show as Offline. The Owner fixes this in Settings &gt; Telephony.</div>
@elseif ($agent->endpoint === 'phone')
    <div class="alert alert-gold"><i class="bi bi-phone"></i> Transfers ring your phone ({{ \App\Services\Telephony\PhoneNumber::display(Auth::user()->phone) ?: 'no number on file' }}). Keep this page open so you stay Online.</div>
@endif

<div class="row g-3">
    <div class="col-xl-7">
        <div class="card card-gold mb-3" id="current-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h3 class="card-title"><i class="bi bi-telephone-inbound"></i> <span id="current-title">Current call</span></h3>
                <span class="tel-live-head" id="current-live" hidden><span class="tel-wave" id="current-wave" aria-hidden="true"><span></span><span></span><span></span><span></span></span><span class="tel-timer tel-big-timer" id="current-timer"></span></span>
            </div>
            <div class="card-body" id="current-body">
                <div class="tel-empty"><i class="bi bi-headset"></i>No call right now. When a vendor transfers a client to you, the screen-pop appears here.</div>
            </div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="card mb-3" id="queue-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h3 class="card-title"><i class="bi bi-bell"></i> Next call queued</h3>
                <span class="badge badge-status badge-status-muted" id="queue-count">0 waiting</span>
            </div>
            <div class="card-body" id="queue-body">
                <div class="tel-empty"><i class="bi bi-inbox"></i>Nobody is waiting for you.</div>
            </div>
        </div>
    </div>
</div>

<div class="card card-gold">
    <div class="card-header"><h3 class="card-title"><i class="bi bi-clock-history"></i> Today's calls</h3></div>
    <div class="card-body p-0 table-responsive">
        <table class="table table-hover mb-0 tel-table">
            <thead><tr><th>Time</th><th>Client</th><th>State</th><th>Vendor</th><th>Type</th><th>Duration</th><th>Outcome</th></tr></thead>
            <tbody id="today-body"><tr><td colspan="7" class="text-center text-muted py-3">No calls today yet.</td></tr></tbody>
        </table>
    </div>
</div>

{{-- Incoming call pop-up --}}
<div class="modal fade" id="incoming-modal" data-bs-backdrop="static" tabindex="-1" aria-labelledby="incoming-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content tel-incoming">
            <div class="tel-incoming-head">
                <div class="tel-ring-icon"><i class="bi bi-telephone-inbound-fill"></i></div>
                <div class="tel-eyebrow mb-1" id="incoming-title">Incoming transfer</div>
                <div class="tel-incoming-name" id="incoming-name">—</div>
                <div class="tel-incoming-sub" id="incoming-sub"></div>
                <div class="tel-countdown" id="incoming-countdown"></div>
            </div>
            <div class="modal-body" id="incoming-body"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-danger" id="btn-decline"><i class="bi bi-telephone-x"></i> Decline</button>
                <button type="button" class="btn btn-accept" id="btn-accept"><i class="bi bi-telephone-fill"></i> Accept</button>
            </div>
        </div>
    </div>
</div>
@endif
@endsection

@if ($agent)
@push('scripts')
<script>
(function () {
    const api = window.GSApi;
    const urls = {
        state: @json(route('transfers.workstation.state')),
        status: @json(route('transfers.workstation.status')),
        heartbeat: @json(route('transfers.workstation.heartbeat')),
        base: @json(url('/transfers/workstation')),
        token: @json(route('telephony.token')),
    };
    const live = @json($twilioLive);
    const endpoint = @json($agent->endpoint);
    const ringTimeout = @json($ringTimeout);
    const modal = new bootstrap.Modal(document.getElementById('incoming-modal'));
    const $ = (id) => document.getElementById(id);
    let state = null;
    let sdkRinging = false;
    let modalFor = null;
    let ringStarted = Date.now();
    let softphone = live ? 'connecting' : 'demo';

    window.GSPhone.init({
        live: live && endpoint === 'browser',
        tokenUrl: urls.token,
        onStatus: (s, message) => {
            softphone = s;
            api.softphonePill($('softphone-pill'), live && endpoint === 'phone' ? 'ready' : s, message);
            heartbeat();
        },
        onIncoming: () => { sdkRinging = true; refresh(); },
        onCallEnd: () => { sdkRinging = false; refresh(); },
    });

    if (live && endpoint === 'phone') {
        api.softphonePill($('softphone-pill'), 'ready', 'Rings your phone');
    }

    function deviceRegistered() {
        if (!live || endpoint === 'phone') { return true; }
        return window.GSPhone.registered();
    }

    async function heartbeat() {
        try { await api.post(urls.heartbeat, { device_registered: deviceRegistered() }); } catch (error) { /* retried */ }
    }

    document.querySelectorAll('[data-status]').forEach((button) => {
        button.addEventListener('click', async () => {
            try {
                await api.post(urls.status, { status: button.dataset.status });
                api.toast('Status: ' + button.dataset.status);
                refresh();
            } catch (error) { api.fail(error); }
        });
    });

    $('btn-accept').addEventListener('click', async () => {
        const current = state && state.current;
        if (!current) { return; }
        if (live) {
            window.GSPhone.accept();
        } else {
            try { await api.post(urls.base + '/' + current.transfer.id + '/demo/answer'); } catch (error) { api.fail(error); }
        }
        modal.hide();
        modalFor = null;
        refresh();
    });

    $('btn-decline').addEventListener('click', async () => {
        const current = state && state.current;
        if (!current) { return; }
        if (live) {
            window.GSPhone.reject();
        } else {
            try { await api.post(urls.base + '/' + current.transfer.id + '/demo/decline'); } catch (error) { api.fail(error); }
        }
        modal.hide();
        modalFor = null;
        refresh();
    });

    $('current-body').addEventListener('click', async (event) => {
        const action = event.target.closest('[data-action]');
        const current = state && state.current;
        if (!action || !current) { return; }

        if (action.dataset.action === 'mute') {
            const muted = window.GSPhone.toggleMute();
            action.innerHTML = muted ? '<i class="bi bi-mic"></i> Unmute' : '<i class="bi bi-mic-mute"></i> Mute';
        }

        if (action.dataset.action === 'hangup') {
            const confirm = await Swal.fire({ title: 'Hang up?', text: 'This ends the call with the client.', icon: 'warning', showCancelButton: true, confirmButtonColor: '#dc2626', confirmButtonText: 'Hang up' });
            if (!confirm.isConfirmed) { return; }
            window.GSPhone.hangup();
            try { await api.post(urls.base + '/' + current.transfer.id + '/hangup'); } catch (error) { api.fail(error); }
            refresh();
        }
    });

    function intakeBlock(item, big, withName = true) {
        if (item.handoff_error) {
            return '<div class="alert alert-danger mb-0"><i class="bi bi-shield-x"></i> ' + api.esc(item.handoff_error) + '</div>';
        }

        const source = item.handoff_source === 'secret'
            ? '<span class="badge badge-status badge-status-active"><i class="bi bi-shield-lock"></i> Secure one-time handoff</span>'
            : '<span class="badge badge-status badge-status-info">Demo: intake from CRM (OneTimeSecret off)</span>';

        const head = withName
            ? '<div class="tel-call-hero">'
                + '<span class="tel-avatar ' + (big ? 'tel-avatar-lg' : '') + '">' + api.esc(initials(item.client_name)) + '</span>'
                + '<div class="min-w-0"><div class="' + (big ? 'fs-4' : 'fs-5') + ' fw-bold">' + api.esc(item.client_name) + '</div><div class="text-muted"><i class="bi bi-telephone"></i> ' + api.esc(item.phone) + ' · <span class="tel-state-chip">' + api.esc(item.state) + '</span></div>'
                + '<div class="mt-1">' + source + '</div></div></div>'
            : '<div class="mb-3 text-center">' + source + '</div>';

        return head
            + '<dl class="tel-kv mb-3">'
            + '<div><dt>Requested coverage</dt><dd>' + api.esc(item.coverage || '—') + '</dd></div>'
            + '<div><dt>Source vendor</dt><dd>' + api.esc(item.vendor || '—') + '</dd></div>'
            + '<div><dt>Lead source</dt><dd>' + api.esc(item.lead_source || '—') + '</dd></div>'
            + '<div><dt>Vendor ref</dt><dd>' + api.esc(item.vendor_reference || '—') + '</dd></div>'
            + '</dl>'
            + (item.notes ? '<div class="mb-3"><div class="small text-muted fw-semibold">Vendor notes</div>' + api.esc(item.notes) + '</div>' : '');
    }

    function initials(name) {
        return (name || '?').split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase();
    }

    function renderCurrent(current) {
        const body = $('current-body');
        const card = $('current-card');

        if (!current) {
            card.classList.remove('tel-ringing');
            $('current-title').textContent = 'Current call';
            $('current-live').hidden = true;
            body.innerHTML = '<div class="tel-empty"><i class="bi bi-headset"></i>No call right now. When a vendor transfers a client to you, the screen-pop appears here.</div>';
            return;
        }

        const t = current.transfer;
        const connected = t.connected;
        card.classList.toggle('tel-ringing', !connected);
        $('current-live').hidden = !connected;
        $('current-wave').classList.toggle('is-paused', !!current.prospect_on_hold);
        $('current-title').textContent = connected ? 'On call' : (t.type === 'queued' ? 'Next queued call ringing' : 'Incoming transfer');

        const chips = '<div class="tel-chips mb-3">'
            + '<span class="badge badge-status ' + (connected ? 'badge-status-active' : 'badge-status-warning') + '">You · ' + (connected ? 'connected' : 'ringing') + '</span>'
            + '<span class="badge badge-status ' + (current.prospect_on_hold ? 'badge-status-warning' : 'badge-status-active') + '">Client · ' + (current.prospect_on_hold ? 'on hold' : 'connected') + '</span>'
            + '<span class="badge badge-status ' + (current.vendor_on_line ? 'badge-status-info' : 'badge-status-muted') + '">' + api.esc(current.vendor_user || 'Vendor') + ' · ' + (current.vendor_on_line ? 'on the line' : 'left') + '</span>'
            + '</div>';

        let controls = '<div class="d-flex flex-wrap gap-2">';
        if (connected && live && endpoint === 'browser') {
            controls += '<button type="button" class="btn btn-outline-secondary" data-action="mute"><i class="bi bi-mic-mute"></i> Mute</button>';
        }
        controls += '<button type="button" class="btn btn-outline-secondary" disabled title="Arrives with the policy module (M2)"><i class="bi bi-calendar-plus"></i> Schedule callback</button>'
            + '<button type="button" class="btn btn-outline-gold" disabled title="Arrives with the policy module (M2)"><i class="bi bi-file-earmark-check"></i> Record policy</button>';
        if (connected) {
            controls += '<button type="button" class="btn btn-danger ms-auto" data-action="hangup"><i class="bi bi-telephone-x"></i> Hang up</button>';
        } else if (endpoint === 'phone' && live) {
            controls += '<span class="ms-auto text-muted align-self-center"><i class="bi bi-phone-vibrate"></i> Your phone is ringing</span>';
        }
        controls += '</div>';

        body.innerHTML = intakeBlock(current, true) + chips + controls;
    }

    function renderQueue(queue) {
        const card = $('queue-card');
        card.classList.toggle('tel-next', queue.length > 0);
        $('queue-count').className = 'badge badge-status ' + (queue.length ? 'badge-status-warning' : 'badge-status-muted');
        $('queue-count').textContent = queue.length + ' waiting' + (state && state.presence ? ' · capacity ' + state.presence.capacity : '');

        if (!queue.length) {
            $('queue-body').innerHTML = '<div class="tel-empty"><i class="bi bi-inbox"></i>Nobody is waiting for you.</div>';
            return;
        }

        $('queue-body').innerHTML = queue.map((item, index) => {
            const head = '<div class="d-flex justify-content-between gap-2"><span class="fw-bold">#' + item.position + ' · ' + api.esc(item.client_name || 'Secure handoff') + '</span>'
                + '<span class="tel-timer ' + (index === 0 ? 'text-warning' : 'text-muted') + '" data-since="' + api.esc(item.waiting_since) + '">' + api.clock(item.waiting_since) + '</span></div>';

            if (item.handoff_error) {
                return '<div class="tel-next-item"><div class="text-danger small">' + api.esc(item.handoff_error) + '</div></div>';
            }

            return '<div class="tel-next-item' + (index === 0 ? '' : ' compact') + '">' + head
                + '<div class="text-secondary">' + api.esc(item.state) + ' · ' + api.esc(item.coverage || '—') + ' requested · from ' + api.esc(item.vendor || '—') + '</div>'
                + (index === 0 ? '<div class="small text-muted mt-1">Caller is held on a live line and rings you as soon as this call ends.</div>' : '')
                + '</div>';
        }).join('');
    }

    function renderPresence(presence) {
        const badge = $('presence-badge');
        badge.className = 'badge badge-status fs-6 ' + presence.badge;
        badge.textContent = presence.label + (presence.state === 'offline' && presence.manual_status === 'Available' ? ' (softphone not connected)' : '');
        document.querySelectorAll('[data-status]').forEach((button) => {
            button.classList.toggle('active', button.dataset.status === presence.manual_status);
        });
    }

    function renderToday(rows) {
        $('today-body').innerHTML = rows.length ? rows.map((r) => '<tr><td>' + api.esc(r.time) + '</td><td>' + api.esc(r.client) + '</td><td>' + api.esc(r.state) + '</td><td>' + api.esc(r.vendor) + '</td><td>' + api.esc(r.type) + '</td>'
            + '<td>' + (r.duration ? api.clock(new Date(Date.now() - r.duration * 1000)) : '—') + '</td>'
            + '<td><span class="badge badge-status ' + r.badge + '">' + api.esc(r.status) + '</span></td></tr>').join('')
            : '<tr><td colspan="7" class="text-center text-muted py-3">No calls today yet.</td></tr>';
    }

    function syncModal(current) {
        const ringing = current && !current.transfer.connected && current.transfer.status === 'ringing';
        const showModal = ringing && (live ? (endpoint === 'browser' && sdkRinging) : true);

        if (showModal && modalFor !== current.transfer.id) {
            modalFor = current.transfer.id;
            $('incoming-title').textContent = current.transfer.type === 'queued' ? 'Your next queued caller' : 'Incoming transfer';
            $('incoming-name').textContent = current.client_name || 'Secure handoff';
            $('incoming-sub').textContent = [current.phone, current.state, current.vendor ? 'from ' + current.vendor : null].filter(Boolean).join(' · ');
            $('incoming-body').innerHTML = intakeBlock(current, false, false)
                + '<div class="small text-muted text-center"><i class="bi bi-stopwatch"></i> Rings for ' + ringTimeout + ' seconds.</div>';
            ringStarted = current.transfer.ringing_at ? new Date(current.transfer.ringing_at).getTime() : Date.now();
            modal.show();
        }

        if (!showModal && modalFor !== null) {
            modal.hide();
            modalFor = null;
        }
    }

    function tick() {
        const current = state && state.current;
        $('current-timer').textContent = current && current.transfer.connected ? api.clock(current.call_connected_at) : '';
        if (modalFor !== null) {
            const left = Math.max(0, 1 - (Date.now() - ringStarted) / (ringTimeout * 1000));
            $('incoming-countdown').style.transform = 'scaleX(' + left.toFixed(3) + ')';
        }
        document.querySelectorAll('[data-since]').forEach((el) => { el.textContent = api.clock(el.dataset.since); });
    }

    async function refresh() {
        try {
            state = await api.get(urls.state);
            renderPresence(state.presence);
            renderCurrent(state.current);
            renderQueue(state.queue);
            renderToday(state.today);
            syncModal(state.current);
            tick();
        } catch (error) {
            // retried on the next poll
        }
    }

    refresh();
    heartbeat();
    setInterval(refresh, 2000);
    setInterval(heartbeat, 15000);
    setInterval(tick, 1000);
})();
</script>
@endpush
@endif
