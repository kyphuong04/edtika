@php
    // Dùng header/footer EDTIKA như trang khóa học, tắt header/footer của theme Rocket LMS
    $appHeader = true;
    $appFooter = true;

    // Đơn mua khóa học: nút chính dẫn vào "Khóa học của tôi" / thử lại ở trang khóa học
    $statusBundle = optional($order->orderItems()->whereNotNull('bundle_id')->with('bundle')->first())->bundle;
@endphp

@extends("design_1.web.layouts.app")

@push("styles_top")
    <link rel="stylesheet" href="{{ getDesign1StylePath("system_status_pages") }}">
@endpush

@section("content")
    @include('design_1.web.includes.edtika_header')

    <section class="container mt-56 mb-104 position-relative">
        <div class="row justify-content-center">
            <div class="col-12 col-lg-8">
                <div class="system-status-page-section position-relative">
                    <div class="system-status-page-section__mask"></div>

                    <div class="position-relative d-flex-center flex-column bg-white rounded-32 px-24 px-lg-40 py-54 py-lg-100 text-center z-index-2">

                        @if($order->status === \App\Models\Order::$paid)
                            <div class="system-status-page-image">
                                <img src="/assets/design_1/img/cart/successful_payment.png" alt="{{ trans('update.successful_payment') }}" class="img-cover">
                            </div>

                            <h1 class="font-16 font-weight-bold mt-14">{{ trans('update.successful_payment') }}</h1>

                            <p class="font-14 text-gray-500 mt-4">{{ trans('update.successful_payment_hint') }}</p>

                            <div class="d-flex align-items-center gap-16 mt-16">
                                @if(!empty($statusBundle))
                                    <a href="/panel/courses/purchases" class="btn btn-primary btn-lg">{{ trans('bundle_payment.go_to_my_courses') }}</a>
                                @else
                                    <a href="/panel" class="btn btn-primary btn-lg">{{ trans('public.my_panel') }}</a>
                                @endif
                            </div>
                        @else
                            <div class="system-status-page-image">
                                <img src="/assets/design_1/img/cart/failed_payment.png" alt="{{ trans('update.failed_payment') }}" class="img-cover">
                            </div>

                            <h1 class="font-16 font-weight-bold mt-14">{{ trans('update.failed_payment') }}</h1>

                            <p class="font-14 text-gray-500 mt-4">{{ trans('update.failed_payment_hint') }}</p>

                            <div class="d-flex align-items-center gap-16 mt-16">
                                @if(!empty($statusBundle))
                                    <a href="{{ $statusBundle->getUrl() }}" class="btn btn-primary btn-lg">{{ trans('bundle_payment.try_again') }}</a>
                                @endif
                                <a href="/panel" class="btn {{ !empty($statusBundle) ? 'btn-outline-primary' : 'btn-primary' }} btn-lg">{{ trans('public.my_panel') }}</a>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>

    @include('design_1.web.includes.edtika_footer')
@endsection

@push('scripts_bottom')

@endpush
