@php $stats = $dashboard['stats']; @endphp

<div class="sd-head">
    <h2>
        @if(!empty($stats) and !$dashboard['isPreview'])
            <button type="button" class="js-sd-year-open">{{ trans('student_dashboard.stats_title') }}</button>
        @else
            {{ trans('student_dashboard.stats_title') }}
        @endif
    </h2>
    @if(!empty($stats))
        <span class="sd-count">{{ $stats['range'] }}</span>
    @endif
    <p>{{ !empty($stats['last']) ? trans('student_dashboard.stats_last', ['date' => $stats['last']]) : trans('student_dashboard.stats_desc') }}</p>
</div>

@if(!empty($stats))
    @php $maxValue = max(1, max(array_column($stats['days'], 'value'))); @endphp
    <div class="sd-chart">
        @foreach($stats['days'] as $day)
            @php
                $detail = trans('student_dashboard.stats_detail', ['day' => $day['label'], 'wordlist' => $day['wordlist'], 'video' => $day['video'], 'practice' => $day['practice']]);
            @endphp
            <button type="button" class="sd-col js-sd-day" data-day="{{ json_encode($day) }}" title="{{ $detail }}" aria-label="{{ $detail }}">
                <b aria-hidden="true">{{ $day['value'] }}</b>
                <span class="sd-col-track" aria-hidden="true"><i style="height:{{ round($day['value'] / $maxValue * 100) }}%"></i></span>
                <small aria-hidden="true">{{ $day['label'] }}</small>
            </button>
        @endforeach
    </div>
@else
    <div class="sd-chart is-empty">
        @foreach(explode(',', trans('student_dashboard.weekdays_short')) as $weekday)
            <div class="sd-col" aria-hidden="true">
                <span class="sd-col-track"></span>
                <small>{{ $weekday }}</small>
            </div>
        @endforeach
        <p class="sd-chart-note">{{ trans('student_dashboard.stats_empty') }}</p>
    </div>
@endif
