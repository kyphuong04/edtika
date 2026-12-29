@php
    $plan = $dashboard['plan'];
    $course = $dashboard['course'];
    $curriculumUrl = !empty($course) ? $course['url'] : '/panel/courses/purchases';
@endphp

<div class="sd-head">
    <h2><a href="{{ $curriculumUrl }}">{{ trans('student_dashboard.plan_title') }}</a></h2>
    @if($plan['is_fixed'])
        <span class="sd-count">{{ $plan['done'] }}/{{ $plan['total'] }}</span>
    @elseif(!empty($plan['items']))
        <span class="sd-count">{{ trans('student_dashboard.plan_suggest') }}</span>
    @endif
    <p>{{ $plan['date'] }}@if(!$plan['is_fixed'] and !empty($plan['items'])) · {{ trans('student_dashboard.plan_suggest_hint') }}@endif</p>
</div>

@if($plan['is_fixed'])
    @php $planPercent = $plan['total'] > 0 ? round($plan['done'] / $plan['total'] * 100) : 0; @endphp
    <div class="sd-track" role="progressbar" aria-label="{{ trans('student_dashboard.plan_progress') }}" aria-valuemin="0" aria-valuemax="{{ $plan['total'] }}" aria-valuenow="{{ $plan['done'] }}"><span style="width:{{ $planPercent }}%"></span></div>
@endif

@if($plan['is_fixed'] and $plan['done'] === $plan['total'])
    <p class="sd-cheer" role="status"><svg class="sd-ico"><use href="#sd-i-check"></use></svg><span><b>{{ trans('student_dashboard.plan_cheer') }}</b> {{ trans('student_dashboard.plan_cheer_hint') }}</span></p>
@endif

@if(!empty($plan['items']))
    <div class="sd-list is-spread">
        @foreach($plan['items'] as $item)
            @php
                $tag = $item['url'] ? 'a' : 'div';
                $meta = implode(' · ', array_filter([$item['kind'], $item['meta']]));
            @endphp
            <{{ $tag }} @if($item['url']) href="{{ $item['url'] }}" @endif class="sd-task {{ $item['locked'] ? 'is-locked' : '' }}">
                <span class="sd-code is-{{ $item['tone'] }}" aria-hidden="true">{{ $item['code'] }}</span>
                <span class="sd-task-text">
                    <b>{{ $item['title'] }}</b>
                    <small>{{ $item['locked'] ? $item['kind'] . ' · ' . trans('student_dashboard.locked_hint') : $meta }}</small>
                </span>
                @if($plan['is_fixed'])
                    <span class="sd-pill {{ $item['done'] ? 'is-green' : '' }}">{{ trans('student_dashboard.' . ($item['done'] ? 'done' : 'not_done')) }}</span>
                @elseif($item['resume'])
                    <span class="sd-pill">{{ trans('student_dashboard.in_progress') }}</span>
                @elseif($item['locked'])
                    <span class="sd-pill is-gray">{{ trans('student_dashboard.locked') }}</span>
                @else
                    <svg class="sd-ico sd-task-go"><use href="#sd-i-chevron"></use></svg>
                @endif
            </{{ $tag }}>
        @endforeach
    </div>
@else
    @php
        $emptyKey = empty($course) ? 'plan_no_course' : ($course['type'] === 'webinar' ? 'plan_single' : 'plan_empty');
    @endphp
    @include('design_1.panel.dashboard.student_v2.includes.empty', [
        'icon' => 'list',
        'title' => trans('student_dashboard.' . $emptyKey),
        'text' => $emptyKey === 'plan_single' ? null : trans('student_dashboard.' . $emptyKey . '_hint'),
        'url' => empty($course) ? '/classes' : $curriculumUrl,
        'action' => trans('student_dashboard.' . (empty($course) ? 'explore_courses' : 'open_curriculum')),
    ])
@endif
