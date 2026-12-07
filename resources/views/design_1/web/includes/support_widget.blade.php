{{--
    Widget "Hỗ trợ" nổi ở góc phải dưới (mascot Edti + kênh Zalo OA / Facebook / Hotline).
    Cấu hình: Admin > Settings > General > tab "Floating CTA" (setting `floating_support_cta`).
    CSS: public/assets/design_1/css/edtika-support-widget.css
    JS : public/assets/design_1/js/edtika-support-widget.js
--}}
@php
    $supportSettings = getFloatingSupportCtaSettings();
    $supportSettings = is_array($supportSettings) ? $supportSettings : [];
    $supportIsEnglish = mb_strtolower(app()->getLocale()) === 'en';
    $supportEnabled = !isset($supportSettings['enabled']) || !empty($supportSettings['enabled']);

    $supportText = [
        'label' => !empty($supportSettings['support_label']) ? $supportSettings['support_label'] : ($supportIsEnglish ? 'Support' : 'Hỗ trợ'),
        'channels' => $supportIsEnglish ? 'Contact channels' : 'Kênh liên hệ',
        'zalo' => !empty($supportSettings['zalo_label']) ? $supportSettings['zalo_label'] : ($supportIsEnglish ? 'Chat on Zalo' : 'Chat qua Zalo'),
        'facebook' => !empty($supportSettings['facebook_label']) ? $supportSettings['facebook_label'] : ($supportIsEnglish ? 'Message us on Facebook' : 'Nhắn tin Facebook'),
        'phone' => $supportIsEnglish ? 'Call or text hotline' : 'Gọi / nhắn tin hotline',
        'call' => $supportIsEnglish ? 'Call now' : 'Gọi ngay',
        'sms' => $supportIsEnglish ? 'Send SMS' : 'Nhắn tin SMS',
        'copy' => $supportIsEnglish ? 'Copy number' : 'Sao chép số',
        'copied' => $supportIsEnglish ? 'Copied!' : 'Đã sao chép!',
    ];

    // --- Hotline: contact_phone -> site_phone -> contact_url (tel:) cũ ---
    $supportPhone = trim((string)($supportSettings['contact_phone'] ?? ''));
    if ($supportPhone === '') {
        $supportPhone = trim((string)getGeneralSettings('site_phone'));
    }
    if ($supportPhone === '' && !empty($supportSettings['contact_url']) && stripos($supportSettings['contact_url'], 'tel:') === 0) {
        $supportPhone = trim(substr($supportSettings['contact_url'], 4));
    }
    $supportPhoneDial = preg_replace('/(?!^\+)\D+/', '', $supportPhone);
    $supportSmsBody = trim((string)($supportSettings['sms_body'] ?? ''));
    if ($supportSmsBody === '') {
        $supportSmsBody = 'Tôi muốn tư vấn khóa học';
    }
    // "?&body=" mở được trên cả iOS lẫn Android
    $supportSmsHref = $supportPhoneDial !== '' ? ('sms:' . $supportPhoneDial . '?&body=' . rawurlencode($supportSmsBody)) : null;
    $supportTelHref = $supportPhoneDial !== '' ? ('tel:' . $supportPhoneDial) : null;

    // --- Chuẩn hoá ID / link: nhập ID thì ghép với $base, dán link https thì dùng nguyên ---
    $supportBuildLink = function ($raw, $base, array $stripPrefixes) {
        $raw = trim((string)$raw);
        if ($raw === '') {
            return null;
        }
        if (preg_match('~^https?://~i', $raw)) {
            return $raw;
        }
        foreach ($stripPrefixes as $prefix) {
            if (stripos($raw, $prefix) === 0) {
                $raw = substr($raw, strlen($prefix));
            }
        }
        $raw = trim($raw, " /@");

        return $raw !== '' ? $base . rawurlencode($raw) : null;
    };

    // Zalo OA: zalo_oa_id (mới) -> zalo_url (cũ, bỏ qua nếu chỉ là "https://zalo.me/")
    $supportZaloSource = $supportSettings['zalo_oa_id'] ?? '';
    if (trim((string)$supportZaloSource) === '' && !empty($supportSettings['zalo_url'])
        && !preg_match('~^https?://(www\.)?zalo\.me/?$~i', trim($supportSettings['zalo_url']))) {
        $supportZaloSource = $supportSettings['zalo_url'];
    }
    $supportZaloHref = $supportBuildLink($supportZaloSource, 'https://zalo.me/', ['zalo.me/', 'www.zalo.me/']);

    // Facebook: mở thẳng khung chat Messenger của Fanpage (m.me/<page>).
    // Dán link facebook.com/<tên trang> cũng tự đổi sang m.me/<tên trang>.
    $supportFacebookSource = trim((string)($supportSettings['facebook_page'] ?? ''));
    if (preg_match('~^https?://(?:www\.|m\.|web\.)?(?:facebook|fb)\.com/([A-Za-z0-9.\-]+)/?(?:\?.*)?$~i', $supportFacebookSource, $fbMatch)
        && strtolower($fbMatch[1]) !== 'profile.php') {
        $supportFacebookSource = $fbMatch[1];
    }
    $supportFacebookHref = $supportBuildLink($supportFacebookSource, 'https://m.me/', ['m.me/', 'facebook.com/', 'www.facebook.com/', 'fb.com/']);

    $supportImg = '/assets/design_1/img/support/';
