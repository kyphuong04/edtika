<?php

namespace App\Services\Dashboard;

use App\Models\File;
use App\Models\Quiz;
use App\Models\Session;
use App\Models\TextLesson;
use App\Models\VideoWatchProgress;
use App\Models\WebinarAssignment;
use App\Services\Bundle\BundleLearningGate;

/**
 * "Học gì tiếp theo" trong khóa đang chọn - dùng cho nút Học ngay và danh sách gợi ý.
 *
 * Thứ tự: video đang xem dở -> từng lesson: Pre Lesson -> nội dung chính -> Post Lesson
 * -> Mid-term / Final đã mở. Chỉ đọc tiến độ từ BundleProgressService, không tự tính lại.
 */
class StudentNextStepService
{
    private $gate;

    /** [quiz_id => file_id] của Mini Quiz (quiz gắn vào video), 0 = quiz thường */
    private $miniQuizFiles = [];

    public function __construct(BundleLearningGate $gate)
    {
        $this->gate = $gate;
    }

    public function progress(array $course, $user): float
    {
        if ($course['type'] === 'bundle') {
            return (float)$this->gate->progress($course['model'], $user)['progress'];
        }

        return (float)$course['model']->getProgress(true, $user);
    }

    /**
     * @return array [['code', 'tone', 'kind', 'title', 'meta', 'url', 'locked', 'resume'], ...]
     */
    public function steps(array $course, $user, int $limit): array
    {
        if ($course['type'] !== 'bundle') {
            return [];
        }

        $progress = $this->gate->progress($course['model'], $user);
        $steps = $this->collectSteps($course, $progress, $limit);

        // Video đang xem dở lên đầu
        $resume = $this->resumeStep($course, $progress, $user);
        if (!empty($resume)) {
            $steps = array_values(array_filter($steps, function ($step) use ($resume) {
                return !($step['type'] === $resume['type'] && $step['id'] === $resume['id']);
            }));
            array_unshift($steps, $resume);
        }

        return $this->withTitles(array_slice($steps, 0, $limit));
    }

    private function collectSteps(array $course, array $progress, int $limit): array
    {
        $main = [];
        $posts = [];

        foreach ($progress['modules'] as $moduleIndex => $module) {
            if (!$module['unlocked']) {
                continue;
            }

            foreach ($module['lessons'] as $lesson) {
                if (!$lesson['unlocked']) {
                    continue;
                }

                $lessonSteps = $this->lessonSteps($course, $module, $moduleIndex, $lesson);

                if ($lesson['completed']) {
                    // Lesson đã xong mà còn Post Lesson: để cuối, không kéo học viên quay ngược lại
                    $posts = array_merge($posts, $lessonSteps);
                } else {
                    $main = array_merge($main, $lessonSteps);
                }
            }
        }

        $checkpoints = $this->checkpointSteps($course, $progress);

        // Mid-term / Final đã mở: làm trước khi bắt đầu lesson mới, nhưng không chen vào lesson đang học dở
        $currentStarted = false;
        foreach ($progress['modules'] as $module) {
            foreach ($module['lessons'] as $lesson) {
                if ($module['unlocked'] && $lesson['unlocked'] && !$lesson['completed']) {
                    $currentStarted = $lesson['started'];
                    break 2;
                }
            }
        }

        $ordered = $currentStarted
            ? array_merge($main, $checkpoints, $posts)
            : array_merge($checkpoints, $main, $posts);

        return array_slice($ordered, 0, $limit + 1);
    }

    /** Phần chưa xong của một lesson. Bài tập giao thêm (exercise) là tùy chọn nên không nằm trong lộ trình. */
    private function lessonSteps(array $course, array $module, int $moduleIndex, array $lesson): array
    {
        return array_values(array_filter(
            $this->lessonUnits($course, $module, $moduleIndex, $lesson),
            function ($unit) {
                return !$unit['done'] && $unit['type'] !== 'exercise';
            }
        ));
    }

