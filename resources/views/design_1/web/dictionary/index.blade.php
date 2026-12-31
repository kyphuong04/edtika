@extends('design_1.web.layouts.app')

@php
    $appHeader = true;
    $appFooter = true;
    $floatingBar = null;
    $isEnglish = mb_strtolower(app()->getLocale()) === 'en';
    $nextLocale = $isEnglish ? 'vi' : 'en';
    $nextLocaleLabel = $nextLocale === 'en' ? 'ENG' : 'VIE';
    $langSwitchClass = $nextLocale === 'en' ? 'is-next-eng' : 'is-next-vie';
    $isHomeActive = request()->path() === '/';
    $isClassesActive = request()->is('classes') || request()->is('classes/*');
    $isPlacementActive = request()->is('placement-test') || request()->is('placement-test/*');
    $isMockActive = request()->is('panel/ielts-tests/mock') || request()->is('panel/ielts-tests/mock/*');
    $isDictionaryActive = request()->is('dictionary') || request()->is('dictionary/*') || request()->is('panel/dictionary') || request()->is('panel/dictionary/*');
    $isNewsActive = request()->is('blog') || request()->is('blog/*');
    $isGuestDictionary = !auth()->check();
    $wordListPacks = $wordListPacks ?? collect();
    // Dữ liệu modal chi tiết pack cho JS (key → tên, mô tả, các bộ từ + giá)
    $wordListPacksForJs = $wordListPacks->keyBy('key')->map(function ($pack) {
        return collect($pack)->only(['name', 'description', 'level', 'skill', 'word_count', 'topic_count', 'price', 'sets']);
    });
@endphp

