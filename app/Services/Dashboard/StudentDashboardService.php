<?php

namespace App\Services\Dashboard;

use App\Models\UserMeta;
use Illuminate\Support\Carbon;

/**
 * Gom dữ liệu cho Bảng điều khiển học viên (giao diện V32).
 *
 * Khối đã chạy thật: thông báo, banner, kế hoạch hôm nay, thống kê, từ vựng, hồ sơ, lịch sự kiện, chat.
 * Khối CHƯA có chức năng: review, radar, ranking -> trả về rỗng, giao diện tự hiện trạng thái trống.
 * Khi làm chức năng chỉ cần trả đúng cấu trúc mô tả ở từng hàm bên dưới, không phải sửa blade.
 */
class StudentDashboardService
{
    private $context;
    private $nextStep;
    private $vocabulary;
    private $notices;
    private $calendar;
    private $dailyPlan;
    private $activity;
    private $support;

    public function __construct(
        StudentCourseContext $context,
        StudentNextStepService $nextStep,
        StudentVocabularyService $vocabulary,
        StudentNoticeService $notices,
        StudentCalendarService $calendar,
        StudentDailyPlanService $dailyPlan,
        StudentActivityService $activity,
        StudentSupportService $support
    ) {
        $this->context = $context;
        $this->nextStep = $nextStep;
        $this->vocabulary = $vocabulary;
        $this->notices = $notices;
        $this->calendar = $calendar;
        $this->dailyPlan = $dailyPlan;
        $this->activity = $activity;
        $this->support = $support;
    }

    public function build($user): array
    {
        $course = $this->context->current($user);
        $steps = empty($course) ? [] : $this->nextStep->steps($course, $user, (int)config('student_dashboard.plan_items', 4));

        $tasks = empty($course) ? null : $this->dailyPlan->today($user, $course);

        return [
            'isPreview' => false,
            'course' => $course,
            'profile' => $this->profile($user),
            'hero' => $this->hero($user, $course, $steps, $tasks),
            'notices' => $this->notices->latest($user),
            'plan' => $this->plan($steps, $tasks),
            'review' => $this->review($user, $course),
            'stats' => $this->activity->week($user, $course),
            'vocabulary' => $this->vocabulary->today($user, $course, (int)config('student_dashboard.vocabulary_words', 5)),
            'radar' => $this->radar($user, $course),
            'ranking' => $this->ranking($user, $course),
            'calendar' => $this->calendar->month($user),
            'chat' => $this->chat($user, $course),
        ];
    }

    /* ---------------- Khối đã chạy thật ---------------- */

    public function profile($user): array
    {
        $meta = UserMeta::query()
            ->where('user_id', $user->id)
            ->whereIn('name', ['aim_band', 'mock_test_date'])
            ->pluck('value', 'name');

        $daysLeft = null;
        if (!empty($meta['mock_test_date'])) {
            try {
                $timezone = getTimezone() ?: 'UTC';
                $exam = Carbon::createFromFormat('Y-m-d', $meta['mock_test_date'], $timezone)->startOfDay();
                $daysLeft = (int)Carbon::now($timezone)->startOfDay()->diffInDays($exam, false);
            } catch (\Throwable $e) {
                // Ngày thi lưu sai định dạng: coi như chưa đặt
            }
        }

        return [
            'name' => $user->full_name,
            'short_name' => $this->shortName($user->full_name),
            'initials' => $this->initials($user->full_name),
            'avatar' => !empty($user->avatar) ? $user->getAvatar(104) : null,
            'aim_band' => $meta['aim_band'] ?? null,
            'exam_date' => $meta['mock_test_date'] ?? null,
            'days_left' => $daysLeft,
        ];
    }

