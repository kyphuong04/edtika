<?php

namespace App\Services\Dashboard;

use App\Models\VideoWatchProgress;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Kế hoạch hôm nay (PDF mục 05): 4 nhiệm vụ Wordlist, Video, Practice, Practice.
 *
 * - Danh sách cố định trong ngày cho từng khóa, sang ngày mới mới chọn lại.
 * - Ưu tiên bài đang làm dở, sau đó theo thứ tự lộ trình. Thiếu nội dung thì hiện đúng số nhiệm vụ có thật.
 * - "Hoàn thành" dùng đúng định nghĩa của trang khóa học (BundleProgressService).
 */
class StudentDailyPlanService
{
    const SLOTS = ['wordlist', 'video', 'practice', 'practice'];

    const SLOT_TYPES = [
        'wordlist' => ['pre'],
        'video' => ['video'],
        'practice' => ['quiz', 'exercise', 'post', 'checkpoint'],
    ];

    private $nextStep;

    public function __construct(StudentNextStepService $nextStep)
    {
        $this->nextStep = $nextStep;
    }

    /**
     * @return array|null danh sách nhiệm vụ (có 'done'); null = hôm nay khóa này không có nhiệm vụ nào để lập kế hoạch
     */
    public function today($user, array $course): ?array
    {
        $units = $this->nextStep->units($course, $user);
        if (empty($units)) {
            return null;
        }

        $where = [
            'user_id' => $user->id,
            'course_key' => $course['key'],
            'plan_date' => Carbon::now(getTimezone() ?: 'UTC')->format('Y-m-d'),
        ];

        try {
            $stored = DB::table('student_daily_plans')->where($where)->value('items');

            if (is_null($stored)) {
                $keys = $this->pick($user, $units);
                if (empty($keys)) {
                    return null;
                }

                // insertOrIgnore + đọc lại: mở hai tab cùng lúc vẫn chỉ có một danh sách
                DB::table('student_daily_plans')->insertOrIgnore($where + [
                    'items' => json_encode($keys),
                    'created_at' => time(),
                ]);
                $stored = DB::table('student_daily_plans')->where($where)->value('items');
            }
        } catch (\Illuminate\Database\QueryException $e) {
            // Chưa chạy migration -> dashboard quay về danh sách gợi ý
            return null;
        }

        // Nội dung bị gỡ khỏi khóa trong ngày thì bỏ qua, không hiện nhiệm vụ không mở được
        $items = [];
        foreach ((array)json_decode($stored, true) as $key) {
            if (isset($units[$key])) {
                $items[] = $units[$key];
            }
        }

        return empty($items) ? null : $this->nextStep->withTitles($items);
    }

    private function pick($user, array $units): array
    {
        $pending = array_filter($units, function ($unit) {
            return !$unit['done'];
        });
        $pending = $this->markStarted($user, $pending);

        // Đang làm dở -> lesson chưa xong -> bài còn thiếu của lesson đã xong. Cùng nhóm giữ thứ tự lộ trình.
        uasort($pending, function ($a, $b) {
            return [!$a['started'], $a['lesson_completed']] <=> [!$b['started'], $b['lesson_completed']];
        });

        $picked = [];
        $pickedTestIds = [];
        $wordlistChapterId = null;

        foreach (self::SLOTS as $slot) {
            foreach ($pending as $key => $unit) {
                if (isset($picked[$key]) || !in_array($unit['type'], self::SLOT_TYPES[$slot], true)) {
                    continue;
                }

                // Cùng một đề được gắn ở hai chỗ: làm một lần là xong cả hai, không tính thành hai nhiệm vụ
                if (!empty($unit['test_id']) && in_array($unit['test_id'], $pickedTestIds, true)) {
                    continue;
                }

                // Nội dung còn khóa chỉ được chọn khi chính nhiệm vụ Wordlist hôm nay sẽ mở nó ra
                if ($unit['locked'] && $unit['chapter_id'] !== $wordlistChapterId) {
                    continue;
                }

                $picked[$key] = true;
                if (!empty($unit['test_id'])) {
                    $pickedTestIds[] = $unit['test_id'];
                }
                if ($slot === 'wordlist') {
                    $wordlistChapterId = $unit['chapter_id'];
                }
                break;
            }
        }

        return array_keys($picked);
    }

    /** Đánh dấu video đang xem dở và đề đang làm dở (Pre Lesson đã có sẵn 'started') */
    private function markStarted($user, array $units): array
    {
        $videoIds = [];
        $testIds = [];
        foreach ($units as $unit) {
            if ($unit['type'] === 'video') {
                $videoIds[] = $unit['id'];
            } elseif (!empty($unit['test_id'])) {
                $testIds[] = $unit['test_id'];
            }
        }

        $startedVideos = empty($videoIds) ? [] : VideoWatchProgress::query()
            ->where('user_id', $user->id)
            ->whereIn('file_id', $videoIds)
            ->whereNull('completed_at')
            ->where('last_position', '>', 0)
            ->pluck('file_id')
            ->all();

        $startedTests = empty($testIds) ? [] : DB::table('ielts_test_attempts')
            ->where('user_id', $user->id)
            ->whereIn('test_id', $testIds)
            ->whereIn('status', ['in_progress', 'paused'])
            ->where(function ($query) {
                $query->whereNull('is_preview')->orWhere('is_preview', 0);
            })
            ->pluck('test_id')
            ->all();

        foreach ($units as &$unit) {
            if ($unit['type'] === 'video') {
                $unit['started'] = in_array($unit['id'], $startedVideos);
            } elseif (!empty($unit['test_id'])) {
                $unit['started'] = in_array($unit['test_id'], $startedTests);
            }
        }

        return $units;
    }
}
