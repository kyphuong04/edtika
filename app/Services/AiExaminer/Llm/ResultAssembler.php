<?php

namespace App\Services\AiExaminer\Llm;

/**
 * Ghép kết quả 4 tiêu chí (CriterionGrader) + bước tổng hợp (SummaryGrader) thành RESULT đúng hợp đồng
 * WritingGraderInterface. Mọi band / mức / trần / tiêu chí ưu tiên lấy từ ChecklistScorer.
 */
class ResultAssembler
{
    public function __construct(private ChecklistScorer $scorer, private Checklist $checklist)
    {
    }

    /** Chấm điểm từ câu trả lời Q + lỗi của 4 tiêu chí (dùng cả trước bước tổng hợp). */
    public function score(array $submission, array $graded): array
    {
        $task = (int)$submission['task'];
        $answers = [];
        $errors = [];
        foreach ($graded as $g) {
            $answers += $g['answers'];
            $errors = array_merge($errors, $g['errors']);
        }
        $stats = EssayStats::make(EssayStats::normalize((string)$submission['essay']), (string)($submission['prompt'] ?? ''));

        return $this->scorer->score($task, $answers, $errors, $stats) + ['stats' => $stats];
    }

    /**
     * @param array      $graded  key => output CriterionGrader
     * @param array|null $summary output SummaryGrader (null nếu bước tổng hợp lỗi)
     * @param array|null $scored  kết quả score() đã tính (nếu có)
     */
    public function assemble(array $submission, array $graded, ?array $summary = null, ?array $scored = null): array
    {
        $task = (int)$submission['task'];
        $scored ??= $this->score($submission, $graded);
        $cl = $this->checklist->load($task);
        $definitions = config("ai_examiner.writing.criteria.$task");

        $criteria = [];
        $usage = ['input_tokens' => 0, 'output_tokens' => 0];
        $model = null;

        foreach ($definitions as $key => $definition) {
            $g = $graded[$key];
            $group = $g['group'];
            $model ??= $g['model'] ?? null;
            $this->addUsage($usage, $g['usage'] ?? []);

            $subMap = CriteriaMap::subs($key, $task);
            $errors = $g['errors'];
            usort($errors, fn ($a, $b) => ($a['start'] ?? PHP_INT_MAX) <=> ($b['start'] ?? PHP_INT_MAX));

            $no = 0;
            $issuesBySub = [];
            foreach ($errors as $e) {
                $subName = $subMap[$e['sub_code']]['name'] ?? $e['sub_code'];
                $issuesBySub[$e['sub_code']][] = [
                    'no' => ++$no,
                    'title' => $e['title'] ?: $subName,
                    // Loại lỗi theo checklist: "GRA1 - Grammar Accuracy (a/an/the)"
                    'description' => "{$e['sub_code']} - $subName" . ($e['error_type'] ? " ({$e['error_type']})" : ''),
                    'type' => "{$e['sub_code']} — $subName" . ($e['error_type'] ? " ({$e['error_type']})" : ''),
                    'category' => $definition['name'] . ' / ' . $subName,
                    'paragraph' => $e['paragraph'],
                    'paragraph_index' => $e['paragraph_index'] ?? null,
                    'severity' => $e['severity'],
                    'severity_note' => self::SEVERITY_NOTES[$e['severity']] ?? '',
                    'kind' => $e['classification'],           // phân loại — không hiển thị (theo checklist)
                    'classification' => $e['classification'],
                    'priority' => $e['priority'],             // không hiển thị (theo checklist)
                    'anchor' => $e['anchor'],
                    'context' => $e['anchor'],
                    'start' => $e['start'],
                    'end' => $e['end'],
                    'explanation' => $e['explanation'],
                    'suggestion' => $e['fix_tip'],
                    'correction' => $e['correction'],
                    'rewrite' => $e['correction'],
                ];
            }

            $subs = [];
            foreach ($subMap as $code => $sub) {
                $s = $scored['subs'][$code];
                $box = $g['subs'][$code];
                $subs[] = [
                    'key' => $sub['key'],
                    'code' => $code,
                    'name' => $sub['name'],
                    'level' => $s['level'],
                    'level_label' => CriteriaMap::LEVEL_LABELS[$s['level']],
                    'band' => $s['band'],
                    'comment' => implode("\n", $box['comment_lines']),
                    'comment_lines' => $box['comment_lines'],
                    'strengths' => [],
                    'issues' => $issuesBySub[$code] ?? [],
                    'issue_nos' => array_column($issuesBySub[$code] ?? [], 'no'),
                    // Đề xuất cải thiện của box nhỏ: mục tiêu · 2-3 bước · mẫu · vì sao mẫu tốt hơn
                    'improvements' => array_values(array_filter(array_merge(
                        [$box['goal'] ? 'Mục tiêu: ' . $box['goal'] : null],
                        $box['steps'],
                        [$box['model'] ? 'Mẫu: ' . $box['model'] : null, $box['why'] ? 'Vì sao mẫu tốt hơn: ' . $box['why'] : null]
                    ))),
                    // Đề xuất cải thiện dạng có cấu trúc (giao diện EDTIKA)
                    'proposal' => ['goal' => $box['goal'], 'steps' => $box['steps'], 'model' => $box['model'], 'why' => $box['why']],
                    'rules' => $box['rules'] ?? [],
                    'sample_refs' => $box['sample_refs'] ?? [],
                    'plan' => null, // điền ở tiêu chí nhỏ "Cải thiện trước" sau bước tổng hợp
                ];
            }

            $c = $scored['criteria'][$group];
            $criteria[$key] = [
                'key' => $key,
                'code' => $definition['code'],
                'name' => $definition['name'],
                'icon' => $definition['icon'],
                'band' => $c['band'],
                'level' => Checklist::level((int)$c['band'], $cl['level_map']),
                'summary' => $g['summary'] ?: $g['overview']['KL'],
                'feedback' => $g['overview'], // KL / ĐM / HC / CT — tổng quan 4 dòng
                'brief' => $g['brief'] ?? null, // bản rút gọn 4 dòng (thẻ điểm)
                'descriptor' => $this->descriptor($task, $group, (int)$c['band']),
                'priorities' => $g['improvements'], // 3 gạch ưu tiên cải thiện
                'tips' => array_map(fn ($t) => ['text' => $t, 'link_label' => null, 'link_url' => null], array_values(array_filter([$g['overview']['HC'], $g['overview']['CT']]))),
                'error_count' => $no,
                'sub_criteria' => $subs,
                'checklist' => [
                    'base' => $c['base'],
                    'cap' => $c['cap'],
                    'gap_adjusted' => $c['gap_adjusted'],
                    'deduct' => $c['deduct'],
                    'questions' => collect($scored['questions'])
                        ->filter(fn ($q) => $q['criterion'] === $group)
                        ->map(fn ($q) => array_intersect_key($q, array_flip(['code', 'option', 'label', 'evidence', 'source', 'ai_option', 'missing', 'cross_rule'])))
                        ->values()->all(),
                ],
            ];
        }

        $focusGroup = $scored['priority']['criterion'];
        $focusKey = in_array($focusGroup, ['TR', 'TA'], true) ? array_key_first($definitions) : Checklist::key($focusGroup);
        $focusSubKey = collect($criteria[$focusKey]['sub_criteria'])->firstWhere('code', $scored['priority']['sub'])['key'] ?? null;

        // Khối "Tiêu chí ưu tiên" + kế hoạch cải thiện (Logic Chart bước 3–4)
        if ($summary) {
            $this->addUsage($usage, $summary['usage'] ?? []);
            $plan = $summary['focus_plan'];
            // Giao diện hiện tại: khối "Gợi ý cải thiện" của tiêu chí ưu tiên
            $criteria[$focusKey]['tips'] = array_map(fn ($t) => ['text' => $t, 'link_label' => null, 'link_url' => null], array_values(array_filter(array_merge(
                $summary['priority_lines'],
                $plan['target'] ? ['Mục tiêu: ' . $plan['target']] : [],
                $plan['method']
            ))));
            // Kế hoạch đầy đủ gắn vào tiêu chí nhỏ "Cải thiện trước"
            foreach ($criteria[$focusKey]['sub_criteria'] as &$sub) {
                if ($sub['code'] === $scored['priority']['sub']) {
                    $sub['plan'] = $plan;
                }
            }
            unset($sub);
        }

        // Thẻ điểm xếp GRA → LR → CC → TR/TA (tab Quy tắc viết HTML)
        $order = ['gra', 'lr', 'cc', array_key_first($definitions)];
        $ordered = array_values(array_filter(array_map(fn ($k) => $criteria[$k] ?? null, $order)));

        // Bài mẫu cho giao diện hiện tại (chọn theo band 6.5 / 7.0 / 8.0):
        // bài sửa từ chính bài học viên ở mức kế tiếp trên Overall (tối đa 7.0), bài mẫu Band 8 ở mức 8.0
        $samples = [];
        if (!empty($summary['sample'])) {
            $target = $scored['overall'] < 6.5 ? '6.5' : '7.0';
            $samples[$target] = $summary['sample'] + ['source' => 'own'];
        }
        if (!empty($summary['sample_band8'])) {
            $samples['8.0'] = $summary['sample_band8'] + ['source' => 'band8'];
        }

        return [
            'submission_id' => $submission['id'] ?? null,
            'task' => $task,
            'model_version' => 'llm:' . (config('ai_examiner.llm.profile') ?: ($model ?: config('ai_examiner.llm.model'))) . ' · ' . $cl['version'],
            'overall_band' => $scored['overall'],
            'focus_criterion' => $focusKey,
            'focus_sub_criterion' => $focusSubKey,
            'criteria' => $ordered,
            'samples' => $samples,
            // Khối "Ưu tiên cải thiện" của giao diện EDTIKA
            'priority' => [
                'criterion' => $focusKey,
                'sub_criterion' => $focusSubKey,
                'sub_code' => $scored['priority']['sub'],
                'step' => $scored['priority']['step'],
                'lines' => $summary['priority_lines'] ?? [],
                'fixes' => $summary['fixes'] ?? [],
                'plan' => $summary['focus_plan'] ?? null,
                'exercise_url' => null, // trang bài tập riêng (EDTIKA cung cấp, nếu có)
            ],
            'resources' => $summary['resources'] ?? [],
            'sample_essays' => [
                'own' => $summary['sample'] ?? null,     // bài mẫu từ bài làm của em
                'band8' => $summary['sample_band8'] ?? null,
            ],
            'meta' => [
                'task_type' => $scored['task_type'],
                'stats' => $scored['stats'] ?? null,
                'priority' => $scored['priority'],
                'summary_ready' => (bool)$summary,
                'checklist_version' => $cl['version'],
                'checklist_status' => $cl['status'] ?? null,
                'missing_answers' => collect($graded)->flatMap(fn ($g) => $g['missing_answers'] ?? [])->values()->all(),
                'usage' => $usage,
                // Chi phí ước tính (USD, theo config ai_examiner.llm.prices) và model từng bước
                'cost_usd' => round(collect($graded)->sum(fn ($g) => (float)($g['cost_usd'] ?? 0)) + (float)($summary['cost_usd'] ?? 0), 5),
                'models' => collect($graded)->mapWithKeys(fn ($g, $k) => [$k => ($g['requested_model'] ?? $g['model'] ?? null) . (!empty($g['effort']) ? ' · ' . $g['effort'] : '')])->all()
                    + ($summary ? ['summary' => $summary['requested_model'] ?? null] : []),
                'examples' => collect($graded)->map(fn ($g) => $g['examples'] ?? [])->all(),
            ],
        ];
    }

