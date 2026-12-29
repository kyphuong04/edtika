<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LiveCourse;
use App\Services\LiveCourseApprovalService;
use Illuminate\Http\Request;

/**
 * Manager / CEO duyệt sự kiện (lớp trực tuyến, workshop) do giáo viên tạo.
 */
class EventApprovalController extends Controller
{
    const TABS = [LiveCourse::APPROVAL_PENDING, LiveCourse::APPROVAL_APPROVED, LiveCourse::APPROVAL_REJECTED];

    public function __construct()
    {
        $this->middleware(function (Request $request, $next) {
            abort_unless(LiveCourseApprovalService::canReview(auth()->user()), 403, 'Bạn không có quyền truy cập mục này.');
            abort_unless(LiveCourse::approvalReady(), 503, 'Chưa chạy migration duyệt sự kiện.');

            return $next($request);
        });
    }

    public function index(Request $request, LiveCourseApprovalService $approval)
    {
        $tab = in_array($request->get('tab'), self::TABS, true) ? $request->get('tab') : LiveCourse::APPROVAL_PENDING;
        $search = trim((string)$request->get('search', ''));

        $query = LiveCourse::query()
            ->where('approval_status', $tab)
            ->whereNotNull('submitted_at') // chỉ sự kiện đi qua luồng duyệt
            ->with(['creator:id,full_name,email', 'reviewer:id,full_name', 'bundle'])
            ->withCount('students');

        // Chờ duyệt: sự kiện diễn ra sớm nhất lên đầu
        $tab === LiveCourse::APPROVAL_PENDING ? $query->orderBy('date') : $query->orderByDesc('reviewed_at');

        if ($search !== '') {
            $query->where(function ($query) use ($search) {
                $query->where('title', 'like', "%{$search}%")
                    ->orWhereHas('creator', function ($query) use ($search) {
                        $query->where('full_name', 'like', "%{$search}%");
                    });
            });
        }

        $events = $query->paginate(20)->appends($request->only(['tab', 'search']));
        $recipients = [];
        foreach ($events as $event) {
            $recipients[$event->id] = count($approval->recipientIds($event));
        }

        return view('admin.event_approvals.index', [
            'pageTitle' => 'Duyệt sự kiện',
            'tab' => $tab,
            'search' => $search,
            'events' => $events,
            'recipients' => $recipients,
            'pendingCount' => LiveCourseApprovalService::pendingCount(),
        ]);
    }

    public function approve(Request $request, $id, LiveCourseApprovalService $approval)
    {
        $result = $approval->approve((int)$id, auth()->user(), (int)$request->input('submitted_at'));

        return $this->backWithToast($result, 'Đã duyệt sự kiện', 'Sự kiện đã lên lịch và học viên đã được thông báo.');
    }

    public function reject(Request $request, $id, LiveCourseApprovalService $approval)
    {
        $data = $request->validate(['reason' => 'required|string|max:1000'], [
            'reason.required' => 'Vui lòng nhập lý do từ chối để gửi cho giáo viên.',
            'reason.max' => 'Lý do tối đa 1000 ký tự.',
        ]);

        $result = $approval->reject((int)$id, auth()->user(), (int)$request->input('submitted_at'), trim($data['reason']));

        return $this->backWithToast($result, 'Đã từ chối sự kiện', 'Giáo viên đã nhận lý do và có thể sửa rồi gửi lại.');
    }

    private function backWithToast(string $result, string $title, string $message)
    {
        $errors = [
            LiveCourseApprovalService::NOT_FOUND => 'Sự kiện không tồn tại hoặc đã được xử lý.',
            LiveCourseApprovalService::CHANGED => 'Giáo viên vừa sửa sự kiện này. Hãy xem lại nội dung mới rồi duyệt.',
            LiveCourseApprovalService::ENDED => 'Sự kiện đã qua giờ kết thúc nên không duyệt được. Hãy từ chối để giáo viên đổi lịch.',
        ];
        $isDone = $result === LiveCourseApprovalService::DONE;

        return redirect(getAdminPanelUrl('/event-approvals'))->with(['toast' => [
            'title' => $isDone ? $title : 'Chưa thực hiện được',
            'msg' => $isDone ? $message : $errors[$result],
            'status' => $isDone ? 'success' : 'error',
        ]]);
    }
}
