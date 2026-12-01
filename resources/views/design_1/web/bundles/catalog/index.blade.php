@php
    // Trang dùng header/footer EDTIKA riêng, tắt header/footer của theme Rocket LMS
    $appHeader = true;
    $appFooter = true;
@endphp

@extends('design_1.web.layouts.app')

{{-- GĐ5: trang danh sách khóa học (/classes và /bundles), dựng theo markup + CSS của bản demo --}}

@push('styles_top')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/design_1/css/edtika-storefront.css?v=gd5-4">
    @include('design_1.web.bundles.storefront.styles')
    <style>
        /* Bộ lọc band: nhãn mức phù hợp + khóa không phù hợp gom lại */
        .edk #discovery .edk-match { display: inline-flex; align-self: flex-start; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 999px; font-size: 11px; font-weight: 650; background: #EBFEF7; color: #008A5A; }
        .edk #discovery .edk-match.partial { background: #F3ECFA; color: #5A2B81; }
        .edk #discovery .edk-match[hidden] { display: none; }
        .edk #discovery .edk-catalog-note { text-align: center; color: var(--sub); font-size: 13px; margin: 0 0 16px; }
        .edk #discovery .edk-catalog-note[hidden], .edk #discovery .edk-catalog-more[hidden] { display: none; }
        .edk #discovery .edk-catalog-more { text-align: center; margin-top: 22px; }
        .edk #discovery .course-card.is-other { opacity: .78; }
        .edk #discovery .course-card[hidden] { display: none; }
    </style>
@endpush