    private function hero($user, ?array $course, array $steps, ?array $tasks): array
    {
        $hour = (int)Carbon::now(getTimezone() ?: 'UTC')->format('G');
        $period = $hour < 11 ? 'morning' : ($hour < 14 ? 'noon' : ($hour < 18 ? 'afternoon' : 'evening'));

        // Nhiệm vụ chưa xong trong kế hoạch hôm nay (đang làm dở trước), xong kế hoạch rồi thì học tiếp theo lộ trình.
        // Bỏ qua bước còn khóa vì chưa xong Pre Lesson.
        $tasks = $tasks ?: [];
        $resumeKey = !empty($steps[0]['resume']) ? $steps[0]['type'] . ':' . $steps[0]['id'] : null;
        usort($tasks, function ($a, $b) use ($resumeKey) {
            return ($b['type'] . ':' . $b['id'] === $resumeKey) <=> ($a['type'] . ':' . $a['id'] === $resumeKey);
        });

        $next = null;
        foreach (array_merge($tasks, $steps) as $step) {
            if (!empty($step['url']) && !$step['done']) {
                $next = $step;
                break;
            }
        }

        return [
            'greeting' => trans('student_dashboard.greeting_' . $period),
            'progress' => empty($course) ? null : max(0, min(100, (int)round($this->nextStep->progress($course, $user)))),
            'button_url' => empty($course) ? '/classes' : ($next['url'] ?? $course['url']),
            'button_text' => empty($course)
                ? trans('student_dashboard.explore_courses')
                : trans('student_dashboard.' . (empty($next) && $course['type'] === 'bundle' ? 'review_course' : 'learn_now')),
            'next' => $next,
        ];
    }

    /**
     * Có kế hoạch cố định theo ngày: is_fixed = true, kèm số nhiệm vụ đã xong.
     * Không lập được kế hoạch (đã học hết phần đang mở, chưa chạy migration): danh sách gợi ý.
     */
    private function plan(array $steps, ?array $tasks): array
    {
        return [
            'is_fixed' => !empty($tasks),
            'done' => count(array_filter(array_column($tasks ?: [], 'done'))),
            'total' => count($tasks ?: []),
            'date' => $this->todayLabel(),
            'items' => $tasks ?: $steps,
        ];
    }

    /** Khung Chat Mentor; ready = false khi chưa chạy migration hoặc học viên không có quyền hỗ trợ */
    private function chat($user, ?array $course): array
    {
        $ready = StudentSupportService::ready() && $user->can('panel_support');
        $mentor = $this->support->mentorWebinar($course);

        return [
            'ready' => $ready,
            'mentor' => optional(optional($mentor)->teacher)->full_name,
            'unread' => $ready ? $this->support->unread($user, $course)['chat'] : 0,
        ];
    }

    /* ---------------- Khối chờ chức năng ---------------- */

    /**
     * Luyện tập bổ sung.
     * ['done' => int, 'total' => int,
     *  'items' => [['code', 'tone', 'title', 'desc', 'times', 'priority' => bool, 'url'], ...]]
     */
    private function review($user, ?array $course): ?array
    {
        return null;
    }

    /**
     * Đánh giá năng lực, thang 0-10.
     * ['reading' => 6.3, 'writing' => ..., 'speaking' => ..., 'listening' => ..., 'vocabulary' => ..., 'grammar' => ...]
     */
    private function radar($user, ?array $course): ?array
    {
        return null;
    }

    /**
     * Bảng xếp hạng trong khóa.
     * ['rows' => [['rank' => 1, 'name' => '...', 'score' => 72], ...], 'me' => ['rank', 'name', 'score']]
     */
    private function ranking($user, ?array $course): ?array
    {
        return null;
    }

    /* ---------------- Tiện ích ---------------- */

    private function todayLabel(): string
    {
        $now = Carbon::now(getTimezone() ?: 'UTC');

        return trans('student_dashboard.weekday_' . $now->dayOfWeekIso) . ', ' . $now->format('d/m/Y');
    }

    /** Tên gọi trong lời chào: "Nguyễn Minh Anh" -> "Minh Anh" */
    private function shortName($fullName): string
    {
        $parts = preg_split('/\s+/u', trim((string)$fullName), -1, PREG_SPLIT_NO_EMPTY);

        return implode(' ', count($parts) > 2 ? array_slice($parts, -2) : $parts);
    }

    private function initials($fullName): string
    {
        $parts = preg_split('/\s+/u', $this->shortName($fullName), -1, PREG_SPLIT_NO_EMPTY);

        return mb_strtoupper(implode('', array_map(function ($part) {
            return mb_substr($part, 0, 1);
        }, $parts)));
    }
}