@push('styles_top')
<style>
    :root {
        --edtika-primary: #511D99;
        --edtika-text: #101014;
        --edtika-page-bg-1: #ecebf3;
        --edtika-page-bg-2: #eaf4f1;
        --edtika-blob-start: rgba(134, 34, 255, 0.34);
        --edtika-blob-end: rgba(60, 225, 97, 0.34);
    }

    .edtika-homepage {
        min-height: 100vh;
        background: linear-gradient(180deg, var(--edtika-page-bg-1) 0%, #edf0f6 62%, var(--edtika-page-bg-2) 100%);
        overflow: hidden;
        width: 100vw;
        margin-left: calc(50% - 50vw);
        margin-right: calc(50% - 50vw);
    }

    .edtika-homepage__container {
        width: 100%;
        max-width: 1312px;
        margin: 0 auto;
        padding: 0 28px;
        min-height: 100vh;
        display: flex;
        flex-direction: column;
    }

    .edtika-homepage__header {
        height: 106px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
    }

    .edtika-homepage__brand {
        margin: 0;
        font-size: 54px;
        line-height: 1;
        font-weight: 900;
        letter-spacing: -0.02em;
        color: var(--edtika-primary);
    }

    .edtika-homepage__nav {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 24px;
        flex: 1 1 auto;
        margin: 0 24px;
    }

    .edtika-homepage__nav-link {
        color: var(--edtika-text);
        font-size: 18px;
        line-height: 1.2;
        font-weight: 700;
        text-decoration: none;
        white-space: nowrap;
    }

    .edtika-homepage__nav-link:hover,
    .edtika-homepage__nav-link:focus {
        color: var(--edtika-text);
        text-decoration: none;
        opacity: 0.86;
    }

    .edtika-homepage__nav-link.is-active {
        font-weight: 900;
        opacity: 1;
        color: #111118;
    }

    .edtika-homepage__actions {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-shrink: 0;
    }

    .edtika-lang-switch {
        position: relative;
        width: 80px;
        height: 44px;
        border: 2px solid #d8cdea;
        border-radius: 999px;
        background: #fff;
        box-shadow: 0 8px 18px rgba(33, 24, 56, 0.12);
        overflow: hidden;
        padding-left: 8px;
    }

    .edtika-lang-switch__form {
        display: block;
        height: 100%;
    }

    .edtika-lang-switch__thumb {
        position: absolute;
        top: 5px;
        left: 5px;
        width: 30px;
        height: 30px;
        border-radius: 50%;
        background: var(--edtika-primary);
        transition: left 0.2s ease, right 0.2s ease;
        z-index: 2;
    }

    .edtika-lang-switch.is-next-vie .edtika-lang-switch__thumb {
        left: auto;
        right: 5px;
    }

    .edtika-lang-switch__button {
        width: 100%;
        height: 100%;
        border: 0;
        background: transparent;
        color: var(--edtika-primary);
        font-size: 14px;
        font-weight: 700;
        cursor: pointer;
        position: relative;
        display: flex;
        align-items: center;
        z-index: 3;
        letter-spacing: 0.01em;
    }

    .edtika-lang-switch.is-next-eng .edtika-lang-switch__button {
        justify-content: flex-end;
        padding-right: 9px;
        padding-left: 44px;
    }

    .edtika-lang-switch.is-next-vie .edtika-lang-switch__button {
        justify-content: flex-start;
        padding-left: 8px;
        padding-right: 48px;
    }

    .edtika-login-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        height: 50px;
        border-radius: 999px;
        background: var(--edtika-primary);
        color: #fff;
        text-decoration: none;
        font-size: 16px;
        font-weight: 700;
        border: 0;
        transition: opacity 0.2s ease;
        padding: 0 24px;
    }

    .edtika-user-avatar-btn {
        width: 50px;
        height: 50px;
        border-radius: 50%;
        padding: 0;
        overflow: hidden;
        border: 2px solid rgba(255, 255, 255, 0.9);
        box-shadow: 0 8px 18px rgba(33, 24, 56, 0.18);
        background: #fff;
        flex-shrink: 0;
    }

    .edtika-user-avatar-btn__image {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }

    .public-dictionary-page {
        padding: 34px 0 56px;
        flex: 1 0 auto;
    }

    .dictionary-container {
        max-width: 980px;
        margin: 0 auto;
    }

    .edtika-footer {
        position: relative;
        isolation: isolate;
        margin-top: auto;
        overflow: hidden;
        width: 100vw;
        margin-left: calc(50% - 50vw);
        margin-right: calc(50% - 50vw);
    }

    .edtika-footer::before,
    .edtika-footer::after {
        content: "";
        position: absolute;
        pointer-events: none;
        z-index: -1;
        filter: blur(68px);
        background: linear-gradient(136deg, var(--edtika-blob-start), var(--edtika-blob-end));
        opacity: 0.62;
    }

    .edtika-footer::before {
        width: 640px;
        height: 330px;
        left: -210px;
        top: 120px;
        border-radius: 55% 45% 58% 42% / 48% 39% 61% 52%;
        transform: rotate(-12deg);
    }

    .edtika-footer::after {
        width: 640px;
        height: 350px;
        right: -220px;
        top: 120px;
        border-radius: 38% 62% 46% 54% / 62% 43% 57% 38%;
        transform: rotate(13deg);
    }

    .edtika-footer__top {
        display: grid;
        grid-template-columns: minmax(340px, 1.02fr) minmax(740px, 1.98fr);
        gap: 132px;
        align-items: start;
        padding: 56px 28px 30px;
        max-width: 1312px;
        margin: 0 auto;
    }

    .edtika-footer__right {
        display: grid;
        grid-template-columns: 1fr 1fr 1.25fr;
        gap: 56px;
        align-items: start;
    }

    .edtika-footer__brand {
        font-size: 42px;
        line-height: 1;
        margin: 0;
        color: #511D99;
        font-weight: 900;
        letter-spacing: -0.02em;
    }

    .edtika-footer__description {
        margin-top: 22px;
        margin-bottom: 0;
        font-size: 18px;
        line-height: 1.5;
        color: #26262f;
        max-width: 430px;
    }

    .edtika-footer__column-title {
        margin: 0;
        font-size: 24px;
        line-height: 1.2;
        font-weight: 800;
        color: #111118;
    }

    .edtika-footer__title-mark {
        display: block;
        margin-top: 5px;
        width: 28px;
        height: 4px;
        border-radius: 999px;
        background: #511D99;
    }

    .edtika-footer__list {
        margin: 22px 0 0;
        padding: 0;
        list-style: none;
    }

    .edtika-footer__list li {
        margin: 0 0 14px;
        font-size: 16px;
        line-height: 1.35;
        color: #1f1f27;
    }

    .edtika-footer__list a {
        text-decoration: none;
        color: inherit;
    }

    .edtika-footer__list a:hover,
    .edtika-footer__list a:focus {
        color: #511D99;
    }

    .edtika-footer__contact-row {
        margin-top: 20px;
    }

    .edtika-footer__contact-row:first-child {
        margin-top: 22px;
    }

    .edtika-footer__contact-label {
        margin: 0;
        font-size: 16px;
        line-height: 1.25;
        font-weight: 800;
        color: #101018;
    }

    .edtika-footer__contact-value {
        margin-top: 8px;
        margin-bottom: 0;
        font-size: 16px;
        line-height: 1.45;
        color: #1f1f27;
    }

    .edtika-footer__bottom {
        padding: 24px 28px 22px;
        display: grid;
        grid-template-columns: 1fr auto 1fr;
        align-items: center;
        gap: 16px;
        position: relative;
        max-width: 1312px;
        margin: 0 auto;
    }

    .edtika-footer__bottom::before {
        content: '';
        position: absolute;
        left: 50%;
        transform: translateX(-50%);
        top: 0;
        width: 100vw;
        height: 1px;
        background: rgba(16, 16, 20, 0.16);
    }

    .edtika-footer__copyright {
        margin: 0;
        font-size: 16px;
        color: #21212a;
    }

    .edtika-footer__copyright-brand {
        color: #511D99;
        font-weight: 700;
    }

    .edtika-footer__social {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
    }

    .edtika-footer__social-link {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        text-decoration: none;
        color: #fff;
        background: #511D99;
    }

    .edtika-footer__social-link svg {
        width: 13px;
        height: 13px;
        color: #fff;
    }

    .edtika-footer__policies {
        margin: 0;
        text-align: right;
        font-size: 16px;
        color: #1f1f27;
    }

    .edtika-footer__dot {
        display: inline-block;
        margin: 0 6px;
        color: #511D99;
    }

    @media (max-width: 991px) {
        .edtika-homepage__container {
            padding: 0 16px;
        }

        .edtika-homepage__header {
            height: auto;
            flex-wrap: wrap;
            padding: 22px 0 8px;
        }

        .edtika-homepage__brand {
            font-size: 40px;
        }

        .edtika-homepage__nav {
            order: 3;
            width: 100%;
            justify-content: flex-start;
            overflow-x: auto;
            gap: 18px;
            margin: 0;
            padding-bottom: 6px;
        }

        .edtika-homepage__nav-link {
            font-size: 16px;
        }

        .edtika-homepage__actions {
            margin-left: auto;
        }

        .public-dictionary-page {
            padding: 22px 0 40px;
        }

        .edtika-footer__top {
            grid-template-columns: 1fr;
            gap: 24px;
            padding: 24px 16px 16px;
        }

        .edtika-footer__right {
            grid-template-columns: 1fr;
            gap: 20px;
        }

        .edtika-footer__bottom {
            grid-template-columns: 1fr;
            text-align: left;
            gap: 10px;
            padding: 16px;
        }

        .edtika-footer__policies {
            text-align: left;
        }
    }


    /* ═══ Lấy từ trang học viên (panel/dictionary/index_new): Dictionary Hub, modal ═══ */
    .pq-modal {
        position: fixed;
        inset: 0;
        z-index: 99998;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 16px;
    }
    .pq-modal.is-open { display: flex; }
    .pq-modal__backdrop {
        position: absolute;
        inset: 0;
        background: rgba(30, 20, 60, .35);
        backdrop-filter: blur(3px);
        -webkit-backdrop-filter: blur(3px);
    }
    .pq-modal__dialog {
        position: relative;
        width: 100%;
        max-height: calc(100vh - 32px);
        overflow-y: auto;
        background: #fff;
        border-radius: 14px;
        box-shadow: 0 24px 60px rgba(40, 16, 90, .25);
    }
    /* ═════════════════════════════════════════════════════════
     * Dictionary Hub (dh-*) + Word List dạng folder (wf-*)
     * ═════════════════════════════════════════════════════════ */
    :root {
        --dh-primary: #5B2A86;
        --dh-primary-dark: #4A2170;
        --dh-soft: #EFE9F8;
        --dh-softer: #F7F4FC;
        --dh-border: #E3DEEE;
        --dh-text: #2E2A3B;
        --dh-muted: #6E6783;
    }

    .dh-card {
        background: #fff;
        border: 1px solid var(--dh-border);
        border-radius: 20px;
        padding: 24px 24px 22px;
        margin-bottom: 20px;
        box-shadow: 0 10px 30px rgba(60, 30, 110, .05);
    }
    .dh-title {
        margin: 0;
        font-size: 30px;
        font-weight: 800;
        line-height: 1.1;
        letter-spacing: -.01em;
        color: var(--dh-primary);
    }
    .dh-sub { margin: 6px 0 0; font-size: 13px; color: var(--dh-muted); }
    .dh-label {
        display: block;
        margin: 18px 0 8px;
        font-size: 13px;
        font-weight: 700;
        color: var(--dh-primary);
    }

    .dh-search { position: relative; display: flex; gap: 10px; margin: 0; }
    .dh-search__field {
        position: relative;
        flex: 1;
        min-width: 0;
        display: flex;
        align-items: center;
        height: 46px;
        padding: 0 8px 0 14px;
        border: 1px solid #D9D3E6;
        border-radius: 12px;
        background: #fff;
        transition: border-color .2s, box-shadow .2s;
    }
    .dh-search__field:focus-within { border-color: var(--dh-primary); box-shadow: 0 0 0 3px rgba(91, 42, 134, .12); }
    .dh-search__icon { display: inline-flex; color: #8E879E; margin-right: 10px; flex-shrink: 0; }
    .dh-search__icon svg, .wf-search__icon svg { width: 18px; height: 18px; }
    .dh-search__input {
        flex: 1;
        min-width: 0;
        height: 100%;
        border: none;
        outline: none;
        background: transparent;
        font-size: 15px;
        color: var(--dh-text);
    }
    .dh-search__input::placeholder { color: #8E879E; }
    .dh-search__clear {
        flex-shrink: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 30px;
        height: 30px;
        border: none;
        border-radius: 50%;
        background: transparent;
        color: #8E879E;
        cursor: pointer;
    }
    .dh-search__clear:hover { background: var(--dh-softer); color: var(--dh-primary); }
    .dh-search__btn {
        flex-shrink: 0;
        height: 46px;
        padding: 0 20px;
        border: none;
        border-radius: 12px;
        background: var(--dh-primary);
        color: #fff;
        font-size: 14px;
        font-weight: 700;
        white-space: nowrap;
        cursor: pointer;
        transition: background .2s, opacity .2s;
    }
    .dh-search__btn:hover { background: var(--dh-primary-dark); }
    .dh-search__btn:disabled { opacity: .7; cursor: progress; }

    /* Lịch sử tìm kiếm */
    .dh-history {
        position: absolute;
        top: calc(100% + 8px);
        left: 0;
        right: 0;
        z-index: 60;
        max-height: 360px;
        overflow-y: auto;
        padding: 8px;
        background: #fff;
        border: 1px solid var(--dh-border);
        border-radius: 14px;
        box-shadow: 0 16px 40px rgba(40, 20, 80, .14);
    }
    .dh-history[hidden] { display: none; }
    .dh-history__head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 6px 10px 8px;
        font-size: 12px;
        font-weight: 700;
        letter-spacing: .04em;
        text-transform: uppercase;
        color: var(--dh-muted);
    }
    .dh-history__clear-all {
        border: none;
        background: transparent;
        color: var(--dh-primary);
        font-size: 12px;
        font-weight: 700;
        text-transform: none;
        letter-spacing: 0;
        cursor: pointer;
        padding: 2px 4px;
    }
    .dh-history__item {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 0 6px 0 10px;
        border-radius: 10px;
        cursor: pointer;
    }
    .dh-history__item:hover,
    .dh-history__item.is-active { background: var(--dh-softer); }
    .dh-history__icon { display: inline-flex; color: #A49DB4; flex-shrink: 0; }
    .dh-history__text {
        flex: 1;
        min-width: 0;
        padding: 9px 0;
        font-size: 14px;
        color: var(--dh-text);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .dh-history__text mark { background: transparent; color: var(--dh-primary); font-weight: 700; padding: 0; }
    .dh-history__remove {
        flex-shrink: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 30px;
        height: 30px;
        border: none;
        border-radius: 50%;
        background: transparent;
        color: #A49DB4;
        cursor: pointer;
    }
    .dh-history__remove:hover { background: #fff; color: #E11D48; }
    /* Gợi ý từ khi gõ */
    .dh-history__head + .dh-history__item, .dh-history__item + .dh-history__head { margin-top: 0; }
    .dh-history__item + .dh-history__head { margin-top: 6px; padding-top: 10px; border-top: 1px solid var(--dh-border); }
    .dh-history__item--suggest { padding-right: 10px; }
    .dh-history__meaning {
        flex: 0 1 45%;
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        text-align: right;
        font-size: 13px;
        color: var(--dh-muted);
    }
    .dh-history__tag {
        flex-shrink: 0;
        padding: 2px 8px;
        border-radius: 999px;
        background: var(--dh-softer);
        font-size: 11px;
        font-weight: 600;
        color: var(--dh-primary);
        white-space: nowrap;
    }
    .dh-history__item.is-active .dh-history__tag { background: #fff; }
    .dh-history__loading { padding: 8px 10px 10px; font-size: 13px; color: var(--dh-muted); }
    @media (max-width: 575.98px) {
        .dh-history__tag { display: none; }
        .dh-history__meaning { flex-basis: 50%; }
    }

    /* Banner (trạng thái chưa tra) */
    .dh-banner {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 24px;
        min-height: 160px;
        margin-top: 16px;
        padding: 20px 32px;
        background: #F6F3FB;
        border: 1px solid var(--dh-border);
        border-radius: 16px;
        overflow: hidden;
    }
    .dh-banner.hidden { display: none !important; }
    .dh-banner__title { margin: 0; font-size: 24px; font-weight: 800; line-height: 1.3; color: #8A7AA3; }
    .dh-banner__sub { margin: 10px 0 0; font-size: 13px; color: #A69CB8; }
    .dh-banner__img { flex-shrink: 0; height: 130px; width: auto; user-select: none; pointer-events: none; }

    /* Kết quả */
    .dh-results { margin-top: 16px; display: flex; flex-direction: column; gap: 14px; }
    .dh-results.hidden { display: none !important; }
    .dh-entry {
        padding: 20px 22px;
        background: #fff;
        border: 1px solid var(--dh-border);
        border-radius: 16px;
    }
    .dh-entry__head { display: flex; align-items: center; flex-wrap: wrap; gap: 8px 12px; }
    .dh-entry__word {
        margin: 0 4px 0 0;
        font-size: 34px;
        font-weight: 900;
        line-height: 1;
        letter-spacing: -.02em;
        color: var(--dh-primary);
        word-break: break-word;
    }
    .dh-entry__pos {
        display: inline-flex;
        align-items: center;
        padding: 4px 12px;
        border-radius: 999px;
        background: var(--dh-soft);
        color: var(--dh-primary);
        font-size: 12px;
        font-weight: 700;
        white-space: nowrap;
    }
    .dh-entry__ipa { font-size: 15px; color: #3F3A4D; }
    .dh-entry__audio {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 30px;
        height: 30px;
        border: none;
        border-radius: 50%;
        background: var(--dh-soft);
        color: var(--dh-primary);
        cursor: pointer;
        transition: transform .15s;
    }
    .dh-entry__audio:hover { transform: scale(1.06); }
    .dh-entry__audio.playing { background: var(--dh-primary); color: #fff; }
    .dh-entry__level {
        margin-left: auto;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 46px;
        padding: 4px 12px;
        border: 1.5px solid var(--dh-primary);
        border-radius: 999px;
        color: var(--dh-primary);
        font-size: 13px;
        font-weight: 800;
    }
    .dh-entry__meaning { margin: 14px 0 0; font-size: 16px; font-weight: 700; color: var(--dh-primary); }
    .dh-entry__def { margin: 6px 0 0; font-size: 14px; line-height: 1.6; color: var(--dh-muted); }
    .dh-entry__section { margin: 16px 0 8px; font-size: 15px; font-weight: 700; color: var(--dh-primary); }
    .dh-entry__colloc {
        padding: 12px 16px;
        background: #F5F1FB;
        border-radius: 12px;
        font-size: 14px;
        line-height: 1.6;
        color: #3F3A4D;
    }
    .dh-entry__colloc p { margin: 0; }
    .dh-entry__colloc p + p { margin-top: 8px; font-style: italic; color: #7C7391; }
    .dh-entry__examples { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 8px; }
    .dh-entry__example { display: flex; align-items: flex-start; gap: 10px; }
    .dh-entry__num {
        flex: 0 0 28px;
        height: 28px;
        margin-top: 4px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        background: var(--dh-soft);
        color: var(--dh-primary);
        font-size: 13px;
        font-weight: 700;
    }
    .dh-entry__example-text {
        flex: 1;
        min-width: 0;
        padding: 8px 14px;
        border-radius: 10px;
        background: var(--dh-softer);
        font-size: 14px;
        line-height: 1.5;
        color: var(--dh-text);
    }
    .dh-entry__example-text strong { color: var(--dh-primary); }
    .dh-entry__syn { margin: 12px 0 0; font-size: 13px; color: var(--dh-muted); }
    .dh-entry__syn strong { color: var(--dh-primary); }
    .dh-entry__save {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        margin-top: 16px;
        padding: 8px 16px;
        border: none;
        border-radius: 999px;
        background: var(--dh-primary);
        color: #fff;
        font-size: 13px;
        font-weight: 700;
        cursor: pointer;
        transition: background .2s;
    }
    .dh-entry__save:hover { background: var(--dh-primary-dark); }
    .dh-entry__save.is-saved { background: #16A34A; }

    .dh-state {
        padding: 22px 20px;
        background: #fff;
        border: 1px solid var(--dh-border);
        border-radius: 16px;
        text-align: center;
        color: var(--dh-muted);
        font-size: 14px;
    }
    .dh-state strong { color: var(--dh-primary); }
    .dh-state__title { margin: 0 0 6px; font-size: 16px; font-weight: 700; color: var(--dh-primary); }
    .dh-skeleton { height: 18px; border-radius: 8px; background: linear-gradient(90deg, #F1EDF8 25%, #E7E1F3 50%, #F1EDF8 75%); background-size: 200% 100%; animation: dhShimmer 1.2s linear infinite; }
    .dh-skeleton + .dh-skeleton { margin-top: 14px; }
    @keyframes dhShimmer { from { background-position: 200% 0; } to { background-position: -200% 0; } }

    /* ── Modal lưu từ / tạo Word List ── */
    .pq-modal__dialog.dh-modal {
        max-width: 480px;
        padding: 24px 26px 24px;
        border: 1px solid var(--dh-primary);
        border-radius: 16px;
    }
    .dh-modal__close {
        position: absolute;
        top: 14px;
        right: 14px;
        width: 32px;
        height: 32px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid var(--dh-border);
        border-radius: 50%;
        background: #fff;
        color: var(--dh-primary);
        cursor: pointer;
    }
    .dh-modal__title { margin: 0 40px 0 0; font-size: 20px; font-weight: 800; color: var(--dh-primary); }
    .dh-modal__sub { margin: 10px 0 0; font-size: 14px; color: var(--dh-muted); word-break: break-word; }
    .dh-modal__sub strong { color: var(--dh-text); }
    .dh-modal__label { display: block; margin: 16px 0 6px; font-size: 13px; font-weight: 700; color: var(--dh-primary); }
    .dh-modal__optional { font-weight: 500; color: var(--dh-muted); }
    .dh-modal__select,
    .dh-modal__input {
        box-sizing: border-box;
        display: block;
        width: 100%;
        height: 44px;
        padding: 0 12px;
        border: 1px solid #D9D3E6;
        border-radius: 10px;
        background: #fff;
        color: var(--dh-text);
        font-family: inherit;
        font-size: 14px;
        outline: none;
    }
    .dh-modal__textarea { height: auto; padding: 10px 12px; font-size: 14px; resize: vertical; }
    .dh-modal__select:focus,
    .dh-modal__input:focus { border-color: var(--dh-primary); box-shadow: 0 0 0 3px rgba(91, 42, 134, .12); }
    .dh-modal__link {
        margin-top: 8px;
        padding: 0;
        border: none;
        background: transparent;
        color: var(--dh-primary);
        font-size: 13px;
        font-weight: 700;
        cursor: pointer;
    }
    .dh-modal__link:hover { text-decoration: underline; }
    .dh-modal__link.hidden { display: none !important; }
    .dh-modal__msg { margin: 12px 0 0; padding: 8px 12px; border-radius: 8px; font-size: 13px; }
    .dh-modal__msg.is-success { background: #ECFDF5; color: #15803D; }
    .dh-modal__msg.is-error { background: #FFF1F2; color: #E11D48; }
    .dh-modal__submit {
        display: block;
        width: 100%;
        height: 44px;
        margin-top: 20px;
        border: none;
        border-radius: 999px;
        background: var(--dh-primary);
        color: #fff;
        font-size: 14px;
        font-weight: 700;
        cursor: pointer;
    }
    .dh-modal__submit:hover { background: var(--dh-primary-dark); }
    .dh-modal__submit:disabled { opacity: .55; cursor: not-allowed; }

    @media (max-width: 767.98px) {
        .dh-card { padding: 18px 16px; border-radius: 16px; }
        .dh-title { font-size: 24px; }
        .dh-search { flex-direction: column; }
        /* Dropdown lịch sử nằm dưới cả nút "Tra từ", không che nút */
        .dh-search__field { position: static; }
        .dh-search__field, .dh-search__btn { height: 44px; }
        .dh-banner { padding: 16px 18px; min-height: 0; }
        .dh-banner__title { font-size: 18px; }
        .dh-banner__img { height: 80px; }
        .dh-entry { padding: 16px; }
        .dh-entry__word { font-size: 28px; }
        .dh-entry__level { margin-left: 0; }
        .dh-banner__title br { display: none; }
        .dh-banner { gap: 12px; }
    }

    /* ═════════════════════════════════════════════════════════
     * Trang /dictionary công khai (pd-*): hero, khung, lối tắt, Word List Pack (wp-*)
     * ═════════════════════════════════════════════════════════ */
    .pd-page .hidden,
    .pq-modal .hidden { display: none !important; }
    .pd-page .dictionary-container { max-width: none; display: flex; flex-direction: column; gap: 26px; }

    .pd-hero {
        position: relative;
        padding: 72px 24px 66px;
        border: 1px solid #ece8f5;
        border-radius: 32px;
        background: #fff;
        text-align: center;
        box-shadow: 0 18px 50px rgba(60, 30, 110, .06);
        overflow: hidden;
    }
    .pd-hero__title {
        margin: 0;
        font-size: clamp(36px, 5.2vw, 78px);
        font-weight: 800;
        line-height: 1.05;
        letter-spacing: -.02em;
        color: #1b1530;
    }
    .pd-hero__title span { color: var(--dh-primary); }
    .pd-hero__sub { max-width: 920px; margin: 18px auto 0; font-size: 17px; line-height: 1.55; color: var(--dh-muted); }
    .pd-hero__spark { position: absolute; color: #c9b5ea; pointer-events: none; }
    .pd-hero__spark--1 { top: 22%; left: 12%; }
    .pd-hero__spark--2 { top: 23%; right: 11%; color: #b49ce0; }
    .pd-hero__spark--3 { bottom: 22%; right: 24%; }

    /* Khung viền đôi bao từng khối (giống mockup) */
    .pd-shell {
        padding: 8px;
        border: 1px solid #e8e2f3;
        border-radius: 32px;
        background: #fff;
        box-shadow: 0 18px 50px rgba(60, 30, 110, .05);
    }
    .pd-shell > .dh-card,
    .pd-shell > .pd-pack {
        margin: 0;
        padding: 30px 26px 28px;
        border: 1px solid #f1edf8;
        border-radius: 26px;
        box-shadow: none;
    }

    /* Dictionary Hub cỡ lớn cho trang công khai */
    .pd-page .dh-title { font-size: clamp(30px, 3.6vw, 52px); letter-spacing: -.015em; }
    .pd-page .dh-sub { font-size: 15px; }
    .pd-page .dh-label { font-size: 15px; margin-top: 24px; }
    .pd-page .dh-search__field { height: 60px; padding-left: 22px; border-radius: 14px; }
    .pd-page .dh-search__icon svg { width: 22px; height: 22px; }
    .pd-page .dh-search__input { font-size: 18px; }
    .pd-page .dh-search__btn { height: 60px; min-width: 150px; padding: 0 28px; border-radius: 14px; font-size: 17px; }
    .pd-page .dh-banner { margin-top: 18px; padding: 44px 56px; min-height: 230px; border-radius: 26px; }
    .pd-page .dh-banner__title { font-size: clamp(24px, 2.6vw, 40px); }
    .pd-page .dh-banner__sub { font-size: 16px; }
    .pd-page .dh-banner__img { height: 190px; }

    .pd-quick { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 22px; margin-top: 14px; }
    .pd-quick__link {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 0;
        border: none;
        background: transparent;
        font-size: 15px;
        font-weight: 700;
        color: var(--dh-primary);
        text-decoration: none;
        cursor: pointer;
    }
    .pd-quick__link:hover { color: var(--dh-primary-dark); text-decoration: underline; }
    .pd-quick__hint { font-size: 13px; color: var(--dh-muted); }
    .pd-quick__hint:empty { display: none; }

    .pd-banner__guest { max-width: 560px; margin: 12px 0 0; font-size: 14px; line-height: 1.55; color: var(--dh-muted); }
    .pd-link-btn {
        padding: 0;
        border: none;
        background: transparent;
        font: inherit;
        font-weight: 700;
        color: var(--dh-primary);
        text-decoration: underline;
        cursor: pointer;
    }

    /* Ô tạo Word List mới trong modal lưu từ */
    .pd-newfolder { display: flex; gap: 8px; margin-top: 10px; }
    .pd-newfolder .dh-modal__input { flex: 1; }
    .pd-newfolder__btn {
        flex-shrink: 0;
        height: 44px;
        padding: 0 18px;
        border: 1px solid var(--dh-primary);
        border-radius: 10px;
        background: #fff;
        color: var(--dh-primary);
        font-weight: 700;
        cursor: pointer;
    }
    .pd-newfolder__btn:disabled { opacity: .6; cursor: progress; }

    /* ── WORD LIST PACK ── */
    .pd-pack { background: #fff; }
    .pd-pack__title {
        margin: 0;
        font-size: clamp(30px, 3.8vw, 58px);
        font-weight: 800;
        line-height: 1.05;
        letter-spacing: -.02em;
        color: var(--dh-primary);
    }
    .pd-pack__sub { margin: 8px 0 0; font-size: 17px; line-height: 1.5; color: var(--dh-muted); }

    .wp-search {
        display: flex;
        align-items: center;
        gap: 14px;
        height: 64px;
        margin: 22px 0 22px;
        padding: 0 22px;
        border: 1px solid #d9cdee;
        border-radius: 16px;
        background: #fff;
        transition: border-color .2s, box-shadow .2s;
    }
    .wp-search:focus-within { border-color: var(--dh-primary); box-shadow: 0 0 0 3px rgba(91, 42, 134, .12); }
    .wp-search__icon { display: inline-flex; color: var(--dh-primary); }
    .wp-search__input { flex: 1; min-width: 0; height: 100%; border: none; outline: none; background: transparent; font-size: 18px; color: var(--dh-text); }
    .wp-search__input::placeholder { color: #9a92ad; }

    .wp-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; }
    .wp-card {
        display: flex;
        gap: 16px;
        min-width: 0;
        padding: 14px;
        border: 1px solid #e3dcef;
        border-radius: 22px;
        background: #fff;
        transition: border-color .2s, box-shadow .2s;
    }
    .wp-card:hover { border-color: #cdbfe6; box-shadow: 0 12px 30px rgba(60, 30, 110, .08); }
    .wp-card.hidden { display: none !important; }
    .wp-card__thumb {
        position: relative;
        flex: 0 0 190px;
        min-height: 196px;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 0;
        border: none;
        border-radius: 18px;
        background: #f1ebfa;
        color: var(--dh-primary);
        overflow: hidden;
        cursor: pointer;
    }
    .wp-card__deco {
        position: absolute;
        top: -60px;
        right: -60px;
        width: 160px;
        height: 160px;
        border: 1px solid rgba(91, 42, 134, .16);
        border-radius: 50%;
        pointer-events: none;
    }
    .wp-card__icon { display: inline-flex; margin-bottom: 20px; }
    .wp-card__icon svg { width: 54px; height: 54px; }
    .wp-card__label {
        position: absolute;
        left: 10px;
        right: 10px;
        bottom: 16px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        text-align: center;
        font-size: 12px;
        font-weight: 800;
        letter-spacing: .16em;
    }
    .wp-card__body { flex: 1; min-width: 0; display: flex; flex-direction: column; padding-top: 2px; }
    .wp-card__name { margin: 0; font-size: 22px; font-weight: 800; line-height: 1.25; }
    .wp-card__name button {
        padding: 0;
        border: none;
        background: transparent;
        font: inherit;
        color: var(--dh-primary);
        text-align: left;
        cursor: pointer;
        word-break: break-word;
    }
    .wp-card__name button:hover { text-decoration: underline; }
    .wp-card__desc {
        margin: 4px 0 0;
        font-size: 14px;
        line-height: 1.45;
        color: var(--dh-muted);
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }
    .wp-card__meta { display: grid; grid-template-columns: 1fr 1fr; gap: 10px 16px; margin: 12px 0 0; }
    .wp-meta { display: flex; align-items: flex-start; gap: 10px; min-width: 0; }
    .wp-meta__icon { flex-shrink: 0; display: inline-flex; margin-top: 2px; color: var(--dh-primary); }
    .wp-meta dt { margin: 0; font-size: 13px; font-weight: 500; line-height: 1.3; color: var(--dh-muted); }
    .wp-meta dd { margin: 0; font-size: 14px; font-weight: 800; line-height: 1.3; color: var(--dh-primary); overflow-wrap: break-word; }
    /* Giá bên trái, nút "Xem chi tiết" luôn cùng hàng ở góc phải (giá dài thì tự xuống dòng trong phần của nó) */
    .wp-card__foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin-top: auto;
        padding-top: 12px;
    }
    .wp-card__foot .wp-price { flex: 1; min-width: 0; }
    .wp-price { display: flex; align-items: baseline; flex-wrap: wrap; gap: 2px 6px; }
    .wp-price__sale { font-size: 22px; font-weight: 800; color: #0f8a4b; letter-spacing: -.01em; }
    .wp-price__original { font-size: 13px; color: #9a92ad; text-decoration: line-through; }
    .wp-price__discount { padding: 2px 6px; border-radius: 999px; background: #e7f8ef; font-size: 12px; font-weight: 800; color: #0f8a4b; }
    .wp-price__note { font-size: 14px; font-weight: 700; color: var(--dh-muted); }
    .wp-card__btn {
        flex-shrink: 0;
        height: 42px;
        padding: 0 14px;
        white-space: nowrap;
        border: 1px solid #cdbfe6;
        border-radius: 12px;
        background: #f3edfb;
        color: var(--dh-primary);
        font-size: 15px;
        font-weight: 800;
        cursor: pointer;
        transition: background .2s, color .2s;
    }
    .wp-card__btn:hover { background: var(--dh-primary); border-color: var(--dh-primary); color: #fff; }
    .wp-empty { padding: 26px; border: 1px dashed #d9cdee; border-radius: 16px; text-align: center; color: var(--dh-muted); }
    .pd-pack > .wp-empty:first-of-type { margin-top: 22px; }

    .wp-pager { display: flex; justify-content: center; gap: 12px; margin-top: 26px; }
    .wp-pager:empty { display: none; }
    .wp-pager__btn {
        min-width: 46px;
        height: 46px;
        padding: 0 6px;
        border: none;
        border-radius: 50%;
        background: #f3edfb;
        color: var(--dh-primary);
        font-size: 17px;
        font-weight: 800;
        cursor: pointer;
    }
    .wp-pager__btn.is-active { background: var(--dh-primary); color: #fff; }
    .wp-pager__btn:disabled { opacity: .45; cursor: default; }

    /* Modal chi tiết pack: tiêu đề → giới thiệu → giá → chủ đề → Mua gói / Luyện tập Pro */
    .pq-modal__dialog.wp-modal { max-width: 720px; padding: 26px 24px 24px; border: none; border-radius: 28px; }
    .wp-modal .dh-modal__close { top: 18px; right: 18px; width: 36px; height: 36px; border: none; background: transparent; }
    .wp-modal .dh-modal__close:hover { background: var(--dh-softer); }
    .wp-modal .dh-modal__close svg { width: 20px; height: 20px; }
    .wp-modal__title { margin: 0 48px 0 0; font-size: 28px; font-weight: 700; line-height: 1.2; letter-spacing: -.02em; color: var(--dh-primary); word-break: break-word; }
    .wp-modal__meta { margin: 8px 0 0; font-size: 14px; color: var(--dh-muted); }
    .wp-modal__notice { margin: 12px 0 0; padding: 12px 14px; border-radius: 14px; background: #f7f3fc; font-size: 13px; line-height: 1.55; color: #625770; white-space: pre-line; word-break: break-word; }
    .wp-modal__price { display: flex; align-items: center; flex-wrap: wrap; gap: 12px; margin-top: 18px; }
    .wp-modal__price .wp-price__sale { font-size: 28px; }
    .wp-modal__price .wp-price__original { font-size: 14px; }
    .wp-modal__price .wp-price__discount { padding: 4px 9px; font-size: 12px; }
    .wp-modal__owned { padding: 4px 10px; border-radius: 999px; background: #e7f8ef; font-size: 12px; font-weight: 700; color: #0f8a4b; }
    .wp-modal__section { margin: 22px 0 12px; font-size: 16px; font-weight: 700; color: var(--dh-primary); }
    .wp-topics { display: flex; flex-wrap: wrap; gap: 10px; }
    
    .wp-topic {
        max-width: 100%;
        padding: 10px 14px;
        border-radius: 999px;
        background: #ebe5fc;
        color: var(--dh-primary);
        font-size: 14px;
        font-weight: 700;
        line-height: 1.4;
        word-break: break-word;
    }
    .wp-btn:focus-visible { outline: 2px solid var(--dh-primary); outline-offset: 2px; }


    .wp-modal__cta { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 22px; }
    .wp-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 48px;
        padding: 0 20px;
        border: 1px solid var(--dh-primary);
        border-radius: 14px;
        background: var(--dh-primary);
        color: #fff;
        font-size: 15px;
        font-weight: 700;
        text-decoration: none;
        cursor: pointer;
        transition: background .2s;
    }
    .wp-btn:hover { background: var(--dh-primary-dark); color: #fff; }
    .wp-btn--outline { background: #fff; color: var(--dh-primary); }
    .wp-btn--outline:hover { background: var(--dh-softer); color: var(--dh-primary); }
    .wp-courses { display: flex; flex-direction: column; gap: 10px; margin: 14px 0 0; padding: 0; list-style: none; }
    .wp-course { display: flex; align-items: center; justify-content: space-between; gap: 14px; padding: 14px 16px; border: 1px solid var(--dh-border); border-radius: 14px; }
    .wp-course__name { margin: 0; font-size: 15px; font-weight: 700; color: var(--dh-text); word-break: break-word; }
    .wp-course__sets { margin: 3px 0 0; font-size: 13px; color: var(--dh-muted); }
    .wp-course .wp-btn { flex-shrink: 0; min-height: 40px; padding: 0 14px; font-size: 14px; }

    @media (max-width: 1599.98px) {
        .wp-card__thumb { flex-basis: 176px; }
        .wp-card__name { font-size: 20px; }
        .wp-price__sale { font-size: 20px; }
        .wp-card__btn { height: 40px; padding: 0 12px; font-size: 14px; }
    }
    @media (max-width: 1199.98px) {
        .wp-card__thumb { flex-basis: 140px; }
        .wp-card__icon svg { width: 46px; height: 46px; }
        .wp-card__label { font-size: 10px; letter-spacing: .08em; }
    }
    @media (max-width: 991.98px) {
        .wp-grid { grid-template-columns: 1fr; }
    }
    @media (max-width: 767.98px) {
        .pd-page .dictionary-container { gap: 18px; }
        .pd-hero { padding: 40px 18px 36px; border-radius: 22px; }
        .pd-hero__sub { font-size: 15px; }
        .pd-hero__spark--1 { top: 12%; left: 6%; }
        .pd-hero__spark--2 { top: 12%; right: 6%; }
        .pd-hero__spark--3 { display: none; }
        .pd-shell { padding: 6px; border-radius: 22px; }
        .pd-shell > .dh-card, .pd-shell > .pd-pack { padding: 20px 16px; border-radius: 18px; }
        .pd-page .dh-search__field, .pd-page .dh-search__btn { height: 50px; }
        .pd-page .dh-search__btn { width: 100%; }
        .pd-page .dh-banner { padding: 22px 20px; min-height: 0; }
        .pd-page .dh-banner__img { height: 96px; }
        .pd-pack__sub { font-size: 15px; }
        .wp-search { height: 52px; padding: 0 16px; }
        .wp-search__input { font-size: 16px; }
        .wp-card { flex-direction: column; gap: 14px; padding: 12px; }
        .wp-card__thumb { flex-basis: auto; min-height: 120px; }
        .wp-card__name { font-size: 20px; }
        .wp-pager__btn { min-width: 40px; height: 40px; font-size: 15px; }
        .pq-modal__dialog.wp-modal { padding: 22px 18px 18px; border-radius: 22px; }
        .wp-modal__title { font-size: 23px; }
        .wp-modal__cta .wp-btn { flex: 1 1 auto; }
        .wp-course { flex-direction: column; align-items: stretch; }
    }
</style>
@endpush

@section('content')
<div class="edtika-homepage">
    <div class="edtika-homepage__container">
        <header class="edtika-homepage__header" aria-label="{{ $isEnglish ? 'Dictionary Header' : 'Đầu trang từ điển' }}">
            <a href="/" class="text-decoration-none" aria-label="EDTIKA Home">
                <h1 class="edtika-homepage__brand">EDTIKA</h1>
            </a>

            <nav class="edtika-homepage__nav" aria-label="{{ $isEnglish ? 'Main Navigation' : 'Điều hướng chính' }}">
                <a href="/" class="edtika-homepage__nav-link {{ $isHomeActive ? 'is-active' : '' }}">{{ $isEnglish ? 'Home' : 'Trang chủ' }}</a>
                <a href="/classes" class="edtika-homepage__nav-link {{ $isClassesActive ? 'is-active' : '' }}">{{ $isEnglish ? 'Courses' : 'Khóa học' }}</a>
                <a href="/placement-test" class="edtika-homepage__nav-link {{ $isPlacementActive ? 'is-active' : '' }}">{{ $isEnglish ? 'Placement Test' : 'Kiểm tra đầu vào' }}</a>

                <a href="/ai-examiner" class="edtika-homepage__nav-link {{ request()->is('ai-examiner') || request()->is('ai-examiner/*') ? 'is-active' : '' }}">AI Examiner</a>
                @if(auth()->check())
                    <a href="/panel/ielts-tests/mock" class="edtika-homepage__nav-link {{ $isMockActive ? 'is-active' : '' }}">{{ $isEnglish ? 'Mock Tests' : 'Luyện đề' }}</a>
                @else
                    <a href="/panel/ielts-tests/mock" class="edtika-homepage__nav-link {{ $isMockActive ? 'is-active' : '' }}" data-open-auth-modal="true">{{ $isEnglish ? 'Mock Tests' : 'Luyện đề' }}</a>
                @endif
                <a href="/dictionary" class="edtika-homepage__nav-link {{ $isDictionaryActive ? 'is-active' : '' }}">{{ $isEnglish ? 'Dictionary & Flashcards' : 'Từ điển & Flashcard' }}</a>
                <a href="/blog" class="edtika-homepage__nav-link {{ $isNewsActive ? 'is-active' : '' }}">{{ $isEnglish ? 'News' : 'Kiến thức & Tin tức' }}</a>
            </nav>

            <div class="edtika-homepage__actions">
                <div class="edtika-lang-switch {{ $langSwitchClass }}" aria-label="{{ $isEnglish ? 'Language switch' : 'Chuyển ngôn ngữ' }}">
                    <div class="edtika-lang-switch__thumb"></div>
                    <form class="edtika-lang-switch__form" action="/locale" method="post">
                        {{ csrf_field() }}
                        <button class="edtika-lang-switch__button" type="submit" name="locale" value="{{ $nextLocale }}" aria-label="{{ $isEnglish ? 'Switch language' : 'Đổi ngôn ngữ' }}">{{ $nextLocaleLabel }}</button>
                    </form>
                </div>

                @if(auth()->check())
                    <a href="/panel" class="edtika-user-avatar-btn" aria-label="{{ auth()->user()->full_name }}" title="{{ auth()->user()->full_name }}">
                        <img src="{{ auth()->user()->getAvatar(80) }}" alt="{{ auth()->user()->full_name }}" class="edtika-user-avatar-btn__image">
                    </a>
                @else
                    <a href="/login" class="edtika-login-btn" data-open-auth-modal="true">{{ $isEnglish ? 'Log in' : 'Đăng nhập' }}</a>
                @endif
            </div>
        </header>

        <section class="public-dictionary-page pd-page">
            <div class="dictionary-container">
                {{-- Nút ẩn để JS mở hộp đăng nhập của layout (layout gắn sự kiện cho data-open-auth-modal) --}}
                <button type="button" class="d-none" id="pdAuthTrigger" data-open-auth-modal="true" tabindex="-1" aria-hidden="true"></button>

                {{-- ── Mở đầu ── --}}
                <section class="pd-hero">
                    <svg class="pd-hero__spark pd-hero__spark--1" width="26" height="26" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2c.6 4.6 3.4 7.4 8 8-4.6.6-7.4 3.4-8 8-.6-4.6-3.4-7.4-8-8 4.6-.6 7.4-3.4 8-8z" fill="currentColor"/></svg>
                    <svg class="pd-hero__spark pd-hero__spark--2" width="22" height="22" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2c.6 4.6 3.4 7.4 8 8-4.6.6-7.4 3.4-8 8-.6-4.6-3.4-7.4-8-8 4.6-.6 7.4-3.4 8-8z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>
                    <svg class="pd-hero__spark pd-hero__spark--3" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2c.6 4.6 3.4 7.4 8 8-4.6.6-7.4 3.4-8 8-.6-4.6-3.4-7.4-8-8 4.6-.6 7.4-3.4 8-8z" fill="currentColor"/></svg>

                    <h1 class="pd-hero__title">{{ $isEnglish ? 'Dictionary &' : 'Từ điển &' }} <span>Flashcard</span></h1>
                    <p class="pd-hero__sub">
                        {{ $isEnglish
                            ? 'Look up vocabulary, save it to your Word List and unlock advanced practice with word packs organised by level and skill.'
                            : 'Tra cứu từ vựng, lưu vào Word List và mở khóa luyện tập nâng cao với hệ thống gói từ vựng theo trình độ và dạng bài.' }}
                    </p>
                </section>

                {{-- ── Dictionary Hub (giống trang học viên) ── --}}
                <section class="pd-shell">
                    <div class="dh-card" id="dictionaryHub">
                        <h2 class="dh-title">DICTIONARY HUB</h2>
                        <p class="dh-sub">Tra cứu từ vựng tiếng Anh và lưu vào Word List để ôn luyện.</p>

                        <label class="dh-label" for="searchInput">Tìm kiếm từ tiếng Anh</label>
                        <form class="dh-search" id="dhSearchForm" role="search" autocomplete="off" novalidate>
                            <div class="dh-search__field" id="dhSearchField">
                                <span class="dh-search__icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="2"/><path d="M20 20l-3.5-3.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></span>
                                <input type="text" class="dh-search__input" id="searchInput" maxlength="100"
                                       placeholder="Nhập từ vựng" autocomplete="off" autocapitalize="off" spellcheck="false"
                                       role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="dhHistory">
                                <button type="button" class="dh-search__clear" id="dhClearBtn" aria-label="Xoá nội dung tìm kiếm"><svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg></button>

                                <div class="dh-history" id="dhHistory" role="listbox" aria-label="{{ $isGuestDictionary ? 'Gợi ý từ' : 'Lịch sử tìm kiếm và gợi ý từ' }}" hidden></div>
                            </div>
                            <button type="submit" class="dh-search__btn" id="searchBtn">Tra từ</button>
                        </form>

                        {{-- Lối tắt: đều cần đăng nhập --}}
                        <div class="pd-quick">
                            <button type="button" class="pd-quick__link" id="pdQuickSave">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6.5 4h11v16l-5.5-3.6L6.5 20V4z" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round"/></svg>
                                Lưu vào My Word List
                            </button>
                            @if($isGuestDictionary)
                                <a href="/panel/dictionary" class="pd-quick__link" data-open-auth-modal="true">
                            @else
                                <a href="/panel/dictionary" class="pd-quick__link">
                            @endif
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="5" y="3.5" width="14" height="17" rx="2" stroke="currentColor" stroke-width="1.9"/><path d="M8.5 8h7M8.5 12h7M8.5 16h4" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/></svg>
                                Xem Word List
                            </a>
                            <span class="pd-quick__hint" id="pdQuickHint" role="status" aria-live="polite"></span>
                        </div>

                        <div class="dh-banner" id="dhBanner">
                            <div class="dh-banner__text">
                                <h3 class="dh-banner__title">Tra từ cực nhanh, lưu từ <br>cực gọn với Edtika</h3>
                                <p class="dh-banner__sub">Nhập từ vựng vào thanh tìm kiếm để bắt đầu tra cứu.</p>
                                @if($isGuestDictionary)
                                    <p class="pd-banner__guest">
                                        Tra từ miễn phí, không cần tài khoản.
                                        <button type="button" class="pd-link-btn" data-open-auth-modal="true">Đăng nhập</button>
                                        để lưu từ vào Word List, xem lịch sử tra cứu và luyện tập Flashcard.
                                    </p>
                                @endif
                            </div>
                            <img class="dh-banner__img" src="{{ asset('assets/design_1/img/dictionary/dictionary-hub-mascot.png') }}" alt="" aria-hidden="true">
                        </div>

                        <div class="dh-results hidden" id="dictionaryResult" aria-live="polite"></div>
                    </div>
                </section>

                {{-- ── WORD LIST PACK: mỗi thẻ = 1 folder bộ từ đang bán ── --}}
                <section class="pd-shell" id="wordListPack">
                    <div class="pd-pack">
                        <h2 class="pd-pack__title">WORD LIST PACK</h2>
                        <p class="pd-pack__sub">Mở khóa tính năng Luyện tập nâng cao cùng đa dạng topic từ vựng, giúp ghi nhớ sâu và ứng dụng vào bài làm thực tế.</p>

                        @if($wordListPacks->isEmpty())
                            <div class="wp-empty">Hiện chưa có gói từ vựng nào được mở bán. Hãy quay lại sau nhé!</div>
                        @else
                            <div class="wp-search">
                                <span class="wp-search__icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="2"/><path d="M20 20l-3.5-3.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></span>
                                <input type="search" class="wp-search__input" id="wpSearchInput" placeholder="Tìm kiếm gói từ vựng, chủ đề, trình độ..." autocomplete="off" aria-label="Tìm kiếm gói từ vựng">
                            </div>

                            <div class="wp-grid" id="wpGrid">
                                @foreach($wordListPacks as $pack)
                                    <article class="wp-card" data-key="{{ $pack['key'] }}" data-search="{{ $pack['search'] }}">
                                        <button type="button" class="wp-card__thumb js-wp-open" aria-label="Xem chi tiết {{ $pack['name'] }}">
                                            <span class="wp-card__deco" aria-hidden="true"></span>
                                            <span class="wp-card__icon">@include('design_1.panel.dictionary.partials.folder_icon', ['icon' => $pack['icon'], 'size' => 64])</span>
                                            <span class="wp-card__label">{{ $pack['label'] }}</span>
                                        </button>

                                        <div class="wp-card__body">
                                            <h3 class="wp-card__name"><button type="button" class="js-wp-open">{{ $pack['name'] }}</button></h3>
                                            @if($pack['description'] !== '')
                                                <p class="wp-card__desc">{{ $pack['description'] }}</p>
                                            @endif

                                            <dl class="wp-card__meta">
                                                <div class="wp-meta">
                                                    <span class="wp-meta__icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M2.5 9.5L12 5l9.5 4.5L12 14 2.5 9.5z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M6.5 11.5V16c1.6 1.4 3.4 2 5.5 2s3.9-.6 5.5-2v-4.5" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></svg></span>
                                                    <div><dt>Trình độ</dt><dd>{{ $pack['level'] }}</dd></div>
                                                </div>
                                                <div class="wp-meta">
                                                    <span class="wp-meta__icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="5" y="3.5" width="14" height="17" rx="2" stroke="currentColor" stroke-width="1.7"/><path d="M8.5 8h7M8.5 12h7M8.5 16h4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg></span>
                                                    <div><dt>Số từ</dt><dd>{{ $pack['word_count'] }} từ</dd></div>
                                                </div>
                                                <div class="wp-meta">
                                                    <span class="wp-meta__icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 3.5l8.5 4.5L12 12.5 3.5 8 12 3.5z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M3.5 12L12 16.5 20.5 12M3.5 16L12 20.5 20.5 16" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></svg></span>
                                                    <div><dt>Số topic</dt><dd>{{ $pack['topic_count'] }} chủ đề</dd></div>
                                                </div>
                                                <div class="wp-meta">
                                                    <span class="wp-meta__icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 20v-5M10 20v-8M15 20V9M20 20V5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/></svg></span>
                                                    <div><dt>Kỹ năng</dt><dd>{{ $pack['skill'] }}</dd></div>
                                                </div>
                                            </dl>

                                            <div class="wp-card__foot">
                                                @if($pack['price'])
                                                    <div class="wp-price">
                                                        <span class="wp-price__sale">{{ $pack['price']['sale_label'] }}</span>
                                                        @if($pack['price']['discount'] > 0)
                                                            <span class="wp-price__original">{{ $pack['price']['original_label'] }}</span>
                                                            <span class="wp-price__discount">-{{ $pack['price']['discount'] }}%</span>
                                                        @endif
                                                    </div>
                                                @else
                                                    <div class="wp-price"><span class="wp-price__note">Giá theo từng bộ</span></div>
                                                @endif
                                                <button type="button" class="wp-card__btn js-wp-open">Xem chi tiết</button>
                                            </div>
                                        </div>
                                    </article>
                                @endforeach
                            </div>

                            <div class="wp-empty hidden" id="wpEmpty">Không tìm thấy gói từ vựng phù hợp.</div>
                            <nav class="wp-pager" id="wpPager" aria-label="Phân trang gói từ vựng"></nav>
                        @endif
                    </div>
                </section>
            </div>
        </section>

        {{-- ── Modal: chi tiết Word List Pack (các bộ từ trong folder) ── --}}
        <div class="pq-modal" id="wpModal" aria-hidden="true">
            <div class="pq-modal__backdrop js-wp-close"></div>
            <div class="pq-modal__dialog dh-modal wp-modal" role="dialog" aria-modal="true" aria-labelledby="wpModalTitle" tabindex="-1">
                <button type="button" class="dh-modal__close js-wp-close" aria-label="Đóng"><svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg></button>
                {{-- Nội dung do JS dựng: chi tiết gói / chọn khóa học để mua / chưa mở khóa --}}
                <div id="wpModalBody"></div>
            </div>
        </div>

        @if(!$isGuestDictionary)
            {{-- ── Modal: lưu từ vào 1 Word List (chỉ khi đã đăng nhập) ── --}}
            <div class="pq-modal" id="dhSaveModal" aria-hidden="true">
                <div class="pq-modal__backdrop js-dh-save-close"></div>
                <form class="pq-modal__dialog dh-modal" id="dhSaveForm" role="dialog" aria-modal="true" aria-labelledby="dhSaveTitle" novalidate>
                    <button type="button" class="dh-modal__close js-dh-save-close" aria-label="Đóng"><svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg></button>
                    <h3 class="dh-modal__title" id="dhSaveTitle">Lưu vào My Word List</h3>
                    <p class="dh-modal__sub">Thêm &ldquo;<strong id="dhSaveWord"></strong>&rdquo; vào một bộ từ cá nhân.</p>

                    <label class="dh-modal__label" for="dhSaveFolder">Chọn Word List</label>
                    <select class="dh-modal__select" id="dhSaveFolder"></select>
                    <button type="button" class="dh-modal__link" id="dhSaveNewFolder">+ Tạo Word List mới</button>

                    <div class="pd-newfolder hidden" id="dhNewFolderBox">
                        <input type="text" class="dh-modal__input" id="dhNewFolderName" maxlength="60" placeholder="Tên Word List mới, ví dụ: IELTS Environment">
                        <button type="button" class="pd-newfolder__btn" id="dhNewFolderCreate">Tạo</button>
                    </div>

                    <p class="dh-modal__msg" id="dhSaveMsg" role="status" aria-live="polite" hidden></p>
                    <button type="submit" class="dh-modal__submit" id="dhSaveSubmit">Lưu từ vựng</button>
                </form>
            </div>
        @endif

        <footer class="edtika-footer" aria-label="{{ $isEnglish ? 'Dictionary Footer' : 'Chân trang từ điển' }}">
            <div class="edtika-footer__top">
                <div>
                    <h3 class="edtika-footer__brand">EDTIKA</h3>
                    <p class="edtika-footer__description">{{ $isEnglish ? 'This platform is designed to help institutions, educators, and learners manage, deliver, and track learning activities effectively.' : 'Nền tảng này được thiết kế để giúp các tổ chức, nhà giáo dục và người học quản lý, cung cấp và theo dõi các hoạt động học tập hiệu quả.' }}</p>
                </div>

                <div class="edtika-footer__right">
                    <div>
                        <h4 class="edtika-footer__column-title">{{ $isEnglish ? 'Support' : 'Hỗ trợ' }}<span class="edtika-footer__title-mark" aria-hidden="true"></span></h4>
                        <ul class="edtika-footer__list">
                            <li><a href="/placement-test">{{ $isEnglish ? 'Placement Test' : 'Kiểm tra đầu vào' }}</a></li>
                            <li><a href="/panel/ielts-tests/mock">{{ $isEnglish ? 'Mock Tests' : 'Luyện đề' }}</a></li>
                            <li><a href="/dictionary">{{ $isEnglish ? 'Dictionary & Flashcards' : 'Từ điển & Flashcard' }}</a></li>
                        </ul>
                    </div>

                    <div>
                        <h4 class="edtika-footer__column-title">{{ $isEnglish ? 'Introduction' : 'Giới thiệu' }}<span class="edtika-footer__title-mark" aria-hidden="true"></span></h4>
                        <ul class="edtika-footer__list">
                            <li><a href="/classes">{{ $isEnglish ? 'Courses' : 'Khóa học' }}</a></li>
                            <li><a href="/#faq">FAQ</a></li>
                            <li><a href="/blog">{{ $isEnglish ? 'News' : 'Tin tức' }}</a></li>
                        </ul>
                    </div>

                    <div>
                        <h4 class="edtika-footer__column-title">{{ $isEnglish ? 'Contact Information' : 'Thông tin liên hệ' }}<span class="edtika-footer__title-mark" aria-hidden="true"></span></h4>
                        <div class="edtika-footer__contact-row">
                            <p class="edtika-footer__contact-label">{{ $isEnglish ? 'Hotline' : 'Số điện thoại/Hotline' }}</p>
                            <p class="edtika-footer__contact-value">0987 654 321</p>
                        </div>
                        <div class="edtika-footer__contact-row">
                            <p class="edtika-footer__contact-label">Email</p>
                            <p class="edtika-footer__contact-value">contact@edtika.com</p>
                        </div>
                        <div class="edtika-footer__contact-row">
                            <p class="edtika-footer__contact-label">{{ $isEnglish ? 'Address' : 'Địa chỉ' }}</p>
                            <p class="edtika-footer__contact-value">{{ $isEnglish ? 'Ho Chi Minh City, Vietnam' : 'Thành phố Hồ Chí Minh, Việt Nam' }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="edtika-footer__bottom">
                <p class="edtika-footer__copyright">
                    {{ $isEnglish ? 'Copyright 2026' : 'Bản quyền 2026' }} &copy; <span class="edtika-footer__copyright-brand">Edtika.</span> {{ $isEnglish ? 'All rights reserved.' : 'Mọi quyền được bảo lưu.' }}
                </p>

                <div class="edtika-footer__social" aria-label="Social links">
                    <a class="edtika-footer__social-link" href="#" aria-label="Facebook">
                        <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M13.74 20V12.7H16.21L16.58 9.86H13.74V8.05C13.74 7.23 13.97 6.68 15.15 6.68H16.68V4.14C16.42 4.1 15.52 4 14.47 4C12.29 4 10.8 5.33 10.8 7.77V9.86H8.34V12.7H10.8V20H13.74Z" fill="currentColor"/></svg>
                    </a>
                    <a class="edtika-footer__social-link" href="#" aria-label="Instagram">
                        <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><rect x="4" y="4" width="16" height="16" rx="5" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="3.6" stroke="currentColor" stroke-width="2"/><circle cx="16.7" cy="7.3" r="1" fill="currentColor"/></svg>
                    </a>
                    <a class="edtika-footer__social-link" href="#" aria-label="LinkedIn">
                        <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M7.23 9.5H4.75V17.5H7.23V9.5Z" fill="currentColor"/><path d="M6 8.36C6.79 8.36 7.43 7.72 7.43 6.93C7.43 6.14 6.79 5.5 6 5.5C5.21 5.5 4.57 6.14 4.57 6.93C4.57 7.72 5.21 8.36 6 8.36Z" fill="currentColor"/><path d="M11.1 9.5H8.72V17.5H11.19V13.54C11.19 12.5 11.39 11.49 12.68 11.49C13.95 11.49 13.97 12.68 13.97 13.61V17.5H16.45V13.11C16.45 10.95 15.99 9.29 13.47 9.29C12.26 9.29 11.45 9.95 11.1 10.57V9.5Z" fill="currentColor"/></svg>
                    </a>
                </div>

                <p class="edtika-footer__policies">
                    {{ $isEnglish ? 'Terms & Policies' : 'Điều khoản & Chính sách' }}<span class="edtika-footer__dot">•</span>{{ $isEnglish ? 'Privacy Policy' : 'Chính sách bảo mật' }}
                </p>
            </div>
        </footer>
    </div>
</div>
@endsection

@push('scripts_bottom')
<script>
(function ($) {
    'use strict';

    /*
     * Trang /dictionary công khai.
     *  - Không cần đăng nhập: tra từ, nghe phát âm, gợi ý từ khi gõ, xem / tìm / phân trang Word List Pack,
     *    xem chi tiết & giới thiệu từng bộ.
     *  - Cần đăng nhập: lưu từ vào My Word List, xem Word List, lịch sử tra cứu, luyện tập.
     *    Khách bấm vào các chức năng này → mở hộp đăng nhập.
     */
    var IS_GUEST = @json($isGuestDictionary);
    var WP_PER_PAGE = 6;
    var WP_PACKS = @json($wordListPacksForJs);

    var dhEntries = [];
    var dhSearching = false;
    var dhHistory = null;            // chỉ khi đăng nhập
    var dhHistoryItems = [];
    var dhHistoryActive = -1;
    var dhHistorySuppressed = false;
    var dhSuggestCache = {};
    var dhSuggestTimer = null;
    var dhSuggestXhr = null;

    var DH_ICON_AUDIO = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><path d="M15.54 8.46a5 5 0 0 1 0 7.07"></path></svg>';
    var DH_ICON_PLUS = '<svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>';
    var DH_ICON_LOCK = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="5" y="10.5" width="14" height="10" rx="2" stroke="currentColor" stroke-width="2"/><path d="M8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5" stroke="currentColor" stroke-width="2"/></svg>';
    var DH_ICON_CLOCK = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="8.5" stroke="currentColor" stroke-width="2"/><path d="M12 7.5V12l3 2" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
    var DH_ICON_SEARCH = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="11" cy="11" r="6.5" stroke="currentColor" stroke-width="2"/><path d="M16 16l4 4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
    var DH_ICON_X = '<svg width="12" height="12" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"/></svg>';
    var DH_SUGGEST_TAGS = { my: 'Word List của bạn', course: 'Khóa học', academic: 'Academic' };

    /* ---------- Tiện ích ---------- */
    function dhEsc(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function dhCsrf() {
        return $('meta[name="csrf-token"]').attr('content');
    }

    function dhRegexEscape(str) {
        return String(str).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    function dhHighlight(text, word) {
        var safe = dhEsc(text);
        var w = String(word || '').trim();
        if (!w) return safe;
        try {
            return safe.replace(new RegExp('(' + dhRegexEscape(dhEsc(w)) + '[a-z]*)', 'gi'), '<strong>$1</strong>');
        } catch (e) {
            return safe;
        }
    }

    function dhIpa(value) {
        var ipa = String(value || '').trim().replace(/^\/+|\/+$/g, '').trim();
        return ipa ? '/' + ipa + '/' : '';
    }

    function posLabel(pos) {
        var map = {
            'n': 'Danh từ', 'noun': 'Danh từ',
            'v': 'Động từ', 'verb': 'Động từ',
            'adj': 'Tính từ', 'adjective': 'Tính từ',
            'adv': 'Trạng từ', 'adverb': 'Trạng từ',
            'prep': 'Giới từ', 'preposition': 'Giới từ',
            'conj': 'Liên từ', 'conjunction': 'Liên từ',
            'pron': 'Đại từ', 'pronoun': 'Đại từ',
            'interj': 'Thán từ', 'interjection': 'Thán từ', 'exclamation': 'Thán từ',
            'det': 'Từ hạn định', 'determiner': 'Từ hạn định',
            'phrasal verb': 'Cụm động từ', 'phrase': 'Cụm từ', 'idiom': 'Thành ngữ'
        };
        if (!pos) return '';
        return map[String(pos).toLowerCase().trim()] || pos;
    }

    // Mở hộp đăng nhập của layout (giống nút "Đăng nhập" trên header)
    function openAuthModal() {
        var trigger = document.getElementById('pdAuthTrigger');
        var modal = document.getElementById('edtikaAuthModal');
        if (trigger && modal) {
            trigger.click();
            if (modal.classList.contains('is-open')) return;
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
            return;
        }
        window.location.href = '/login';
    }

    function pdOpenModal($modal) {
        $modal.addClass('is-open').attr('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    }

    function pdCloseModal($modal) {
        $modal.removeClass('is-open').attr('aria-hidden', 'true');
        if (!$('.pq-modal.is-open').length) document.body.style.overflow = '';
    }

    /* ---------- Phát âm ---------- */
    function speakWord(word) {
        if (!word || !window.speechSynthesis) return;
        window.speechSynthesis.cancel();
        var utter = new SpeechSynthesisUtterance(String(word).trim());
        utter.lang = 'en-US';
        utter.rate = 0.9;
        window.speechSynthesis.speak(utter);
    }

    $(document).on('click', '.js-dh-audio', function () {
        var url = this.getAttribute('data-audio') || '';
        var word = this.getAttribute('data-word') || '';
        if (url.indexOf('//') === 0) url = 'https:' + url;

        if (!url) {
            speakWord(word);
            return;
        }
        var audio = new Audio(url);
        var playing = audio.play();
        if (playing && playing.catch) {
            playing.catch(function () { speakWord(word); });
        }
    });

    /* ---------- Banner / kết quả ---------- */
    function dhShowBanner() {
        dhEntries = [];
        $('#dictionaryResult').addClass('hidden').empty();
        $('#dhBanner').removeClass('hidden');
    }

    function dhShowResults(html) {
        $('#dhBanner').addClass('hidden');
        $('#dictionaryResult').removeClass('hidden').html(html);
    }

    $('#dhSearchForm').on('submit', function (e) {
        e.preventDefault();
        performSearch();
    });

    $('#dhClearBtn').on('click', function () {
        dhHistorySuppressed = false;
        $('#searchInput').val('').trigger('focus');
        dhShowBanner();
        dhLoadHistory(dhRenderHistory);
    });

    function performSearch(term) {
        term = String(term === undefined ? $('#searchInput').val() : term).trim();

        if (term === '') {
            $('#searchInput').trigger('focus');
            return;
        }
        if (dhSearching) return;

        $('#searchInput').val(term);
        $('#pdQuickHint').text('');
        dhHistorySuppressed = true;
        clearTimeout(dhSuggestTimer);
        dhCloseHistory();
        dhSearching = true;
        $('#searchBtn').prop('disabled', true).text('Đang tra...');

        dhShowResults(
            '<div class="dh-entry" aria-busy="true">'
            + '<div class="dh-skeleton" style="width:38%;height:46px"></div>'
            + '<div class="dh-skeleton" style="width:30%"></div>'
            + '<div class="dh-skeleton" style="width:80%"></div>'
            + '<div class="dh-skeleton" style="width:64%"></div>'
            + '</div>'
        );

        $.ajax({
            url: '/dictionary/search-first',
            method: 'POST',
            data: { query: term, history: IS_GUEST ? 0 : 1, _token: dhCsrf() }
        })
        .done(function (res) {
            if (res && res.success && res.data) {
                dhHistory = null; // tải lại lịch sử ở lần mở dropdown sau
                dhRenderEntries(res.data, term);
            } else {
                dhRenderNotFound(term);
            }
        })
        .fail(function (xhr) {
            var msg = xhr && xhr.status === 419
                ? 'Phiên làm việc đã hết hạn, hãy tải lại trang.'
                : (xhr && xhr.responseJSON && xhr.responseJSON.message);
            dhShowResults(
                '<div class="dh-state"><p class="dh-state__title">Không tra được từ lúc này</p>'
                + dhEsc(msg || 'Vui lòng thử lại sau ít phút.') + '</div>'
            );
        })
        .always(function () {
            dhSearching = false;
            $('#searchBtn').prop('disabled', false).text('Tra từ');
        });
    }

    function dhRenderNotFound(term) {
        dhEntries = [];
        dhShowResults(
            '<div class="dh-state"><p class="dh-state__title">Không tìm thấy từ &ldquo;' + dhEsc(term) + '&rdquo;</p>'
            + 'Kiểm tra lại chính tả hoặc thử tra dạng gốc của từ (ví dụ: <strong>run</strong> thay vì <strong>running</strong>).</div>'
        );
    }

    function dhEntriesFromMeanings(data) {
        var pron = (data.pronunciations || [])[0] || {};
        return (data.meanings || []).map(function (m) {
            var defs = (m.definitions || []).map(function (d) { return d.definition; }).filter(Boolean);
            var examples = (m.definitions || []).map(function (d) { return d.example; }).filter(Boolean);
            return {
                part_of_speech: m.partOfSpeech || '',
                translation: '',
                definition: defs[0] || '',
                examples: examples.slice(0, 3),
                synonyms: (m.synonyms || []).slice(0, 6),
                pronunciation: pron.ipa || '',
                audio_url: pron.audio || ''
            };
        });
    }

    function dhRenderEntries(data, term) {
        var word = data.headword || data.word || term;
        var entries = (Array.isArray(data.entries) && data.entries.length) ? data.entries : dhEntriesFromMeanings(data);

        if (!entries.length) {
            dhRenderNotFound(term);
            return;
        }

        dhEntries = entries.map(function (e) { return $.extend({ word: word }, e); });
        dhShowResults(dhEntries.map(dhEntryHtml).join(''));
    }

    function dhEntryHtml(e, index) {
        var word = e.word;
        var ipa = dhIpa(e.pronunciation);
        var audio = String(e.audio_url || '');
        if (audio.indexOf('//') === 0) audio = 'https:' + audio;

        var html = '<article class="dh-entry">';

        html += '<header class="dh-entry__head">'
            + '<h2 class="dh-entry__word">' + dhEsc(word) + '</h2>'
            + (e.part_of_speech ? '<span class="dh-entry__pos">' + dhEsc(posLabel(e.part_of_speech)) + '</span>' : '')
            + (ipa ? '<span class="dh-entry__ipa">' + dhEsc(ipa) + '</span>' : '')
            + '<button type="button" class="dh-entry__audio js-dh-audio" data-audio="' + dhEsc(audio) + '" data-word="' + dhEsc(word) + '" aria-label="Phát âm ' + dhEsc(word) + '">' + DH_ICON_AUDIO + '</button>'
            + (e.level ? '<span class="dh-entry__level" title="Trình độ CEFR">' + dhEsc(e.level) + '</span>' : '')
            + '</header>';

        var translation = String(e.translation || '').trim();
        var definition = String(e.definition || '').trim();

        if (translation) {
            html += '<p class="dh-entry__meaning">' + dhEsc(translation) + '</p>';
        }
        if (definition && definition.toLowerCase() !== translation.toLowerCase()) {
            html += translation
                ? '<p class="dh-entry__def">' + dhEsc(definition) + '</p>'
                : '<p class="dh-entry__meaning">' + dhEsc(definition) + '</p>';
        }

        var collocLines = String(e.collocation || '').split(/\r?\n/).map(function (l) { return l.trim(); }).filter(Boolean);
        if (collocLines.length) {
            html += '<h3 class="dh-entry__section">Collocation</h3><div class="dh-entry__colloc">'
                + collocLines.map(function (l) { return '<p>' + dhEsc(l) + '</p>'; }).join('')
                + '</div>';
        }

        var examples = (e.examples || []).filter(Boolean);
        if (examples.length) {
            html += '<h3 class="dh-entry__section">Examples</h3><ol class="dh-entry__examples">';
            examples.forEach(function (ex, i) {
                html += '<li class="dh-entry__example"><span class="dh-entry__num">' + (i + 1) + '</span>'
                    + '<span class="dh-entry__example-text">' + dhHighlight(ex, word) + '</span></li>';
            });
            html += '</ol>';
        }

        if (Array.isArray(e.synonyms) && e.synonyms.length) {
            html += '<p class="dh-entry__syn"><strong>Từ đồng nghĩa:</strong> ' + dhEsc(e.synonyms.join(', ')) + '</p>';
        }

        // Khách: nút vẫn hiện nhưng có khoá, bấm → đăng nhập
        html += '<button type="button" class="dh-entry__save js-dh-save" data-index="' + index + '">'
            + (IS_GUEST ? DH_ICON_LOCK + '<span>Đăng nhập để lưu vào My Word List</span>' : DH_ICON_PLUS + '<span>Lưu vào My Word List</span>')
            + '</button>';

        return html + '</article>';
    }

    /* ---------- Lịch sử (đăng nhập) + gợi ý từ (mọi người) ---------- */
    function dhLoadHistory(done) {
        if (IS_GUEST) {
            dhHistory = [];
            if (done) done();
            return;
        }
        if (dhHistory !== null) {
            if (done) done();
            return;
        }
        $.get('/panel/dictionary/search-history')
            .done(function (res) {
                dhHistory = (res && res.success && Array.isArray(res.data)) ? res.data : [];
            })
            .fail(function () {
                dhHistory = [];
            })
            .always(function () {
                if (done) done();
            });
    }

    function dhCloseHistory() {
        $('#dhHistory').prop('hidden', true).empty();
        $('#searchInput').attr('aria-expanded', 'false').removeAttr('aria-activedescendant');
        dhHistoryItems = [];
        dhHistoryActive = -1;
    }

    function dhSuggestKey(value) {
        return String(value || '').trim().toLowerCase().replace(/\s+/g, ' ');
    }

    function dhSuggestWanted(q) {
        return !!q && q.length <= 40 && /^[a-z][a-z '\-]*$/.test(q) && (!IS_GUEST || q.length >= 2);
    }

    function dhRequestSuggestions() {
        var q = dhSuggestKey($('#searchInput').val());
        clearTimeout(dhSuggestTimer);

        if (!dhSuggestWanted(q) || dhSuggestCache[q]) return;

        dhSuggestTimer = setTimeout(function () {
            if (dhSuggestXhr && dhSuggestXhr.abort) dhSuggestXhr.abort();

            dhSuggestXhr = $.ajax({ url: '/dictionary/suggest', method: 'GET', data: { q: q } })
                .done(function (res) {
                    dhSuggestCache[q] = (res && res.success && Array.isArray(res.data)) ? res.data : [];
                })
                .fail(function (xhr, status) {
                    if (status !== 'abort') dhSuggestCache[q] = [];
                })
                .always(function () {
                    if (dhSuggestKey($('#searchInput').val()) === q) dhRenderHistory();
                });
        }, 180);
    }

    function dhRenderHistory() {
        if (dhHistorySuppressed) return;

        var $input = $('#searchInput');
        if (!$input.is(':focus')) return;

        var q = dhSuggestKey($input.val());

        var history = (dhHistory || []).filter(function (h) {
            return !q || String(h.query).indexOf(q) !== -1;
        }).slice(0, q ? 3 : 10).map(function (h) {
            return { type: 'history', query: h.query, id: h.id };
        });

        var taken = {};
        history.forEach(function (h) { taken[String(h.query).toLowerCase()] = true; });

        var suggestions = q ? (dhSuggestCache[q] || []).filter(function (sg) {
            return !taken[String(sg.word).toLowerCase()];
        }).map(function (sg) {
            return { type: 'suggest', query: sg.word, meaning: sg.meaning, source: sg.source };
        }) : [];

        var loading = q && !dhSuggestCache[q] && dhSuggestWanted(q);
        dhHistoryItems = history.concat(suggestions);

        if (!dhHistoryItems.length && !loading) {
            dhCloseHistory();
            return;
        }

        var mark = function (text) {
            text = dhEsc(text);
            return q ? text.replace(new RegExp('(' + dhRegexEscape(dhEsc(q)) + ')', 'i'), '<mark>$1</mark>') : text;
        };

        var html = '';
        dhHistoryItems.forEach(function (h, i) {
            if (h.type === 'history' && i === 0) {
                html += '<div class="dh-history__head"><span>Tìm kiếm gần đây</span>'
                    + '<button type="button" class="dh-history__clear-all" data-history-clear>Xoá tất cả</button></div>';
            }
            if (h.type === 'suggest' && (i === 0 || dhHistoryItems[i - 1].type !== 'suggest')) {
                html += '<div class="dh-history__head"><span>Gợi ý từ</span></div>';
            }

            if (h.type === 'history') {
                html += '<div class="dh-history__item" role="option" id="dhHistOpt' + i + '" data-index="' + i + '" aria-selected="false">'
                    + '<span class="dh-history__icon">' + DH_ICON_CLOCK + '</span>'
                    + '<span class="dh-history__text">' + mark(h.query) + '</span>'
                    + '<button type="button" class="dh-history__remove" data-history-remove="' + i + '" aria-label="Xoá &ldquo;' + dhEsc(h.query) + '&rdquo; khỏi lịch sử">' + DH_ICON_X + '</button>'
                    + '</div>';
            } else {
                var tag = DH_SUGGEST_TAGS[h.source];
                html += '<div class="dh-history__item dh-history__item--suggest" role="option" id="dhHistOpt' + i + '" data-index="' + i + '" aria-selected="false">'
                    + '<span class="dh-history__icon">' + DH_ICON_SEARCH + '</span>'
                    + '<span class="dh-history__text">' + mark(h.query) + '</span>'
                    + (h.meaning ? '<span class="dh-history__meaning" title="' + dhEsc(h.meaning) + '">' + dhEsc(h.meaning) + '</span>' : '')
                    + (tag ? '<span class="dh-history__tag">' + tag + '</span>' : '')
                    + '</div>';
            }
        });

        if (loading && !suggestions.length) {
            html += '<div class="dh-history__head"><span>Gợi ý từ</span></div><div class="dh-history__loading">Đang tìm gợi ý...</div>';
        }

        dhHistoryActive = -1;
        $('#dhHistory').html(html).prop('hidden', false);
        $input.attr('aria-expanded', 'true').removeAttr('aria-activedescendant');
    }

    function dhSetHistoryActive(index) {
        var $items = $('#dhHistory .dh-history__item');
        if (!$items.length) return;

        if (index < 0) index = $items.length - 1;
        if (index >= $items.length) index = 0;
        dhHistoryActive = index;

        $items.removeClass('is-active').attr('aria-selected', 'false');
        var $active = $items.eq(index).addClass('is-active').attr('aria-selected', 'true');
        $('#searchInput').attr('aria-activedescendant', $active.attr('id'));

        var el = $active[0];
        if (el && el.scrollIntoView) el.scrollIntoView({ block: 'nearest' });
    }

    $('#searchInput')
        .on('focus click', function () {
            dhHistorySuppressed = false;
            dhLoadHistory(dhRenderHistory);
            dhRequestSuggestions();
        })
        .on('input', function () {
            dhHistorySuppressed = false;
            dhRenderHistory();
            dhRequestSuggestions();
        })
        .on('keydown', function (e) {
            var open = !$('#dhHistory').prop('hidden');

            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                if (!open) {
                    dhHistorySuppressed = false;
                    dhLoadHistory(dhRenderHistory);
                    return;
                }
                e.preventDefault();
                dhSetHistoryActive(dhHistoryActive + (e.key === 'ArrowDown' ? 1 : -1));
            } else if (e.key === 'Enter' && open && dhHistoryActive >= 0) {
                e.preventDefault();
                var item = dhHistoryItems[dhHistoryActive];
                if (item) performSearch(item.query);
            } else if (e.key === 'Escape' && open) {
                e.preventDefault();
                dhHistorySuppressed = true;
                dhCloseHistory();
            }
        });

    $('#dhHistory').on('mousedown', function (e) {
        e.preventDefault(); // giữ focus ở ô tìm kiếm
    }).on('click', function (e) {
        var $remove = $(e.target).closest('[data-history-remove]');
        if ($remove.length) {
            var item = dhHistoryItems[parseInt($remove.attr('data-history-remove'), 10)];
            if (!item || item.type !== 'history') return;

            dhHistory = (dhHistory || []).filter(function (h) { return h.query !== item.query; });
            dhRenderHistory();
            if (item.id) {
                $.post('/panel/dictionary/search-history/delete', { id: item.id, _token: dhCsrf() });
            }
            return;
        }

        if ($(e.target).closest('[data-history-clear]').length) {
            dhHistory = [];
            dhRenderHistory();
            $.post('/panel/dictionary/search-history/delete', { all: 1, _token: dhCsrf() });
            return;
        }

        var $item = $(e.target).closest('.dh-history__item');
        if ($item.length) {
            var picked = dhHistoryItems[parseInt($item.attr('data-index'), 10)];
            if (picked) performSearch(picked.query);
        }
    });

    $('#dhSearchField').on('focusout', function () {
        setTimeout(function () {
            if (!$.contains(document.getElementById('dhSearchField'), document.activeElement)) {
                dhCloseHistory();
            }
        }, 120);
    });

    /* ---------- Lưu từ vào My Word List (cần đăng nhập) ---------- */
    var $dhSaveModal = $('#dhSaveModal').appendTo('body');
    var dhFolders = null;      // tải khi mở modal lần đầu
    var dhFolderLimit = 5;
    var dhLastFolderId = null;
    var dhSaveEntry = null;
    var dhSaveTrigger = null;

    function dhSaveMessage(text, type) {
        $('#dhSaveMsg').text(text || '')
            .attr('class', 'dh-modal__msg' + (type ? ' is-' + type : ''))
            .prop('hidden', !text);
    }

    function dhFillFolderSelect(selectedId) {
        var $select = $('#dhSaveFolder').empty();
        (dhFolders || []).forEach(function (f) {
            $('<option></option>').val(f.id).text(f.name + ' (' + (f.word_count || 0) + ' từ)').appendTo($select);
        });

        var ids = (dhFolders || []).map(function (f) { return String(f.id); });
        var wanted = ids.indexOf(String(selectedId)) !== -1 ? selectedId
            : (ids.indexOf(String(dhLastFolderId)) !== -1 ? dhLastFolderId : (ids[0] || ''));
        $select.val(String(wanted));

        $('#dhSaveNewFolder').toggleClass('hidden', (dhFolders || []).length >= dhFolderLimit);
        $('#dhSaveSubmit').prop('disabled', !ids.length);
    }

    function dhLoadFolders(done) {
        if (dhFolders !== null) {
            done();
            return;
        }
        $('#dhSaveFolder').html('<option>Đang tải Word List...</option>');
        $.get('/panel/dictionary/folders')
            .done(function (res) {
                dhFolders = (res && res.success && res.data && res.data.folders) || [];
                dhFolderLimit = (res && res.data && res.data.limit) || dhFolderLimit;
            })
            .fail(function () {
                dhFolders = null;
                dhSaveMessage('Không tải được danh sách Word List, hãy thử lại.', 'error');
            })
            .always(done);
    }

    function dhOpenSave(entry, trigger) {
        if (IS_GUEST) {
            openAuthModal();
            return;
        }
        if (!entry) return;

        dhSaveEntry = entry;
        dhSaveTrigger = trigger || null;

        $('#dhSaveWord').text(entry.word);
        $('#dhNewFolderBox').addClass('hidden');
        dhSaveMessage('', '');
        $('#dhSaveSubmit').prop('disabled', true).text('Lưu từ vựng');
        pdOpenModal($dhSaveModal);

        dhLoadFolders(function () {
            dhFillFolderSelect(null);
            setTimeout(function () { $('#dhSaveFolder').trigger('focus'); }, 30);
        });
    }

    $(document).on('click', '.js-dh-save', function () {
        dhOpenSave(dhEntries[parseInt($(this).attr('data-index'), 10)], this);
    });

    function dhCloseSaveModal() {
        pdCloseModal($dhSaveModal);
        if (dhSaveTrigger && document.body.contains(dhSaveTrigger)) dhSaveTrigger.focus();
    }

    $(document).on('click', '.js-dh-save-close', dhCloseSaveModal);

    $('#dhSaveNewFolder').on('click', function () {
        $('#dhNewFolderBox').removeClass('hidden');
        $('#dhNewFolderName').val('').trigger('focus');
    });

    $('#dhNewFolderCreate').on('click', function () {
        var name = String($('#dhNewFolderName').val() || '').trim();
        if (!name) {
            $('#dhNewFolderName').trigger('focus');
            return;
        }

        var $btn = $(this).prop('disabled', true);
        $.post('/panel/dictionary/folders/create', { name: name, _token: dhCsrf() })
            .done(function (res) {
                if (res && res.success && res.data) {
                    dhFolders = (dhFolders || []).concat([res.data]);
                    dhFillFolderSelect(res.data.id);
                    $('#dhNewFolderBox').addClass('hidden');
                    dhSaveMessage(res.message || 'Đã tạo Word List.', 'success');
                } else {
                    dhSaveMessage((res && res.message) || 'Không tạo được Word List.', 'error');
                }
            })
            .fail(function (xhr) {
                var data = (xhr && xhr.responseJSON) || {};
                var first = data.errors ? Object.values(data.errors)[0] : null;
                dhSaveMessage((Array.isArray(first) ? first[0] : first) || data.message || 'Không tạo được Word List.', 'error');
            })
            .always(function () { $btn.prop('disabled', false); });
    });

    $('#dhNewFolderName').on('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            $('#dhNewFolderCreate').trigger('click');
        }
    });

    $('#dhSaveForm').on('submit', function (e) {
        e.preventDefault();

        var entry = dhSaveEntry;
        var folderId = $('#dhSaveFolder').val();
        if (!entry || !folderId) return;

        var $submit = $('#dhSaveSubmit').prop('disabled', true).text('Đang lưu...');
        dhSaveMessage('', '');

        $.ajax({
            url: '/panel/dictionary/my-word-list/add-word',
            method: 'POST',
            data: {
                _token: dhCsrf(),
                folder_id: folderId,
                word: entry.word,
                part_of_speech: entry.part_of_speech || '',
                definition: entry.definition || '',
                translation: entry.translation || '',
                pronunciation: String(entry.pronunciation || '').replace(/^\/+|\/+$/g, '').trim(),
                example: (entry.examples || []).join('\n'),
                collocation: entry.collocation || '',
                audio_url: entry.audio_url || ''
            }
        })
        .done(function (res) {
            if (!res || !res.success) {
                dhSaveMessage((res && res.message) || 'Không lưu được từ, hãy thử lại.', 'error');
                $submit.prop('disabled', false).text('Lưu từ vựng');
                return;
            }

            var folder = res.data && res.data.folder;
            if (folder) {
                dhLastFolderId = folder.id;
                dhFolders = (dhFolders || []).map(function (f) { return String(f.id) === String(folder.id) ? $.extend({}, f, folder) : f; });
            }

            dhSaveMessage(res.message || 'Đã lưu từ vựng.', 'success');
            $submit.text('Đã lưu ✓');

            if (dhSaveTrigger && $(dhSaveTrigger).hasClass('js-dh-save')) {
                $(dhSaveTrigger).addClass('is-saved').find('span').text('Đã lưu' + (folder ? ' vào ' + folder.name : '') + ' · Lưu thêm');
            }

            setTimeout(dhCloseSaveModal, 900);
        })
        .fail(function (xhr) {
            if (xhr && xhr.status === 401) {
                pdCloseModal($dhSaveModal);
                openAuthModal();
                return;
            }
            var data = (xhr && xhr.responseJSON) || {};
            var first = data.errors ? Object.values(data.errors)[0] : null;
            dhSaveMessage(
                (Array.isArray(first) ? first[0] : first) || data.message
                    || (xhr && xhr.status === 419 ? 'Phiên làm việc đã hết hạn, hãy tải lại trang.' : 'Không lưu được từ, hãy thử lại.'),
                'error'
            );
            $submit.prop('disabled', false).text('Lưu từ vựng');
        });
    });

    // Lối tắt "Lưu vào My Word List": khách → đăng nhập; đã tra từ → lưu nghĩa đầu tiên
    $('#pdQuickSave').on('click', function () {
        if (IS_GUEST) {
            openAuthModal();
            return;
        }
        if (dhEntries.length) {
            dhOpenSave(dhEntries[0], this);
            return;
        }
        $('#pdQuickHint').text('Hãy tra một từ trước, rồi bấm lưu.');
        $('#searchInput').trigger('focus');
    });

    /* ---------- WORD LIST PACK: tìm kiếm + phân trang ---------- */
    var wpPage = 1;

    function wpNorm(text) {
        return String(text || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').trim();
    }

    function wpRender(scrollToTop) {
        var $cards = $('#wpGrid .wp-card');
        if (!$cards.length) return;

        var q = wpNorm($('#wpSearchInput').val());
        var matched = $cards.filter(function () {
            return !q || wpNorm(this.getAttribute('data-search')).indexOf(q) !== -1;
        });

        var pages = Math.max(1, Math.ceil(matched.length / WP_PER_PAGE));
        if (wpPage > pages) wpPage = pages;

        $cards.addClass('hidden');
        matched.slice((wpPage - 1) * WP_PER_PAGE, wpPage * WP_PER_PAGE).removeClass('hidden');
        $('#wpEmpty').toggleClass('hidden', matched.length > 0);

        var html = '';
        if (pages > 1) {
            html += '<button type="button" class="wp-pager__btn" data-page="' + (wpPage - 1) + '" aria-label="Trang trước"' + (wpPage === 1 ? ' disabled' : '') + '>&lsaquo;</button>';
            for (var p = 1; p <= pages; p++) {
                html += '<button type="button" class="wp-pager__btn' + (p === wpPage ? ' is-active' : '') + '" data-page="' + p + '"'
                    + (p === wpPage ? ' aria-current="page"' : '') + '>' + p + '</button>';
            }
            html += '<button type="button" class="wp-pager__btn" data-page="' + (wpPage + 1) + '" aria-label="Trang sau"' + (wpPage === pages ? ' disabled' : '') + '>&rsaquo;</button>';
        }
        $('#wpPager').html(html);

        if (scrollToTop) {
            var top = $('#wordListPack').offset().top - 20;
            if ($(window).scrollTop() > top) $('html, body').animate({ scrollTop: top }, 200);
        }
    }

    $('#wpSearchInput').on('input', function () {
        wpPage = 1;
        wpRender(false);
    });

    $('#wpPager').on('click', '.wp-pager__btn', function () {
        var page = parseInt($(this).attr('data-page'), 10);
        if (!page || page === wpPage) return;
        wpPage = page;
        wpRender(true);
    });

    wpRender(false);

    /* ---------- Chi tiết pack (modal) ----------
     * Mua gói       : khách → đăng nhập; đã đăng nhập → chọn khóa học mở khóa bộ từ.
     * Luyện tập Pro : khách → đăng nhập; đã sở hữu → trang luyện tập; chưa sở hữu → mời mua gói.
     */
    var $wpModal = $('#wpModal').appendTo('body');
    var wpPack = null;
    var wpTrigger = null;
    var wpTopicId = null;            // chủ đề đang mở
    var wpPreviewCache = {};

    function wpShow(html) {
        $('#wpModalBody').html(html);
        $wpModal.find('.wp-modal').scrollTop(0);
    }

    function wpHead(title, sub) {
        return '<h3 class="wp-modal__title" id="wpModalTitle">' + dhEsc(title) + '</h3>'
            + '<p class="wp-modal__meta">' + dhEsc(sub) + '</p>';
    }

    function wpLockedSets() {
        return wpPack.sets.filter(function (set) { return !set.owned; });
    }

    // Bước 1: chi tiết gói
    function wpShowDetail() {
        var p = wpPack;
        var allOwned = !wpLockedSets().length;

        var price = p.price
            ? '<span class="wp-price__sale">' + dhEsc(p.price.sale_label) + '</span>'
                + (p.price.discount > 0
                    ? '<span class="wp-price__original">' + dhEsc(p.price.original_label) + '</span>'
                        + '<span class="wp-price__discount">-' + p.price.discount + '%</span>'
                    : '')
            : '<span class="wp-price__note">Giá theo từng bộ</span>';

        wpShow(
            wpHead(p.name, [p.skill, p.level, p.word_count + ' từ'].join(' · '))
            + '<p class="wp-modal__notice">' + dhEsc(p.description
                || 'Bộ gói này phục vụ hành trình học IELTS theo trình độ hoặc dạng bài. Các chủ đề bên dưới là nội dung chính trong gói.') + '</p>'
            + '<div class="wp-modal__price">' + price + (allOwned ? '<span class="wp-modal__owned">Đã sở hữu</span>' : '') + '</div>'
            + '<h4 class="wp-modal__section">Chủ đề trong gói</h4>'
            + '<div class="wp-topics">' + p.sets.map(function (set) {
                return '<span class="wp-topic">' + dhEsc(set.name) + '</span>';
            }).join('') + '</div>'
            + '<div class="wp-modal__cta">'
            + (allOwned ? '' : '<button type="button" class="wp-btn js-wp-buy">Mua gói</button>')
            + '<button type="button" class="wp-btn' + (allOwned ? '' : ' wp-btn--outline') + ' js-wp-pro">Luyện tập Pro</button>'
            + '</div>'
        );
    }

    // Bước mua: bộ từ được mở khóa qua khóa học chứa nó
    function wpShowBuy() {
        var courses = [];
        wpLockedSets().forEach(function (set) {
            if (!set.bundle_url) return;
            var course = courses.filter(function (c) { return c.url === set.bundle_url; })[0];
            if (!course) {
                course = { url: set.bundle_url, title: set.bundle_title, sets: [] };
                courses.push(course);
            }
            course.sets.push(set.name);
        });

        wpShow(
            wpHead('Mua gói', wpPack.name)
            + '<p class="wp-modal__notice">' + (courses.length
                ? 'Các chủ đề trong gói được mở khóa khi bạn mua khóa học chứa chúng. Giá thanh toán là giá của khóa học.'
                : 'Gói này hiện chưa có khóa học đang mở bán. Vui lòng quay lại sau.') + '</p>'
            + '<ul class="wp-courses">' + courses.map(function (c) {
                return '<li class="wp-course"><div>'
                    + '<p class="wp-course__name">' + dhEsc(c.title || 'Khóa học Edtika') + '</p>'
                    + '<p class="wp-course__sets">Mở khóa: ' + dhEsc(c.sets.join(', ')) + '</p>'
                    + '</div><a class="wp-btn" href="' + dhEsc(c.url) + '">Xem khóa học</a></li>';
            }).join('') + '</ul>'
            + '<div class="wp-modal__cta"><button type="button" class="wp-btn wp-btn--outline js-wp-back">Quay lại gói</button></div>'
        );
    }

    function wpShowLocked() {
        wpShow(
            wpHead('Luyện tập Pro', 'Tính năng này yêu cầu mở khóa gói trước khi truy cập.')
            + '<p class="wp-modal__notice">Bạn có thể xem trước các chủ đề trong gói, nhưng bài luyện tập chỉ mở sau khi bạn sở hữu gói.</p>'
            + '<div class="wp-modal__cta">'
            + '<button type="button" class="wp-btn js-wp-buy">Mua gói</button>'
            + '<button type="button" class="wp-btn wp-btn--outline js-wp-back">Quay lại gói</button>'
            + '</div>'
        );
    }

    function wpCloseModal() {
        pdCloseModal($wpModal);
        if (wpTrigger) wpTrigger.focus();
    }

    function wpNeedLogin() {
        if (!IS_GUEST) return false;
        pdCloseModal($wpModal);
        openAuthModal();
        return true;
    }

    $(document).on('click', '.js-wp-open', function () {
        var pack = WP_PACKS[$(this).closest('.wp-card').attr('data-key')];
        if (!pack) return;
        wpPack = pack;
        wpTrigger = this;
        wpShowDetail();
        pdOpenModal($wpModal);
        $wpModal.find('.wp-modal').trigger('focus');
    });

    $wpModal
        .on('click', '.js-wp-close', wpCloseModal)
        .on('click', '.js-wp-back', wpShowDetail)
        .on('click', '.js-wp-buy', function () {
            if (!wpNeedLogin()) wpShowBuy();
        })
        .on('click', '.js-wp-pro', function () {
            if (wpNeedLogin()) return;
            if (wpPack.sets.some(function (set) { return set.owned; })) {
                window.location.href = '/panel/dictionary';
            } else {
                wpShowLocked();
            }
        });

    // Bấm 1 chủ đề → xem số từ, giá, mô tả và phần giới thiệu giáo viên đã nhập
    $wpModal.on('click', '.js-wp-topic', function () {
        var id = this.getAttribute('data-set-id');
        var $detail = $('#wpTopicDetail');
        var open = wpTopicId !== id;

        $wpModal.find('.js-wp-topic').removeClass('is-active').attr('aria-expanded', 'false');
        wpTopicId = open ? id : null;
        if (!open) {
            $detail.addClass('hidden').empty();
            return;
        }
        $(this).addClass('is-active').attr('aria-expanded', 'true');

        var set = wpPack.sets.filter(function (item) { return String(item.id) === id; })[0];
        var render = function (data) {
            if (wpTopicId !== id) return;   // đã chuyển sang chủ đề khác trong lúc tải
            var parts = [set.description, data && data.intro_content, data && data.feature_content]
                .map(function (text) { return String(text || '').trim(); })
                .filter(function (text, i, all) { return text && all.indexOf(text) === i; });

            $detail.html(
                '<p><strong>' + dhEsc(set.word_count) + ' từ · ' + dhEsc(set.sale_label) + '</strong>' + (set.owned ? ' · Đã sở hữu' : '') + '</p>'
                + parts.map(function (text) { return '<p>' + dhEsc(text) + '</p>'; }).join('')
            ).removeClass('hidden');
        };

        render(wpPreviewCache[id]);
        if (wpPreviewCache[id]) return;

        $.get('/dictionary/word-list-packages/' + encodeURIComponent(id) + '/preview').done(function (res) {
            if (!res || !res.success) return;
            wpPreviewCache[id] = res.data;
            render(res.data);
        });
    });

    $(document).on('keydown', function (e) {
        if (e.key !== 'Escape') return;
        if ($dhSaveModal.hasClass('is-open')) dhCloseSaveModal();
        else if ($wpModal.hasClass('is-open')) wpCloseModal();
    });
})(jQuery);
</script>
@endpush