@php
    // Trang dùng header/footer EDTIKA riêng, tắt header/footer của theme Rocket LMS
    $appHeader = true;
    $appFooter = true;
@endphp

@extends('design_1.web.layouts.app')

{{-- GĐ5: trang chi tiết khóa học, dựng theo markup + CSS của bản demo --}}

@push('styles_top')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/design_1/css/edtika-storefront.css?v=gd5-4">
    @include('design_1.web.bundles.storefront.styles')
    <style>
        /* Combo khóa học: danh sách khóa học + bộ từ vựng trong combo */
        .edk #detail .edk-combo { padding: 24px 26px; margin: 22px 0 8px; }
        .edk #detail .edk-combo__head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 12px; margin-bottom: 16px; }
        .edk #detail .edk-combo__head h2 { color: var(--p); font-size: 22px; margin: 0 0 3px; }
        .edk #detail .edk-combo__head p { margin: 0; color: var(--sub); font-size: 12px; }
        .edk #detail .edk-combo__saving { display: flex; flex-direction: column; align-items: flex-end; gap: 2px; font-size: 12px; color: var(--sub); }
        .edk #detail .edk-combo__saving b { color: #008A5A; font-size: 14px; }
        .edk #detail .edk-combo__grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
        .edk #detail .edk-combo__item { padding: 16px; display: flex; flex-direction: column; gap: 6px; }
        .edk #detail .edk-combo__item.is-vocab { background: #faf7fd; }
        .edk #detail .edk-combo__kind { font-size: 10px; font-weight: 650; letter-spacing: .08em; text-transform: uppercase; color: var(--sub); }
        .edk #detail .edk-combo__item h3 { font-size: 16px; font-weight: 680; color: var(--ink, #21182e); margin: 0; line-height: 1.3; }
        .edk #detail .edk-combo__item p { font-size: 12px; color: var(--sub); margin: 0; flex: 1; }
        .edk #detail .edk-combo__meta { display: flex; flex-wrap: wrap; gap: 6px; }
        .edk #detail .edk-combo__sets { list-style: none; margin: 2px 0 4px; padding: 0; display: grid; gap: 3px; font-size: 12px; color: var(--ink, #21182e); }
        .edk #detail .edk-combo__sets li::before { content: "• "; color: var(--p); }
        .edk #detail .edk-combo__sets li span, .edk #detail .edk-combo__sets li.more { color: var(--sub); }
        .edk #detail .edk-combo__sets li.more::before { content: ""; }
        .edk #detail .edk-combo__foot { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-top: 4px; font-size: 12px; color: var(--sub); }
        @media (max-width: 900px) { .edk #detail .edk-combo__grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 560px) { .edk #detail .edk-combo__grid { grid-template-columns: 1fr; } .edk #detail .edk-combo__saving { align-items: flex-start; } }
    </style>
    <style>
        /* Video giới thiệu thật nằm trong khung preview của demo */
        .edk #detail .preview-screen { position: relative; overflow: hidden; }
        .edk #detail .preview-screen iframe,
        .edk #detail .preview-screen video { position: absolute; inset: 0; width: 100%; height: 100%; border: 0; border-radius: inherit; background: #000; }
        .edk #detail .detail-intro .detail-buy > .edk-detail-actions { grid-area: purchase; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .edk .slides-viewport { overflow-x: auto; scroll-behavior: smooth; scrollbar-width: none; }
        .edk .slides-viewport::-webkit-scrollbar { display: none; }
    </style>
@endpush

@section('content')
    @php
        $currency = $bundle->getPriceCurrency();
        $offPercent = $bundle->getOriginalPriceDiscountPercent();

        // Video giới thiệu: YouTube / Vimeo nhúng iframe, còn lại phát bằng thẻ <video>
        $demoEmbed = null;
        $demoVideoUrl = null;
        if (!empty($bundle->video_demo)) {
            if ($bundle->video_demo_source === 'youtube' and preg_match('~(?:youtu\.be/|v=|embed/|shorts/)([A-Za-z0-9_-]{6,})~', $bundle->video_demo, $match)) {
                $demoEmbed = 'https://www.youtube.com/embed/' . $match[1];
            } elseif ($bundle->video_demo_source === 'vimeo' and preg_match('~vimeo\.com/(?:video/)?(\d+)~', $bundle->video_demo, $match)) {
                $demoEmbed = 'https://player.vimeo.com/video/' . $match[1];
            } else {
                $demoVideoUrl = $bundle->video_demo_source === 'upload' ? url($bundle->video_demo) : $bundle->video_demo;
            }
        }
        $demoDuration = !empty($bundle->demo_video_duration)
            ? sprintf('%02d:%02d', intdiv($bundle->demo_video_duration, 60), $bundle->demo_video_duration % 60)
            : null;
    @endphp

    {{-- Header dùng chung với trang home --}}
    @include('design_1.web.includes.edtika_header')

    <div class="edk">
        <main class="wrap">
            <section id="detail" class="stage on">
                <div class="crumb">
                    <a href="/classes">Khóa học</a><span>›</span><b>{{ $bundle->is_combo ? 'Thông tin combo' : 'Thông tin khóa học' }}</b>
                </div>

                {{-- ===== Hero ===== --}}
                <div class="shell detail-hero">
                    <div class="detail-intro">
                        <div class="detail-eyebrow">{{ $bundle->is_combo ? 'COMBO KHÓA HỌC' : 'THÔNG TIN KHÓA HỌC' }}</div>
                        <h1>{{ $bundle->title }}</h1>
                        @if(!empty($bundle->summary))
                            <p>{{ trim(strip_tags($bundle->summary)) }}</p>
                        @endif

                        <div class="meta-pills">
                            <span class="tag">{{ strtoupper($bundle->exam_type ?: 'ielts') }}</span>
                            @if($bundle->is_combo)
                                <span class="tag outline">{{ $comboCourses->count() }} khóa học</span>
                                @if($comboFolders->isNotEmpty())
                                    <span class="tag outline">{{ $comboFolders->count() }} folder từ vựng</span>
                                @endif
                                @if($comboSets->isNotEmpty())
                                    <span class="tag outline">{{ $comboSets->count() }} bộ từ vựng</span>
                                @endif
                            @endif
                            <span class="tag outline">{{ $modules->count() }} module</span>
                            <span class="tag outline">{{ $lessonsCount }} lessons</span>
                            <span class="tag outline">{{ $videosCount }} video</span>
                            @if($bundle->is_combo)
                                <span class="tag ed19-pill">COMBO</span>
                            @endif
                        </div>

                        <div class="detail-buy">
                            <div class="detail-purchase">
                                @if($bundle->price > 0)
                                    <span class="price">{{ handleBundlePriceByCurrency($bundle->price, $currency) }}</span>
                                    @if($offPercent > 0)
                                        <span class="old">{{ handleBundlePriceByCurrency($bundle->original_price, $currency) }}</span>
                                        <span class="tag success">-{{ $offPercent }}%</span>
                                    @endif
                                @else
                                    <span class="price">{{ trans('public.free') }}</span>
                                @endif
                            </div>

                            <div class="edk-detail-actions">
                                @if($owned)
                                    {{-- Combo: các khóa bên trong nằm ở "Khóa học của tôi" --}}
                                    <a href="{{ $bundle->is_combo ? '/panel/courses/purchases' : '/panel/courses/purchases/' . $bundle->slug }}" class="action primary">Vào học →</a>
                                @else
                                    <button type="button" class="action primary js-sf-buy" data-bundle-id="{{ $bundle->id }}" data-title="{{ $bundle->title }}">Mua ngay →</button>
                                    <button type="button" class="action pu-detail-cart js-edk-add-cart" data-bundle-id="{{ $bundle->id }}">+ Thêm vào giỏ</button>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="detail-aside">
                        <div class="video-preview">
                            <div class="preview-screen">
                                @if(!empty($demoEmbed))
                                    <iframe src="{{ $demoEmbed }}" title="{{ $bundle->title }}" allow="accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture" allowfullscreen loading="lazy"></iframe>
                                @elseif(!empty($demoVideoUrl))
                                    <video src="{{ $demoVideoUrl }}" controls preload="metadata"></video>
                                @else
                                    <span class="preview-play" aria-hidden="true">▶</span>
                                @endif
                                @if($demoDuration and empty($demoEmbed) and empty($demoVideoUrl))
                                    <div style="position:absolute;bottom:12px;font-size:11px;opacity:.86">{{ $demoDuration }}</div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ===== Combo gồm những gì ===== --}}
                @if($bundle->is_combo)
                    @php
                        $comboRetail = 0;
                        foreach ($comboCourses as $comboCourse) {
                            if ($comboCourse->getPriceCurrency() === $currency) { $comboRetail += (float)$comboCourse->price; }
                        }
                        // Bộ từ lẻ + các bộ trong folder (bộ vừa lẻ vừa trong folder chỉ tính 1 lần)
                        $comboAllSets = $comboSets->merge($comboFolders->flatMap(function ($comboFolder) { return $comboFolder->approved_sets; }))->unique('id');
                        $comboRetail += \App\Services\Bundle\ComboService::folderPrice($comboAllSets, $currency);
                        $comboSaving = $comboRetail - (float)$bundle->price;
                    @endphp
                    <section class="shell edk-combo" aria-label="Combo gồm">
                        <div class="edk-combo__head">
                            <div>
                                <h2>Combo gồm</h2>
                                <p>Mua một lần, học tất cả khóa học và dùng mọi bộ từ trong các folder bên dưới.</p>
                            </div>
                            @if($comboRetail > 0 and $comboSaving > 0)
                                <div class="edk-combo__saving">
                                    <span>Mua lẻ: <s>{{ handleBundlePriceByCurrency($comboRetail, $currency) }}</s></span>
                                    <b>Tiết kiệm {{ handleBundlePriceByCurrency($comboSaving, $currency) }}</b>
                                </div>
                            @endif
                        </div>

                        <div class="edk-combo__grid">
                            @foreach($comboCourses as $comboIndex => $comboCourse)
                                <article class="inner edk-combo__item">
                                    <span class="edk-combo__kind">Khóa học {{ str_pad($comboIndex + 1, 2, '0', STR_PAD_LEFT) }}</span>
                                    <h3>{{ $comboCourse->title }}</h3>
                                    <p>{{ \Illuminate\Support\Str::limit(trim(strip_tags((string)$comboCourse->summary)), 120) }}</p>
                                    <div class="edk-combo__meta">
                                        <span class="tag outline">{{ (int)$comboCourse->bundle_webinars_count }} module</span>
                                        @if(!is_null($comboCourse->band_from) or !is_null($comboCourse->band_to))
                                            <span class="tag outline">Band {{ $comboCourse->band_from ?? '?' }} → {{ $comboCourse->band_to ?? '?' }}</span>
                                        @endif
                                    </div>
                                    <div class="edk-combo__foot">
                                        @if((float)$comboCourse->price > 0)
                                            <s>{{ handleBundlePriceByCurrency($comboCourse->price, $comboCourse->getPriceCurrency()) }}</s>
                                        @endif
                                        @if($comboCourse->catalog_visible and empty($comboCourse->hidden_at))
                                            <a href="{{ $comboCourse->getUrl() }}" class="action sm">Xem khóa →</a>
                                        @endif
                                    </div>
                                </article>
                            @endforeach

                            @foreach($comboFolders as $comboFolder)
                                @php $comboFolderPrice = \App\Services\Bundle\ComboService::folderPrice($comboFolder->approved_sets, $currency); @endphp
                                <article class="inner edk-combo__item is-vocab">
                                    <span class="edk-combo__kind">Folder từ vựng</span>
                                    <h3>{{ $comboFolder->name }}</h3>
                                    <p>{{ \Illuminate\Support\Str::limit(trim(strip_tags((string)$comboFolder->description)), 120) }}</p>
                                    @if($comboFolder->approved_sets->isNotEmpty())
                                        <ul class="edk-combo__sets">
                                            @foreach($comboFolder->approved_sets->take(4) as $folderSet)
                                                <li>{{ $folderSet->name }} <span>· {{ (int)$folderSet->words_count }} từ</span></li>
                                            @endforeach
                                            @if($comboFolder->approved_sets->count() > 4)
                                                <li class="more">+ {{ $comboFolder->approved_sets->count() - 4 }} bộ từ khác</li>
                                            @endif
                                        </ul>
                                    @endif
                                    <div class="edk-combo__meta">
                                        <span class="tag outline">{{ $comboFolder->approved_sets->count() }} bộ từ</span>
                                        <span class="tag outline">{{ (int)$comboFolder->approved_sets->sum('words_count') }} từ</span>
                                        @if(!empty($comboFolder->level))
                                            <span class="tag outline">{{ $comboFolder->level }}</span>
                                        @endif
                                    </div>
                                    @if($comboFolderPrice > 0)
                                        <div class="edk-combo__foot"><s>{{ handleBundlePriceByCurrency($comboFolderPrice, $currency) }}</s></div>
                                    @endif
                                </article>
                            @endforeach

                            @foreach($comboSets as $comboSet)
                                <article class="inner edk-combo__item is-vocab">
                                    <span class="edk-combo__kind">Bộ từ vựng</span>
                                    <h3>{{ $comboSet->name }}</h3>
                                    <p>{{ \Illuminate\Support\Str::limit(trim(strip_tags((string)$comboSet->description)), 120) }}</p>
                                    <div class="edk-combo__meta">
                                        <span class="tag outline">{{ (int)$comboSet->words_count }} từ</span>
                                        <span class="tag outline">Dictionary &amp; Flashcard</span>
                                    </div>
                                    @php $comboSetPrice = \App\Services\Bundle\ComboService::vocabularySetPrice($comboSet); @endphp
                                    @if($comboSetPrice > 0)
                                        <div class="edk-combo__foot"><s>{{ number_format($comboSetPrice, 0, ',', '.') }} {{ $comboSet->currency_code ?: 'VND' }}</s></div>
                                    @endif
                                </article>
                            @endforeach
                        </div>
                    </section>
                @endif

                {{-- ===== Quà tặng khóa học ===== --}}
                @if($bundle->gifts->isNotEmpty())
                    <section class="ed19-bonus" aria-label="Quà tặng khóa học">
                        <span class="ed19-ambient">✦</span><span class="ed19-ambient">✧</span><span class="ed19-ambient">✦</span><span class="ed19-ambient">✧</span>
                        <div class="ed19-bonus-header">
                            <span class="ed19-gift-icon">{!! \App\Support\Storefront\StorefrontIcons::GIFT !!}</span>
                            <div>
                                <h2>QUÀ TẶNG KHÓA HỌC</h2>
                                <p>Đặc quyền học tập đi kèm khi sở hữu khóa học này.</p>
                            </div>
                        </div>
                        <div class="ed19-bonus-grid">
                            @foreach($bundle->gifts as $gift)
                                <article class="ed19-gift-tile" @if(!empty($gift->description)) title="{{ $gift->description }}" @endif>
                                    <div class="ed19-gift-thumb">{!! \App\Support\Storefront\StorefrontIcons::giftItem($gift->icon) !!}</div>
                                    <strong>{{ $gift->title }}</strong>
                                </article>
                            @endforeach
                        </div>
                    </section>
                @endif

                {{-- ===== Chi tiết và nội dung ===== --}}
                <div class="detail-title">
                    <h2>Chi tiết và nội dung</h2>
                    <p>Khám phá hệ thống module, bài tập tương tác và các hoạt động đánh giá xuyên suốt khóa học.</p>
                </div>

                <div class="slides-viewport js-edk-slides">
                    <div id="info-track" class="info-track">
                        @foreach($highlights as $index => $highlight)
                            <button type="button" class="info-tile {{ $index === 0 ? 'current' : '' }} js-edk-slide" aria-label="Xem {{ $highlight['title'] }}">
                                <span class="tile-number">{{ str_pad($index + 1, 2, '0', STR_PAD_LEFT) }}</span>
                                <b>{{ $highlight['title'] }}</b>
                                <span>{{ $highlight['description'] }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
                <div class="slider-controls">
                    <button type="button" aria-label="Thẻ trước" class="js-edk-slide-prev">‹</button>
                    <button type="button" aria-label="Thẻ tiếp theo" class="js-edk-slide-next">›</button>
                </div>

                {{-- ===== Mô tả đầy đủ (nếu teacher nhập) ===== --}}
                @if(!empty(trim(strip_tags((string)$bundle->description))))
                    <div class="shell" style="padding:24px 28px;margin-top:24px">
                        <h2 class="section-title">Giới thiệu khóa học</h2>
                        <div class="section-sub" style="font-size:14px">{!! clean($bundle->description) !!}</div>
                    </div>
                @endif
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
        // Từ "Khóa học của tôi" bấm "Mua khóa học" (?buy=1): mở ngay panel mua nhanh
        (function () {
            if (!/[?&]buy=1\b/.test(window.location.search)) {
                return;
            }
            window.addEventListener('load', function () {
                var buyButton = document.querySelector('.js-sf-buy');
                if (buyButton) {
                    buyButton.click();
                }
            });
        })();
    </script>

    <script>
        (function () {
            var viewport = document.querySelector('.js-edk-slides');
            if (!viewport) {
                return;
            }

            var tiles = Array.prototype.slice.call(viewport.querySelectorAll('.js-edk-slide'));
            var prev = document.querySelector('.js-edk-slide-prev');
            var next = document.querySelector('.js-edk-slide-next');
            var current = 0;

            function select(index) {
                current = Math.max(0, Math.min(tiles.length - 1, index));
                tiles.forEach(function (tile, i) {
                    tile.classList.toggle('current', i === current);
                });
                var tile = tiles[current];
                if (tile) {
                    viewport.scrollTo({left: tile.offsetLeft - viewport.offsetLeft, behavior: 'smooth'});
                }
                prev.disabled = current === 0;
                next.disabled = current === tiles.length - 1;
            }

            tiles.forEach(function (tile, index) {
                tile.addEventListener('click', function () {
                    select(index);
                });
            });
            prev.addEventListener('click', function () { select(current - 1); });
            next.addEventListener('click', function () { select(current + 1); });

            prev.disabled = true;
            next.disabled = tiles.length <= 1;
        })();
    </script>
@endpush