    /**
     * Mọi đơn vị học (kể cả đã xong) trong các lesson đang mở, theo thứ tự lộ trình.
     * Dùng cho Kế hoạch hôm nay.
     *
     * @return array ["type:id" => unit]
     */
    public function units(array $course, $user): array
    {
        if ($course['type'] !== 'bundle') {
            return [];
        }

        $progress = $this->gate->progress($course['model'], $user);
        $units = [];

        foreach ($progress['modules'] as $moduleIndex => $module) {
            foreach ($module['lessons'] as $lesson) {
                if (!$module['unlocked'] || !$lesson['unlocked']) {
                    continue;
                }

                foreach ($this->lessonUnits($course, $module, $moduleIndex, $lesson) as $unit) {
                    $unit['lesson_completed'] = $lesson['completed'];
                    $units[$unit['type'] . ':' . $unit['id']] = $unit;
                }
            }
        }

        foreach ($this->checkpointUnits($course, $progress) as $unit) {
            $unit['lesson_completed'] = false;
            $units[$unit['type'] . ':' . $unit['id']] = $unit;
        }

        return $units;
    }

    private function lessonUnits(array $course, array $module, int $moduleIndex, array $lesson): array
    {
        $lessonUrl = $course['url'] . '/lessons/' . $lesson['chapter_id'];
        $moduleLabel = trans('student_dashboard.module_no', ['no' => str_pad($moduleIndex + 1, 2, '0', STR_PAD_LEFT)]);
        $locked = !$lesson['content_unlocked'];
        $units = [];
        $miniQuizFiles = $this->miniQuizFiles(array_column(array_filter($lesson['items'], function ($item) {
            return $item['type'] === 'quiz';
        }), 'id'));

        if (!empty($lesson['pre'])) {
            $unit = $this->step('pre', $lesson['chapter_id'], $lesson['title'], $moduleLabel, $lessonUrl . '?view=pre');
            $unit['done'] = $lesson['pre']['done'];
            $unit['started'] = $lesson['pre']['known'] > 0;
            $units[] = $unit;
        }

        foreach ($lesson['items'] as $item) {
            if ($item['type'] === 'assignment' && !config('bundle_learning.assignments_required')) {
                continue;
            }

            $isVideo = !empty($item['is_video']);
            $miniQuizFileId = $item['type'] === 'quiz' ? ($miniQuizFiles[$item['id']] ?? 0) : 0;

            if ($isVideo) {
                $url = $lessonUrl . '?view=video&item=' . $item['id'];
            } elseif ($miniQuizFileId > 0) {
                // Mini Quiz làm ngay trong video ở trang lesson mới (GĐ7), không mở trang học cũ
                $url = $lessonUrl . '?view=video&item=' . $miniQuizFileId;
            } else {
                $url = url('/panel/courses/purchases/learning/' . $module['slug']) . '?type=' . $item['type'] . '&item=' . $item['id'];
            }

            $unit = $this->step($isVideo ? 'video' : $item['type'], $item['id'], $lesson['title'], $moduleLabel, $url, $locked);
            $unit['done'] = $item['done'];
            $units[] = $unit;
        }

        foreach (['exercise', 'post'] as $role) {
            foreach ($lesson[$role] as $test) {
                $unit = $this->step($role, $test['link_id'], $test['title'] ?: $lesson['title'], $moduleLabel,
                    $lessonUrl . '?view=' . $role . '&test=' . $test['link_id'], $locked);
                $unit['has_title'] = true;
                $unit['done'] = !empty($test['done']);
                $unit['test_id'] = $test['test_id'];
                $units[] = $unit;
            }
        }

        foreach ($units as &$unit) {
            $unit['chapter_id'] = (int)$lesson['chapter_id'];
        }

        return $units;
    }

    /** @return array [quiz_id => file_id]; quiz thường có file_id = 0 */
    private function miniQuizFiles(array $quizIds): array
    {
        $missing = array_diff(array_map('intval', $quizIds), array_keys($this->miniQuizFiles));

        if (!empty($missing)) {
            $files = Quiz::query()->whereIn('id', $missing)->pluck('file_id', 'id')->all();
            foreach ($missing as $quizId) {
                $this->miniQuizFiles[$quizId] = (int)($files[$quizId] ?? 0);
            }
        }

        return array_intersect_key($this->miniQuizFiles, array_flip(array_map('intval', $quizIds)));
    }

    private function checkpointSteps(array $course, array $progress): array
    {
        return array_values(array_filter($this->checkpointUnits($course, $progress), function ($unit) {
            return !$unit['done'];
        }));
    }

