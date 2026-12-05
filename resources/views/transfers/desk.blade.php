@extends('layouts.app')
@section('page-title', 'Vendor Transfer Desk')
@include('telephony._styles')
@include('telephony._softphone')
@section('content')
<div class="tel-header">
    <div>
        <div class="tel-eyebrow">{{ $vendorName ?? 'Vendor' }} · {{ Auth::user()->name }}</div>
        <div class="text-muted small">Shared DID {{ $sharedDid ?: 'not set' }}</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <span class="tel-pill" id="softphone-pill"><span class="tel-dot"></span>Softphone…</span>
        <span class="tel-pill" id="call-pill" hidden><span class="tel-dot live"></span><span id="call-pill-text">Live call</span></span>
    </div>
</div>

@if (! $twilioLive)
    <div class="alert tel-demo-banner"><i class="bi bi-cone-striped"></i> <strong>Demo mode.</strong> No real calls are placed: the prospect "answers" instantly and agents accept from their Workstation. Switch to Twilio in Settings &gt; Telephony for real calls (M0 proof).</div>
@elseif (! $softphoneReady)
    <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i> The browser softphone is not set up yet (Twilio API Key missing). The Owner can fix this in Settings &gt; Telephony with <strong>Auto-configure Twilio</strong>. "Call my phone" still works.</div>
@endif
@if (! $secretsReady)
    <div class="alert alert-gold"><i class="bi bi-shield-exclamation"></i> OneTimeSecret is not configured, so the intake reaches the agent from the CRM instead of a one-time secret. The spec requires the secret for go-live (Settings &gt; OneTimeSecret).</div>
@endif
@unless ($canCreate)
    <div class="alert alert-gold"><i class="bi bi-eye"></i> Read-only: your user is not linked to a vendor company, so you can watch but not place calls.</div>
@endunless

