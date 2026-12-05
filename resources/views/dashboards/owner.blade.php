@extends('layouts.app')
@section('page-title', 'Owner Command Center')
@section('content')
@php
    $statCards = [
        ['icon' => 'bi-telephone-outbound', 'label' => 'Transfers today', 'value' => $transfersToday, 'series' => $transfersSeries, 'caption' => 'Live calls', 'accent' => 'blue'],
        ['icon' => 'bi-file-earmark-text', 'label' => 'Policies recorded today', 'value' => $policiesToday, 'series' => $policiesSeries, 'caption' => 'Policies', 'accent' => 'green'],
        ['icon' => 'bi-people', 'label' => 'Leads today', 'value' => $leadsToday, 'series' => $leadsSeries, 'caption' => 'Leads', 'accent' => 'amber'],
        ['icon' => 'bi-telephone-inbound', 'label' => 'Open retention cases', 'value' => $openRetentionCases, 'series' => $retentionSeries, 'caption' => 'Open now', 'accent' => 'teal'],
    ];
@endphp
<div class="row g-3 mb-4">
    @foreach ($statCards as $card)
        @php $max = max($card['series']); @endphp
        <div class="col-lg-3 col-6">
            <div class="stat-card" data-accent="{{ $card['accent'] }}">
                <div class="stat-main">
                    <div class="stat-label"><span class="stat-icon"><i class="bi {{ $card['icon'] }}"></i></span> {{ $card['label'] }}</div>
                    <div class="stat-value">{{ $card['value'] }}</div>
                    <div class="stat-sub">{{ $card['caption'] }}</div>
                </div>
                <div class="stat-chart" aria-hidden="true">
                    @foreach ($card['series'] as $value)
                        <span class="stat-bar{{ $max > 0 && $value === $max ? ' stat-bar-solid' : '' }}" style="height: {{ $max > 0 ? max(10, (int) round($value / $max * 100)) : 10 }}%"></span>
                    @endforeach
                </div>
            </div>
        </div>
    @endforeach
</div>
<div class="card card-gold">
    <div class="card-header">
        <h3 class="card-title"><i class="bi bi-info-circle"></i> Command Center</h3>
        <div class="card-tools">
            <button type="button" class="btn btn-tool" data-lte-toggle="card-collapse"><i data-lte-icon="expand" class="bi bi-plus-lg"></i><i data-lte-icon="collapse" class="bi bi-dash-lg"></i></button>
        </div>
    </div>
    <div class="card-body">
        <p class="mb-0">Phase 0 shell: live calls, AP / commission KPIs and the full Command Center arrive in M1–M3. Money figures are never estimated here — projected vs actual stays separate.</p>
    </div>
</div>
@endsection
