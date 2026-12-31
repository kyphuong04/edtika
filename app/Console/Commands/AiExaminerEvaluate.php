<?php

namespace App\Console\Commands;

use App\Services\AiExaminer\Llm\Checklist;
use App\Services\AiExaminer\Llm\CriteriaMap;
use App\Services\AiExaminer\Llm\CriterionGrader;
use App\Services\AiExaminer\Llm\ResultAssembler;
use App\Services\AiExaminer\Llm\TrainingSet;
use Illuminate\Console\Command;
use Throwable;

/**
 * Đo độ khớp giữa AI và giáo viên EDTIKA (leave-one-out: khi chấm bài X thì bài X bị loại khỏi bài mẫu).
 *
 *   php artisan ai-examiner:evaluate --task=2                 # 10 bài giáo viên đã chấm theo checklist (tab Bài)
 *   php artisan ai-examiner:evaluate --task=2 --set=legacy    # bộ nhập liệu cũ
 *   php artisan ai-examiner:evaluate --task=1                 # Task 1: bộ nhập liệu (chưa có bài chấm theo checklist)
 *   php artisan ai-examiner:evaluate --task=2 --ids=AIW_T2_HV1,AIW_T2_HV2 --limit=3
 *   php artisan ai-examiner:evaluate --task=2 --profile=economy            # so sánh profile (quality | balanced | economy)
 *   php artisan ai-examiner:evaluate --task=2 --model=claude-haiku-5-5     # 1 model cho mọi tiêu chí
 *
 * Chỉ chạy 4 request/bài (không chạy bước tổng hợp) để tiết kiệm.
 * Chỉ số: lệch band từng tiêu chí (MAE, % khớp, % lệch ≤ 1), overall, mức 16 tiêu chí nhỏ, tiêu chí ưu tiên.
 * Báo cáo JSON (kèm câu trả lời từng Q và bằng chứng): storage/app/ai_examiner/eval/*.json
 */
class AiExaminerEvaluate extends Command
{
    protected $signature = 'ai-examiner:evaluate {--task=2} {--set=} {--ids=} {--limit=0} {--profile= : quality | balanced | economy} {--model= : 1 model cho mọi tiêu chí (bỏ qua profile)}';

    protected $description = 'Đánh giá bộ chấm theo checklist so với điểm giáo viên EDTIKA (leave-one-out)';

