@php
    $ranking = $dashboard['ranking'];
    // Vàng, bạc, đồng
    $medals = [1 => ['#F2C94C', '#C99A1E'], 2 => ['#CBD3DB', '#94A0AC'], 3 => ['#E0A36F', '#B4713B']];
@endphp

<div class="sd-head is-tight">
    <h2>{{ trans('student_dashboard.ranking_title') }}</h2>
    @if(!empty($dashboard['course']))
        <span class="sd-count is-block" title="{{ $dashboard['course']['title'] }}">{{ $dashboard['course']['title'] }}</span>
    @endif
</div>

@if(!empty($ranking['rows']))
    <div class="sd-rank-rows" tabindex="0" role="region" aria-label="{{ trans('student_dashboard.ranking_title') }}">
        @foreach($ranking['rows'] as $row)
            <div class="sd-rank">
                @if(isset($medals[$row['rank']]))
                    <svg class="sd-medal" viewBox="0 0 28 32" role="img" aria-label="{{ $row['rank'] }}">
                        <path d="M7 1h5l4 10h-5z" fill="#5A2B81"/><path d="M21 1h-5l-4 10h5z" fill="#9C7ABD"/>
                        <circle cx="14" cy="20" r="10" fill="{{ $medals[$row['rank']][0] }}" stroke="{{ $medals[$row['rank']][1] }}" stroke-width="1.5"/>
                        <text x="14" y="24" text-anchor="middle">{{ $row['rank'] }}</text>
                    </svg>
                @else
                    <span class="sd-rank-no">{{ $row['rank'] }}</span>
                @endif
                <span class="sd-rank-name">{{ $row['name'] }}</span>
                <b>{{ $row['score'] }}</b>
            </div>
        @endforeach
    </div>
    @if(!empty($ranking['me']))
        <div class="sd-rank is-me">
            <span class="sd-rank-no">{{ $ranking['me']['rank'] }}</span>
            <span class="sd-rank-name">{{ $ranking['me']['name'] }} <small>{{ trans('student_dashboard.you') }}</small></span>
            <b>{{ $ranking['me']['score'] }}</b>
        </div>
    @endif
@else
    @include('design_1.panel.dashboard.student_v2.includes.empty', [
        'icon' => 'chart',
        'title' => trans('student_dashboard.ranking_empty'),
        'text' => trans('student_dashboard.ranking_empty_hint'),
    ])
@endif
