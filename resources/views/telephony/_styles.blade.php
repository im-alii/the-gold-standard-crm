@push('styles')
<style>
    /* Telephony screens — same Gold Standard theme, live-call additions. */
    /* AdminLTE adds a clearfix ::after to card headers; in a flex header it
       becomes a third item and pulls the right-hand control to the middle. */
    .card-header.d-flex::after { display: none; }
    .tel-header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; margin-bottom: 1.25rem; }
    .tel-eyebrow { font-size: .78rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #6c757d; }
    .tel-pill { display: inline-flex; align-items: center; gap: .5rem; padding: .45rem .9rem; border-radius: 999px; background: #fff; border: 1px solid #c9d0de99; font-weight: 600; font-size: .9rem; }
    .tel-dot { width: .6rem; height: .6rem; border-radius: 50%; background: #9ca3af; flex: none; }
    .tel-dot.ok { background: #06b577; } .tel-dot.warn { background: #f59e0b; } .tel-dot.bad { background: #dc2626; }
    .tel-dot.live { background: #06b577; animation: tel-pulse 1.4s infinite; }
    @keyframes tel-pulse { 0% { box-shadow: 0 0 0 0 rgba(6, 181, 119, .55); } 70% { box-shadow: 0 0 0 .55rem rgba(6, 181, 119, 0); } 100% { box-shadow: 0 0 0 0 rgba(6, 181, 119, 0); } }
    .tel-step-title { display: flex; align-items: center; gap: .6rem; }
    .tel-step-num { display: inline-flex; align-items: center; justify-content: center; width: 1.7rem; height: 1.7rem; border-radius: 50%; background: #f7ecd2; color: var(--gs-gold-dark); font-weight: 700; font-size: .9rem; }
    .tel-agent { display: flex; align-items: center; gap: .85rem; padding: .8rem 1rem; border: 1px solid #e5e7eb; border-radius: .6rem; background: #fff; transition: border-color .15s, background-color .15s; }
    .tel-agent + .tel-agent { margin-top: .6rem; }
    .tel-agent.is-available { border-color: #a7e3cf; }
    .tel-agent.is-busy { border-color: #f6d9a8; background: #fffaf2; }
    .tel-agent.is-off { background: #f9fafb; opacity: .85; }
    .tel-avatar { width: 2.6rem; height: 2.6rem; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; background: #f7ecd2; color: var(--gs-gold-dark); flex: none; }
    .tel-agent.is-off .tel-avatar { background: #e5e7eb; color: #6b7280; }
    .tel-agent-main { flex: 1; min-width: 0; }
    .tel-agent-name { font-weight: 700; }
    .tel-agent-sub { font-size: .85rem; color: #6c757d; }
    .tel-agent .btn { min-width: 8.5rem; }
    .tel-empty { text-align: center; color: #6c757d; padding: 2rem 1rem; }
    .tel-empty i { font-size: 2rem; display: block; margin-bottom: .5rem; color: #c9d0de; }
    .tel-steps { list-style: none; display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: .4rem; padding: 0; margin: 0; text-align: center; font-size: .82rem; }
    .tel-steps li { display: flex; flex-direction: column; gap: .45rem; align-items: center; color: #6c757d; }
    .tel-steps li.done { color: #1f2937; font-weight: 600; }
    .tel-steps li.current { color: var(--gs-gold-dark); font-weight: 700; }
    .tel-script { background: #fdf9ec; border: 1px solid #eadfc0; border-radius: .5rem; padding: 1rem 1.1rem; line-height: 1.6; font-size: 1.02rem; }
    .tel-kv { display: grid; grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr)); gap: .75rem; background: #f8f9fb; border-radius: .5rem; padding: .9rem 1rem; margin: 0; }
    .tel-kv dt { font-size: .78rem; color: #6c757d; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; }
    .tel-kv dd { margin: .15rem 0 0; font-weight: 600; }
    .tel-timer { font-variant-numeric: tabular-nums; font-weight: 700; }
    .tel-big-timer { color: #06b577; }
    .tel-chips { display: flex; flex-wrap: wrap; gap: .4rem; }
    .tel-next { border: 2px solid #f59e0b; }
    .tel-next-item { border: 1px solid #f6d9a8; background: #fffaf2; border-radius: .6rem; padding: .8rem 1rem; }
    .tel-next-item + .tel-next-item { margin-top: .6rem; }
    .tel-next-item.compact { background: #fff; border-color: #e5e7eb; }
    .tel-ringing { animation: tel-ring-glow 1.1s infinite alternate; }
    @keyframes tel-ring-glow { from { box-shadow: 0 0 0 0 rgba(201, 162, 39, .0); } to { box-shadow: 0 0 0 .5rem rgba(201, 162, 39, .35); } }
    .tel-agent-card { background: #fff; border: 1px solid #c9d0de99; border-top: 4px solid #9ca3af; border-radius: .6rem; padding: 1rem; height: 100%; display: flex; flex-direction: column; gap: .5rem; box-shadow: 0 1px 2px rgba(16, 24, 40, .04), 0 4px 16px rgba(16, 24, 40, .06); }
    .tel-agent-card.state-available { border-top-color: #06b577; }
    .tel-agent-card.state-on_call, .tel-agent-card.state-ringing, .tel-agent-card.state-reserved { border-top-color: #f59e0b; }
    .tel-agent-card.queue-full { border-top-color: #dc2626; }
    .tel-table th { font-size: .78rem; text-transform: uppercase; letter-spacing: .04em; color: #6c757d; font-weight: 700; }
    .tel-log { font-size: .85rem; color: #4b5563; max-height: 9.5rem; overflow-y: auto; }
    .tel-log li { padding: .15rem 0; }
    .tel-demo-banner { --bs-alert-bg: #eef2ff; --bs-alert-border-color: #c7d2fe; --bs-alert-color: #3730a3; }

    /* Avatar with a presence dot in the corner. */
    .tel-avatar { position: relative; }
    .tel-avatar[data-presence]::after { content: ""; position: absolute; right: -.05rem; bottom: -.05rem; width: .8rem; height: .8rem; border-radius: 50%; border: 2px solid #fff; background: #9ca3af; }
    .tel-avatar[data-presence="available"]::after { background: #06b577; animation: tel-pulse 1.6s infinite; }
    .tel-avatar[data-presence="on_call"]::after { background: #dc2626; }
    .tel-avatar[data-presence="ringing"]::after, .tel-avatar[data-presence="reserved"]::after { background: #f59e0b; animation: tel-pulse-amber 1s infinite; }
    .tel-avatar[data-presence="break"]::after { background: #f59e0b; }
    @keyframes tel-pulse-amber { 0% { box-shadow: 0 0 0 0 rgba(245, 158, 11, .6); } 70% { box-shadow: 0 0 0 .5rem rgba(245, 158, 11, 0); } 100% { box-shadow: 0 0 0 0 rgba(245, 158, 11, 0); } }
    .tel-avatar-lg { width: 3.4rem; height: 3.4rem; font-size: 1.2rem; }

    /* Licensed-state tags. */
    .tel-state-chip { display: inline-flex; align-items: center; padding: .05rem .45rem; border-radius: .35rem; background: #f7ecd2; color: var(--gs-gold-dark); font-size: .74rem; font-weight: 700; letter-spacing: .03em; }
    .tel-agent-meta { display: flex; flex-wrap: wrap; align-items: center; gap: .3rem; margin-top: .2rem; font-size: .85rem; color: #6c757d; }
    .tel-agent.is-available { background: linear-gradient(90deg, #f0fbf6, #fff 45%); }
    .tel-agent:hover { border-color: var(--gs-gold); }
    .tel-agent.is-off:hover { border-color: #e5e7eb; }

    /* Transfer progress: numbered circles joined by a line. */
    .tel-steps { counter-reset: tel-step; gap: 0; font-size: .8rem; }
    .tel-steps li { position: relative; counter-increment: tel-step; padding: 0 .2rem; }
    .tel-steps li::before { content: counter(tel-step); width: 2.1rem; height: 2.1rem; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; background: #fff; border: 2px solid #d1d5db; color: #9ca3af; font-size: .85rem; font-weight: 700; position: relative; z-index: 1; transition: background-color .3s, border-color .3s; }
    .tel-steps li::after { content: ""; position: absolute; top: 1.05rem; left: calc(-50% + 1.15rem); right: calc(50% + 1.15rem); height: 3px; border-radius: 2px; background: #e5e7eb; transform: translateY(-50%); transition: background-color .3s; }
    .tel-steps li:first-child::after { display: none; }
    .tel-steps li.done::before { content: "\2713"; background: #06b577; border-color: #06b577; color: #fff; }
    .tel-steps li.done::after, .tel-steps li.current::after { background: #06b577; }
    .tel-steps li.current::before { background: var(--gs-gold); border-color: var(--gs-gold); color: #fff; animation: tel-step-pulse 1.5s infinite; }
    .tel-steps li.failed { color: #dc2626; }
    .tel-steps li.failed::before { content: "\2715"; background: #dc2626; border-color: #dc2626; color: #fff; }
    .tel-steps li.failed::after { background: #fca5a5; }
    @keyframes tel-step-pulse { 0% { box-shadow: 0 0 0 0 rgba(201, 162, 39, .55); } 70% { box-shadow: 0 0 0 .55rem rgba(201, 162, 39, 0); } 100% { box-shadow: 0 0 0 0 rgba(201, 162, 39, 0); } }
    .tel-steps.is-idle li { opacity: .6; }

    /* Live-call header: timer plus a small moving sound wave. */
    .tel-live-head { display: inline-flex; align-items: center; gap: .6rem; }
    .tel-wave { display: inline-flex; align-items: flex-end; gap: 3px; height: 1.2rem; }
    .tel-wave span { width: 3px; border-radius: 2px; background: #06b577; animation: tel-wave 1s ease-in-out infinite; }
    .tel-wave span:nth-child(1) { animation-delay: -.2s; } .tel-wave span:nth-child(2) { animation-delay: -.5s; } .tel-wave span:nth-child(3) { animation-delay: -.1s; } .tel-wave span:nth-child(4) { animation-delay: -.7s; }
    .tel-wave.is-paused span { animation: none; height: 30%; background: #f59e0b; }
    @keyframes tel-wave { 0%, 100% { height: 25%; } 50% { height: 100%; } }
    .tel-big-timer { font-size: 1.9rem; letter-spacing: .02em; line-height: 1; }
    .tel-call-hero .badge { white-space: normal; text-align: left; line-height: 1.35; }
    .tel-call-hero { display: flex; align-items: center; gap: 1rem; padding: 1rem 1.1rem; margin-bottom: 1rem; border-radius: .6rem; background: linear-gradient(120deg, #fdf6e3, #fff); border: 1px solid #eadfc0; }

    /* Incoming-call pop-up. */
    .tel-incoming { border: 0; border-radius: 1rem; overflow: hidden; }
    .tel-incoming-head { position: relative; padding: 1.6rem 1.5rem 1.4rem; text-align: center; color: #fff; background: linear-gradient(135deg, #2b2416, #5a4512 55%, #a8861d); }
    .tel-incoming-head .tel-eyebrow { color: #f3e3b3; }
    .tel-ring-icon { position: relative; width: 4.2rem; height: 4.2rem; margin: 0 auto .9rem; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.7rem; color: #1a1a1a; background: var(--gs-gold); animation: tel-shake 1.2s infinite; }
    .tel-ring-icon::before, .tel-ring-icon::after { content: ""; position: absolute; inset: 0; border-radius: 50%; border: 2px solid rgba(201, 162, 39, .8); animation: tel-ripple 1.8s infinite; }
    .tel-ring-icon::after { animation-delay: .9s; }
    @keyframes tel-ripple { from { transform: scale(1); opacity: 1; } to { transform: scale(2); opacity: 0; } }
    @keyframes tel-shake { 0%, 50%, 100% { transform: rotate(0); } 10%, 30% { transform: rotate(-12deg); } 20%, 40% { transform: rotate(12deg); } }
    .tel-incoming-name { font-size: 1.6rem; font-weight: 700; line-height: 1.2; }
    .tel-incoming-sub { color: #f3e3b3; }
    .tel-countdown { position: absolute; left: 0; bottom: 0; height: 4px; width: 100%; background: #f59e0b; transform-origin: left; transition: transform 1s linear; }
    .tel-incoming .modal-footer { display: grid; grid-template-columns: 1fr 1fr; gap: .75rem; border-top: 0; padding: 0 1.5rem 1.5rem; }
    .tel-incoming .modal-footer > * { margin: 0; }
    .tel-incoming .modal-footer .btn { padding: .8rem 1rem; font-size: 1.1rem; font-weight: 700; border-radius: .7rem; }
    .btn-accept { background: #06b577; border-color: #06b577; color: #fff; }
    .btn-accept:hover, .btn-accept:focus { background: #05996a; border-color: #05996a; color: #fff; }

    /* Live Call Board agent cards. */
    .tel-agent-card { transition: box-shadow .2s, transform .2s; }
    .tel-agent-card:hover { transform: translateY(-2px); box-shadow: 0 2px 4px rgba(16, 24, 40, .06), 0 10px 24px rgba(16, 24, 40, .1); }
    .tel-agent-card.state-available { background: linear-gradient(180deg, #f0fbf6, #fff 40%); }
    .tel-agent-card.state-on_call, .tel-agent-card.state-ringing, .tel-agent-card.state-reserved { background: linear-gradient(180deg, #fff8eb, #fff 40%); }
    .tel-agent-card.queue-full { background: linear-gradient(180deg, #fef2f2, #fff 40%); }
    .tel-agent-card.state-offline, .tel-agent-card.state-disabled { background: #fafafa; }
    .tel-agent-card.state-offline .tel-avatar, .tel-agent-card.state-disabled .tel-avatar { background: #e5e7eb; color: #6b7280; }
    .tel-card-line { display: flex; align-items: center; gap: .45rem; font-size: .88rem; color: #4b5563; }
    .tel-card-line i { color: #9ca3af; width: 1rem; text-align: center; }
    .tel-owner-controls { border-top: 1px dashed #e5e7eb; margin-top: auto; padding-top: .7rem; display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; }
    .tel-owner-controls .form-select { width: auto; }
    .tel-owner-controls label { font-size: .78rem; color: #6c757d; margin: 0 0 0 auto; }

    /* Wait timers change colour as the caller nears the max wait. */
    .tel-wait-ok, .table td.tel-wait-ok { color: #06b577; }
    .tel-wait-warn, .table td.tel-wait-warn { color: #d97706; }
    .tel-wait-bad, .table td.tel-wait-bad { color: #dc2626; animation: tel-blink 1s infinite; }
    @keyframes tel-blink { 50% { opacity: .45; } }
    .stat-value .tel-dot { width: .7rem; height: .7rem; vertical-align: middle; margin-left: .5rem; }

    /* Phones and small tablets. */
    @media (max-width: 575.98px) {
        .tel-agent { flex-wrap: wrap; }
        .tel-agent .btn { width: 100%; }
        .tel-agent-main { flex: 1 1 calc(100% - 3.5rem); }
        .tel-agent > .badge { margin-left: 3.45rem; }
        .tel-steps { font-size: .68rem; }
        .tel-steps li::before { width: 1.7rem; height: 1.7rem; }
        .tel-steps li::after { top: .85rem; left: calc(-50% + .95rem); right: calc(50% + .95rem); }
        .tel-header .btn-group { width: 100%; }
        .tel-header .btn-group .btn { flex: 1; padding-left: .3rem; padding-right: .3rem; }
        .tel-big-timer { font-size: 1.5rem; }
        .tel-incoming-name { font-size: 1.35rem; }
        .tel-call-hero { padding: .8rem; }
    }
    @media (prefers-reduced-motion: reduce) {
        .tel-ring-icon, .tel-ring-icon::before, .tel-ring-icon::after, .tel-wave span, .tel-steps li.current::before, .tel-wait-bad, .tel-avatar[data-presence]::after { animation: none !important; }
    }
</style>
@endpush
