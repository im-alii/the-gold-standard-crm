@extends('layouts.app')
@section('page-title', 'Live Call Board')
@include('telephony._styles')
@include('telephony._softphone')
@section('content')
<div class="tel-header">
    <div class="tel-eyebrow">Owner live view · updates every 2 seconds</div>
    <span class="tel-pill"><span class="tel-dot {{ $twilioLive ? 'live' : 'warn' }}"></span>{{ $twilioLive ? 'Phone system: Twilio live' : 'Phone system: demo mode' }}</span>
</div>

<div class="row g-3 mb-3" id="stats">
    @foreach ([['live_calls', 'Live calls', 'bi-telephone', 'green'], ['available', 'Agents available', 'bi-person-check', 'blue'], ['waiting', 'Waiting in queues', 'bi-hourglass-split', 'amber'], ['longest', 'Longest wait', 'bi-stopwatch', 'amber'], ['transfers', 'Transfers today', 'bi-arrow-left-right', 'teal']] as [$key, $label, $icon, $accent])
        <div class="col-6 col-lg">
            <div class="stat-card" data-accent="{{ $accent }}">
                <div class="stat-main">
                    <div class="stat-label"><span class="stat-icon"><i class="bi {{ $icon }}"></i></span>{{ $label }}</div>
                    <div class="stat-value" id="stat-{{ $key }}">—</div>
                    <div class="stat-sub" id="stat-{{ $key }}-sub">&nbsp;</div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="card card-gold">
    <div class="card-header"><h3 class="card-title"><i class="bi bi-headset"></i> Agents</h3></div>
    <div class="card-body">
        <div class="row g-3" id="agents-grid"><div class="col-12 tel-empty"><i class="bi bi-people"></i>Loading…</div></div>
    </div>
</div>