    public function handle(TrainingSet $training, CriterionGrader $grader, ResultAssembler $assembler): int
    {
        if ($profile = $this->option('profile')) {
            config(['ai_examiner.llm.profile' => $profile]);
        }
        if ($model = $this->option('model')) {
            config(['ai_examiner.llm.profile' => 'custom', 'ai_examiner.llm.model' => $model]);
        }
        $task = (int)$this->option('task');
        $set = $this->option('set') ?: ($task === 2 ? 'checklist' : 'legacy');
        $items = $set === 'checklist' ? $training->checklistSet($task, true) : $training->all($task);
        if ($ids = array_filter(explode(',', (string)$this->option('ids')))) {
            $items = array_values(array_filter($items, fn ($i) => in_array($i['essay_id'], $ids, true)));
        }
        if ($limit = (int)$this->option('limit')) {
            $items = array_slice($items, 0, $limit);
        }
        if (!$items) {
            $this->warn('Không có bài nào để đánh giá.');

            return self::FAILURE;
        }

        $keys = CriteriaMap::criteriaKeys($task);
        $groups = array_map(fn ($k) => Checklist::group($k, $task), $keys);
        $keyOf = array_combine($groups, $keys);
        $rows = [];
        $report = [];
        $diffs = [];
        $agg = ['sub_total' => 0, 'sub_exact' => 0, 'sub_within1' => 0, 'focus_hit' => 0, 'focus_total' => 0, 'n' => 0, 'in' => 0, 'out' => 0, 'cost' => 0.0];
        $models = collect($keys)->mapWithKeys(fn ($k) => [$k => \App\Services\AiExaminer\Llm\LlmSettings::for($k)['model'] . ' · ' . (\App\Services\AiExaminer\Llm\LlmSettings::for($k)['effort'] ?? 'mặc định')])->all();
        $this->info('Model: ' . collect($models)->map(fn ($m, $k) => strtoupper($k) . ' = ' . $m)->implode(' | '));

        foreach ($items as $item) {
            $this->line("Chấm {$item['essay_id']}…");
            $submission = [
                'id' => 'eval_' . $item['essay_id'],
                'task' => $task,
                'task_type' => $item['task_type'] ?? null,
                'prompt' => $item['prompt'],
                'essay' => $item['essay'],
                'chart_path' => $training->chartPath($item),
            ];

            try {
                $graded = [];
                foreach ($keys as $key) {
                    $graded[$key] = $grader->grade($submission, $key, [$item['essay_id']]);
                    $agg['in'] += (int)($graded[$key]['usage']['input_tokens'] ?? 0) + (int)($graded[$key]['usage']['cache_read_input_tokens'] ?? 0) + (int)($graded[$key]['usage']['cache_creation_input_tokens'] ?? 0) + (int)($graded[$key]['usage']['prompt_tokens'] ?? 0);
                    $agg['out'] += (int)($graded[$key]['usage']['output_tokens'] ?? 0) + (int)($graded[$key]['usage']['completion_tokens'] ?? 0);
                    $agg['cost'] += (float)($graded[$key]['cost_usd'] ?? 0);
                }
                $scored = $assembler->score($submission, $graded);
            } catch (Throwable $e) {
                $this->error("  lỗi: {$e->getMessage()}");
                continue;
            }

            $agg['n']++;
            $gold = $this->gold($item, $task);
            $row = [$item['essay_id']];
            $detail = ['essay_id' => $item['essay_id'], 'criteria' => []];

            foreach ($groups as $group) {
                $ai = $scored['criteria'][$group]['band'];
                $gk = $gold['bands'][$group] ?? null;
                if ($gk !== null) {
                    $diffs[$group][] = $ai - $gk;
                }
                $row[] = sprintf('%.0f/%s', $ai, $gk === null ? '?' : number_format($gk, 0));

                $subAgree = [];
                foreach ($scored['subs'] as $code => $s) {
                    if (!str_starts_with($code, $group) || !isset($gold['subs'][$code])) {
                        continue;
                    }
                    $agg['sub_total']++;
                    $d = abs(CriteriaMap::levelScore($s['level']) - CriteriaMap::levelScore($gold['subs'][$code]));
                    $agg['sub_exact'] += $d === 0 ? 1 : 0;
                    $agg['sub_within1'] += $d <= 1 ? 1 : 0;
                    $subAgree[$code] = "{$s['level']} / {$gold['subs'][$code]}";
                }

                $detail['criteria'][$group] = [
                    'ai_band' => $ai,
                    'gold_band' => $gk,
                    'base' => $scored['criteria'][$group]['base'],
                    'cap' => $scored['criteria'][$group]['cap'],
                    'deduct' => $scored['criteria'][$group]['deduct'],
                    'sub_levels_ai_vs_gold' => $subAgree,
                    'answers' => collect($scored['questions'])->filter(fn ($q) => $q['criterion'] === $group)
                        ->map(fn ($q) => ['option' => $q['option'], 'result' => $q['label'], 'source' => $q['source'], 'evidence' => $q['evidence']])->all(),
                    'errors' => count($graded[$keyOf[$group]]['errors']),
                ];
            }

            $diffs['Overall'][] = $scored['overall'] - (float)$gold['overall'];
            $row[] = sprintf('%.1f/%.1f', $scored['overall'], $gold['overall']);

            if ($gold['priority']) {
                $agg['focus_total']++;
                $ok = $gold['priority'] === $scored['priority']['criterion'];
                $agg['focus_hit'] += $ok ? 1 : 0;
                $row[] = $ok ? '✓' : "✗ ({$scored['priority']['criterion']}≠{$gold['priority']})";
            } else {
                $row[] = '–';
            }

            $detail += ['ai_overall' => $scored['overall'], 'gold_overall' => $gold['overall'], 'priority' => $scored['priority']];
            $report[] = $detail;
            $rows[] = $row;
        }

        if (!$agg['n']) {
            return self::FAILURE;
        }

        $this->newLine();
        $this->table(array_merge(['Bài'], array_map(fn ($g) => "$g AI/GV", $groups), ['Overall AI/GV', 'Ưu tiên']), $rows);

        $summary = [];
        foreach ($diffs as $name => $list) {
            $n = count($list);
            $summary[] = [
                $name,
                number_format(array_sum(array_map('abs', $list)) / $n, 2),
                round(count(array_filter($list, fn ($d) => $d == 0)) / $n * 100) . '%',
                round(count(array_filter($list, fn ($d) => abs($d) <= 0.5)) / $n * 100) . '%',
                round(count(array_filter($list, fn ($d) => abs($d) <= 1)) / $n * 100) . '%',
                sprintf('%+.2f', array_sum($list) / $n),
            ];
        }
        $this->table(['Tiêu chí', 'MAE', 'Khớp', '≤0.5', '≤1.0', 'Lệch TB (AI−GV)'], $summary);
        $this->info(sprintf(
            'Chi phí ước tính 4 tiêu chí: $%s tổng, $%s / bài (chưa gồm bước tổng hợp, thường thêm 20–40%%)',
            number_format($agg['cost'], 4), number_format($agg['cost'] / max(1, $agg['n']), 4)
        ));
        $this->info(sprintf(
            'Mức tiêu chí nhỏ: khớp %d%%, lệch ≤ 1 mức %d%% (%d ô) | Tiêu chí ưu tiên khớp %d/%d | Token: %s vào, %s ra (%d bài)',
            round($agg['sub_exact'] / max(1, $agg['sub_total']) * 100),
            round($agg['sub_within1'] / max(1, $agg['sub_total']) * 100),
            $agg['sub_total'], $agg['focus_hit'], $agg['focus_total'],
            number_format($agg['in']), number_format($agg['out']), $agg['n']
        ));

        $dir = storage_path('app/ai_examiner/eval');
        @mkdir($dir, 0775, true);
        $tag = $this->option('model') ?: (config('ai_examiner.llm.profile') ?: 'default');
        $file = "$dir/task{$task}_{$set}_{$tag}_" . date('Ymd_His') . '.json';
        file_put_contents($file, json_encode(['models' => $models, 'profile' => config('ai_examiner.llm.profile'), 'set' => $set, 'cost_usd' => round($agg['cost'], 4), 'summary' => $summary, 'items' => $report], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->info("Báo cáo chi tiết: $file");

        return self::SUCCESS;
    }

    /** Điểm giáo viên của một bài, quy về nhóm checklist (TR/TA, CC, LR, GRA). */
    private function gold(array $item, int $task): array
    {
        if (isset($item['bands'])) { // bộ checklist (tab Bài)
            return ['bands' => $item['bands'], 'subs' => $item['sub_levels'], 'overall' => $item['overall_band'], 'priority' => $item['priority'] ?: null];
        }

        // Bộ nhập liệu cũ: TR_TA → TR/TA; TR_TA1 → TR1/TA1
        $content = $task === 1 ? 'TA' : 'TR';
        $bands = [];
        $subs = [];
        foreach ($item['criteria'] as $legacy => $c) {
            $group = $legacy === 'TR_TA' ? $content : $legacy;
            $bands[$group] = $c['band'];
            foreach ($c['sub_levels'] as $code => $level) {
                $subs[str_replace('TR_TA', $content, $code)] = $level;
            }
        }
        $priority = $item['priority_criterion'] === 'TR_TA' ? $content : $item['priority_criterion'];

        return ['bands' => $bands, 'subs' => $subs, 'overall' => $item['overall_band'], 'priority' => $priority];
    }
}
