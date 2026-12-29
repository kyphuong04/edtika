@extends('design_1.panel.layouts.panel')

{{-- Trang riêng của "Luyện tập bổ sung": mới có giao diện, dữ liệu gắn sau (StudentDashboardService::review) --}}

@push('styles_top')
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="/assets/design_1/css/edtika-student-dashboard.css?v=v32-2">
@endpush

@section('content')
    <div class="sd sd-page">
        <section class="sd-surface sd-page-head">
            <div>
                <h1>{{ trans('student_dashboard.review_title') }}</h1>
                <p>{{ trans('student_dashboard.review_desc') }}@if(!empty($course)) · {{ $course['title'] }}@endif</p>
            </div>
            <a href="/panel" class="sd-btn">{{ trans('student_dashboard.back_to_dashboard') }}</a>
        </section>

        <section class="sd-surface">
            @include('design_1.panel.dashboard.student_v2.includes.empty', [
                'icon' => 'target',
                'title' => trans('student_dashboard.review_empty'),
                'text' => trans('student_dashboard.review_empty_hint'),
                'url' => '/panel/ielts-tests/mock',
                'action' => trans('student_dashboard.go_practice'),
            ])
        </section>
    </div>
@endsection

@push('panel_modals')
    @include('design_1.panel.dashboard.student_v2.includes.icons')
@endpush
