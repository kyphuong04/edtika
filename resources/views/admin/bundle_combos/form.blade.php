@extends('admin.layouts.app')

{{--
    Manager tạo / sửa combo khóa học.
    Biến: $combo (null khi tạo mới), $bundles, $vocabularyFolders, $legacySets, $selectedBundleIds, $selectedFolderIds
--}}

@push('styles_top')
    <style>
        .bc-form .form-group label { font-weight: 600; }
        .bc-picker { border: 1px solid #e5e7eb; border-radius: 10px; }
        .bc-picker__head { display: flex; gap: 8px; align-items: center; padding: 10px 12px; border-bottom: 1px solid #f1f1f4; }
        .bc-picker__head input { flex: 1; }
        .bc-picker__count { font-size: 12px; color: #511D99; font-weight: 600; white-space: nowrap; }
        .bc-picker__list { max-height: 340px; overflow: auto; padding: 4px 0; }
        .bc-option { display: flex; gap: 10px; align-items: flex-start; padding: 9px 12px; margin: 0; cursor: pointer; border-bottom: 1px solid #f7f7f9; font-weight: 400 !important; }
        .bc-option:hover { background: #faf8fd; }
        .bc-option input { margin-top: 4px; accent-color: #511D99; }
        .bc-option__main { flex: 1; min-width: 0; }
        .bc-option__title { color: #1f2937; font-weight: 600; }
        .bc-option__meta { font-size: 12px; color: #6b7280; }
        .bc-option__price { font-size: 12px; color: #374151; white-space: nowrap; }
        .bc-option.is-checked { background: #f6f1fc; }
        .bc-option__sets { font-size: 12px; color: #8a7d99; margin-top: 2px; }
        .bc-legacy { border: 1px dashed #e8c88f; border-radius: 10px; background: #fffaf0; }
        .bc-legacy__title { font-size: 12px; font-weight: 700; color: #b25b00; padding: 8px 12px 0; }
        .bc-option[hidden] { display: none; }
        .bc-empty-list { padding: 18px 12px; color: #6b7280; font-size: 13px; }
        .bc-summary { background: #faf8fd; border: 1px dashed #d9c9ec; border-radius: 10px; padding: 12px 14px; font-size: 13px; }
        .bc-summary b { color: #511D99; }
        .bc-warn { color: #b25b00; font-size: 12px; }
        .bc-sticky { position: sticky; top: 90px; }
    </style>
@endpush

@section('content')
    @php
        $isEdit = !empty($combo);
        $action = $isEdit ? getAdminPanelUrl('/bundle-combos/' . $combo->id . '/update') : getAdminPanelUrl('/bundle-combos/store');
        $currency = old('price_currency', $isEdit ? $combo->getPriceCurrency() : 'VND');
        $visible = old('catalog_visible', $isEdit ? (int)$combo->catalog_visible : 0);
        $originalValue = old('original_price', $isEdit ? $combo->original_price : '');
    @endphp

    <section class="section bc-form">
        <div class="section-header">
            <h1>{{ $pageTitle }}</h1>
            <div class="section-header-breadcrumb">
                <div class="breadcrumb-item active"><a href="{{ getAdminPanelUrl() }}">{{ trans('admin/main.dashboard') }}</a></div>
                <div class="breadcrumb-item"><a href="{{ getAdminPanelUrl('/bundle-combos') }}">Combo khóa học</a></div>
                <div class="breadcrumb-item">{{ $isEdit ? 'Sửa' : 'Tạo mới' }}</div>
            </div>
        </div>

        <div class="section-body">
            @if($errors->any())
                <div class="alert alert-danger">
                    @foreach($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif

            <form action="{{ $action }}" method="POST" class="js-combo-form">
                {{ csrf_field() }}

                <div class="row">
                    <div class="col-12 col-lg-8">
                        {{-- ===== Thông tin ===== --}}
                        <div class="card">
                            <div class="card-header"><h4>Thông tin combo</h4></div>
                            <div class="card-body">
                                <div class="form-group">
                                    <label for="comboTitle">Tên combo <span class="text-danger">*</span></label>
                                    <input type="text" id="comboTitle" name="title" maxlength="255" required class="form-control @error('title') is-invalid @enderror"
                                           value="{{ old('title', $isEdit ? $combo->title : '') }}" placeholder="Ví dụ: Combo Writing + Speaking band 6.5">
                                </div>

                                <div class="form-group">
                                    <label for="comboSummary">Mô tả ngắn</label>
                                    <textarea id="comboSummary" name="summary" rows="2" maxlength="1000" class="form-control" style="height:auto"
                                              placeholder="Hiện trên thẻ combo ở trang /classes">{{ old('summary', $isEdit ? $combo->summary : '') }}</textarea>
                                </div>

                                <div class="form-group mb-0">
                                    <label for="comboDescription">Giới thiệu chi tiết</label>
                                    <textarea id="comboDescription" name="description" rows="5" class="form-control" style="height:auto"
                                              placeholder="Hiện ở trang chi tiết combo: combo phù hợp với ai, học theo thứ tự nào...">{{ old('description', $isEdit ? $combo->description : '') }}</textarea>
                                </div>
                            </div>
                        </div>

                        {{-- ===== Khóa học ===== --}}
                        <div class="card">
                            <div class="card-header"><h4>Khóa học trong combo</h4></div>
                            <div class="card-body">
                                <div class="bc-picker js-picker" data-kind="bundle">
                                    <div class="bc-picker__head">
                                        <input type="search" class="form-control form-control-sm js-picker-search" placeholder="Tìm khóa học...">
                                        <span class="bc-picker__count js-picker-count"></span>
                                    </div>
                                    <div class="bc-picker__list">
                                        @forelse($bundles as $bundleOption)
                                            @php
                                                $optionCurrency = $bundleOption->getPriceCurrency();
                                                $band = (!is_null($bundleOption->band_from) or !is_null($bundleOption->band_to))
                                                    ? 'Band ' . ($bundleOption->band_from ?? '?') . ' → ' . ($bundleOption->band_to ?? '?')
                                                    : null;
                                            @endphp
                                            <label class="bc-option js-picker-option" data-search="{{ mb_strtolower($bundleOption->title . ' ' . optional($bundleOption->teacher)->full_name) }}"
                                                   data-price="{{ (int)$bundleOption->price }}" data-currency="{{ $optionCurrency }}">
                                                <input type="checkbox" name="bundles[]" value="{{ $bundleOption->id }}" {{ in_array((int)$bundleOption->id, $selectedBundleIds, true) ? 'checked' : '' }}>
                                                <span class="bc-option__main">
                                                    <span class="bc-option__title d-block">{{ $bundleOption->title }}</span>
                                                    <span class="bc-option__meta">
                                                        {{ optional($bundleOption->teacher)->full_name ?? '—' }}
                                                        @if($band) · {{ $band }} @endif
                                                    </span>
                                                </span>
                                                <span class="bc-option__price">{{ handleBundlePriceByCurrency($bundleOption->price, $optionCurrency) }}</span>
                                            </label>
                                        @empty
                                            <div class="bc-empty-list">Chưa có khóa học nào đã được duyệt.</div>
                                        @endforelse
                                    </div>
                                </div>
                                <small class="text-muted d-block mt-2">Chỉ hiện các khóa học đã được duyệt. Học viên mua combo được học tất cả khóa đã chọn.</small>
                            </div>
                        </div>

                        {{-- ===== Folder từ vựng ===== --}}
                        <div class="card">
                            <div class="card-header"><h4>Folder từ vựng trong combo</h4></div>
                            <div class="card-body">
                                <div class="bc-picker js-picker" data-kind="folder">
                                    <div class="bc-picker__head">
                                        <input type="search" class="form-control form-control-sm js-picker-search" placeholder="Tìm folder, bộ từ hoặc teacher...">
                                        <span class="bc-picker__count js-picker-count"></span>
                                    </div>
                                    <div class="bc-picker__list">
                                        @forelse($vocabularyFolders as $folderOption)
                                            @php
                                                $folderSets = $folderOption->approved_sets;
                                                $folderWords = (int)$folderSets->sum('words_count');
                                                $folderPrices = [];
                                                foreach (\App\Models\BundleVocabularySet::$currencies as $folderCurrency) {
                                                    $folderPrices[$folderCurrency] = (int)\App\Services\Bundle\ComboService::folderPrice($folderSets, $folderCurrency);
                                                }
                                                $folderPriceLabel = collect($folderPrices)->filter()->map(function ($value, $code) {
                                                    return number_format($value, 0, ',', '.') . ' ' . $code;
                                                })->implode(' + ');
                                            @endphp
                                            <label class="bc-option js-picker-option"
                                                   data-search="{{ mb_strtolower($folderOption->name . ' ' . optional($folderOption->creator)->full_name . ' ' . $folderSets->pluck('name')->implode(' ')) }}"
                                                   data-prices="{{ json_encode($folderPrices) }}">
                                                <input type="checkbox" name="vocabulary_folders[]" value="{{ $folderOption->id }}" {{ in_array((int)$folderOption->id, $selectedFolderIds, true) ? 'checked' : '' }}>
                                                <span class="bc-option__main">
                                                    <span class="bc-option__title d-block">📁 {{ $folderOption->name }}</span>
                                                    <span class="bc-option__meta">
                                                        {{ $folderSets->count() }} bộ từ · {{ $folderWords }} từ · {{ optional($folderOption->creator)->full_name ?? '—' }}
                                                        @if(!empty($folderOption->level)) · {{ $folderOption->level }} @endif
                                                    </span>
                                                    <span class="bc-option__sets d-block">{{ \Illuminate\Support\Str::limit($folderSets->pluck('name')->implode(' · '), 160) }}</span>
                                                </span>
                                                <span class="bc-option__price">{{ $folderPriceLabel !== '' ? $folderPriceLabel : 'Chưa đặt giá' }}</span>
                                            </label>
                                        @empty
                                            <div class="bc-empty-list">Chưa có folder nào có bộ từ đã được duyệt.</div>
                                        @endforelse
                                    </div>
                                </div>
                                <small class="text-muted d-block mt-2">
                                    Folder do teacher tạo ở Thư viện từ vựng. Học viên mua combo được dùng <strong>mọi bộ từ đã duyệt trong folder</strong>
                                    (kể cả bộ teacher thêm vào folder sau này) trong Dictionary &amp; Flashcard. Giá lẻ của folder = tổng giá các bộ từ bên trong.
                                </small>

                                @if($legacySets->isNotEmpty())
                                    {{-- Combo tạo trước khi chọn theo folder: giữ các bộ từ lẻ đã chọn --}}
                                    <div class="bc-legacy mt-3 js-picker">
                                        <div class="bc-legacy__title">Bộ từ lẻ đã chọn trước đây</div>
                                        @foreach($legacySets as $legacySet)
                                            <label class="bc-option js-picker-option" data-prices="{{ json_encode([\App\Services\Bundle\ComboService::vocabularySetCurrency($legacySet) => (int)\App\Services\Bundle\ComboService::vocabularySetPrice($legacySet)]) }}">
                                                <input type="checkbox" name="vocabulary_sets[]" value="{{ $legacySet->id }}" checked>
                                                <span class="bc-option__main">
                                                    <span class="bc-option__title d-block">{{ $legacySet->name }}</span>
                                                    <span class="bc-option__meta">{{ (int)$legacySet->words_count }} từ · bỏ chọn để gỡ khỏi combo</span>
                                                </span>
                                            </label>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>
</div>

                    <div class="col-12 col-lg-4">
                        <div class="bc-sticky">
                            {{-- ===== Giá ===== --}}
                            <div class="card">
                                <div class="card-header"><h4>Giá combo</h4></div>
                                <div class="card-body">
                                    <div class="form-group">
                                        <label for="comboCurrency">Đơn vị tiền</label>
                                        <select id="comboCurrency" name="price_currency" class="form-control js-currency">
                                            @foreach(\App\Models\Bundle::PRICE_CURRENCIES as $currencyOption)
                                                <option value="{{ $currencyOption }}" {{ $currency === $currencyOption ? 'selected' : '' }}>{{ $currencyOption }}</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div class="form-group">
                                        <label for="comboPrice">Giá bán combo <span class="text-danger">*</span></label>
                                        <input type="number" id="comboPrice" name="price" min="0" step="1" required class="form-control js-price @error('price') is-invalid @enderror"
                                               value="{{ old('price', $isEdit ? (int)$combo->price : '') }}">
                                    </div>

                                    <div class="form-group">
                                        <label for="comboOriginal">Giá gốc (giá gạch)</label>
                                        <input type="number" id="comboOriginal" name="original_price" min="0" step="1" class="form-control js-original"
                                               value="{{ $originalValue }}" data-touched="{{ ($isEdit or $originalValue !== '') ? 1 : 0 }}">
                                        <small class="text-muted d-block mt-1">Để trống = tự cộng giá bán lẻ các mục đã chọn.</small>
                                        <button type="button" class="btn btn-link btn-sm p-0 mt-1 js-use-sum">Dùng tổng giá lẻ</button>
                                    </div>

                                    <div class="bc-summary">
                                        <div>Tổng giá lẻ: <b class="js-sum">0</b></div>
                                        <div class="js-discount"></div>
                                        <div class="bc-warn js-currency-warn" hidden></div>
                                    </div>
                                </div>
                            </div>

                            {{-- ===== Hiển thị ===== --}}
                            <div class="card">
                                <div class="card-header"><h4>Hiển thị</h4></div>
                                <div class="card-body">
                                    <div class="form-group">
                                        <label for="comboRoadmap">Lộ trình (tháng)</label>
                                        <input type="number" id="comboRoadmap" name="roadmap_months" min="1" max="36" class="form-control"
                                               value="{{ old('roadmap_months', $isEdit ? $combo->roadmap_months : '') }}">
                                        <small class="text-muted">Band của combo tự lấy theo các khóa học bên trong (dùng cho bộ lọc band ở /classes).</small>
                                    </div>

                                    <input type="hidden" name="catalog_visible" value="0">
                                    <div class="custom-control custom-switch">
                                        <input type="checkbox" class="custom-control-input" id="comboVisible" name="catalog_visible" value="1" {{ $visible ? 'checked' : '' }}>
                                        <label class="custom-control-label" for="comboVisible">Hiển thị ở trang /classes</label>
                                    </div>
                                    <small class="text-muted d-block mt-1">Tắt để chuẩn bị trước rồi mở bán sau.</small>
                                </div>
                            </div>

                            <div class="d-flex" style="gap:8px">
                                <a href="{{ getAdminPanelUrl('/bundle-combos') }}" class="btn btn-outline-secondary">Hủy</a>
                                <button type="submit" class="btn btn-primary flex-grow-1">{{ $isEdit ? 'Lưu combo' : 'Tạo combo' }}</button>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </section>
@endsection

@push('scripts_bottom')
    <script>
        (function () {
            'use strict';

            var form = document.querySelector('.js-combo-form');
            var currency = form.querySelector('.js-currency');
            var price = form.querySelector('.js-price');
            var original = form.querySelector('.js-original');
            var sumBox = form.querySelector('.js-sum');
            var discountBox = form.querySelector('.js-discount');
            var warn = form.querySelector('.js-currency-warn');
            var lastSum = 0;

            function money(value) {
                return Math.round(value).toLocaleString('vi-VN') + ' ' + currency.value;
            }

            function refresh() {
                var sum = 0;
                var skipped = 0;

                form.querySelectorAll('.js-picker').forEach(function (picker) {
                    var checked = 0;
                    picker.querySelectorAll('.js-picker-option').forEach(function (option) {
                        var input = option.querySelector('input');
                        option.classList.toggle('is-checked', input.checked);
                        if (!input.checked) {
                            return;
                        }
                        checked++;
                        if (option.hasAttribute('data-prices')) {
                            // Folder: giá theo từng đơn vị tiền của các bộ từ bên trong
                            var prices = {};
                            try { prices = JSON.parse(option.getAttribute('data-prices')) || {}; } catch (e) {}
                            Object.keys(prices).forEach(function (code) {
                                if (code === currency.value) {
                                    sum += parseFloat(prices[code]) || 0;
                                } else if ((parseFloat(prices[code]) || 0) > 0) {
                                    skipped++;
                                }
                            });
                        } else if (option.getAttribute('data-currency') === currency.value) {
                            sum += parseFloat(option.getAttribute('data-price')) || 0;
                        } else if ((parseFloat(option.getAttribute('data-price')) || 0) > 0) {
                            skipped++;
                        }
                    });
                    var counter = picker.querySelector('.js-picker-count');
                    if (counter) {
                        counter.textContent = 'Đã chọn ' + checked;
                    }
                });

                lastSum = sum;
                sumBox.textContent = money(sum);
                warn.hidden = skipped === 0;
                warn.textContent = skipped + ' mục có giá khác đơn vị ' + currency.value + ' nên không được cộng vào.';

                if (original.getAttribute('data-touched') !== '1') {
                    original.value = sum > 0 ? Math.round(sum) : '';
                }

                var base = parseFloat(original.value) || 0;
                var sale = parseFloat(price.value) || 0;
                discountBox.textContent = (base > 0 && sale > 0 && sale < base)
                    ? 'Học viên tiết kiệm ' + money(base - sale) + ' (-' + Math.round((base - sale) / base * 100) + '%)'
                    : '';
            }

            form.querySelectorAll('.js-picker').forEach(function (picker) {
                var search = picker.querySelector('.js-picker-search');
                if (!search) {
                    return;
                }
                search.addEventListener('input', function () {
                    var term = search.value.trim().toLowerCase();
                    picker.querySelectorAll('.js-picker-option').forEach(function (option) {
                        option.hidden = term !== '' && option.getAttribute('data-search').indexOf(term) === -1;
                    });
                });
                // Enter trong ô tìm kiếm không gửi form
                search.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                    }
                });
            });

            form.addEventListener('change', function (event) {
                if (event.target === original) {
                    original.setAttribute('data-touched', original.value === '' ? '0' : '1');
                }
                refresh();
            });
            price.addEventListener('input', refresh);
            original.addEventListener('input', function () {
                original.setAttribute('data-touched', original.value === '' ? '0' : '1');
                refresh();
            });
            form.querySelector('.js-use-sum').addEventListener('click', function () {
                original.value = lastSum > 0 ? Math.round(lastSum) : '';
                original.setAttribute('data-touched', '0');
                refresh();
            });

            refresh();
        })();
    </script>
@endpush
