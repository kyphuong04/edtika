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
        .ta-empty { padding: 40px 12px; text-align: center; color: #6f6b80; }
    </style>
@endpush

@section('content')
<section class="section">
    <div class="section-header">
        <h1>{{ $pageTitle }}</h1>
        <div class="section-header-breadcrumb">
            <div class="breadcrumb-item active"><a href="{{ getAdminPanelUrl() }}">{{ trans('admin/main.dashboard') }}</a></div>
            <div class="breadcrumb-item">{{ trans('panel.users') }}</div>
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
                    Giáo viên tự đăng ký sẽ ở trạng thái <strong>chờ duyệt</strong> và chưa thể đăng nhập.
                    <strong>Duyệt</strong>: tài khoản được kích hoạt và giáo viên nhận email "Tạo tài khoản thành công".
                    <strong>Từ chối</strong>: giáo viên nhận email kèm lý do, tài khoản bị xoá để email đó có thể đăng ký lại.
                </p>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between" style="gap:12px;">
                <nav class="ta-tabs" aria-label="Lọc đơn đăng ký giáo viên">
                    <a class="ta-tab {{ $tab === 'pending' ? 'is-active' : '' }}" href="{{ getAdminPanelUrl('/teacher-approvals') }}"
                       @if($tab === 'pending') aria-current="page" @endif>
                        Chờ duyệt
                        @if($pendingCount > 0)
                            <b class="ta-tab__count">{{ $pendingCount > 99 ? '99+' : $pendingCount }}</b>
                        @endif
                    </a>
                    <a class="ta-tab {{ $tab === 'approved' ? 'is-active' : '' }}" href="{{ getAdminPanelUrl('/teacher-approvals') }}?tab=approved"
                       @if($tab === 'approved') aria-current="page" @endif>
                        Đã duyệt
                    </a>
                </nav>

                <form method="get" action="{{ getAdminPanelUrl('/teacher-approvals') }}" class="d-flex" style="gap:8px;">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <input type="text" name="search" value="{{ $search }}" class="form-control" placeholder="Tên, email hoặc số điện thoại" style="min-width:240px;">
                    <button type="submit" class="btn btn-primary">Tìm</button>
                </form>
            </div>

            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table custom-table font-14 mb-0">
                        <tr>
                            <th>Giáo viên</th>
                            <th>Số điện thoại</th>
                            <th class="text-center">Ngày đăng ký</th>
                            @if($tab === 'approved')
                                <th>Người duyệt</th>
                                <th class="text-center">Ngày duyệt</th>
                            @else
                                <th class="text-center">Thời gian chờ</th>
                                <th class="text-right">Thao tác</th>
                            @endif
                        </tr>

                        @forelse($teachers as $teacher)
                            <tr>
                                <td>
                                    <div class="ta-user__name">{{ $teacher->full_name }}</div>
                                    <div class="ta-user__meta">{{ $teacher->email }}</div>
                                </td>
                                <td>{{ $teacher->mobile ?: '—' }}</td>
                                <td class="text-center">{{ dateTimeFormat($teacher->created_at, 'd/m/Y H:i') }}</td>

                                @if($tab === 'approved')
                                    <td>{{ optional($teacher->teacherReviewer)->full_name ?? '—' }}</td>
                                    <td class="text-center">{{ !empty($teacher->teacher_reviewed_at) ? dateTimeFormat($teacher->teacher_reviewed_at, 'd/m/Y H:i') : '—' }}</td>
                                @else
                                    <td class="text-center">
                                        @php $waitDays = (int) floor((time() - (int) $teacher->created_at) / 86400); @endphp
                                        <span class="badge-status {{ $waitDays >= 3 ? 'text-danger bg-danger-30' : 'text-warning bg-warning-30' }}">
                                            {{ $waitDays < 1 ? 'Hôm nay' : $waitDays . ' ngày' }}
                                        </span>
                                    </td>
                                    <td>
                                        <div class="ta-actions">
                                            <form method="post" action="{{ getAdminPanelUrl('/teacher-approvals/' . $teacher->id . '/approve') }}"
                                                  onsubmit="return confirm('Duyệt tài khoản giáo viên {{ e(addslashes($teacher->full_name)) }}?');">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-success">Duyệt</button>
                                            </form>
                                            <button type="button" class="btn btn-sm btn-outline-danger js-ta-reject"
                                                    data-action="{{ getAdminPanelUrl('/teacher-approvals/' . $teacher->id . '/reject') }}"
                                                    data-name="{{ $teacher->full_name }}"
                                                    data-email="{{ $teacher->email }}">
                                                Từ chối
                                            </button>
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="ta-empty">
                                    @if($search !== '')
                                        Không tìm thấy giáo viên phù hợp với "{{ $search }}".
                                    @elseif($tab === 'pending')
                                        Không có đơn đăng ký giáo viên nào đang chờ duyệt.
                                    @else
                                        Chưa có giáo viên nào được duyệt qua luồng này.
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </table>
                </div>
            </div>

            @if($teachers->hasPages())
                <div class="card-footer text-center">
                    {{ $teachers->links() }}
                </div>
            @endif
        </div>
    </div>
</section>

{{-- Modal nhập lý do từ chối --}}
<div class="modal fade" id="taRejectModal" tabindex="-1" role="dialog" aria-labelledby="taRejectModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <form method="post" action="" class="modal-content" id="taRejectForm">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="taRejectModalTitle">Từ chối đơn đăng ký</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Đóng"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <p class="mb-3">
                    Giáo viên <strong id="taRejectName"></strong> (<span id="taRejectEmail"></span>) sẽ nhận email kèm lý do bên dưới.
                    Tài khoản sẽ bị xoá và email này có thể đăng ký lại.
                </p>
                <div class="form-group mb-0">
                    <label for="taRejectReason">Lý do từ chối <span class="text-danger">*</span></label>
                    <textarea name="reason" id="taRejectReason" class="form-control" rows="4" maxlength="1000" required
                              placeholder="Ví dụ: Thông tin họ tên chưa chính xác, vui lòng đăng ký lại bằng họ tên thật.">{{ old('reason') }}</textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Huỷ</button>
                <button type="submit" class="btn btn-danger">Từ chối &amp; gửi email</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts_bottom')
<script>
    (function () {
        var form = document.getElementById('taRejectForm');
        var nameEl = document.getElementById('taRejectName');
        var emailEl = document.getElementById('taRejectEmail');
        var reason = document.getElementById('taRejectReason');

        document.querySelectorAll('.js-ta-reject').forEach(function (btn) {
            btn.addEventListener('click', function () {
                form.setAttribute('action', btn.getAttribute('data-action'));
                nameEl.textContent = btn.getAttribute('data-name');
                emailEl.textContent = btn.getAttribute('data-email');
                reason.value = '';
                $('#taRejectModal').modal('show');
                setTimeout(function () { reason.focus(); }, 300);
            });
        });
    })();
</script>
@endpush
