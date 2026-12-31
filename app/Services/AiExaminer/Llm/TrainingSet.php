<?php

namespace App\Services\AiExaminer\Llm;

use RuntimeException;

/**
 * Bộ bài đã chấm của EDTIKA (resources/ai_examiner/dataset/task{1,2}.json).
 * Dùng làm bài mẫu few-shot: với mỗi bài nộp, chọn k bài giống nhất để AI "học" cách chấm
 * và cách viết nhận xét của giám khảo.
 *
 * Khi EDTIKA gửi thêm dữ liệu (250–300 bài), chỉ cần chạy lại ai-examiner:import-dataset;
 * không phải sửa code.
 */
class TrainingSet
{
    private array $cache = [];

    public function __construct(private ?string $path = null)
    {
        $this->path = $path ?: config('ai_examiner.llm.dataset_path');
    }

    public function all(int $task): array
    {
        if (!isset($this->cache[$task])) {
            $file = "{$this->path}/task{$task}.json";
            if (!is_file($file)) {
                throw new RuntimeException("Chưa có dataset Task $task ($file). Chạy: php artisan ai-examiner:import-dataset");
            }
            $items = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            // Chỉ dùng bài có đủ 4 band; split = 'test' được giữ lại để đánh giá, không làm bài mẫu
            $this->cache[$task] = array_values(array_filter($items, function ($i) {
                return !empty($i['essay']) && count(array_filter(array_column($i['criteria'], 'band'), 'is_numeric')) === 4;
            }));
        }

        return $this->cache[$task];
    }

    /**
     * Bài đã chấm theo Grading Checklist (tab Bài): resources/ai_examiner/dataset/task{N}_checklist.json.
     * @param bool $teacherOnly chỉ lấy bài giáo viên đã chấm/duyệt
     */
    public function checklistSet(int $task, bool $teacherOnly = false): array
    {
        $file = "{$this->path}/task{$task}_checklist.json";
        if (!is_file($file)) {
            return [];
        }
        $items = json_decode(file_get_contents($file), true) ?: [];

        return array_values(array_filter($items, fn ($i) => !$teacherOnly || str_starts_with((string)($i['status'] ?? ''), 'Giáo viên')));
    }

    public function find(int $task, string $essayId): ?array
    {
        foreach ($this->all($task) as $item) {
            if ($item['essay_id'] === $essayId) {
                return $item;
            }
        }

        return null;
    }

    public function commentRules(): array
    {
        $file = "{$this->path}/comment_rules.json";

        return is_file($file) ? json_decode(file_get_contents($file), true) : [];
    }

    public function chartPath(array $item): ?string
    {
        return !empty($item['chart']) && is_file("{$this->path}/{$item['chart']}") ? "{$this->path}/{$item['chart']}" : null;
    }

    /**
     * Chọn k bài mẫu cho một bài nộp.
     * Điểm giống: cùng dạng đề (+3), cùng chủ đề (+1), trùng từ khoá đề bài (Jaccard).
     * Sau đó ưu tiên trải đều band (không chọn 3 bài cùng band) để AI thấy được ranh giới giữa các mức.
     *
     * @param array $exclude essay_id cần loại (dùng khi đánh giá leave-one-out)
     */
    public function examplesFor(int $task, string $prompt, ?string $taskType, int $k, array $exclude = []): array
    {
        $promptTokens = $this->tokens($prompt);
        $scored = [];

        // Ưu tiên bài chấm theo checklist (giáo viên đã duyệt); chưa có thì dùng bộ nhập liệu cũ
        $source = $this->checklistSet($task, true) ?: $this->all($task);

        foreach ($source as $item) {
            if (in_array($item['essay_id'], $exclude, true) || ($item['split'] ?? null) === 'test') {
                continue;
            }
            $score = 0.0;
            if ($taskType && $this->sameType($taskType, (string)$item['task_type'])) {
                $score += 3;
            }
            $other = $this->tokens((string)$item['prompt']);
            $union = count(array_unique(array_merge($promptTokens, $other)));
            $score += $union ? 2 * count(array_intersect($promptTokens, $other)) / $union : 0;
            $scored[] = ['score' => $score, 'item' => $item];
        }

        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);

