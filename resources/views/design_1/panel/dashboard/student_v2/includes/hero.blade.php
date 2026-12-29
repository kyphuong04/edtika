@php
    $hero = $dashboard['hero'];
    $course = $dashboard['course'];
    $star = 'M20 0Q20 20 40 20Q20 20 20 40Q20 20 0 20Q20 20 20 0';
@endphp

<section class="sd-surface sd-hero">
    <div class="sd-hero-glass" aria-hidden="true"><i></i><i></i></div>

    <div class="sd-hero-text">
        <span class="sd-eyebrow">{{ trans('student_dashboard.eyebrow') }}</span>
        <h1>{{ $hero['greeting'] }}<span>{{ $dashboard['profile']['short_name'] }}!</span></h1>
        <p>{{ trans('student_dashboard.' . (empty($course) ? 'hero_no_course' : 'hero_text')) }}</p>

        <div class="sd-hero-row">
            @if(!empty($course))
                <div class="sd-hero-progress">
                    <div class="sd-hero-label">
                        <span title="{{ $course['title'] }}">{{ $course['title'] }}</span>
                        <b>{{ $hero['progress'] }}%</b>
                    </div>
                    <div class="sd-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $hero['progress'] }}" aria-label="{{ trans('student_dashboard.progress_of', ['course' => $course['title']]) }}">
                        <span style="width:{{ $hero['progress'] }}%"></span>
                    </div>
                </div>
            @endif
            <a href="{{ $hero['button_url'] }}" class="sd-btn is-primary is-lg" @if(!empty($hero['next'])) title="{{ $hero['next']['title'] }}" @endif>{{ $hero['button_text'] }}</a>
        </div>
    </div>

    <div class="sd-hero-art" aria-hidden="true">
        @for($i = 0; $i < 5; $i++)
            <svg class="sd-star" viewBox="0 0 40 40"><path d="{{ $star }}"/></svg>
        @endfor
        <img src="/assets/design_1/img/student-dashboard/mascot.webp" width="310" height="303" alt="">
    </div>
</section>