@endphp

@if($supportEnabled && ($supportZaloHref || $supportFacebookHref || $supportTelHref))
    <div class="edtika-support" id="edtikaSupport"
         data-copied-text="{{ $supportText['copied'] }}"
         data-copy-text="{{ $supportText['copy'] }}">

        <ul class="edtika-support__channels" id="edtikaSupportChannels" aria-label="{{ $supportText['channels'] }}" aria-hidden="true" inert>
            @if($supportZaloHref)
                <li class="edtika-support__item">
                    <a class="edtika-support__channel" href="{{ $supportZaloHref }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $supportText['zalo'] }}" data-support-close>
                        <img src="{{ $supportImg }}zalo.png" alt="" width="64" height="64" loading="lazy" decoding="async">
                    </a>
                    <span class="edtika-support__tip" aria-hidden="true">{{ $supportText['zalo'] }}</span>
                </li>
            @endif

            @if($supportFacebookHref)
                <li class="edtika-support__item">
                    <a class="edtika-support__channel" href="{{ $supportFacebookHref }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $supportText['facebook'] }}" data-support-close>
                        <img src="{{ $supportImg }}facebook.png" alt="" width="64" height="64" loading="lazy" decoding="async">
                    </a>
                    <span class="edtika-support__tip" aria-hidden="true">{{ $supportText['facebook'] }}</span>
                </li>
            @endif

            @if($supportTelHref)
                <li class="edtika-support__item edtika-support__item--phone">
                    <button type="button" class="edtika-support__channel" data-support-phone aria-expanded="false" aria-controls="edtikaSupportPhone" aria-label="{{ $supportText['phone'] }}">
                        <img src="{{ $supportImg }}phone.png" alt="" width="64" height="64" loading="lazy" decoding="async">
                    </button>
                    <span class="edtika-support__tip" aria-hidden="true">{{ $supportText['phone'] }}</span>

                    <div class="edtika-support__phone" id="edtikaSupportPhone" role="group" aria-label="{{ $supportText['phone'] }}">
                        <div class="edtika-support__phone-number">{{ $supportPhone }}</div>
                        <a class="edtika-support__action is-primary" href="{{ $supportTelHref }}" data-support-close>{{ $supportText['call'] }}</a>
                        <a class="edtika-support__action" href="{{ $supportSmsHref }}" data-support-mobile-only data-support-close>{{ $supportText['sms'] }}</a>
                        <button type="button" class="edtika-support__action" data-support-desktop-only data-support-copy="{{ $supportPhone }}">{{ $supportText['copy'] }}</button>
                    </div>
                </li>
            @endif
        </ul>

        {{-- Mascot: bấm vào cũng thu gọn / mở rộng (nút chính bên dưới mới là nút cho bàn phím / trình đọc màn hình) --}}
        <div class="edtika-support__mascot" data-support-toggle aria-hidden="true">
            <img class="edtika-support__mascot-img is-wave" src="{{ $supportImg }}edti-wave.png" alt="" width="280" height="280" decoding="async">
            <img class="edtika-support__mascot-img is-wave-mobile" src="{{ $supportImg }}edti-wave-mobile.png" alt="" width="120" height="120" decoding="async">
            <img class="edtika-support__mascot-img is-happy" src="{{ $supportImg }}edti-happy.png" alt="" width="160" height="160" loading="lazy" decoding="async">
        </div>

        <button type="button" class="edtika-support__toggle" data-support-toggle aria-expanded="false" aria-controls="edtikaSupportChannels">
            <span class="edtika-support__toggle-label">{{ $supportText['label'] }}</span>
            <span class="edtika-support__toggle-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg>
            </span>
        </button>
    </div>

    <link rel="stylesheet" href="/assets/design_1/css/edtika-support-widget.css?v=1">
    <script src="/assets/design_1/js/edtika-support-widget.js?v=1" defer></script>
@endif