<div class="row g-3">
    <div class="col-xl-7">
        <div class="card card-gold">
            <div class="card-header"><h3 class="card-title"><i class="bi bi-broadcast"></i> Live calls</h3></div>
            <div class="card-body p-0 table-responsive">
                <table class="table table-hover mb-0 tel-table">
                    <thead><tr><th>Client</th><th>State</th><th>Vendor</th><th>Agent</th><th>Stage</th><th>Time</th></tr></thead>
                    <tbody id="calls-body"><tr><td colspan="6" class="text-center text-muted py-3">No live calls.</td></tr></tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="card card-gold">
            <div class="card-header"><h3 class="card-title"><i class="bi bi-list-ol"></i> Waiting callers</h3></div>
            <div class="card-body p-0 table-responsive">
                <table class="table table-hover mb-0 tel-table">
                    <thead><tr><th>Client</th><th>Vendor</th><th>Agent</th><th>Waited</th></tr></thead>
                    <tbody id="queue-body"><tr><td colspan="4" class="text-center text-muted py-3">Nobody is waiting.</td></tr></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="card card-gold">
    <div class="card-header"><h3 class="card-title"><i class="bi bi-clock-history"></i> Recent transfers</h3></div>
    <div class="card-body p-0 table-responsive">
        <table class="table table-hover mb-0 tel-table">
            <thead><tr><th>Time</th><th>Client</th><th>State</th><th>Vendor</th><th>Agent</th><th>Type</th><th>Ring → answer</th><th>Outcome</th></tr></thead>
            <tbody id="recent-body"><tr><td colspan="8" class="text-center text-muted py-3">No transfers yet.</td></tr></tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const api = window.GSApi;
    const stateUrl = @json(route('telephony.live.state'));
    const agentUrl = @json(url('/telephony/live/agents'));
    const canManage = @json($canManage);
    const $ = (id) => document.getElementById(id);
    let data = null;

    $('agents-grid').addEventListener('click', async (event) => {
        const button = event.target.closest('[data-agent-action]');
        if (!button) { return; }
        const body = JSON.parse(button.dataset.agentAction);
        try {
            await api.post(agentUrl + '/' + button.dataset.agent, body);
            api.toast('Agent updated');
            refresh();
        } catch (error) { api.fail(error); }
    });

    $('agents-grid').addEventListener('change', async (event) => {
        const select = event.target.closest('[data-capacity]');
        if (!select) { return; }
        try {
            await api.post(agentUrl + '/' + select.dataset.capacity, { queue_capacity: Number(select.value) });
            api.toast('Queue capacity updated');
            refresh();
        } catch (error) { api.fail(error); }
    });

    function agentCard(a) {
        const holds = ['on_call', 'ringing', 'reserved'].includes(a.state);
        const line = holds
            ? '<i class="bi bi-telephone"></i><span class="text-truncate">' + api.esc(a.line_client || '—') + (a.line_state ? ' <span class="tel-state-chip">' + api.esc(a.line_state) + '</span>' : '') + '</span><span class="tel-timer ms-auto" data-since="' + api.esc(a.line_since) + '">' + api.clock(a.line_since) + '</span>'
            : '<i class="bi ' + (a.state === 'available' ? 'bi-hourglass' : 'bi-wifi-off') + '"></i>' + (a.state === 'available' ? 'Waiting for a transfer' : (a.online ? 'Softphone online' : 'Not connected'));
        let controls = '';

        if (canManage) {
            const options = [1, 2, 3, 4, 5].map((n) => '<option value="' + n + '"' + (n === a.capacity ? ' selected' : '') + '>' + n + '</option>').join('');
            controls = '<div class="tel-owner-controls">'
                + (a.manual_status !== 'Offline'
                    ? '<button class="btn btn-sm btn-outline-secondary" data-agent="' + a.id + '" data-agent-action=\'{"status":"Offline"}\'><i class="bi bi-power"></i> Force offline</button>'
                    : '<button class="btn btn-sm btn-outline-success" data-agent="' + a.id + '" data-agent-action=\'{"status":"Available"}\'><i class="bi bi-check-circle"></i> Set available</button>')
                + (a.queue_open
                    ? '<button class="btn btn-sm btn-outline-warning" data-agent="' + a.id + '" data-agent-action=\'{"queue_open":false}\'><i class="bi bi-pause-circle"></i> Pause queue</button>'
                    : '<button class="btn btn-sm btn-outline-success" data-agent="' + a.id + '" data-agent-action=\'{"queue_open":true}\'><i class="bi bi-play-circle"></i> Resume queue</button>')
                + '<label for="cap-' + a.id + '">Queue size</label><select class="form-select form-select-sm" id="cap-' + a.id + '" data-capacity="' + a.id + '">' + options + '</select>'
                + '</div>';
        }

        const states = (a.states || []).map((code) => '<span class="tel-state-chip">' + api.esc(code) + '</span>').join(' ') || '<span class="text-muted">No licensed states</span>';

        return '<div class="col-sm-6 col-lg-4 col-xxl-3"><div class="tel-agent-card state-' + api.esc(a.state) + (a.state === 'on_call' && a.queue_full ? ' queue-full' : '') + '">'
            + '<div class="d-flex align-items-center gap-2">'
            + '<span class="tel-avatar" data-presence="' + api.esc(a.state) + '">' + api.esc(a.initials) + '</span>'
            + '<div class="min-w-0 flex-grow-1"><div class="fw-bold text-truncate">' + api.esc(a.name) + '</div><span class="badge badge-status ' + a.badge + '">' + api.esc(a.label) + '</span></div>'
            + '</div>'
            + '<div class="tel-card-line">' + line + '</div>'
            + '<div class="tel-card-line"><i class="bi bi-people"></i>Queue ' + a.waiting + '/' + a.capacity + (a.queue_open ? '' : ' · paused') + (a.oldest_wait_seconds !== null ? ' · longest ' + api.clock(new Date(Date.now() - a.oldest_wait_seconds * 1000)) : '') + '</div>'
            + '<div class="tel-card-line"><i class="bi bi-geo-alt"></i><span class="d-inline-flex flex-wrap gap-1">' + states + '</span><span class="ms-auto small text-muted"><i class="bi ' + (a.endpoint === 'phone' ? 'bi-phone' : 'bi-laptop') + '"></i> ' + (a.endpoint === 'phone' ? 'phone' : 'browser') + '</span></div>'
            + controls + '</div></div>';
    }

    function waitClass(since, expires) {
        if (!since || !expires) { return ''; }
        const start = new Date(since).getTime();
        const used = (Date.now() - start) / Math.max(1, new Date(expires).getTime() - start);
        return used >= 0.8 ? 'tel-wait-bad' : (used >= 0.5 ? 'tel-wait-warn' : 'tel-wait-ok');
    }

    function render() {
        const s = data.stats;
        $('stat-live_calls').innerHTML = s.live_calls + (s.live_calls > 0 ? '<span class="tel-dot live d-inline-block"></span>' : '');
        $('stat-available').textContent = s.available;
        $('stat-available-sub').textContent = 'of ' + s.agents + ' agents';
        $('stat-waiting').textContent = s.waiting;
        $('stat-longest').textContent = s.longest_wait_since ? api.clock(s.longest_wait_since) : '—';
        $('stat-transfers').textContent = s.transfers_today;
        $('stat-transfers-sub').textContent = s.connected_rate !== null ? s.connected_rate + '% connected' : 'none yet';

        $('agents-grid').innerHTML = data.agents.length ? data.agents.map(agentCard).join('') : '<div class="col-12 tel-empty"><i class="bi bi-people"></i>No agents yet — add them under Agents.</div>';

        $('calls-body').innerHTML = data.calls.length ? data.calls.map((c) => {
            const t = c.transfer;
            const stage = t ? '<span class="badge badge-status ' + t.badge + '">' + api.esc(t.label) + (t.queue_position ? ' #' + t.queue_position : '') + '</span>'
                : '<span class="badge badge-status ' + (c.status === 'live' ? 'badge-status-info' : 'badge-status-muted') + '">' + api.esc(c.status === 'live' ? (c.on_hold ? 'On hold' : 'With vendor') : c.status.replace('_', ' ')) + '</span>';
            return '<tr><td>' + api.esc(c.client) + '</td><td>' + api.esc(c.state) + '</td><td>' + api.esc(c.vendor) + '<div class="small text-muted">' + api.esc(c.vendor_user || '') + (c.vendor_on_line ? ' · on line' : ' · left') + '</div></td>'
                + '<td>' + api.esc(t ? t.agent : '—') + '</td><td>' + stage + '</td>'
                + '<td class="tel-timer" data-since="' + api.esc(c.connected_at || c.started_at) + '">' + api.clock(c.connected_at || c.started_at) + '</td></tr>';
        }).join('') : '<tr><td colspan="6" class="text-center text-muted py-3">No live calls.</td></tr>';

        $('queue-body').innerHTML = data.queued.length ? data.queued.map((q) => '<tr><td>' + api.esc(q.client) + ' <span class="text-muted">' + api.esc(q.state) + '</span></td><td>' + api.esc(q.vendor) + '</td><td>' + api.esc(q.agent) + '</td>'
            + '<td class="tel-timer ' + waitClass(q.waiting_since, q.expires_at) + '" data-since="' + api.esc(q.waiting_since) + '" data-expires="' + api.esc(q.expires_at || '') + '">' + api.clock(q.waiting_since) + '</td></tr>').join('')
            : '<tr><td colspan="4" class="text-center text-muted py-3">Nobody is waiting.</td></tr>';

        $('recent-body').innerHTML = data.recent.length ? data.recent.map((r) => '<tr><td>' + api.esc(r.time) + '</td><td>' + api.esc(r.client) + '</td><td>' + api.esc(r.state) + '</td><td>' + api.esc(r.vendor) + '</td><td>' + api.esc(r.agent) + '</td><td>' + api.esc(r.type) + '</td>'
            + '<td>' + (r.ring_seconds !== null ? r.ring_seconds + 's' : '—') + '</td>'
            + '<td><span class="badge badge-status ' + r.badge + '" title="' + api.esc(r.reason || '') + '">' + api.esc(r.status) + '</span>' + (r.reason ? '<div class="small text-muted">' + api.esc(r.reason) + '</div>' : '') + '</td></tr>').join('')
            : '<tr><td colspan="8" class="text-center text-muted py-3">No transfers yet.</td></tr>';
    }

    function tick() {
        document.querySelectorAll('[data-since]').forEach((el) => {
            el.textContent = api.clock(el.dataset.since);
            if (el.dataset.expires) {
                el.classList.remove('tel-wait-ok', 'tel-wait-warn', 'tel-wait-bad');
                el.classList.add(waitClass(el.dataset.since, el.dataset.expires));
            }
        });
        if (data && data.stats.longest_wait_since) { $('stat-longest').textContent = api.clock(data.stats.longest_wait_since); }
    }

    async function refresh() {
        try {
            data = await api.get(stateUrl);
            render();
        } catch (error) {
            // retried on the next poll
        }
    }

    refresh();
    setInterval(refresh, 2000);
    setInterval(tick, 1000);
})();
</script>
@endpush
