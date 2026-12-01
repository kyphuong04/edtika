@extends('admin.layouts.app')

@push('styles_top')
    <style>
        .bc-table td { vertical-align: middle !important; }
        .bc-title { font-weight: 600; color: #1f2937; }
        .bc-sub { font-size: 12px; color: #6b7280; }
        .bc-old { text-decoration: line-through; color: #9ca3af; font-size: 12px; margin-left: 6px; }
        .bc-switch { display: inline-flex; align-items: center; gap: 8px; cursor: pointer; border: 0; background: none; padding: 0; }
        .bc-switch__track { width: 38px; height: 22px; border-radius: 999px; background: #d1d5db; position: relative; transition: background .15s; }
        .bc-switch__track::after { content: ""; position: absolute; top: 3px; left: 3px; width: 16px; height: 16px; border-radius: 50%; background: #fff; transition: transform .15s; }
        .bc-switch.is-on .bc-switch__track { background: #511D99; }
        .bc-switch.is-on .bc-switch__track::after { transform: translateX(16px); }
        .bc-switch__label { font-size: 12px; color: #374151; min-width: 62px; text-align: left; }
        .bc-empty { padding: 48px 16px; text-align: center; color: #6b7280; }
    </style>
@endpush

@section('content')
    <section class="section">
        <div class="section-header">
            <h1>Combo khóa học</h1>
            <div class="section-header-breadcrumb">
                <div class="breadcrumb-item active"><a href="{{ getAdminPanelUrl() }}">{{ trans('admin/main.dashboard') }}</a></div>
                <div class="breadcrumb-item">Combo khóa học</div>
            </div>
        </div>

        <div class="section-body">
            <div class="card">
                <div class="card-body d-flex flex-wrap align-items-center justify-content-between" style="gap:12px">
                    <p class="mb-0 text-muted" style="max-width:760px">
                        Combo gồm nhiều <strong>khóa học</strong> và <strong>folder từ vựng</strong> của teacher, bán với một giá. Học viên mua combo sẽ được học tất cả khóa học bên trong
                        và dùng mọi bộ từ đã duyệt trong các folder ở <em>Dictionary &amp; Flashcard</em>. Công tắc <strong>Hiển thị</strong> quyết định combo có xuất hiện ở trang <a href="/classes" target="_blank">/classes</a> hay không
                        (học viên đã mua vẫn học bình thường khi combo bị ẩn).
                    </p>
                    <a href="{{ getAdminPanelUrl('/bundle-combos/create') }}" class="btn btn-primary">+ Tạo combo</a>
                </div>
            </div>

            <div class="card">
                <div class="card-body p-0">
                    @if($combos->isEmpty())
                        <div class="bc-empty">Chưa có combo nào. Bấm <strong>+ Tạo combo</strong> để bắt đầu.</div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-striped bc-table mb-0">
                                <thead>
                                <tr>
                                    <th>Combo</th>
                                    <th>Gồm</th>
                                    <th>Giá</th>
                                    <th class="text-center">Đã bán</th>
                                    <th>Hiển thị ở /classes</th>
                                    <th class="text-right">Thao tác</th>
                                </tr>
                                </thead>
                                <tbody>
                                @foreach($combos as $combo)
                                    @php
                                        $courseCount = $combo->comboItems->where('item_type', \App\Models\BundleComboItem::TYPE_BUNDLE)->count();
                                        $setCount = $combo->comboItems->where('item_type', \App\Models\BundleComboItem::TYPE_VOCABULARY_SET)->count();
                                        $folderCount = $combo->comboItems->where('item_type', \App\Models\BundleComboItem::TYPE_VOCABULARY_FOLDER)->count();
                                        $currency = $combo->getPriceCurrency();
                                        $sold = (int)($salesCount[$combo->id] ?? 0);
                                    @endphp
                                    <tr>
                                        <td>
                                            <div class="bc-title">{{ $combo->title }}</div>
                                            <div class="bc-sub">Tạo {{ dateTimeFormat($combo->created_at, 'j M Y') }}</div>
                                        </td>
                                        <td>
                                            <div>{{ $courseCount }} khóa học</div>
                                            <div class="bc-sub">
                                                {{ $folderCount }} folder từ vựng
                                                @if($setCount > 0) · {{ $setCount }} bộ từ lẻ @endif
                                            </div>
                                        </td>
                                        <td>
                                            <strong>{{ handleBundlePriceByCurrency($combo->price, $currency) }}</strong>
                                            @if((int)$combo->original_price > (int)$combo->price)
                                                <span class="bc-old">{{ handleBundlePriceByCurrency($combo->original_price, $currency) }}</span>
                                            @endif
                                        </td>
                                        <td class="text-center">{{ $sold }}</td>
                                        <td>
                                            <form action="{{ getAdminPanelUrl('/bundle-combos/' . $combo->id . '/toggle') }}" method="POST" class="m-0">
                                                {{ csrf_field() }}
                                                <button type="submit" class="bc-switch {{ $combo->catalog_visible ? 'is-on' : '' }}" title="Bấm để {{ $combo->catalog_visible ? 'ẩn' : 'hiển thị' }}">
                                                    <span class="bc-switch__track"></span>
                                                    <span class="bc-switch__label">{{ $combo->catalog_visible ? 'Đang hiện' : 'Đang ẩn' }}</span>
                                                </button>
                                            </form>
                                        </td>
                                        <td class="text-right text-nowrap">
                                            <a href="{{ $combo->getUrl() }}" target="_blank" class="btn btn-sm btn-outline-secondary">Xem trang</a>
                                            <a href="{{ getAdminPanelUrl('/bundle-combos/' . $combo->id . '/edit') }}" class="btn btn-sm btn-primary">Sửa</a>
                                            <form action="{{ getAdminPanelUrl('/bundle-combos/' . $combo->id . '/delete') }}" method="POST" class="d-inline m-0"
                                                  onsubmit="return confirm({{ json_encode($sold > 0 ? 'Combo đã có học viên mua nên sẽ chỉ được ẩn. Tiếp tục?' : 'Xóa combo này?') }});">
                                                {{ csrf_field() }}
                                                <button type="submit" class="btn btn-sm btn-outline-danger">{{ $sold > 0 ? 'Ẩn' : 'Xóa' }}</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </section>
@endsection
