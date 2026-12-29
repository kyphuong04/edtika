@extends('admin.layouts.app')

@push('styles_top')
    <style>
        /* Tab dạng segmented control theo màu theme Manager (không dùng nav-pills của Bootstrap) */
        .ta-tabs { display: inline-flex; gap: 4px; padding: 4px; border-radius: 999px; background: #f1edf9; }
        .ta-tab {
            display: inline-flex; align-items: center; gap: 8px;
            height: 40px; padding: 0 18px; border-radius: 999px;
            font-size: 14px; font-weight: 700; line-height: 1; white-space: nowrap;
            color: #511D99 !important; text-decoration: none !important;
            transition: background-color .15s ease, color .15s ease;
        }
        .ta-tab:hover { background: rgba(81, 29, 153, 0.08); }
        .ta-tab.is-active, .ta-tab.is-active:hover { background: #511D99; color: #fff !important; box-shadow: 0 6px 14px rgba(81, 29, 153, 0.22); }
        .ta-tab__count {
            display: inline-flex; align-items: center; justify-content: center;
            min-width: 22px; height: 22px; padding: 0 7px; border-radius: 999px;
            background: #ffc107; color: #3a2a00; font-size: 12px; font-weight: 800;
        }
        .ta-tab.is-active .ta-tab__count { background: #fff; color: #511D99; }
        .ta-user__name { font-weight: 700; color: #1f1b2d; }
        .ta-user__meta { font-size: 12px; color: #6f6b80; }
        .ta-actions { display: flex; gap: 8px; justify-content: flex-end; flex-wrap: wrap; }
        .ta-actions form { margin: 0; }
        .ta-desc { font-size: 13px; white-space: pre-line; overflow-wrap: anywhere; max-width: 420px; margin: 6px 0 0; }
        .ta-empty { padding: 40px 12px; text-align: center; color: #6f6b80; }
    </style>
@endpush

@section('content')
@php
    $tabs = ['pending' => 'Chờ duyệt', 'approved' => 'Đã duyệt', 'rejected' => 'Đã từ chối'];
@endphp
<section class="section">
    <div class="section-header">
        <h1>{{ $pageTitle }}</h1>
        <div class="section-header-breadcrumb">
            <div class="breadcrumb-item active"><a href="{{ getAdminPanelUrl() }}">{{ trans('admin/main.dashboard') }}</a></div>
            <div class="breadcrumb-item">{{ $pageTitle }}</div>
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

        <div class="card">
            <div class="card-body">
                <p class="mb-0 text-muted" style="font-size:13px;">
                    Lớp trực tuyến và workshop do giáo viên tạo.
                    <strong>Duyệt</strong>: sự kiện hiện trên lịch học viên và học viên nhận thông báo.
                    <strong>Từ chối</strong>: giáo viên nhận lý do, sửa rồi gửi lại.
                </p>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between" style="gap:12px;">
                <nav class="ta-tabs" aria-label="Lọc sự kiện">
                    @foreach($tabs as $key => $label)
                        <a class="ta-tab {{ $tab === $key ? 'is-active' : '' }}" href="{{ getAdminPanelUrl('/event-approvals') }}?tab={{ $key }}" @if($tab === $key) aria-current="page" @endif>
                            {{ $label }}
                            @if($key === 'pending' and $pendingCount > 0)
                                <b class="ta-tab__count">{{ $pendingCount > 99 ? '99+' : $pendingCount }}</b>
                            @endif
                        </a>
                    @endforeach
                </nav>

                <form method="get" action="{{ getAdminPanelUrl('/event-approvals') }}" class="d-flex" style="gap:8px;">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <input type="text" name="search" value="{{ $search }}" class="form-control" placeholder="Tên sự kiện hoặc giáo viên" style="min-width:240px;">
                    <button type="submit" class="btn btn-primary">Tìm</button>
                </form>
            </div>

            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table custom-table font-14 mb-0">
                        <tr>
                            <th>Sự kiện</th>
                            <th>Giáo viên</th>
                            <th>Thời gian</th>
                            <th>Học viên tham gia</th>
                            @if($tab === 'pending')
                                <th class="text-right">Thao tác</th>
                            @else
                                <th>{{ $tab === 'approved' ? 'Người duyệt' : 'Lý do từ chối' }}</th>
                            @endif
                        </tr>

                        @forelse($events as $event)
                            @php $isEnded = $event->endsAt() < time(); @endphp
                            <tr>
                                <td>
                                    <div class="ta-user__name">{{ $event->title }}</div>
                                    <div class="ta-user__meta">
                                        {{ $event->event_type === 'workshop' ? 'Workshop' : 'Lớp trực tuyến' }}
                                        @if($event->status !== 'active') · Đang tắt @endif
                                        @if($event->session_api === 'zoom')
                                            · Zoom
                                        @elseif(!empty($event->link) and preg_match('#^https?://#i', $event->link))
                                            · <a href="{{ $event->link }}" target="_blank" rel="noopener noreferrer">Xem link</a>
                                        @endif
                                    </div>
                                    @if(!empty($event->description))
                                        <p class="ta-desc">{{ strip_tags($event->description) }}</p>
                                    @endif
                                </td>
                                <td>
                                    <div>{{ optional($event->creator)->full_name ?? '—' }}</div>
                                    <div class="ta-user__meta">{{ optional($event->creator)->email }}</div>
                                </td>
                                <td>
                                    <div>{{ dateTimeFormat($event->date, 'd/m/Y H:i', false) }}</div>
                                    <div class="ta-user__meta">{{ $event->duration }} phút</div>
                                    @if($tab === 'pending' and $isEnded)
                                        <span class="badge-status text-danger bg-danger-30">Đã qua giờ</span>
                                    @endif
                                </td>
                                <td>
                                    <div>{{ $recipients[$event->id] }} học viên</div>
                                    <div class="ta-user__meta">
                                        @if(!empty($event->bundle)) Khóa {{ $event->bundle->title }} @endif
                                        @if($event->students_count > 0) {{ !empty($event->bundle) ? '+' : '' }} {{ $event->students_count }} học viên được chọn @endif
                                    </div>
                                </td>
                                @if($tab === 'pending')
                                    <td>
                                        <div class="ta-actions">
                                            @if(!$isEnded)
                                                <form method="post" action="{{ getAdminPanelUrl('/event-approvals/' . $event->id . '/approve') }}" onsubmit="return confirm('Duyệt sự kiện này và thông báo cho {{ $recipients[$event->id] }} học viên?');">
                                                    @csrf
                                                    <input type="hidden" name="submitted_at" value="{{ $event->submitted_at }}">
                                                    <button type="submit" class="btn btn-sm btn-success">Duyệt</button>
                                                </form>
                                            @endif
                                            <button type="button" class="btn btn-sm btn-outline-danger js-ea-reject"
                                                    data-action="{{ getAdminPanelUrl('/event-approvals/' . $event->id . '/reject') }}"
                                                    data-title="{{ $event->title }}" data-version="{{ $event->submitted_at }}">Từ chối</button>
                                        </div>
                                    </td>
                                @elseif($tab === 'approved')
                                    <td>
                                        <div>{{ optional($event->reviewer)->full_name ?? '—' }}</div>
                                        <div class="ta-user__meta">{{ !empty($event->reviewed_at) ? dateTimeFormat($event->reviewed_at, 'd/m/Y H:i', false) : '' }}</div>
                                    </td>
                                @else
                                    <td><p class="ta-desc mt-0">{{ $event->reject_reason }}</p></td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="ta-empty">
                                    @if($search !== '')
                                        Không tìm thấy sự kiện phù hợp với "{{ $search }}".
                                    @elseif($tab === 'pending')
                                        Không có sự kiện nào đang chờ duyệt.
                                    @else
                                        Chưa có sự kiện nào.
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </table>
                </div>
            </div>

            @if($events->hasPages())
                <div class="card-footer text-center">
                    {{ $events->links() }}
                </div>
            @endif
        </div>
    </div>
</section>

<div class="modal fade" id="eaRejectModal" tabindex="-1" role="dialog" aria-labelledby="eaRejectModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <form method="post" action="" class="modal-content" id="eaRejectForm">
            @csrf
            <input type="hidden" name="submitted_at" id="eaRejectVersion">
            <div class="modal-header">
                <h5 class="modal-title" id="eaRejectModalTitle">Từ chối sự kiện</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Đóng"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <p class="mb-3">Giáo viên sẽ nhận lý do bên dưới cho sự kiện <strong id="eaRejectName"></strong>.</p>
                <div class="form-group mb-0">
                    <label for="eaRejectReason">Lý do từ chối <span class="text-danger">*</span></label>
                    <textarea name="reason" id="eaRejectReason" class="form-control" rows="4" maxlength="1000" required placeholder="Ví dụ: Trùng giờ với buổi học khác, vui lòng dời sang 20:00."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Huỷ</button>
                <button type="submit" class="btn btn-danger">Từ chối</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts_bottom')
<script>
    (function () {
        document.querySelectorAll('.js-ea-reject').forEach(function (button) {
            button.addEventListener('click', function () {
                document.getElementById('eaRejectForm').setAttribute('action', button.getAttribute('data-action'));
                document.getElementById('eaRejectName').textContent = button.getAttribute('data-title');
                document.getElementById('eaRejectVersion').value = button.getAttribute('data-version');
                document.getElementById('eaRejectReason').value = '';
                $('#eaRejectModal').modal('show');
            });
        });
    })();
</script>
@endpush
