{{-- Chat với Mentor: StudentSupportController (bảng supports, channel = chat). Ghi âm làm sau. --}}
@php $chat = $dashboard['chat']; @endphp

@if($chat['ready'])
    <button type="button" class="sd-bubble js-sd-chat-toggle" aria-expanded="false" aria-controls="sdChat" aria-label="{{ trans('student_dashboard.chat_open') }}" title="{{ trans('student_dashboard.chat_open') }}">
        <img src="/assets/design_1/img/student-dashboard/robot.webp" width="72" height="72" alt="" draggable="false">
        <span class="sd-bubble-badge js-sd-chat-badge" @if(empty($chat['unread'])) hidden @endif>{{ $chat['unread'] }}</span>
    </button>

    <div class="sd-chat" id="sdChat" role="dialog" aria-labelledby="sdChatTitle" hidden>
        <div class="sd-chat-head">
            <img src="/assets/design_1/img/student-dashboard/robot.webp" width="36" height="36" alt="">
            <div><strong id="sdChatTitle">{{ $chat['mentor'] ?: 'Mentor EDTIKA' }}</strong><small>{{ $dashboard['course']['title'] ?? trans('student_dashboard.chat_mentor') }}</small></div>
            <button type="button" class="sd-icon-btn js-sd-chat-toggle" aria-label="{{ trans('student_dashboard.close') }}"><svg class="sd-ico"><use href="#sd-i-close"></use></svg></button>
        </div>
        <div class="sd-msgs js-sd-chat-msgs" role="log" aria-live="polite" tabindex="0"></div>
        <p class="sd-error js-sd-error" role="alert" hidden></p>
        <form class="sd-chat-form js-sd-chat-form">
            <textarea name="message" rows="1" maxlength="5000" required placeholder="{{ trans('student_dashboard.chat_placeholder') }}" aria-label="{{ trans('student_dashboard.chat_placeholder') }}"></textarea>
            <button type="submit" class="sd-btn is-primary">{{ trans('student_dashboard.chat_send') }}</button>
        </form>
        <p class="sd-chat-note">{{ trans('student_dashboard.chat_retention', ['days' => config('student_dashboard.chat_days', 30)]) }}</p>
    </div>
@endif
