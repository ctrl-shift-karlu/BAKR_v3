{{-- Public, aggregate-only snapshot of who uses BAKR. Data comes from PublicAnalyticsService (live, every load).
     Layout (owner, 2026-12-03): a quiet dashboard in rows of 2 or 3 cards:
       row 1 = headline numbers (2x2) · account trend;
       row 2 = scholarships matched most · campus ring · most common programs (two rows only, owner 2026-12-03).
     A chart whose groups are all under the privacy minimum says so ($few) instead of looking empty or stale. --}}
@php
    $few = fn (array $rows) => ! collect($rows)->contains(fn ($r) => ! $r['hidden']);
    $fewNote = 'Nothing to show yet: this fills in as students complete their matching form.';
    $c = $insights['charts'];
    $trend = $c['trend']['geo'];
    $top = $c['top_scholarships'];
    $totalNotes = [
        'Profiles ready for matching' => 'Have sent their matching form',
        'Scholarships listed' => 'Internal, government and private',
        'Scholars monitored' => 'Active or inactive scholars',
    ];
@endphp
<section class="nx-section bk-insights" id="insights" aria-labelledby="insightsTitle">
    <div class="container">
        <header class="bk-ins-head">
            <div>
                <h2 class="nx-h2" id="insightsTitle">Who uses BAKR</h2>
                <p class="nx-lead">A general picture of the students who use BAKR, so the DNSC community can see how it helps. You only see anonymous totals.</p>
            </div>
            @if ($insights['as_of'])
                <p class="bk-ins-live"><span class="bk-ins-pulse" aria-hidden="true"></span> Live · Updated {{ $insights['as_of'] }}</p>
            @endif
        </header>

        {{-- ROW 1: headline numbers + trend --}}
        <div class="bk-ins-row is-2">
            <article class="bk-ins-card bk-kpis" aria-label="BAKR in numbers">
                @foreach ($insights['totals'] as $i => $t)
                    <div class="bk-kpi">
                        <span class="bk-kpi-icon"><i class="bi {{ $t['icon'] }}" aria-hidden="true"></i></span>
                        <span class="bk-kpi-label">{{ $t['label'] }}</span>
                        <strong class="bk-kpi-value">{{ number_format($t['value']) }}</strong>
                        @if ($i === 0)
                            <span class="bk-kpi-sub {{ $trend['added'] > 0 ? 'is-up' : '' }}">
                                @if ($trend['added'] > 0)<i class="bi bi-arrow-up-right" aria-hidden="true"></i> {{ number_format($trend['added']) }} new this month @else No new accounts this month @endif
                            </span>
                        @else
                            <span class="bk-kpi-sub">{{ $totalNotes[$t['label']] ?? '' }}</span>
                        @endif
                    </div>
                @endforeach
            </article>

            <article class="bk-ins-card">
                <div class="bk-card-head">
                    <div>
                        <h3>{{ $c['trend']['title'] }}</h3>
                        <p class="bk-chart-note">{{ $c['trend']['note'] }}</p>
                    </div>
                    <span class="bk-card-chip">Last 6 months</span>
                </div>
                <svg class="bk-line" viewBox="0 0 600 220" role="img" aria-label="Line chart of student accounts by month, rising from {{ $trend['first'] }} to {{ $trend['last'] }}">
                    <defs>
                        <linearGradient id="bkTrendFill" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0" class="bk-fill-top"/>
                            <stop offset="1" class="bk-fill-bottom"/>
                        </linearGradient>
                    </defs>
                    @foreach ($trend['ticks'] as $tick)
                        <line x1="40" y1="{{ $tick['y'] }}" x2="580" y2="{{ $tick['y'] }}" class="{{ $tick['value'] === 0 ? 'bk-axis' : 'bk-grid' }}"/>
                        <text x="30" y="{{ $tick['y'] + 4 }}" class="bk-tick {{ $tick['value'] === 0 ? 'bk-tick-zero' : '' }}" text-anchor="end">{{ number_format($tick['value']) }}</text>
                    @endforeach
                    <path d="{{ $trend['area'] }}" class="bk-line-area" fill="url(#bkTrendFill)"/>
                    <path d="{{ $trend['line'] }}" class="bk-line-path" pathLength="1"/>
                    @foreach ($trend['points'] as $pt)
                        <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y'] }}" r="{{ $loop->last ? 6 : 3.5 }}" class="bk-dot {{ $loop->last ? 'is-last' : '' }}"><title>{{ $pt['label'] }}: {{ $pt['value'] }}</title></circle>
                        <text x="{{ $pt['x'] }}" y="214" class="bk-tick" text-anchor="middle">{{ $pt['label'] }}</text>
                    @endforeach
                    @if ($last = collect($trend['points'])->last())
                        @php $tx = min(max($last['x'] - 58, 44), 464); $ty = max($last['y'] - 50, 0); @endphp
                        <g class="bk-tip" aria-hidden="true">
                            <rect x="{{ $tx }}" y="{{ $ty }}" width="112" height="38" rx="8"/>
                            <text x="{{ $tx + 12 }}" y="{{ $ty + 15 }}" class="bk-tip-label">{{ $last['label'] }} total</text>
                            <text x="{{ $tx + 12 }}" y="{{ $ty + 31 }}" class="bk-tip-value">{{ number_format($last['value']) }} accounts</text>
                        </g>
                    @endif
                </svg>
            </article>
        </div>

        {{-- ROW 2 (owner, 2026-12-03): scholarships matched most · campus ring · most common programs --}}
        <div class="bk-ins-row is-3">
            @foreach ([
                ['data' => $top, 'icon' => 'bi-award', 'empty' => 'No eligible or nearly eligible results yet.'],
                'campus',
                ['data' => $c['programs'], 'icon' => 'bi-mortarboard', 'empty' => 'No students yet.'],
            ] as $list)
                @if ($list === 'campus')
                    <article class="bk-ins-card">
                        <div class="bk-card-head">
                            <div>
                                <h3>{{ $c['campus']['title'] }}</h3>
                                <p class="bk-chart-note">{{ $few($c['campus']['rows']) ? $fewNote : 'Share of students by campus.' }}</p>
                            </div>
                        </div>
                        <div class="bk-donut-wrap">
                            <svg class="bk-donut" viewBox="0 0 42 42" role="img" aria-label="Donut chart of students by campus">
                                <circle cx="21" cy="21" r="15.9155" class="bk-donut-track"/>
                                @foreach ($c['campus']['rows'] as $i => $row)
                                    @if (! $row['hidden'])
                                        <circle cx="21" cy="21" r="15.9155" class="bk-donut-seg bk-c{{ $i }}" stroke-dasharray="{{ $row['dash'] }} {{ 100 - $row['dash'] }}" stroke-dashoffset="{{ $row['offset'] }}"/>
                                    @endif
                                @endforeach
                            </svg>
                            <div class="bk-donut-centre"><i class="bi bi-people" aria-hidden="true"></i><strong>{{ number_format($insights['totals'][0]['value']) }}</strong><span>students</span></div>
                        </div>
                        <ul class="bk-legend bk-legend-rows">
                            @foreach ($c['campus']['rows'] as $i => $row)
                                <li>
                                    <i class="bk-swatch bk-c{{ $i }}" aria-hidden="true"></i>
                                    <span>{{ $row['label'] }}</span>
                                    @if ($row['hidden'])
                                        
                                    @else
                                        <strong>{{ $row['percent'] }}%</strong>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </article>
                    @continue
                @endif
                <article class="bk-ins-card">
                    <div class="bk-card-head">
                        <div>
                            <h3>{{ $list['data']['title'] }}</h3>
                            <p class="bk-chart-note">{{ $few($list['data']['rows']) ? $fewNote : $list['data']['note'] }}</p>
                        </div>
                        <span class="bk-card-chip"><i class="bi {{ $list['icon'] }}" aria-hidden="true"></i> Top 5</span>
                    </div>
                    @if ($list['data']['rows'])
                        <ol class="bk-bars">
                            @foreach ($list['data']['rows'] as $row)
                                <li>
                                    <span class="bk-rank" aria-hidden="true">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                                    <div class="bk-bar-body">
                                        <div class="bk-bar-label">
                                            <span>{{ $row['label'] }}</span>
                                            @if ($row['hidden'])
                                                
                                            @else
                                                <strong>{{ $row['percent'] }}%</strong>
                                            @endif
                                        </div>
                                        <div class="bk-bar" aria-hidden="true"><span style="--w: {{ $row['hidden'] ? 0 : $row['percent'] }}%"></span></div>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    @else
                        <p class="bk-chart-empty"><i class="bi bi-hourglass-split" aria-hidden="true"></i> {{ $list['empty'] }}</p>
                    @endif
                </article>
            @endforeach
        </div>

        <aside class="bk-privacy-note" aria-label="How privacy is protected">
            <i class="bi bi-shield-lock" aria-hidden="true"></i>
            <p><strong>Your privacy comes first.</strong> This page shows only combined totals. It never shows anyone's name, contact details, grades, income or documents. Shares are whole-number percentages of the group as a whole, never a single person's answers.</p>
        </aside>
    </div>
</section>