    /** Mid-term / Final đã mở */
    private function checkpointUnits(array $course, array $progress): array
    {
        $units = [];

        foreach ($progress['checkpoints'] as $checkpoint) {
            if ($checkpoint['unlocked'] && !empty($checkpoint['quiz_id'])) {
                $unit = $this->step('checkpoint', $checkpoint['quiz_id'],
                    $checkpoint['title'] ?: trans('bundle_learning.checkpoint_' . $checkpoint['type']),
                    $course['title'],
                    $course['url'] . '/checkpoints/' . $checkpoint['quiz_id']);
                $unit['has_title'] = true;
                $unit['done'] = $checkpoint['passed'];
                $units[] = $unit;
            }
        }

        return $units;
    }

    /**
     * Video xem dở gần nhất nằm trong lesson đang mở của khóa này.
     */
    private function resumeStep(array $course, array $progress, $user): ?array
    {
        $videos = [];

        foreach ($progress['modules'] as $moduleIndex => $module) {
            foreach ($module['lessons'] as $lesson) {
                if (!$module['unlocked'] || !$lesson['content_unlocked']) {
                    continue;
                }

                foreach ($lesson['items'] as $item) {
                    if (!empty($item['is_video']) && !$item['done']) {
                        $videos[(int)$item['id']] = [$module, $moduleIndex, $lesson, $item];
                    }
                }
            }
        }

        if (empty($videos)) {
            return null;
        }

        $fileId = VideoWatchProgress::query()
            ->where('user_id', $user->id)
            ->whereIn('file_id', array_keys($videos))
            ->whereNull('completed_at')
            ->where('last_position', '>', 0)
            ->orderByDesc('updated_at')
            ->value('file_id');

        if (empty($fileId)) {
            return null;
        }

        [$module, $moduleIndex, $lesson, $item] = $videos[(int)$fileId];

        $step = $this->step('video', $item['id'], $lesson['title'],
            trans('student_dashboard.module_no', ['no' => str_pad($moduleIndex + 1, 2, '0', STR_PAD_LEFT)]),
            $course['url'] . '/lessons/' . $lesson['chapter_id'] . '?view=video&item=' . $item['id']);
        $step['resume'] = true;

        return $step;
    }

    private function step(string $type, $id, $title, string $meta, string $url, bool $locked = false): array
    {
        // Mã 2 chữ + tông màu theo demo V32
        $codes = [
            'pre' => ['WL', 'violet'],
            'video' => ['VL', 'orange'],
            'file' => ['FI', 'blue'],
            'text_lesson' => ['TL', 'blue'],
            'session' => ['LV', 'orange'],
            'quiz' => ['QZ', 'violet'],
            'assignment' => ['AS', 'blue'],
            'exercise' => ['EX', 'blue'],
            'post' => ['PL', 'blue'],
            'checkpoint' => ['TE', 'orange'],
        ];
        [$code, $tone] = $codes[$type] ?? ['IT', 'violet'];

        return [
            'type' => $type,
            'id' => (int)$id,
            'code' => $code,
            'tone' => $tone,
            'kind' => trans('student_dashboard.kind_' . $type),
            'title' => $title,
            'meta' => $meta,
            'url' => $locked ? null : $url,
            'locked' => $locked,
            'resume' => false,
            'done' => false,
            'started' => false,
            'chapter_id' => null,
            'has_title' => $type === 'pre',
        ];
    }

    /**
     * BundleProgressService chỉ trả id của item: lấy tên thật cho các dòng sẽ hiển thị.
     */
    public function withTitles(array $steps): array
    {
        $models = [
            'video' => File::class,
            'file' => File::class,
            'text_lesson' => TextLesson::class,
            'session' => Session::class,
            'quiz' => Quiz::class,
            'assignment' => WebinarAssignment::class,
        ];

        $ids = [];
        foreach ($steps as $step) {
            if (!$step['has_title'] && isset($models[$step['type']])) {
                $ids[$models[$step['type']]][] = $step['id'];
            }
        }

        $titles = [];
        foreach ($ids as $class => $classIds) {
            foreach ($class::query()->whereIn('id', $classIds)->get() as $model) {
                $titles[$class][$model->id] = $model->title;
            }
        }

        foreach ($steps as &$step) {
            $class = $models[$step['type']] ?? null;
            if (!$step['has_title'] && !empty($titles[$class][$step['id']])) {
                $step['title'] = $titles[$class][$step['id']];
            }
        }

        return $steps;
    }
}