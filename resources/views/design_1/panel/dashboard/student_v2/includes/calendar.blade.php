<div class="sd-head is-tight">
    <h2><a href="/panel/events">{{ trans('student_dashboard.calendar_title') }}</a></h2>
    <p>{{ trans('student_dashboard.calendar_desc') }}</p>
</div>

<div class="sd-cal-head">
    <strong class="js-sd-cal-label" aria-live="polite">{{ $dashboard['calendar']['label'] }}</strong>
    <button type="button" class="js-sd-cal-nav" data-dir="prev" aria-label="{{ trans('student_dashboard.prev_month') }}"><svg class="sd-ico"><use href="#sd-i-left"></use></svg></button>
    <button type="button" class="js-sd-cal-nav" data-dir="next" aria-label="{{ trans('student_dashboard.next_month') }}"><svg class="sd-ico"><use href="#sd-i-chevron"></use></svg></button>
</div>
<div class="sd-cal-week" aria-hidden="true">
    @foreach(explode(',', trans('student_dashboard.weekdays_short')) as $weekday)
        <span>{{ $weekday }}</span>
    @endforeach
</div>
<div class="sd-cal-grid js-sd-cal-grid"></div>
<p class="sd-cal-none js-sd-cal-none" hidden>{{ trans('student_dashboard.month_empty') }}</p>