        $picked = [];
        $bands = [];
        // Lượt 1: mỗi band overall một bài
        foreach ($scored as $row) {
            if (count($picked) >= $k) {
                break;
            }
            $band = (string)($row['item']['overall_band'] ?? '');
            if (!isset($bands[$band])) {
                $bands[$band] = true;
                $picked[] = $row['item'];
            }
        }
        // Lượt 2: lấp chỗ trống
        foreach ($scored as $row) {
            if (count($picked) >= $k) {
                break;
            }
            if (!in_array($row['item'], $picked, true)) {
                $picked[] = $row['item'];
            }
        }

        return $picked;
    }

    /** Đoán dạng đề từ đề bài (khi bài nộp không có task_type). */
    public function guessTaskType(int $task, string $prompt): ?string
    {
        $p = mb_strtolower($prompt);
        if ($task === 1) {
            $types = [];
            foreach (['line graph' => 'Line Graph', 'graph' => 'Line Graph', 'bar chart' => 'Bar Chart', 'pie chart' => 'Pie Chart', 'table' => 'Table', 'map' => 'Process / Map', 'process' => 'Process / Map', 'diagram' => 'Process / Map'] as $needle => $type) {
                if (str_contains($p, $needle) && !in_array($type, $types, true)) {
                    $types[] = $type;
                }
            }

            return count($types) > 1 ? 'Mixed (' . implode(' + ', $types) . ')' : ($types[0] ?? null);
        }

        return match (true) {
            str_contains($p, 'discuss both') => 'Discussion + opinion',
            str_contains($p, 'outweigh') => 'Outweigh',
            str_contains($p, 'positive or negative') => 'Positive / Negative',
            str_contains($p, 'advantages') && str_contains($p, 'disadvantages') => 'Adv / Disadv',
            str_contains($p, 'agree or disagree') || str_contains($p, 'to what extent') => 'Opinion',
            str_contains($p, 'solution') || str_contains($p, 'measures') || str_contains($p, 'solve') => 'Problem / Cause + Solution',
            substr_count($p, '?') >= 2 => 'Two-part question',
            default => null,
        };
    }

    private function sameType(string $a, string $b): bool
    {
        if (strcasecmp($a, $b) === 0) {
            return true;
        }
        // Task 2: "Opinion Essay (Agree/Disagree)" ~ "Opinion (Agree/Disagree)"
        $first = fn ($s) => strtolower(strtok(trim($s), ' (/'));
        if (in_array($first($a), ['opinion', 'discussion', 'outweigh', 'advantages', 'adv', 'positive', 'problem', 'two-part'], true)) {
            return $first($a) === $first($b);
        }
        // Mixed (Line Graph + Table) vs Line Graph: tính là giống nếu có chung dạng con
        preg_match_all('/Line Graph|Bar Chart|Pie Chart|Table|Process|Map/i', $a, $x);
        preg_match_all('/Line Graph|Bar Chart|Pie Chart|Table|Process|Map/i', $b, $y);

        return (bool)array_intersect(array_map('strtolower', $x[0]), array_map('strtolower', $y[0]));
    }

    private function tokens(string $s): array
    {
        $stop = ['the', 'a', 'an', 'of', 'to', 'in', 'and', 'or', 'is', 'are', 'that', 'this', 'by', 'for', 'some', 'people', 'what', 'below', 'shows', 'gives', 'information', 'about', 'summarise', 'selecting', 'reporting', 'main', 'features', 'make', 'comparisons', 'where', 'relevant', 'do', 'you', 'agree', 'disagree', 'extent', 'think', 'should', 'be', 'it', 'their', 'than', 'with', 'from', 'between'];
        $words = preg_split('/[^a-z]+/', strtolower($s), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_filter($words, fn ($w) => strlen($w) > 2 && !in_array($w, $stop, true))));
    }
}
