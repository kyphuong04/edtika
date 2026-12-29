{{-- $year: StudentActivityService::year(). Dùng ở popup dashboard (JS bắt link .js-sd-year) và trang Báo cáo học tập --}}
@php $maxMonth = max(1, max(array_column($year['months'], 'value'))); @endphp

<div class="sd-year">
    <div class="sd-year-nav">
        @if($year['prev'])
            <a href="/panel/learning-report?year={{ $year['prev'] }}#sdYear" class="sd-icon-btn js-sd-year" data-year="{{ $year['prev'] }}" aria-label="{{ trans('student_dashboard.prev_year') }}"><svg class="sd-ico"><use href="#sd-i-left"></use></svg></a>
        @else
            <span class="sd-icon-btn is-off" aria-hidden="true"><svg class="sd-ico"><use href="#sd-i-left"></use></svg></span>
        @endif
        <strong>{{ $year['year'] }}</strong>
        @if($year['next'])
            <a href="/panel/learning-report?year={{ $year['next'] }}#sdYear" class="sd-icon-btn js-sd-year" data-year="{{ $year['next'] }}" aria-label="{{ trans('student_dashboard.next_year') }}"><svg class="sd-ico"><use href="#sd-i-chevron"></use></svg></a>
        @else
            <span class="sd-icon-btn is-off" aria-hidden="true"><svg class="sd-ico"><use href="#sd-i-chevron"></use></svg></span>
        @endif
        <span class="sd-year-total">{{ trans('student_dashboard.year_total', ['count' => $year['total']]) }}</span>
    </div>
    <div class="sd-chart is-year" role="list">
        @foreach($year['months'] as $month)
            @php
                $detail = trans('student_dashboard.stats_detail', ['day' => $month['label'], 'wordlist' => $month['wordlist'], 'video' => $month['video'], 'practice' => $month['practice']]);
            @endphp
            <div class="sd-col" role="listitem" title="{{ $detail }}" aria-label="{{ $detail }}">
                <b aria-hidden="true">{{ $month['value'] }}</b>
                <span class="sd-col-track" aria-hidden="true"><i style="height:{{ round($month['value'] / $maxMonth * 100) }}%"></i></span>
                <small aria-hidden="true">{{ $month['label'] }}</small>
            </div>
        @endforeach
    </div>
</div>
