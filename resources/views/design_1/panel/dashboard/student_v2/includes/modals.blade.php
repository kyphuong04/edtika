@php $profile = $dashboard['profile']; @endphp

{{-- Khung nội dung chung: chi tiết thông báo, sự kiện --}}
<dialog class="sd-modal" id="sdInfoModal" aria-labelledby="sdInfoTitle">
    <div class="sd-modal-head">
        <div><span class="sd-eyebrow js-sd-info-eyebrow"></span><h2 id="sdInfoTitle"></h2></div>
        <button type="button" class="sd-icon-btn js-sd-close" aria-label="{{ trans('student_dashboard.close') }}"><svg class="sd-ico"><use href="#sd-i-close"></use></svg></button>
    </div>
    <div class="js-sd-info-body"></div>
</dialog>

{{-- Lưu từ vào Word List --}}
<dialog class="sd-modal" id="sdWordModal" aria-labelledby="sdWordTitle">
    <div class="sd-modal-head">
        <div><span class="sd-eyebrow">{{ trans('student_dashboard.save_word_title') }}</span><h2 id="sdWordTitle" lang="en"></h2></div>
        <button type="button" class="sd-icon-btn js-sd-close" aria-label="{{ trans('student_dashboard.close') }}"><svg class="sd-ico"><use href="#sd-i-close"></use></svg></button>
    </div>
    <p class="sd-modal-note">{{ trans('student_dashboard.save_word_hint') }}</p>
    <div class="sd-lists js-sd-lists"></div>
    <form class="sd-inline-form js-sd-new-list">
        <input type="text" name="name" maxlength="60" required placeholder="{{ trans('student_dashboard.new_list') }}" aria-label="{{ trans('student_dashboard.new_list') }}">
        <button type="submit" class="sd-btn">{{ trans('student_dashboard.create_list') }}</button>
    </form>
    <p class="sd-error js-sd-error" role="alert" hidden></p>
    <div class="sd-modal-foot">
        <button type="button" class="sd-btn js-sd-close">{{ trans('student_dashboard.cancel') }}</button>
        <button type="button" class="sd-btn is-primary js-sd-word-sync">{{ trans('student_dashboard.save') }}</button>
    </div>
</dialog>

{{-- Band mục tiêu + ngày thi --}}
<dialog class="sd-modal is-small" id="sdGoalModal" aria-labelledby="sdGoalTitle">
    <form class="js-sd-goal">
        <div class="sd-modal-head">
            <h2 id="sdGoalTitle">{{ trans('student_dashboard.goal_title') }}</h2>
            <button type="button" class="sd-icon-btn js-sd-close" aria-label="{{ trans('student_dashboard.close') }}"><svg class="sd-ico"><use href="#sd-i-close"></use></svg></button>
        </div>
        <label class="sd-field"><span>{{ trans('student_dashboard.aim_band') }}</span>
            <select name="aim_band">
                <option value="">—</option>
                @for($band = 4; $band <= 9; $band += 0.5)
                    <option value="{{ $band }}" @if((float)$profile['aim_band'] === (float)$band) selected @endif>{{ number_format($band, 1) }}</option>
                @endfor
            </select>
        </label>
        <label class="sd-field"><span>{{ trans('student_dashboard.exam_date') }}</span>
            <input type="date" name="mock_test_date" value="{{ $profile['exam_date'] }}">
        </label>
        <p class="sd-error js-sd-error" role="alert" hidden></p>
        <div class="sd-modal-foot">
            <button type="button" class="sd-btn js-sd-close">{{ trans('student_dashboard.cancel') }}</button>
            <button type="submit" class="sd-btn is-primary">{{ trans('student_dashboard.save') }}</button>
        </div>
    </form>
</dialog>

{{-- Hỗ trợ: gửi yêu cầu + lịch sử --}}
@if($dashboard['chat']['ready'])
    <dialog class="sd-modal is-wide" id="sdSupportModal" aria-labelledby="sdSupportTitle">
        <div class="sd-modal-head">
            <h2 id="sdSupportTitle">{{ trans('student_dashboard.support_popup_title') }}</h2>
            <button type="button" class="sd-icon-btn js-sd-close" aria-label="{{ trans('student_dashboard.close') }}"><svg class="sd-ico"><use href="#sd-i-close"></use></svg></button>
        </div>

        <div class="js-sd-support-home">
            <form class="js-sd-support-form">
                <label class="sd-field"><span>{{ trans('student_dashboard.support_to') }}</span><select name="target" required></select></label>
                <label class="sd-field"><span>{{ trans('student_dashboard.support_title') }}</span><input type="text" name="title" maxlength="190" required></label>
                <label class="sd-field"><span>{{ trans('student_dashboard.support_message') }}</span><textarea name="message" rows="4" maxlength="5000" required></textarea></label>
                <p class="sd-error js-sd-error" role="alert" hidden></p>
                <div class="sd-modal-foot is-center">
                    <button type="button" class="sd-btn js-sd-close">{{ trans('student_dashboard.close') }}</button>
                    <button type="submit" class="sd-btn is-primary">{{ trans('student_dashboard.support_send') }}</button>
                </div>
            </form>
            <div class="sd-tickets-head"><h3>{{ trans('student_dashboard.support_history') }}</h3><a href="/panel/support/tickets">{{ trans('student_dashboard.support_all') }}</a></div>
            <div class="sd-tickets js-sd-tickets"></div>
        </div>

        <div class="js-sd-support-detail" hidden>
            <button type="button" class="sd-btn sd-back js-sd-support-back"><svg class="sd-ico"><use href="#sd-i-left"></use></svg>{{ trans('student_dashboard.support_back') }}</button>
            <div class="sd-ticket-title"><div><b class="js-sd-ticket-title"></b><small class="js-sd-ticket-meta"></small></div><span class="sd-pill js-sd-ticket-status"></span></div>
            <div class="sd-msgs js-sd-ticket-msgs" tabindex="0" role="log"></div>
            <p class="sd-error js-sd-error" role="alert" hidden></p>
            <form class="sd-chat-form js-sd-ticket-form">
                <textarea name="message" rows="1" maxlength="5000" required placeholder="{{ trans('student_dashboard.chat_placeholder') }}" aria-label="{{ trans('student_dashboard.chat_placeholder') }}"></textarea>
                <button type="submit" class="sd-btn is-primary">{{ trans('student_dashboard.chat_send') }}</button>
            </form>
        </div>
    </dialog>
@endif

<div class="sd-toast js-sd-toast" role="status" aria-live="polite" hidden></div>