@section('content')
    @php
        $typeLabels = [];
        foreach (\App\Models\Bundle::TYPES as $type) {
            $typeLabels[$type] = trans('bundle_learning.bundle_type_' . $type);
        }
    @endphp

    {{-- Header dùng chung với trang home --}}
    @include('design_1.web.includes.edtika_header')

    <div class="edk">
        <main class="wrap">
            <section id="discovery" class="stage on">
                {{-- ===== Hero ===== --}}
                <div class="shell hero">
                    <span class="deco one">✦</span><span class="deco two">✦</span><span class="deco three">✧</span>
                    <h1>Khóa học<br><span>1000+ Lessons</span></h1>
                    <p>Khám phá thư viện khóa học toàn diện theo band điểm mục tiêu. Trải nghiệm hệ thống bài giảng đa dạng topic, bộ công cụ AI Examiner và dịch vụ giáo viên đồng hành 1:1.</p>
                </div>

                {{-- ===== Chọn band ===== --}}
                <div class="shell select-card">
                    <h2 class="section-title" style="font-size:23px">Chọn khóa phù hợp để học tập và luyện đề cùng <span style="color:var(--p)">Edtika</span></h2>
                    <p class="section-sub">Thiết lập band hiện tại và mục tiêu tương lai để tìm lộ trình học phù hợp.</p>
                    <div class="bands">
                        <div class="bands-col">
                            <h3>Trình độ hiện tại</h3>
                            <div id="from-bands" class="band-options js-edk-from"></div>
                        </div>
                        <div class="bands-col">
                            <h3>Mục tiêu tương lai</h3>
                            <div id="to-bands" class="band-options js-edk-to"></div>
                        </div>
                    </div>
                    <p style="text-align:center;color:var(--sub);font-size:12px;margin-bottom:12px">Bạn chưa biết trình độ hiện tại? Chúng tôi có bài kiểm tra đầu vào miễn phí.</p>
                    <div style="text-align:center"><a href="/placement-test" class="action sm">Kiểm tra đầu vào</a></div>
                </div>

                {{-- ===== 4 ô gợi ý ===== --}}
                <div class="feature-row js-edk-stats" id="feature-stats"></div>

                {{-- ===== Gợi ý khóa học ===== --}}
                <div class="shell reco">
                    <div class="reco-head">
                        <h2 class="section-title">Gợi ý khóa học phù hợp với bạn</h2>
                        <p class="section-sub">Lộ trình cá nhân hóa theo band điểm mục tiêu, kết hợp các kỹ năng cốt lõi để nâng cao năng lực tiếng Anh một cách toàn diện.</p>
                    </div>

                    @if($bundles->isEmpty())
                        <p class="section-sub" style="text-align:center">{{ trans('bundle_payment.catalog_empty') }}</p>
                    @else
                        <p class="edk-catalog-note js-edk-note" hidden></p>
                        <div id="course-catalog" class="catalog js-edk-catalog">
                            @foreach($bundles as $index => $bundle)
                                @php
                                    $currency = $bundle->getPriceCurrency();
                                    $offPercent = $bundle->getOriginalPriceDiscountPercent();
                                    $owned = in_array($bundle->id, $ownedIds);
                                    $hasGifts = $bundle->gifts->isNotEmpty();
                                    $hasRibbon = ($hasGifts or $bundle->is_combo);
                                    $summary = \Illuminate\Support\Str::limit(trim(strip_tags((string)$bundle->summary)), 160);
                                    $classification = !empty($bundle->bundle_type) ? ($typeLabels[$bundle->bundle_type] ?? '') : optional($bundle->category)->title;
                                    $comboCourseCount = $bundle->is_combo ? $bundle->comboItems->where('item_type', \App\Models\BundleComboItem::TYPE_BUNDLE)->count() : 0;
                                    $comboSetCount = $bundle->is_combo ? $bundle->comboItems->where('item_type', \App\Models\BundleComboItem::TYPE_VOCABULARY_SET)->count() : 0;
                                    $comboFolderCount = $bundle->is_combo ? $bundle->comboItems->where('item_type', \App\Models\BundleComboItem::TYPE_VOCABULARY_FOLDER)->count() : 0;
                                @endphp

                                <article class="inner course-card {{ $hasRibbon ? 'has-ribbon' : '' }} js-edk-course"
                                         data-order="{{ $index }}"
                                         data-band-from="{{ $bundle->band_from }}"
                                         data-band-to="{{ $bundle->band_to }}"
                                         data-roadmap="{{ $bundle->roadmap_months }}"
                                         data-modules="{{ $bundle->bundle_webinars_count }}"
                                         data-featured="{{ $hasRibbon ? 1 : 0 }}">
                                    @if($bundle->is_combo)
                                        <div class="ed19-corner combo" aria-label="Khóa học Combo"><span class="spark a">✦</span><span class="spark b">✧</span><span class="spark c">✦</span><span class="corner-core">X2</span></div>
                                    @elseif($hasGifts)
                                        <div class="ed19-corner " aria-label="Có quà tặng khóa học"><span class="spark a">✦</span><span class="spark b">✧</span><span class="spark c">✦</span><span class="corner-core">{!! \App\Support\Storefront\StorefrontIcons::GIFT !!}</span></div>
                                    @endif

                                    <span class="edk-match js-edk-match" hidden></span>
                                    <div class="classification">{{ $classification }}</div>
                                    <h3>{{ $bundle->title }}</h3>
                                    <p>{{ $summary }}</p>

                                    <div class="course-perks">
                                        @if($bundle->is_combo)
                                            <span class="tag ed19-pill">COMBO</span>
                                            <span class="tag outline">{{ $comboCourseCount }} khóa học</span>
                                            @if($comboFolderCount > 0)
                                                <span class="tag outline">{{ $comboFolderCount }} folder từ vựng</span>
                                            @endif
                                            @if($comboSetCount > 0)
                                                <span class="tag outline">{{ $comboSetCount }} bộ từ vựng</span>
                                            @endif
                                        @endif
                                        @foreach($bundle->tags->take(4) as $tag)
                                            <span class="tag outline">{{ $tag->title }}</span>
                                        @endforeach
                                        @if($hasGifts)
                                            <span class="tag ed19-pill">Quà tặng khóa học</span>
                                        @endif
                                    </div>

                                    <div class="course-foot">
                                        <div class="course-prices">
                                            @if($bundle->price > 0)
                                                <b class="price">{{ handleBundlePriceByCurrency($bundle->price, $currency) }}</b>
                                                @if($offPercent > 0)
                                                    <s class="old">{{ handleBundlePriceByCurrency($bundle->original_price, $currency) }}</s>
                                                    <span class="tag success">-{{ $offPercent }}%</span>
                                                @endif
                                            @else
                                                <b class="price">{{ trans('public.free') }}</b>
                                            @endif
                                        </div>

                                        <div class="flex pu-card-actions" style="gap:8px">
                                            @if($owned)
                                                <a href="{{ $bundle->is_combo ? '/panel/courses/purchases' : '/panel/courses/purchases/' . $bundle->slug }}" class="action sm primary">Vào học →</a>
                                            @else
                                                <button type="button" class="action sm js-edk-add-cart" data-bundle-id="{{ $bundle->id }}">+ Giỏ hàng</button>
                                                <button type="button" class="action sm primary js-sf-buy" data-bundle-id="{{ $bundle->id }}" data-title="{{ $bundle->title }}">Mua ngay</button>
                                            @endif
                                            <a href="{{ $bundle->getUrl() }}" class="action sm">Chi tiết →</a>
                                        </div>
                                    </div>
                                </article>
                            @endforeach
                        </div>

                        {{-- Khóa không thuộc lộ trình band đã chọn --}}
                        <div class="edk-catalog-more js-edk-more-wrap" hidden>
                            <button type="button" class="action sm js-edk-more"></button>
                        </div>
                    @endif
                </div>
            </section>
        </main>

        @include('design_1.web.bundles.storefront.cart_fab')
    </div>

    {{-- Footer dùng chung với trang home --}}
    @include('design_1.web.includes.edtika_footer')

    {{-- Mua nhanh thật cần đăng nhập; khách bấm "Mua ngay" sẽ mở panel demo (cart_panel) --}}
    @auth
        @include('design_1.web.bundles.storefront.quick_buy_panel')
    @endauth
