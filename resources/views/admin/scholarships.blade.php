@extends('admin.layout')

@section('title', 'Scholarships')
@section('photo', 'graduates.jpg')
@section('heading')<em>Scholarships</em>@endsection
@section('sub', 'A health check of the catalogue. Providers edit their own scholarships; this page is read-only.')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/bakr-admin-scholarships.css') }}?v={{ filemtime(public_path('css/bakr-admin-scholarships.css')) }}">
@endpush

@section('content')
@php
    // Read-only health list (owner, 2026-12-06): one row per scholarship with its provider's logo. Filters / search
    // work in the browser (public/js/bakr-admin-scholarships.js); without JavaScript the whole list is shown.
    $call = ['open' => ['Open', 'is-ok'], 'upcoming' => ['Upcoming', 'is-info'], 'closed' => ['Closed', '']];
    $rows = $scholarships->map(function ($s) {
        $status = $s->callStatus();
        $days = $s->verified_on ? (int) $s->verified_on->diffInDays(now(), true) : null;
        return (object) [
            's' => $s,
            'status' => $status,
            'old' => ! $s->verified_on || $s->verified_on->lt(now()->subMonths(6)),
            'fresh' => $days === null ? 4 : max(4, 100 - (int) round($days / 183 * 100)),
            'docs' => count($s->maintainingDocuments()),
            'last' => $s->revisions->first(),
        ];
    });
    $counts = [
        'all' => $rows->count(),
        'open' => $rows->where('status', 'open')->count(),
        'upcoming' => $rows->where('status', 'upcoming')->count(),
        'closed' => $rows->where('status', 'closed')->count(),
        'old' => $rows->where('old', true)->count(),
    ];
@endphp

<p class="sl-sum">
    <span><b>{{ $counts['all'] }}</b> {{ str('scholarship')->plural($counts['all']) }}</span>
    <span><b>{{ $counts['open'] }}</b> open now</span>
    <span><b>{{ $counts['old'] }}</b> {{ $counts['old'] === 1 ? 'needs' : 'need' }} a source re-check</span>
    <span><b>{{ $scholarships->sum('scholars_count') }}</b> {{ str('scholar')->plural($scholarships->sum('scholars_count')) }}</span>
</p>

<div class="sl-bar" data-sl-bar hidden>
    <div class="sl-search">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input type="search" id="sl-q" placeholder="Search scholarship or provider" maxlength="60" aria-label="Search scholarships" data-sl-search>
    </div>
    <div class="sl-chips" role="group" aria-label="Show">
        @foreach (['all' => 'All', 'open' => 'Open', 'upcoming' => 'Upcoming', 'closed' => 'Closed', 'old' => 'Check again'] as $key => $label)
            <button type="button" class="sl-chip" data-sl-filter="{{ $key }}" aria-pressed="{{ $key === 'all' ? 'true' : 'false' }}">{{ $label }}<em>{{ $counts[$key] }}</em></button>
        @endforeach
    </div>
</div>

<div class="sl-list" role="table" aria-label="Scholarships">
    <div class="sl-cols" role="row">
        <span role="columnheader"><span class="visually-hidden">Provider logo</span></span>
        <span role="columnheader">Scholarship</span>
        <span role="columnheader">Applications</span>
        <span role="columnheader">Last checked against the official source</span>
        <span role="columnheader" class="is-num">Docs</span>
        <span role="columnheader" class="is-num">Scholars</span>
        <span role="columnheader" class="is-num">Edits</span>
    </div>
    @foreach ($rows as $r)
        @php $s = $r->s; @endphp
        <div class="sl-row" role="row"
             data-call="{{ $r->status ?? 'none' }}" data-old="{{ $r->old ? '1' : '0' }}"
             data-text="{{ \Illuminate\Support\Str::lower($s->name.' '.$s->shortName().' '.$s->provider) }}">
            <span role="cell"><img class="sl-logo" src="{{ asset($s->logoPath()) }}" alt="" loading="lazy" decoding="async"></span>
            <span role="cell" class="sl-name">
                <strong>{{ $s->shortName() }}</strong>@unless ($s->is_active) <span class="dash-pill is-danger">Hidden</span>@endunless
                <small>{{ $s->provider }}</small>
            </span>
            <span role="cell" data-label="Applications">
                @if ($r->status)<span class="dash-status {{ $call[$r->status][1] ?? '' }}">{{ $call[$r->status][0] ?? ucfirst($r->status) }}</span>@else<span class="pv-muted">No dates set</span>@endif
            </span>
            <span role="cell" class="sl-fresh" data-label="Last checked against the official source">
                <span>{{ $s->verified_on?->format('M j, Y') ?? 'Never' }}</span>
                <span class="sl-track {{ $r->old ? 'is-old' : '' }}" aria-hidden="true"><i style="width: {{ $r->fresh }}%"></i></span>
                <em class="{{ $r->old ? 'is-old' : 'is-ok' }}">{{ $r->old ? 'Check again' : 'Up to date' }}</em>
            </span>
            <span role="cell" class="is-num" data-label="Maintaining documents"><b>{{ $r->docs ?: '—' }}</b></span>
            <span role="cell" class="is-num" data-label="Scholars"><b>{{ $s->scholars_count }}</b></span>
            <span role="cell" class="is-num" data-label="Provider edits"><b>{{ $s->revisions_count }}</b>@if ($r->last)<small>last {{ $r->last->created_at?->format('M j') }}</small>@endif</span>
        </div>
    @endforeach
    <p class="sl-none" data-sl-none hidden><i class="bi bi-search" aria-hidden="true"></i>No scholarship matches.</p>
</div>
<p class="pv-muted pv-gap">"Check again" appears when the official source was last checked more than 6 months ago. <a href="{{ route('scholarships') }}" target="_blank" rel="noopener">Open the public Scholarships page</a>.</p>
@endsection

@push('scripts')
    <script src="{{ asset('js/bakr-admin-scholarships.js') }}?v={{ filemtime(public_path('js/bakr-admin-scholarships.js')) }}" defer></script>
@endpush
