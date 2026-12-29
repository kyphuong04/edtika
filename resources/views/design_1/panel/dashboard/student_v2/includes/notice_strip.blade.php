@php
    $notices = $dashboard['notices'];
    $hasUnread = collect($notices)->contains('unread', true);
@endphp

<div class="sd-notice" id="sdNotice">
    <button type="button" class="sd-notice-bell js-sd-notice-toggle" aria-expanded="false" aria-controls="sdNoticePop" aria-label="{{ trans('student_dashboard.open_notices') }}">
        <svg class="sd-ico"><use href="#sd-i-bell"></use></svg>
        <span class="sd-dot js-sd-notice-dot" @if(!$hasUnread) hidden @endif></span>
    </button>

    <div class="sd-notice-view">
        @if(empty($notices))
            <span class="sd-notice-none">{{ trans('student_dashboard.no_notices') }}</span>
        @else
            <div class="sd-notice-run">
                {{-- Lặp lại một lần để chữ chạy nối liền mạch --}}
                @foreach([false, true] as $isCopy)
                    <div class="sd-notice-group" @if($isCopy) aria-hidden="true" @endif>
                        @foreach($notices as $index => $notice)
                            <button type="button" class="js-sd-notice" data-index="{{ $index }}" @if($isCopy) tabindex="-1" @endif>{{ $notice['title'] }}</button>
                            <span aria-hidden="true">✦</span>
                        @endforeach
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <span class="sd-notice-brand" aria-hidden="true"><b>EDTIKA</b><small>NOTICE</small></span>

    <div class="sd-pop" id="sdNoticePop" hidden>
        <div class="sd-pop-head">
            <strong>{{ trans('student_dashboard.notices') }}</strong>
            <button type="button" class="sd-icon-btn js-sd-notice-toggle" aria-label="{{ trans('student_dashboard.close') }}"><svg class="sd-ico"><use href="#sd-i-close"></use></svg></button>
        </div>

        @forelse($notices as $index => $notice)
            <button type="button" class="sd-pop-row js-sd-notice" data-index="{{ $index }}">
                <span class="sd-pop-icon"><svg class="sd-ico"><use href="#sd-i-bell"></use></svg></span>
                <span class="sd-pop-text"><b>{{ $notice['title'] }}</b><small>{{ $notice['time'] }}</small></span>
                @if($notice['unread'])
                    <span class="sd-dot is-inline"></span>
                @endif
            </button>
        @empty
            <p class="sd-pop-none">{{ trans('student_dashboard.no_notices') }}</p>
        @endforelse

        <a href="/panel/notifications" class="sd-pop-more">{{ trans('student_dashboard.all_notices') }}</a>
    </div>
</div>
