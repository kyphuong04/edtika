<?php

namespace App\Services\Dashboard;

use App\Models\BundleCheckpoint;
use App\Models\BundleWebinar;
use App\Models\File;
use App\Models\QuizzesResult;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Hoạt động học đã hoàn thành trong một khóa (PDF mục 09, 10): bộ từ vựng, video, bài tập.
 *
 * Đọc thẳng từ các bảng tiến độ sẵn có nên có luôn lịch sử cũ và không cần ghi thêm ở nơi khác.
 * Mỗi đơn vị chỉ tính MỘT lần, vào ngày hoàn thành đầu tiên; làm lại không cộng thêm.
 * Đây là số hoạt động, không phải điểm.
 */
class StudentActivityService
{
    const TYPES = ['wordlist', 'video', 'practice'];

    private $cache = [];

    /**
     * Tuần hiện tại, thứ Hai đến Chủ nhật.
     */
    public function week($user, ?array $course): ?array
    {
        if (empty($course)) {
            return null;
        }

        $events = $this->events($user, $course);
        $start = Carbon::now($this->timezone())->startOfWeek(Carbon::MONDAY);
        $days = [];

        for ($i = 0; $i < 7; $i++) {
            $day = $start->copy()->addDays($i);
            $days[$day->format('Y-m-d')] = ['label' => $day->format('d/m'), 'value' => 0] + array_fill_keys(self::TYPES, 0);
        }

        $last = null;
        foreach ($events as [$type, $time]) {
            $last = max($last, $time);
            $key = Carbon::createFromTimestamp($time, $this->timezone())->format('Y-m-d');
            if (isset($days[$key])) {
                $days[$key][$type]++;
                $days[$key]['value']++;
            }
        }

        $days = array_values($days);

        return [
            'range' => $days[0]['label'] . ' – ' . $days[6]['label'],
            'last' => $last ? Carbon::createFromTimestamp($last, $this->timezone())->format('d/m/Y') : null,
            'days' => $days,
        ];
    }

    /**
     * 12 tháng của một năm.
     */
    public function year($user, ?array $course, ?int $year = null): ?array
    {
        if (empty($course)) {
            return null;
        }

        $currentYear = (int)Carbon::now($this->timezone())->format('Y');
        $firstYear = $currentYear;
        $byYear = [];

        foreach ($this->events($user, $course) as [$type, $time]) {
            $at = Carbon::createFromTimestamp($time, $this->timezone());
            $eventYear = (int)$at->format('Y');
            $firstYear = min($firstYear, $eventYear);
            $byYear[$eventYear][(int)$at->format('n')][$type] = ($byYear[$eventYear][(int)$at->format('n')][$type] ?? 0) + 1;
        }

        $year = max($firstYear, min($currentYear, $year ?: $currentYear));
        $months = [];
        for ($month = 1; $month <= 12; $month++) {
            $counts = ($byYear[$year][$month] ?? []) + array_fill_keys(self::TYPES, 0);
            $months[] = ['label' => trans('student_dashboard.month_short', ['month' => $month]), 'value' => array_sum($counts)] + $counts;
        }

        return [
            'year' => $year,
            'prev' => $year > $firstYear ? $year - 1 : null,
            'next' => $year < $currentYear ? $year + 1 : null,
            'total' => array_sum(array_column($months, 'value')),
            'months' => $months,
        ];
    }

    /**
     * @return array [[type, timestamp], ...] mỗi đơn vị một dòng, lấy lần hoàn thành đầu tiên
     */
    private function events($user, array $course): array
    {
        $cacheKey = $user->id . '|' . $course['key'];
        if (isset($this->cache[$cacheKey])) {
            return $this->cache[$cacheKey];
        }

        $isBundle = $course['type'] === 'bundle';
        $webinarIds = $isBundle
            ? BundleWebinar::query()->where('bundle_id', $course['id'])->pluck('webinar_id')->all()
            : [$course['id']];
        $chapterIds = DB::table('webinar_chapters')->whereIn('webinar_id', $webinarIds)->pluck('id')->all();

        // Mid-term / Final là quiz không nằm trong module
        $checkpointQuizIds = $isBundle
            ? BundleCheckpoint::query()->where('bundle_id', $course['id'])->whereNotNull('quiz_id')->pluck('quiz_id')->all()
            : [];

        $queries = [
            ['wordlist', DB::table('bundle_pre_lesson_progress')
                ->where('user_id', $user->id)
                ->whereIn('chapter_id', $chapterIds)
                ->whereNotNull('completed_at')
                ->groupBy('chapter_id')
                ->selectRaw('MIN(completed_at) as time')],

            ['video', DB::table('course_learning')
                ->join('files', 'files.id', '=', 'course_learning.file_id')
                ->where('course_learning.user_id', $user->id)
                ->whereIn('files.webinar_id', $webinarIds)
                ->whereIn('files.file_type', File::$videoTypes)
                ->groupBy('course_learning.file_id')
                ->selectRaw('MIN(course_learning.created_at) as time')],

            ['practice', DB::table('quizzes_results')
                ->join('quizzes', 'quizzes.id', '=', 'quizzes_results.quiz_id')
                ->where('quizzes_results.user_id', $user->id)
                ->where('quizzes_results.status', QuizzesResult::$passed)
                ->where(function ($query) use ($webinarIds, $checkpointQuizIds) {
                    $query->whereIn('quizzes.webinar_id', $webinarIds)
                        ->orWhereIn('quizzes.id', $checkpointQuizIds);
                })
                ->groupBy('quizzes_results.quiz_id')
                ->selectRaw('MIN(quizzes_results.created_at) as time')],

            ['practice', DB::table('ielts_test_attempts')
                ->where('user_id', $user->id)
                ->where('status', 'completed')
                ->whereNotNull('completed_at')
                ->where(function ($query) {
                    $query->whereNull('is_preview')->orWhere('is_preview', 0);
                })
                ->whereIn('test_id', function ($query) use ($chapterIds) {
                    $query->select('ielts_test_id')->from('bundle_lesson_tests')->whereIn('chapter_id', $chapterIds);
                })
                ->groupBy('test_id')
                ->selectRaw('MIN(completed_at) as time')],
        ];

        $events = [];
        foreach ($queries as [$type, $query]) {
            foreach ($query->pluck('time') as $time) {
                if (!empty($time)) {
                    $events[] = [$type, (int)$time];
                }
            }
        }

        return $this->cache[$cacheKey] = $events;
    }

    private function timezone(): string
    {
        return getTimezone() ?: 'UTC';
    }
}
