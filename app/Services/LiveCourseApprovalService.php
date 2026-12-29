<?php

namespace App\Services;

use App\Models\LiveCourse;
use App\Models\Notification;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Duyệt sự kiện (lớp trực tuyến / workshop) do giáo viên tạo.
 *
 * Giáo viên gửi -> pending (chưa ai thấy, chưa báo học viên)
 *   -> Manager / CEO duyệt: hiện lên lịch + thông báo cho đúng học viên + báo giáo viên
 *   -> Từ chối kèm lý do: báo giáo viên, giáo viên sửa rồi gửi lại
 */
class LiveCourseApprovalService
{
    const DONE = 'done';
    const NOT_FOUND = 'not_found';
    const CHANGED = 'changed';
    const ENDED = 'ended';

    public static function canReview($user): bool
    {
        return !empty($user) && ($user->isManager() || $user->isCeo());
    }

    /** Admin / Manager / CEO tạo thì đăng luôn; giáo viên phải chờ duyệt */
    public static function needsApproval($user): bool
    {
        return LiveCourse::approvalReady() && $user->isTeacher();
    }

    public static function pendingCount(): int
    {
        return LiveCourse::approvalReady()
            ? LiveCourse::query()->where('approval_status', LiveCourse::APPROVAL_PENDING)->count()
            : 0;
    }

    /**
     * @param int $submittedAt phiên bản Manager đang xem; khác nghĩa là giáo viên vừa sửa lại
     */
    public function approve(int $id, $reviewer, int $submittedAt): string
    {
        $liveCourse = LiveCourse::query()->find($id);

        if (!empty($liveCourse) && $liveCourse->approval_status === LiveCourse::APPROVAL_PENDING && $liveCourse->endsAt() < time()) {
            return self::ENDED;
        }

        $result = $this->review($id, $reviewer, $submittedAt, ['approval_status' => LiveCourse::APPROVAL_APPROVED, 'reject_reason' => null]);

        if ($result === self::DONE) {
            $liveCourse->refresh();
            $this->notify([$liveCourse->creator_id],
                $this->text('event_approval.notice_approved_title', ['title' => $liveCourse->title]),
                $this->text('event_approval.notice_approved_body', ['title' => $liveCourse->title, 'date' => dateTimeFormat($liveCourse->date, 'j M Y H:i')]),
                '/panel/events');
            // Giáo viên tắt "Active" thì sự kiện không hiện trên lịch nên không báo học viên
            if ($liveCourse->status === LiveCourse::$Active) {
                $this->notifyStudents($liveCourse);
            }
        }

        return $result;
    }

    public function reject(int $id, $reviewer, int $submittedAt, string $reason): string
    {
        $result = $this->review($id, $reviewer, $submittedAt, ['approval_status' => LiveCourse::APPROVAL_REJECTED, 'reject_reason' => $reason]);

        if ($result === self::DONE) {
            $liveCourse = LiveCourse::query()->find($id);
            $this->notify([$liveCourse->creator_id],
                $this->text('event_approval.notice_rejected_title', ['title' => $liveCourse->title]),
                $this->text('event_approval.notice_rejected_body', ['title' => $liveCourse->title, 'reason' => $reason]),
                '/panel/events');
        }

        return $result;
    }

    /**
     * Báo cho học viên được chọn và học viên của khóa. Chỉ gọi khi sự kiện đã được đăng.
     */
    public function notifyStudents(LiveCourse $liveCourse): void
    {
        $url = '/panel?' . http_build_query([
            'event' => $liveCourse->id,
            'month' => dateTimeFormat($liveCourse->date, 'Y-m', false),
        ]);

        $this->notify(
            $this->recipientIds($liveCourse),
            $this->text('update.new_live_course_notification_title', ['title' => $liveCourse->title]),
            $this->text('update.new_live_course_notification_body', [
                'title' => $liveCourse->title,
                'date' => dateTimeFormat($liveCourse->date, 'j M Y H:i'),
                'teacher' => optional($liveCourse->creator)->full_name,
            ]),
            $url
        );
    }

    public function recipientIds(LiveCourse $liveCourse): array
    {
        $ids = $liveCourse->students()->pluck('users.id')->all();

        if (!empty($liveCourse->bundle_id)) {
            $ids = array_merge($ids, Sale::query()
                ->where('bundle_id', $liveCourse->bundle_id)
                ->whereNull('refund_at')
                ->pluck('buyer_id')
                ->all());
        }

        return array_values(array_unique(array_filter($ids)));
    }

    private function review(int $id, $reviewer, int $submittedAt, array $values): string
    {
        // Điều kiện nằm trong câu UPDATE: hai Manager bấm cùng lúc chỉ một người thành công, học viên không nhận thông báo hai lần
        $updated = LiveCourse::query()
            ->where('id', $id)
            ->where('approval_status', LiveCourse::APPROVAL_PENDING)
            ->where('submitted_at', $submittedAt)
            ->update($values + ['reviewed_by' => $reviewer->id, 'reviewed_at' => time()]);

        if ($updated) {
            return self::DONE;
        }

        $stillPending = LiveCourse::query()->where('id', $id)->where('approval_status', LiveCourse::APPROVAL_PENDING)->exists();

        return $stillPending ? self::CHANGED : self::NOT_FOUND;
    }

    /** Người nhận khác người duyệt nên dùng ngôn ngữ mặc định của site, không theo ngôn ngữ màn hình của Manager */
    private function text(string $key, array $replace): string
    {
        return trans($key, $replace, mb_strtolower((string)getDefaultLocale()) ?: null);
    }

    private function notify(array $userIds, string $title, string $message, string $url): void
    {
        $row = [
            'group_id' => null,
            'title' => $title,
            'message' => $message,
            'sender' => Notification::$SystemSender,
            'type' => 'single',
            'created_at' => time(),
        ];

        if (Schema::hasColumn('notifications', 'action_url')) {
            $row['action_url'] = $url;
        }

        foreach (array_chunk($userIds, 500) as $chunk) {
            DB::table('notifications')->insert(array_map(function ($userId) use ($row) {
                return $row + ['user_id' => $userId];
            }, $chunk));
        }
    }
}