<div class="row g-3">
    <div class="col-xl-5">
        {{-- 1. Intake (no call) / live call controls --}}
        <div class="card card-gold mb-3" id="intake-card">
            <div class="card-header"><h3 class="card-title tel-step-title"><span class="tel-step-num">1</span> Prospect intake</h3></div>
            <div class="card-body">
                <form id="intake-form" autocomplete="off">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="client_name">Client name</label>
                            <input class="form-control" id="client_name" name="client_name" required maxlength="120" @disabled(! $canCreate)>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="callback_number">Call-back number</label>
                            <input class="form-control" id="callback_number" name="callback_number" type="tel" required placeholder="(214) 555-0182" @disabled(! $canCreate)>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="state">US state</label>
                            <select class="form-select" id="state" name="state" required @disabled(! $canCreate)>
                                <option value="">— Select —</option>
                                @foreach ($states as $code => $name)
                                    <option value="{{ $code }}">{{ $name }} ({{ $code }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="coverage_amount">Requested coverage ($)</label>
                            <input class="form-control" id="coverage_amount" name="coverage_amount" type="number" min="0" step="500" placeholder="10000" @disabled(! $canCreate)>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="lead_source">Lead source / campaign</label>
                            <input class="form-control" id="lead_source" name="lead_source" maxlength="120" @disabled(! $canCreate)>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="vendor_reference">Vendor reference</label>
                            <input class="form-control" id="vendor_reference" name="vendor_reference" maxlength="120" @disabled(! $canCreate)>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="notes">Notes <span class="text-muted small">(business needs only)</span></label>
                            <textarea class="form-control" id="notes" name="notes" rows="2" maxlength="1000" @disabled(! $canCreate)></textarea>
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="consent_given" name="consent_given" value="1" @disabled(! $canCreate)>
                                <label class="form-check-label" for="consent_given">Prospect consented to be transferred to a licensed agent</label>
                            </div>
                            <div class="form-text">No full SSN or bank details are collected. The intake reaches the agent through a one-time secret.</div>
                        </div>
                    </div>
                    @if ($leads->isNotEmpty())
                        <div class="mt-3">
                            <label class="form-label" for="existing_lead">…or call back a recent lead</label>
                            <select class="form-select" id="existing_lead" @disabled(! $canCreate)>
                                <option value="">— New prospect (form above) —</option>
                                @foreach ($leads as $lead)
                                    <option value="{{ $lead->id }}" data-state="{{ $lead->state }}">{{ $lead->client_name }} · {{ $lead->state }} · {{ \App\Services\Telephony\PhoneNumber::display($lead->callback_number) }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    @if ($canCreate)
                        <div class="d-flex flex-wrap gap-2 mt-3">
                            <button type="submit" class="btn btn-gold" data-mode="browser" @disabled($twilioLive && ! $softphoneReady)><i class="bi bi-headset"></i> Call from browser</button>
                            @if ($twilioLive)
                                <button type="submit" class="btn btn-outline-gold" data-mode="phone" @disabled(! $userPhone) title="{{ $userPhone ? 'Twilio calls '.$userPhone.' first, then the prospect' : 'Add your phone number to your profile' }}"><i class="bi bi-phone"></i> Call via my phone</button>
                                <button type="submit" class="btn btn-outline-secondary" data-mode="dialer"><i class="bi bi-diagram-3"></i> Use my dialer</button>
                            @endif
                        </div>
                    @endif
                </form>
            </div>
        </div>

        <div class="card card-gold mb-3" id="call-card" hidden>
            <div class="card-header d-flex justify-content-between align-items-center">
                <h3 class="card-title tel-step-title"><span class="tel-step-num">1</span> Live call</h3>
                <span class="tel-live-head"><span class="tel-wave" id="call-wave" aria-hidden="true"><span></span><span></span><span></span><span></span></span><span class="tel-timer tel-big-timer" id="call-timer">00:00</span></span>
            </div>
            <div class="card-body">
                <div class="tel-call-hero">
                    <span class="tel-avatar tel-avatar-lg" id="call-initials">—</span>
                    <div class="min-w-0">
                        <div class="fs-4 fw-bold" id="call-client">—</div>
                        <div class="text-muted"><i class="bi bi-telephone"></i> <span id="call-phone">—</span></div>
                    </div>
                </div>
                <dl class="tel-kv mb-3">
                    <div><dt>State</dt><dd id="call-state">—</dd></div>
                    <div><dt>Coverage</dt><dd id="call-coverage">—</dd></div>
                    <div><dt>Status</dt><dd id="call-status">—</dd></div>
                </dl>
                <div class="tel-chips mb-3" id="call-chips"></div>
                <div class="alert alert-gold" id="dialer-help" hidden></div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-secondary" id="btn-mute" hidden><i class="bi bi-mic-mute"></i> Mute</button>
                    <button type="button" class="btn btn-outline-secondary" id="btn-hold"><i class="bi bi-pause-circle"></i> Hold caller</button>
                    <button type="button" class="btn btn-danger ms-auto" id="btn-end"><i class="bi bi-telephone-x"></i> End call</button>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-7">
        {{-- 2. Eligible agents --}}
        <div class="card card-gold mb-3">
            <div class="card-header d-flex justify-content-between align-items-baseline flex-wrap gap-2">
                <h3 class="card-title tel-step-title"><span class="tel-step-num">2</span> <span id="agents-title">Choose an agent</span></h3>
                <span class="small text-muted"><span class="tel-dot live d-inline-block me-1"></span>Live</span>
            </div>
            <div class="card-body" id="agents-list">
                <div class="tel-empty"><i class="bi bi-geo-alt"></i>Select the client's state to see licensed agents.</div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-xl-5">
        {{-- 3. Script --}}
        <div class="card card-gold mb-3">
            <div class="card-header"><h3 class="card-title tel-step-title"><span class="tel-step-num">3</span> Warm-transfer script</h3></div>
            <div class="card-body">
                <div class="tel-script mb-3" id="script-text">The owner-approved introduction appears here once an agent is selected.</div>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="script-ack" disabled>
                    <label class="form-check-label" for="script-ack">I completed the approved introduction</label>
                </div>
                <div class="small text-muted">Do not say coverage is approved or quote a price that was not determined.</div>
            </div>
        </div>
    </div>
    <div class="col-xl-7">
        {{-- 4. Transfer status --}}
        <div class="card card-gold mb-3">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h3 class="card-title tel-step-title"><span class="tel-step-num">4</span> Transfer status</h3>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-danger" id="btn-cancel" hidden><i class="bi bi-arrow-repeat"></i> Cancel / redirect</button>
                    <button type="button" class="btn btn-sm btn-gold" id="btn-leave" hidden><i class="bi bi-box-arrow-right"></i> Leave call</button>
                </div>
            </div>
            <div class="card-body">
                <ol class="tel-steps mb-3" id="steps"></ol>
                <div class="alert alert-gold mb-2" id="transfer-message">No transfer yet.</div>
                <div class="form-check mb-2" id="recall-wrap" hidden>
                    <input class="form-check-input" type="checkbox" id="recall-vendor" checked>
                    <label class="form-check-label" for="recall-vendor">Call me back in for the warm introduction when the agent picks up</label>
                </div>
                <ul class="list-unstyled tel-log mb-0" id="event-log"></ul>
            </div>
        </div>
    </div>
</div>

<div class="card card-gold">
    <div class="card-header"><h3 class="card-title"><i class="bi bi-clock-history"></i> My recent transfers</h3></div>
    <div class="card-body p-0 table-responsive">
        <table class="table table-hover mb-0 tel-table">
            <thead><tr><th>Time</th><th>Prospect</th><th>State</th><th>Agent</th><th>Type</th><th>Outcome</th></tr></thead>
            <tbody id="recent-body"><tr><td colspan="6" class="text-center text-muted py-3">No transfers yet.</td></tr></tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const api = window.GSApi;
    const urls = {
        state: @json(route('transfers.desk.state')),
        lead: @json(route('transfers.leads.store')),
        start: @json(route('transfers.calls.start')),
        transfer: @json(route('transfers.store')),
        call: @json(url('/transfers/calls')),
        transfers: @json(url('/transfers')),
        token: @json(route('telephony.token')),
    };
    const canCreate = @json($canCreate);
    const live = @json($twilioLive);
    let state = null;
    let busy = false;
    let pendingMode = 'browser';
    let selectedState = '';
    const $ = (id) => document.getElementById(id);

    window.GSPhone.init({
        live: live,
        tokenUrl: urls.token,
        onStatus: (s, message) => api.softphonePill($('softphone-pill'), s, message),
    });

    // ---- Intake & start call ---------------------------------------------
    document.querySelectorAll('#intake-form [type=submit]').forEach((button) => {
        button.addEventListener('click', () => { pendingMode = button.dataset.mode; });
    });

    $('state')?.addEventListener('change', (event) => { selectedState = event.target.value; refresh(); });
    $('existing_lead')?.addEventListener('change', (event) => {
        const option = event.target.selectedOptions[0];
        selectedState = option && option.dataset.state ? option.dataset.state : ($('state').value || '');
        ['client_name', 'callback_number', 'state'].forEach((id) => { $(id).required = !event.target.value; });
        refresh();
    });

    $('intake-form')?.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (busy) { return; }
        busy = true;

        try {
            let leadId = $('existing_lead') ? $('existing_lead').value : '';

            if (!leadId) {
                const form = new FormData($('intake-form'));
                const body = Object.fromEntries(form.entries());
                body.consent_given = $('consent_given').checked;
                const created = await api.post(urls.lead, body);
                leadId = created.lead.id;
            }

            await api.post(urls.start, { lead_id: leadId, mode: pendingMode });
            $('intake-form').reset();
            api.toast(pendingMode === 'dialer' ? 'Transfer code ready — use your dialer' : 'Dialling…');
            await refresh();
        } catch (error) {
            api.fail(error);
        } finally {
            busy = false;
        }
    });

    // ---- Call controls --------------------------------------------------
    $('btn-end').addEventListener('click', async () => {
        if (!state || !state.call) { return; }
        const confirm = await Swal.fire({ title: 'End the call?', text: 'The prospect will be disconnected.', icon: 'warning', showCancelButton: true, confirmButtonColor: '#dc2626', confirmButtonText: 'End call' });
        if (!confirm.isConfirmed) { return; }
        await act(() => api.post(urls.call + '/' + state.call.id + '/end'), 'Call ended');
        window.GSPhone.hangup();
    });

    $('btn-hold').addEventListener('click', () => {
        if (!state || !state.call) { return; }
        act(() => api.post(urls.call + '/' + state.call.id + '/hold', { hold: !state.call.on_hold }));
    });

    $('btn-mute').addEventListener('click', () => {
        const muted = window.GSPhone.toggleMute();
        $('btn-mute').innerHTML = muted ? '<i class="bi bi-mic"></i> Unmute' : '<i class="bi bi-mic-mute"></i> Mute';
    });

    $('script-ack').addEventListener('change', (event) => {
        const transfer = state && state.call && state.call.transfer;
        if (event.target.checked && transfer && transfer.open) {
            api.post(urls.transfers + '/' + transfer.id + '/acknowledge').catch(api.fail);
        }
    });

    $('btn-cancel').addEventListener('click', () => {
        const transfer = state && state.call && state.call.transfer;
        if (transfer) {
            act(() => api.post(urls.transfers + '/' + transfer.id + '/cancel'), 'Transfer cancelled — choose another agent');
        }
    });

    $('btn-leave').addEventListener('click', async () => {
        const call = state && state.call;
        if (!call) { return; }
        await act(() => api.post(urls.call + '/' + call.id + '/leave', {
            acknowledged: $('script-ack').checked,
            recall: $('recall-vendor').checked,
        }), 'You left the call — the client stays connected');
        window.GSPhone.hangup();
    });

    $('agents-list').addEventListener('click', (event) => {
        const button = event.target.closest('[data-agent]');
        if (!button || !state || !state.call) { return; }
        const requestId = (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : String(Date.now()) + Math.random();
        act(() => api.post(urls.transfer, {
            live_call_id: state.call.id,
            agent_id: Number(button.dataset.agent),
            action: button.dataset.action,
            request_id: requestId,
        }), button.dataset.action === 'queue' ? 'Added to the agent\'s queue' : 'Ringing the agent…');
    });

    async function act(fn, success) {
        if (busy) { return; }
        busy = true;
        try {
            await fn();
            if (success) { api.toast(success); }
            await refresh();
        } catch (error) {
            api.fail(error);
        } finally {
            busy = false;
        }
    }

    // ---- Rendering --------------------------------------------------------
    function renderCall(call) {
        const active = call && !call.ended;
        $('intake-card').hidden = !!active;
        $('call-card').hidden = !active;
        $('call-pill').hidden = !active;

        if (!active) {
            return;
        }

        const statusText = {
            dialing_vendor: live && call.mode === 'phone' ? 'Calling your phone…' : 'Connecting you…',
            dialing_prospect: 'Ringing the prospect…',
            awaiting_dialer: 'Waiting for your dialer',
            live: call.on_hold ? 'Caller on hold' : 'Connected',
        }[call.status] || call.status;

        $('call-initials').textContent = (call.lead.client_name || '?').split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase();
        $('call-client').textContent = call.lead.client_name || '—';
        $('call-phone').textContent = call.lead.phone || '';
        $('call-state').textContent = call.lead.state || '—';
        $('call-coverage').textContent = call.lead.coverage || '—';
        $('call-status').textContent = statusText;
        $('call-pill-text').textContent = statusText;
        $('call-chips').innerHTML = [
            chip(call.vendor_connected ? 'You · on the line' : 'You · not on the line', call.vendor_connected),
            chip(call.prospect_connected ? (call.on_hold ? 'Client · on hold' : 'Client · connected') : 'Client · not connected', call.prospect_connected && !call.on_hold, call.on_hold),
        ].join('');
        $('call-wave').classList.toggle('is-paused', !(call.status === 'live' && call.prospect_connected && !call.on_hold));
        $('btn-hold').disabled = !call.prospect_connected;
        $('btn-hold').innerHTML = call.on_hold ? '<i class="bi bi-play-circle"></i> Resume caller' : '<i class="bi bi-pause-circle"></i> Hold caller';
        $('btn-mute').hidden = !(live && call.mode === 'browser' && window.GSPhone.hasCall());

        const help = $('dialer-help');
        help.hidden = !call.transfer_code;
        if (call.transfer_code) {
            help.innerHTML = '<i class="bi bi-diagram-3"></i> From your dialer, transfer the prospect to <strong>' + api.esc(@json($sharedDid)) + '</strong> and key in code <strong class="fs-5">' + api.esc(call.transfer_code) + '</strong>.';
        }
    }

    function chip(text, ok, warn) {
        const css = ok ? 'badge-status-active' : (warn ? 'badge-status-warning' : 'badge-status-muted');
        return '<span class="badge badge-status ' + css + '">' + api.esc(text) + '</span>';
    }

    function renderAgents(agents, stateCode, call) {
        const list = $('agents-list');
        $('agents-title').textContent = stateCode ? 'Choose an agent licensed in ' + stateCode : 'Choose an agent';

        if (!stateCode) {
            list.innerHTML = '<div class="tel-empty"><i class="bi bi-geo-alt"></i>Select the client\'s state to see licensed agents.</div>';
            return;
        }

        if (!agents.length) {
            list.innerHTML = '<div class="tel-empty"><i class="bi bi-person-x"></i>No agent is licensed for ' + api.esc(stateCode) + '. The Owner assigns licensed states under Agents.</div>';
            return;
        }

        const callReady = call && !call.ended && call.status === 'live' && call.prospect_connected;
        const transferOpen = call && call.transfer && call.transfer.open;

        list.innerHTML = agents.map((agent) => {
            let button;
            const css = agent.can_transfer_now ? 'is-available' : (agent.can_queue ? 'is-busy' : 'is-off');
            const disabled = !canCreate || !callReady || transferOpen ? ' disabled' : '';

            if (agent.can_transfer_now) {
                button = '<button class="btn btn-gold" data-agent="' + agent.id + '" data-action="transfer_now"' + disabled + '><i class="bi bi-telephone-forward"></i> Transfer now</button>';
            } else if (agent.can_queue) {
                button = '<button class="btn btn-outline-gold" data-agent="' + agent.id + '" data-action="queue"' + disabled + '><i class="bi bi-hourglass-split"></i> Add to queue</button>';
            } else {
                button = '<button class="btn btn-light border" disabled>Unavailable</button>';
            }

            let sub = (agent.team ? '<span>' + api.esc(agent.team) + '</span>' : '')
                + (agent.states || []).map((code) => '<span class="tel-state-chip">' + api.esc(code) + '</span>').join('');
            if (agent.state === 'on_call' || agent.state === 'ringing' || agent.state === 'reserved') {
                sub = '<span><i class="bi bi-telephone"></i> On a call ' + api.clock(agent.line_since) + '</span><span>· queue ' + agent.waiting + '/' + agent.capacity + '</span>'
                    + (agent.oldest_wait_seconds !== null ? '<span>· longest wait ' + api.clock(new Date(Date.now() - agent.oldest_wait_seconds * 1000)) + '</span>' : '');
            }

            return '<div class="tel-agent ' + css + '">'
                + '<span class="tel-avatar" data-presence="' + api.esc(agent.state) + '">' + api.esc(agent.initials) + '</span>'
                + '<div class="tel-agent-main"><div class="tel-agent-name">' + api.esc(agent.name) + '</div><div class="tel-agent-meta">' + sub + '</div></div>'
                + '<span class="badge badge-status ' + agent.badge + '">' + api.esc(agent.label) + '</span>'
                + button + '</div>';
        }).join('');
    }

    function renderTransfer(call, script) {
        const transfer = call && call.transfer;
        $('script-text').textContent = script || 'The owner-approved introduction appears here once an agent is selected.';
        const steps = transfer ? transfer.steps : ['Reserved', 'Agent ringing', 'Agent joined', 'Warm intro', 'Vendor exits'].map((label) => ({ label: label, state: '' }));
        $('steps').classList.toggle('is-idle', !transfer);
        $('steps').innerHTML = steps.map((s) => '<li class="' + s.state + '">' + api.esc(s.label) + '</li>').join('');

        const message = $('transfer-message');
        const callActive = call && !call.ended;
        let text = 'No transfer yet. Pick an eligible agent once the client is on the line.';
        let css = 'alert-gold';

        if (call && call.ended) {
            text = 'Call ended' + (call.failure_reason ? ': ' + call.failure_reason : '.');
            css = 'alert-secondary';
        } else if (transfer) {
            switch (transfer.status) {
                case 'queued':
                    text = 'Queued for ' + transfer.agent + ' — position #' + (transfer.queue_position || '?') + ', waiting ' + api.clock(transfer.waiting_since) + '. The client ' + (call.on_hold ? 'hears the hold announcement.' : 'is still with you — you may hold and leave.');
                    break;
                case 'reserved':
                case 'ringing':
                    text = transfer.agent + ' is ringing… stay on the line for the warm introduction.';
                    break;
                case 'joined':
                    text = transfer.agent + ' joined. Introduce the client with the script, tick the box, then Leave call.';
                    css = 'alert-success';
                    break;
                case 'vendor_left':
                case 'completed':
                    text = 'Transferred to ' + transfer.agent + '. The client and agent are connected.';
                    css = 'alert-success';
                    break;
                default:
                    text = transfer.label + (transfer.failure_reason ? ': ' + transfer.failure_reason : '') + (callActive ? ' The client is still with you — choose another agent.' : '');
                    css = 'alert-danger';
            }
        }

        message.className = 'alert mb-2 ' + css;
        message.textContent = text;

        const open = transfer && transfer.open;
        const ack = $('script-ack');
        ack.disabled = !(open && transfer.connected && call.vendor_connected);
        if (!open) { ack.checked = false; }
        if (transfer && transfer.script_acknowledged) { ack.checked = true; }

        $('btn-cancel').hidden = !(open && !transfer.connected && canCreate);
        const leave = $('btn-leave');
        leave.hidden = !(open && call.vendor_connected && canCreate);
        leave.innerHTML = transfer && transfer.connected ? '<i class="bi bi-box-arrow-right"></i> Leave call' : '<i class="bi bi-pause-circle"></i> Hold caller &amp; leave';
        leave.disabled = transfer && transfer.connected && !ack.checked;
        $('recall-wrap').hidden = !(open && !transfer.connected && call.vendor_connected && call.mode !== 'dialer');

        $('event-log').innerHTML = (call ? call.events : []).map((e) => '<li><span class="text-muted">' + new Date(e.at).toLocaleTimeString() + '</span> · ' + api.esc(e.detail || e.event) + '</li>').join('');
    }

    function renderRecent(rows) {
        $('recent-body').innerHTML = rows.length ? rows.map((r) => '<tr>'
            + '<td>' + api.esc(r.time) + '</td><td>' + api.esc(r.client) + '</td><td>' + api.esc(r.state) + '</td><td>' + api.esc(r.agent) + '</td><td>' + api.esc(r.type) + '</td>'
            + '<td><span class="badge badge-status ' + r.badge + '" title="' + api.esc(r.reason || '') + '">' + api.esc(r.status) + '</span></td></tr>').join('')
            : '<tr><td colspan="6" class="text-center text-muted py-3">No transfers yet.</td></tr>';
    }

    function tick() {
        const call = state && state.call;
        if (call && !call.ended) {
            $('call-timer').textContent = api.clock(call.connected_at || call.started_at);
        }
    }

    async function refresh() {
        try {
            const query = selectedState ? '?state=' + encodeURIComponent(selectedState) : '';
            state = await api.get(urls.state + query);
            renderCall(state.call);
            renderAgents(state.agents, state.state, state.call);
            renderTransfer(state.call, state.script);
            renderRecent(state.recent);
            tick();
        } catch (error) {
            // Network blip: the next poll retries.
        }
    }

    refresh();
    setInterval(refresh, 2000);
    setInterval(tick, 1000);
})();
</script>
@endpush
