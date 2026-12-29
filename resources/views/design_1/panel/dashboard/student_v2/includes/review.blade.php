{{-- $review: xem StudentDashboardService::review(); $titleUrl: null ở trang riêng --}}
<div class="sd-head">
    <h2>
        @if(!empty($titleUrl))
            <a href="{{ $titleUrl }}">{{ trans('student_dashboard.review_title') }}</a>
        @else
            {{ trans('student_dashboard.review_title') }}
        @endif
    </h2>
    @if(!empty($review['items']))
        <span class="sd-count">{{ $review['done'] }}/{{ $review['total'] }}</span>
    @endif
    <p>{{ trans('student_dashboard.review_desc') }}</p>
</div>

@if(!empty($review['items']))
    @php $reviewPercent = $review['total'] > 0 ? round($review['done'] / $review['total'] * 100) : 0; @endphp
    <div class="sd-track" role="progressbar" aria-label="{{ trans('student_dashboard.review_progress') }}" aria-valuemin="0" aria-valuemax="{{ $review['total'] }}" aria-valuenow="{{ $review['done'] }}"><span style="width:{{ $reviewPercent }}%"></span></div>

    <div class="sd-list is-scroll" tabindex="0" role="region" aria-label="{{ trans('student_dashboard.review_title') }}">
        @foreach($review['items'] as $item)
            <a href="{{ $item['url'] }}" class="sd-task">
                <span class="sd-code is-{{ $item['tone'] }}" aria-hidden="true">{{ $item['code'] }}</span>
                <span class="sd-task-text">
                    <b>{{ $item['title'] }}</b>
                    <small>{{ $item['desc'] }} · {{ trans('student_dashboard.review_times', ['count' => $item['times']]) }}</small>
                </span>
                @if($item['priority'])
                    <span class="sd-pill is-rose">{{ trans('student_dashboard.priority') }}</span>
                @endif
            </a>
        @endforeach
    </div>
@else
    @include('design_1.panel.dashboard.student_v2.includes.empty', [
        'icon' => 'target',
        'title' => trans('student_dashboard.review_empty'),
        'text' => trans('student_dashboard.review_empty_hint'),
    ])
@endif
