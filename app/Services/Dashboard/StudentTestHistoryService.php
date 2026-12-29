<?php

namespace App\Services\Dashboard;

use App\Models\IeltsTestAttempt;
use Illuminate\Support\Facades\DB;

/**
 * "Lịch sử bài làm" ở trang Báo cáo học tập: các đề IELTS học viên đã nộp.
 */
class StudentTestHistoryService
{
    const SKILLS = ['listening', 'reading', 'writing', 'speaking'];
    const TYPES = ['mock', 'practice', 'lesson'];

    public function paginate($user, array $filters, int $perPage = 10)
    {
        $query = IeltsTestAttempt::query()
            ->where('user_id', $user->id)
            ->where('status', 'completed')
            ->whereHas('test')
            ->with('test');

        if (in_array($filters['skill'] ?? null, self::SKILLS, true)) {
            $query->whereHas('test.sections', function ($query) use ($filters) {
                $query->where('skill', $filters['skill']);
            });
        }

        if (in_array($filters['type'] ?? null, self::TYPES, true)) {
            $query->whereHas('test', function ($query) use ($filters) {
                $query->where('type', $filters['type']);
            });
        }

        $days = (int)($filters['days'] ?? 0);
        if (in_array($days, [7, 30, 90], true)) {
            $query->where('completed_at', '>=', time() - $days * 86400);
        }

        $page = $query->orderByDesc('completed_at')->paginate($perPage)->withQueryString();

        $answeredSkills = $this->answeredSkills($page->getCollection()->pluck('id')->all());

        $page->getCollection()->transform(function ($attempt) use ($answeredSkills) {
            return $this->format($attempt, $answeredSkills[$attempt->id] ?? []);
        });

        return $page;
    }

    /**
     * Kỹ năng học viên thực sự có làm trong mỗi bài (đề luyện có thể chỉ làm một phần).
     *
     * @return array [attempt_id => ['listening', ...]]
     */
    private function answeredSkills(array $attemptIds): array
    {
        if (empty($attemptIds)) {
            return [];
        }

        $rows = DB::table('ielts_test_answers')
            ->join('ielts_test_questions', 'ielts_test_questions.id', '=', 'ielts_test_answers.question_id')
            ->join('ielts_test_sections', 'ielts_test_sections.id', '=', 'ielts_test_questions.section_id')
            ->whereIn('ielts_test_answers.attempt_id', $attemptIds)
            ->select('ielts_test_answers.attempt_id', 'ielts_test_sections.skill')
            ->distinct()
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[$row->attempt_id][] = $row->skill;
        }

        return $result;
    }

    private function format($attempt, array $answered): array
    {
        $skills = [];
        $pending = false;

        foreach (self::SKILLS as $skill) {
            $band = $attempt->{$skill . '_band'};
            if (!in_array($skill, $answered, true) && is_null($band)) {
                continue;
            }

            $manual = in_array($skill, ['writing', 'speaking'], true);
            $score = $attempt->{$skill . '_score'};

            if (!is_null($band)) {
                $value = 'Band ' . number_format($band, 1);
            } elseif ($manual) {
                $value = trans('student_dashboard.history_waiting');
                $pending = true;
            } else {
                // Listening / Reading luyện tập chỉ có số câu đúng
                $value = is_null($score) ? '—' : trans('student_dashboard.history_correct', ['count' => (int)$score]);
            }

            $skills[$skill] = $value;
        }

        return [
            'id' => $attempt->id,
            'title' => $attempt->test->title,
            'type' => $attempt->test->type,
            'date' => $attempt->completed_at ? dateTimeFormat($attempt->completed_at, 'd/m/Y H:i', false) : '',
            'skills' => $skills,
            'overall' => is_null($attempt->overall_band) ? null : number_format($attempt->overall_band, 1),
            'pending' => $pending,
            'url' => route('panel.ielts_tests.results', $attempt->id),
        ];
    }
}