@endsection

@push('scripts_bottom')
    @include('design_1.web.bundles.storefront.add_to_cart_script')

    <script>
        (function () {
            // Nhóm band theo bản demo: trình độ hiện tại (điểm cuối) và mục tiêu (điểm đầu)
            var fromGroups = [
                {label: 'BAND 0 - 3.0', end: 3}, {label: 'BAND 3.5 - 4.0', end: 4},
                {label: 'BAND 4.5 - 5.0', end: 5}, {label: 'BAND 5.5 - 6.0', end: 6}
            ];
            var toGroups = [
                {label: 'BAND 4.0 - 4.5', start: 4}, {label: 'BAND 5.0 - 5.5', start: 5},
                {label: 'BAND 6.0 - 6.5', start: 6}, {label: 'BAND 7.0+', start: 7}
            ];

            var state = {from: 1, to: 2};
            try {
                var saved = JSON.parse(localStorage.getItem('edtika-band-picker') || 'null');
                if (saved && typeof saved.from === 'number' && typeof saved.to === 'number') {
                    state = saved;
                }
            } catch (e) {}

            var fromBox = document.querySelector('.js-edk-from');
            var toBox = document.querySelector('.js-edk-to');
            var statsBox = document.querySelector('.js-edk-stats');
            var catalog = document.querySelector('.js-edk-catalog');

            function fixTarget() {
                if (toGroups[state.to].start <= fromGroups[state.from].end) {
                    for (var i = 0; i < toGroups.length; i++) {
                        if (toGroups[i].start > fromGroups[state.from].end) {
                            state.to = i;
                            break;
                        }
                    }
                }
            }

            // Mức phù hợp của khóa với lộ trình [band hiện tại -> band mục tiêu]
            //  3: bắt đầu từ trình độ hiện tại và đưa tới mục tiêu
            //  2: phủ một phần lộ trình
            //  1: khóa chưa khai báo band (luôn hiện, xếp sau)
            //  0: không thuộc lộ trình (gom vào "Xem thêm")
            function relevance(card, currentEnd, targetStart) {
                var from = parseFloat(card.dataset.bandFrom);
                var to = parseFloat(card.dataset.bandTo);
                if (isNaN(from) && isNaN(to)) {
                    return 1;
                }
                if (isNaN(from)) { from = 0; }
                if (isNaN(to)) { to = 9; }
                if (from <= currentEnd + 0.5 && to >= targetStart) {
                    return 3;
                }
                if (from < targetStart + 0.5 && to > currentEnd - 0.5) {
                    return 2;
                }
                return 0;
            }

            var showOthers = false;
            var moreWrap = document.querySelector('.js-edk-more-wrap');
            var moreButton = document.querySelector('.js-edk-more');
            var note = document.querySelector('.js-edk-note');
            var matchLabels = {3: '✓ Phù hợp lộ trình của bạn', 2: 'Phù hợp một phần lộ trình'};

            if (moreButton) {
                moreButton.addEventListener('click', function () {
                    showOthers = !showOthers;
                    render();
                });
            }

            function bandButton(label, selected, disabled, onClick) {
                var button = document.createElement('button');
                button.type = 'button';
                button.textContent = label;
                button.className = selected ? 'selected' : '';
                button.disabled = !!disabled;
                button.addEventListener('click', onClick);
                return button;
            }

            function render() {
                fixTarget();

                fromBox.innerHTML = '';
                fromGroups.forEach(function (group, index) {
                    fromBox.appendChild(bandButton(group.label, index === state.from, false, function () {
                        state.from = index;
                        showOthers = false;
                        render();
                    }));
                });

                toBox.innerHTML = '';
                toGroups.forEach(function (group, index) {
                    toBox.appendChild(bandButton(group.label, index === state.to, group.start <= fromGroups[state.from].end, function () {
                        state.to = index;
                        showOthers = false;
                        render();
                    }));
                });

                var currentEnd = fromGroups[state.from].end;
                var targetStart = toGroups[state.to].start;
                var gap = targetStart - currentEnd;
                var cards = catalog ? Array.prototype.slice.call(catalog.querySelectorAll('.js-edk-course')) : [];

                cards.forEach(function (card) {
                    card._score = relevance(card, currentEnd, targetStart);
                });

                // Mức phù hợp band trước, cùng mức thì khóa có quà / combo lên trước, rồi khóa mới nhất
                cards.sort(function (a, b) {
                    return (b._score - a._score)
                        || (parseInt(b.dataset.featured, 10) - parseInt(a.dataset.featured, 10))
                        || (parseInt(a.dataset.order, 10) - parseInt(b.dataset.order, 10));
                }).forEach(function (card) {
                    catalog.appendChild(card);
                });

                var matched = cards.filter(function (card) { return card._score >= 2; }).length;
                var others = cards.filter(function (card) { return card._score === 0; }).length;
                // Không có khóa nào đúng lộ trình: hiện tất cả để học viên vẫn có lựa chọn
                var revealAll = matched === 0 || showOthers;

                cards.forEach(function (card) {
                    var badge = card.querySelector('.js-edk-match');
                    if (badge) {
                        badge.hidden = !matchLabels[card._score];
                        badge.textContent = matchLabels[card._score] || '';
                        badge.className = 'edk-match js-edk-match' + (card._score === 2 ? ' partial' : '');
                    }
                    card.hidden = card._score === 0 && !revealAll;
                    card.classList.toggle('is-other', card._score === 0 && matched > 0);
                });

                if (note) {
                    note.hidden = false;
                    note.textContent = matched > 0
                        ? 'Có ' + matched + ' khóa học phù hợp lộ trình ' + fromGroups[state.from].label.replace('BAND ', 'band ') + ' → ' + toGroups[state.to].label.replace('BAND ', 'band ') + '.'
                        : 'Chưa có khóa học đúng lộ trình này - bạn có thể tham khảo các khóa học bên dưới.';
                }

                if (moreWrap) {
                    moreWrap.hidden = !(matched > 0 && others > 0);
                    moreButton.textContent = showOthers ? 'Thu gọn ▴' : 'Xem thêm ' + others + ' khóa học khác ▾';
                }

                var best = cards.filter(function (card) { return card._score >= 3; })[0];
                var modules = best && parseInt(best.dataset.modules, 10) ? parseInt(best.dataset.modules, 10) : (gap > 2 ? 4 : gap > 1 ? 3 : 2);
                var months = best && parseInt(best.dataset.roadmap, 10) ? parseInt(best.dataset.roadmap, 10) : (gap > 2 ? 12 : gap > 1 ? 8 : 4);
                var intensive = months > 8 ? 4 : months > 4 ? 3 : 2;

                var stats = [
                    {n: modules + ' module', s: 'Gợi ý theo trình độ', i: '▤'},
                    {n: months + ' tháng', s: 'Lộ trình học tập', i: '◷'},
                    {n: intensive + ' tháng', s: 'Một khóa học chuyên sâu', i: '▣'},
                    {n: toGroups[state.to].label.replace('BAND ', 'Band '), s: 'Mục tiêu tương lai', i: '✦'}
                ];

                statsBox.innerHTML = '';
                stats.forEach(function (item) {
                    var tile = document.createElement('div');
                    tile.className = 'shell feature';
                    tile.innerHTML = '<div><div class="n"></div><div class="s"></div></div><div class="ico"></div>';
                    tile.querySelector('.n').textContent = item.n;
                    tile.querySelector('.s').textContent = item.s;
                    tile.querySelector('.ico').textContent = item.i;
                    statsBox.appendChild(tile);
                });

                try {
                    localStorage.setItem('edtika-band-picker', JSON.stringify(state));
                } catch (e) {}
            }

            render();
        })();
    </script>
@endpush
