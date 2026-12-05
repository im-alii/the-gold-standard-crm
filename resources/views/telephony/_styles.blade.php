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
    .tel-steps li::before { content: ""; width: 100%; height: .4rem; border-radius: .2rem; background: #e5e7eb; }
    .tel-steps li.done { color: #1f2937; font-weight: 600; } .tel-steps li.done::before { background: #06b577; }
    .tel-steps li.current { color: var(--gs-gold-dark); font-weight: 700; } .tel-steps li.current::before { background: var(--gs-gold); }
    .tel-steps li.failed::before { background: #fca5a5; }
    .tel-script { background: #fdf9ec; border: 1px solid #eadfc0; border-radius: .5rem; padding: 1rem 1.1rem; line-height: 1.6; font-size: 1.02rem; }
    .tel-kv { display: grid; grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr)); gap: .75rem; background: #f8f9fb; border-radius: .5rem; padding: .9rem 1rem; margin: 0; }
    .tel-kv dt { font-size: .78rem; color: #6c757d; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; }
    .tel-kv dd { margin: .15rem 0 0; font-weight: 600; }
    .tel-timer { font-variant-numeric: tabular-nums; font-weight: 700; }
    .tel-big-timer { font-size: 1.6rem; color: #06b577; }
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
</style>
@endpush
