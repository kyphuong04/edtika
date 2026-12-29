@php
    $profile = $dashboard['profile'];
    $daysLeft = $profile['days_left'];
@endphp

<div class="sd-profile">
    <a href="/panel/setting" class="sd-avatar" aria-label="{{ trans('student_dashboard.my_profile') }}">
        @if(!empty($profile['avatar']))
            <img src="{{ $profile['avatar'] }}" alt="">
        @else
            {{ $profile['initials'] }}
        @endif
    </a>
    <a href="/panel/setting" class="sd-profile-name">{{ $profile['name'] }}</a>

    <div class="sd-goals">
        <button type="button" class="js-sd-open" data-modal="sdGoalModal">
            <span>{{ trans('student_dashboard.aim_band') }}</span>
            <strong class="{{ empty($profile['aim_band']) ? 'is-unset' : '' }}">{{ !empty($profile['aim_band']) ? number_format((float)$profile['aim_band'], 1) : trans('student_dashboard.not_set') }}</strong>
        </button>
        <button type="button" class="js-sd-open" data-modal="sdGoalModal">
            <span>{{ trans('student_dashboard.countdown') }}</span>
            <strong class="{{ is_null($daysLeft) ? 'is-unset' : '' }}">
                @if(is_null($daysLeft))
                    {{ trans('student_dashboard.not_set') }}
                @elseif($daysLeft > 0)
                    {{ trans('student_dashboard.days', ['count' => $daysLeft]) }}
                @else
                    {{ trans('student_dashboard.' . ($daysLeft === 0 ? 'exam_today' : 'exam_passed')) }}
                @endif
            </strong>
        </button>
    </div>
</div>

<div class="sd-head is-tight"><h2><a href="/panel/learning-report">{{ trans('student_dashboard.radar_title') }}</a></h2></div>
@include('design_1.panel.dashboard.student_v2.includes.radar', ['scores' => $dashboard['radar']])
