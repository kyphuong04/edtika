@extends('design_1.panel.layouts.panel')

{{--
    Bảng điều khiển học viên theo demo V32 của khách.
    Dữ liệu: App\Services\Dashboard\StudentDashboardService (mô tả cấu trúc từng khối ở đó).
    Khối chưa có chức năng (review, stats, radar, ranking) tự hiện trạng thái trống khi dữ liệu rỗng.
--}}

@push('styles_top')
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="/assets/design_1/css/edtika-student-dashboard.css?v=v32-6">
@endpush

@section('content')
    <div class="sd">
        @if($dashboard['isPreview'])
            <p class="sd-sample"><b>{{ trans('student_dashboard.sample_data') }}</b> {{ trans('student_dashboard.sample_data_hint') }}</p>
        @endif

        <div class="sd-grid">
            <div class="sd-area-welcome">
                @include('design_1.panel.dashboard.student_v2.includes.notice_strip')
                @include('design_1.panel.dashboard.student_v2.includes.hero')
            </div>

            <section class="sd-surface sd-area-plan is-accent {{ ($dashboard['plan']['is_fixed'] and $dashboard['plan']['done'] === $dashboard['plan']['total']) ? 'is-complete' : '' }}" id="sdPlan">
                @include('design_1.panel.dashboard.student_v2.includes.plan')
            </section>

            <section class="sd-surface sd-area-review" id="sdReview">
                @include('design_1.panel.dashboard.student_v2.includes.review', ['review' => $dashboard['review'], 'titleUrl' => '/panel/supplementary-practice'])
            </section>

            <section class="sd-surface sd-area-stats" id="sdStats">
                @include('design_1.panel.dashboard.student_v2.includes.stats')
            </section>

            <section class="sd-surface sd-area-vocab" id="sdVocab">
                @include('design_1.panel.dashboard.student_v2.includes.vocabulary')
            </section>

            <section class="sd-surface sd-rail sd-area-profile" id="sdProfile">
                @include('design_1.panel.dashboard.student_v2.includes.profile')
            </section>

            <section class="sd-surface sd-rail sd-area-calendar" id="sdCalendar">
                @include('design_1.panel.dashboard.student_v2.includes.calendar')
            </section>

            <section class="sd-surface sd-rail sd-area-ranking" id="sdRanking">
                @include('design_1.panel.dashboard.student_v2.includes.ranking')
            </section>
        </div>
    </div>
@endsection

@push('panel_modals')
    <div class="sd-layer">
        @include('design_1.panel.dashboard.student_v2.includes.icons')
        @include('design_1.panel.dashboard.student_v2.includes.modals')
        @include('design_1.panel.dashboard.student_v2.includes.chat')
    </div>
@endpush

@push('scripts_bottom')
    {{-- Không dùng @json: directive này tách tham số theo dấu phẩy nên vỡ với mảng lồng nhau --}}
    <script type="application/json" id="sdData">{!! json_encode([
        'csrf' => csrf_token(),
        'locale' => app()->getLocale(),
        'notices' => $dashboard['notices'],
        'vocabulary' => $dashboard['vocabulary'],
        'calendar' => $dashboard['calendar'],
        'joinMinutes' => (int)config('student_dashboard.join_before_minutes', 15),
        'lang' => trans('student_dashboard'),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
    <script src="/assets/design_1/js/edtika-student-dashboard.js?v=v32-5"></script>
@endpush

@if(!empty($giftModal))
    @push('scripts_bottom2')
        <script>
            (function () {
                "use strict";

                handleFireSwalModal('{!! $giftModal !!}', 32)
            })(jQuery)
        </script>
    @endpush
@endif
