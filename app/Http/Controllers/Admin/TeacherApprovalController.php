<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Reward;
use App\Models\RewardAccounting;
use App\Models\Role;
use App\Models\UserFormField;
use App\Models\UserMeta;
use App\Notifications\TeacherRegistrationStatus;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Manager / CEO duyệt tài khoản giáo viên tự đăng ký.
 *
 * Luồng: Đăng ký (role teacher, status pending, teacher_approval_status = pending)
 *        -> email "đang chờ duyệt"
 *        -> Duyệt: kích hoạt tài khoản + email "tạo tài khoản thành công"
 *        -> Từ chối: email kèm lý do + xoá tài khoản (email đó đăng ký lại được)
 */
class TeacherApprovalController extends Controller
{
    public function __construct()
    {
        $this->middleware(function (Request $request, $next) {
            $user = auth()->user();

            if (!$user || !method_exists($user, 'canReviewTeacherRegistrations') || !$user->canReviewTeacherRegistrations()) {
                abort(403, 'Bạn không có quyền truy cập mục này.');
            }

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $tab = $request->get('tab') === 'approved' ? 'approved' : 'pending';
        $search = trim((string)$request->get('search', ''));

        $query = User::query()->where('role_name', Role::$teacher);

        if ($tab === 'pending') {
            $query->where('teacher_approval_status', User::TEACHER_APPROVAL_PENDING)
                ->orderBy('created_at', 'asc'); // đơn cũ nhất lên đầu
        } else {
            $query->where('teacher_approval_status', User::TEACHER_APPROVAL_APPROVED)
                ->with('teacherReviewer:id,full_name')
                ->orderBy('teacher_reviewed_at', 'desc');
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('mobile', 'like', "%{$search}%");
            });
        }

        return view('admin.teacher_approvals.index', [
            'pageTitle' => 'Duyệt giáo viên',
            'tab' => $tab,
            'search' => $search,
            'teachers' => $query->paginate(20)->appends($request->only(['tab', 'search'])),
            'pendingCount' => User::query()->pendingTeacherApproval()->count(),
        ]);
    }

    public function approve($id)
    {
        $teacher = $this->findPending($id);

        if (!$teacher) {
            return $this->backWithToast('Không tìm thấy đơn', 'Đơn đăng ký không tồn tại hoặc đã được xử lý.', 'error');
        }

        $teacher->update([
            'status' => User::$active,
            'teacher_approval_status' => User::TEACHER_APPROVAL_APPROVED,
            'teacher_reviewed_by' => auth()->id(),
            'teacher_reviewed_at' => time(),
        ]);

        // Điểm thưởng đăng ký giống luồng xác minh OTP của học viên
        try {
            $registerReward = RewardAccounting::calculateScore(Reward::REGISTER);
            RewardAccounting::makeRewardAccounting($teacher->id, $registerReward, Reward::REGISTER, $teacher->id, true);
        } catch (\Throwable $exception) {
            Log::warning('Teacher approval reward failed', ['user_id' => $teacher->id, 'error' => $exception->getMessage()]);
        }

        $mailSent = TeacherRegistrationStatus::sendTo($teacher, TeacherRegistrationStatus::APPROVED);

        return $this->backWithToast(
            'Đã duyệt giáo viên',
            $mailSent
                ? "Tài khoản {$teacher->email} đã được kích hoạt và email xác nhận đã được gửi."
                : "Tài khoản {$teacher->email} đã được kích hoạt nhưng gửi email thất bại (xem log). Hãy báo cho giáo viên.",
            $mailSent ? 'success' : 'error'
        );
    }

    public function reject(Request $request, $id)
    {
        $data = $request->validate([
            'reason' => 'required|string|max:1000',
        ], [
            'reason.required' => 'Vui lòng nhập lý do từ chối để gửi cho giáo viên.',
            'reason.max' => 'Lý do tối đa 1000 ký tự.',
        ]);

        $teacher = $this->findPending($id);

        if (!$teacher) {
            return $this->backWithToast('Không tìm thấy đơn', 'Đơn đăng ký không tồn tại hoặc đã được xử lý.', 'error');
        }

        $email = $teacher->email;

        // Gửi email trước khi xoá tài khoản
        $mailSent = TeacherRegistrationStatus::sendTo($teacher, TeacherRegistrationStatus::REJECTED, trim($data['reason']));

        Log::info('Teacher registration rejected', [
            'user_id' => $teacher->id,
            'email' => $email,
            'reviewed_by' => auth()->id(),
            'reason' => $data['reason'],
        ]);

        DB::transaction(function () use ($teacher) {
            UserFormField::query()->where('user_id', $teacher->id)->delete();
            UserMeta::query()->where('user_id', $teacher->id)->delete();
            $teacher->delete();
        });

        return $this->backWithToast(
            'Đã từ chối đơn',
            $mailSent
                ? "Đã gửi email kèm lý do tới {$email}. Email này có thể đăng ký lại."
                : "Đã xoá đơn của {$email} nhưng gửi email thất bại (xem log).",
            $mailSent ? 'success' : 'error'
        );
    }

    private function findPending($id)
    {
        return User::query()->pendingTeacherApproval()->where('id', $id)->first();
    }

    private function backWithToast(string $title, string $msg, string $status)
    {
        return redirect(getAdminPanelUrl('/teacher-approvals'))->with(['toast' => [
            'title' => $title,
            'msg' => $msg,
            'status' => $status,
        ]]);
    }
}
