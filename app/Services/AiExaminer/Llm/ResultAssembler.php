<?php

namespace App\Services\AiExaminer\Llm;

use App\Services\AiExaminer\MockWritingGrader;

/**
 * Gộp kết quả 4 tiêu chí (CriterionGrader) thành RESULT đúng hợp đồng WritingGraderInterface,
 * áp quy tắc cứng (guards) và chọn tiêu chí/tiêu chí nhỏ ưu tiên.
 */
class ResultAssembler
{
    /**
     * @param array $graded criterion key => output của CriterionGrader::grade()
     */
    public function assemble(array $submission, array $graded): array
    {
        $task = (int)$submission['task'];
        $essay = EssayStats::normalize((string)$submission['essay']);
        $words = max(1, EssayStats::wordCount($essay));
        $guards = [];

        // ── Quy tắc cứng ──
        $lrCap = config('ai_examiner.guards.lr_error_density_cap');
        if ($lrCap && isset($graded['lr'])) {
            $density = count($graded['lr']['errors']) * 100 / $words;
            if ($density >= $lrCap['per_100_words'] && $graded['lr']['band'] > $lrCap['max_band']) {
                $guards[] = ['rule' => 'lr_error_density_cap', 'from' => $graded['lr']['band'], 'to' => (float)$lrCap['max_band'], 'density' => round($density, 1)];
                $graded['lr']['band'] = (float)$lrCap['max_band'];
            }
        }

        $criteria = [];
        $usage = ['input_tokens' => 0, 'output_tokens' => 0];
        $model = null;

        foreach (config("ai_examiner.writing.criteria.$task") as $key => $definition) {
            $g = $graded[$key];
            $model ??= $g['model'] ?? null;
            $u = $g['usage'] ?? [];
            // Anthropic: input_tokens + cache_*; OpenAI: prompt_tokens / completion_tokens
            $usage['input_tokens'] += (int)($u['input_tokens'] ?? 0) + (int)($u['cache_read_input_tokens'] ?? 0)
                + (int)($u['cache_creation_input_tokens'] ?? 0) + (int)($u['prompt_tokens'] ?? 0);
            $usage['output_tokens'] += (int)($u['output_tokens'] ?? 0) + (int)($u['completion_tokens'] ?? 0);

            $subMap = CriteriaMap::subs($key, $task);
            $errors = $g['errors'];
            usort($errors, fn ($a, $b) => ($a['start'] ?? PHP_INT_MAX) <=> ($b['start'] ?? PHP_INT_MAX));

            $no = 0;
            $issuesBySub = [];
            foreach ($errors as $e) {
                $issuesBySub[$e['sub_code']][] = [
                    'no' => ++$no,
                    'title' => $e['title'] ?: $subMap[$e['sub_code']]['name'],
                    'description' => $e['description'],
                    'category' => $definition['name'] . ' / ' . $subMap[$e['sub_code']]['name'],
                    'severity' => $e['severity'],
                    'anchor' => $e['anchor'],
                    'start' => $e['start'],
                    'end' => $e['end'],
                    'explanation' => $e['explanation'],
                    'suggestion' => $e['suggestion'],
                    'correction' => $e['correction'],
                ];
            }

            $subs = [];
            foreach ($subMap as $code => $sub) {
                $level = $g['subs'][$code]['level'];
                $subs[] = [
                    'key' => $sub['key'],
                    'code' => $code,
                    'name' => $sub['name'],
                    'level' => $level,
                    'level_label' => CriteriaMap::LEVEL_LABELS[$level],
                    'band' => null, // EDTIKA chấm tiêu chí nhỏ theo mức, không theo band
                    'comment' => $g['subs'][$code]['comment'],
                    'strengths' => [],
                    'issues' => $issuesBySub[$code] ?? [],
                    'improvements' => [],
                ];
            }

            $weak = collect($subs)
                ->filter(fn ($s) => in_array($s['level'], ['developing', 'average'], true))
                ->sortBy(fn ($s) => [CriteriaMap::levelScore($s['level']), -count($s['issues'])])
                ->map(fn ($s) => "{$s['name']} ({$s['level_label']})")
                ->values()->all();

            $criteria[] = [
                'key' => $key,
                'code' => $definition['code'],
                'name' => $definition['name'],
                'icon' => $definition['icon'],
                'band' => (float)$g['band'],
                'summary' => $g['comment']['KL'],
                'feedback' => $g['comment'], // KL / ĐM / HC / CT
                'priorities' => $weak,
                'tips' => array_values(array_filter([
                    $g['comment']['HC'] ? ['text' => $g['comment']['HC'], 'link_label' => null, 'link_url' => null] : null,
                    $g['comment']['CT'] ? ['text' => $g['comment']['CT'], 'link_label' => null, 'link_url' => null] : null,
                ])),
                'error_count' => $no,
                'sub_criteria' => $subs,
            ];
        }

        [$focus, $focusSub] = self::priority($criteria);
        $bands = array_column($criteria, 'band');

        return [
            'submission_id' => $submission['id'] ?? null,
            'task' => $task,
            'model_version' => 'llm:' . ($model ?: config('ai_examiner.llm.model')),
            'overall_band' => MockWritingGrader::roundBand(array_sum($bands) / count($bands)),
            'focus_criterion' => $focus,
            'focus_sub_criterion' => $focusSub,
            'criteria' => $criteria,
            'samples' => [],
            'meta' => [
                'stats' => EssayStats::make($essay, (string)($submission['prompt'] ?? '')),
                'guards' => $guards,
                'usage' => $usage,
                'examples' => collect($graded)->map(fn ($g) => $g['examples'] ?? [])->all(),
            ],
        ];
    }

    /**
     * Tiêu chí ưu tiên = band thấp nhất. Hoà → TR/TA trước (giám khảo EDTIKA ưu tiên nội dung),
     * rồi tiêu chí có tổng mức tiêu chí nhỏ thấp hơn, rồi nhiều lỗi hơn.
     * Tiêu chí nhỏ ưu tiên = mức thấp nhất trong tiêu chí đó; hoà → nhiều lỗi hơn.
     * (Trên 24 bài mẫu hiện có: khớp 20/24 tiêu chí lớn; tiêu chí nhỏ khớp 22/24 khi đúng tiêu chí lớn.)
     */
    public static function priority(array $criteria): array
    {
        $sorted = collect($criteria)->sortBy(fn ($c) => [
            $c['band'],
            in_array($c['key'], ['ta', 'tr'], true) ? 0 : 1,
            collect($c['sub_criteria'])->sum(fn ($s) => CriteriaMap::levelScore($s['level'])),
            -$c['error_count'],
        ])->values();

        $focus = $sorted->first();
        $sub = collect($focus['sub_criteria'])
            ->sortBy(fn ($s) => [CriteriaMap::levelScore($s['level']), -count($s['issues'])])
            ->first();

        return [$focus['key'], $sub['key'] ?? null];
    }
}