    /** Chú thích mức lỗi (giao diện EDTIKA: SEV) */
    private const SEVERITY_NOTES = [
        'Minor' => 'Không ảnh hưởng việc hiểu nghĩa',
        'Moderate' => 'Người đọc phải suy đoán hoặc câu bị sai nghĩa',
        'Severe' => 'Cản trở việc hiểu bài',
    ];

    /** Mô tả band theo descriptor (resources/ai_examiner/checklist/descriptors.json — EDTIKA điền). */
    private function descriptor(int $task, string $group, int $band): ?string
    {
        static $cache = [];
        $file = config('ai_examiner.llm.checklist_path') . '/descriptors.json';
        if (!array_key_exists($file, $cache)) {
            $cache[$file] = is_file($file) ? (json_decode(file_get_contents($file), true) ?: []) : [];
        }
        $text = $cache[$file]["task$task"][$group][(string)$band] ?? $cache[$file]['common'][$group][(string)$band] ?? '';

        return $text !== '' ? $text : null;
    }

    private function addUsage(array &$usage, array $u): void
    {
        // Anthropic: input_tokens + cache_*; OpenAI: prompt_tokens / completion_tokens
        $usage['input_tokens'] += (int)($u['input_tokens'] ?? 0) + (int)($u['cache_read_input_tokens'] ?? 0)
            + (int)($u['cache_creation_input_tokens'] ?? 0) + (int)($u['prompt_tokens'] ?? 0);
        $usage['output_tokens'] += (int)($u['output_tokens'] ?? 0) + (int)($u['completion_tokens'] ?? 0);
    }
}
