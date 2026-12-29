@extends('design_1.panel.layouts.panel')

@push('styles_top')
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="/assets/design_1/css/edtika-student-dashboard.css?v=v32-3">
@endpush

@section('content')
    @php
        $hasFilter = !empty(array_filter($filters));
    @endphp
    <div class="sd sd-page">
        <section class="sd-surface sd-page-head">
            <div>
                <h1>{{ trans('student_dashboard.report_title') }}</h1>
                <p>{{ trans('student_dashboard.report_desc') }}@if(!empty($course)) · {{ $course['title'] }}@endif</p>
            </div>
            <a href="/panel" class="sd-btn">{{ trans('student_dashboard.back_to_dashboard') }}</a>
        </section>

        {{-- Hai khối chờ chức năng: dùng lại giao diện của dashboard --}}
        <div class="sd-report-grid">
            <section class="sd-surface">
                <div class="sd-head"><h2>{{ trans('student_dashboard.radar_title') }}</h2></div>
                @include('design_1.panel.dashboard.student_v2.includes.radar', ['scores' => null])
            </section>
            <section class="sd-surface">
                @include('design_1.panel.dashboard.student_v2.includes.review', ['review' => null, 'titleUrl' => '/panel/supplementary-practice'])
            </section>
        </div>

        @if(!empty($year))
            <section class="sd-surface" id="sdYear">
                <div class="sd-head">
                    <h2>{{ trans('student_dashboard.stats_title') }}</h2>
                    <p>{{ trans('student_dashboard.stats_month_desc') }}</p>
                </div>
                @include('design_1.panel.dashboard.student_v2.includes.year_chart')
            </section>
        @endif

        <section class="sd-surface" id="history">
            <div class="sd-head">
                <h2>{{ trans('student_dashboard.history_title') }}</h2>
                <p>{{ trans('student_dashboard.history_desc') }}</p>
            </div>

            <form method="get" action="/panel/learning-report#history" class="sd-filters">
                <select name="skill" aria-label="{{ trans('student_dashboard.filter_skill') }}">
                    <option value="">{{ trans('student_dashboard.filter_skill') }}</option>
                    @foreach(\App\Services\Dashboard\StudentTestHistoryService::SKILLS as $skill)
                        <option value="{{ $skill }}" @if(($filters['skill'] ?? '') === $skill) selected @endif>{{ ucfirst($skill) }}</option>
                    @endforeach
                </select>
                <select name="type" aria-label="{{ trans('student_dashboard.filter_type') }}">
                    <option value="">{{ trans('student_dashboard.filter_type') }}</option>
                    @foreach(\App\Services\Dashboard\StudentTestHistoryService::TYPES as $type)
                        <option value="{{ $type }}" @if(($filters['type'] ?? '') === $type) selected @endif>{{ trans('student_dashboard.type_' . $type) }}</option>
                    @endforeach
                </select>
                <select name="days" aria-label="{{ trans('student_dashboard.filter_time') }}">
                    <option value="">{{ trans('student_dashboard.filter_time') }}</option>
                    @foreach([7, 30, 90] as $days)
                        <option value="{{ $days }}" @if((int)($filters['days'] ?? 0) === $days) selected @endif>{{ trans('student_dashboard.filter_days', ['count' => $days]) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="sd-btn is-primary">{{ trans('student_dashboard.filter_apply') }}</button>
                @if($hasFilter)
                    <a href="/panel/learning-report#history" class="sd-btn">{{ trans('student_dashboard.filter_clear') }}</a>
                @endif
            </form>

            @forelse($attempts as $attempt)
                <div class="sd-history">
                    <div class="sd-history-main">
                        <b>{{ $attempt['title'] }}</b>
                        <small>{{ trans('student_dashboard.type_' . $attempt['type']) }} · {{ $attempt['date'] }}</small>
                    </div>
                    <div class="sd-history-skills">
                        @foreach($attempt['skills'] as $skill => $value)
                            <span class="sd-pill">{{ ucfirst($skill) }}: {{ $value }}</span>
                        @endforeach
                    </div>
                    <div class="sd-history-band"><small>{{ trans('student_dashboard.overall') }}</small><b>{{ $attempt['overall'] ?? '—' }}</b></div>
                    <a href="{{ $attempt['url'] }}" class="sd-btn">{{ trans('student_dashboard.history_view') }}</a>
                </div>
            @empty
                @include('design_1.panel.dashboard.student_v2.includes.empty', [
                    'icon' => 'pen',
                    'title' => trans('student_dashboard.' . ($hasFilter ? 'history_empty_filter' : 'history_empty')),
                    'text' => $hasFilter ? null : trans('student_dashboard.history_empty_hint'),
                    'url' => $hasFilter ? null : '/panel/ielts-tests/mock',
                    'action' => trans('student_dashboard.go_practice'),
                ])
            @endforelse

            @if($attempts->hasPages())
                <nav class="sd-pages">
                    @for($page = max(1, $attempts->currentPage() - 3); $page <= min($attempts->lastPage(), $attempts->currentPage() + 3); $page++)
                        <a href="{{ $attempts->url($page) }}#history" class="{{ $page === $attempts->currentPage() ? 'is-active' : '' }}" @if($page === $attempts->currentPage()) aria-current="page" @endif>{{ $page }}</a>
                    @endfor
                </nav>
            @endif
        </section>
    </div>
@endsection

@push('panel_modals')
    @include('design_1.panel.dashboard.student_v2.includes.icons')
@endpush
