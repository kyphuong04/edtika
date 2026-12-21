<?php

namespace App\Console\Commands;

use App\Services\AiExaminer\Llm\CriteriaMap;
use App\Services\AiExaminer\Llm\CriterionGrader;
use App\Services\AiExaminer\Llm\ResultAssembler;
use App\Services\AiExaminer\Llm\TrainingSet;
use Illuminate\Console\Command;
use Throwable;

/**
 * Đo độ khớp giữa AI và giám khảo EDTIKA trên chính bộ bài đã chấm (leave-one-out:
 * khi chấm bài X thì bài X bị loại khỏi danh sách bài mẫu).
 *
 *   php artisan ai-examiner:evaluate --task=2
 *   php artisan ai-examiner:evaluate --task=1 --ids=T1-HV1,T1-HV2
 *   php artisan ai-examiner:evaluate --split=test        # chỉ các bài EDTIKA đánh dấu split=test
 *
 * Chỉ số: lệch band từng tiêu chí (MAE, % khớp đúng, % lệch ≤ 0.5), overall, mức tiêu chí nhỏ,
 * độ phủ lỗi (lỗi của giám khảo có được AI bắt — trùng vị trí), tiêu chí ưu tiên.
 * Báo cáo JSON chi tiết: storage/app/ai_examiner/eval/*.json (gửi EDTIKA đối chiếu).
 */
class AiExaminerEvaluate extends Command
{
    protected $signature = 'ai-examiner:evaluate {--task=2} {--ids=} {--split=} {--limit=0}';

    protected $description = 'Đánh giá bộ chấm LLM so với điểm giám khảo EDTIKA (leave-one-out)';

    public function handle(TrainingSet $training, CriterionGrader $grader, ResultAssembler $assembler): int
    {
        $task = (int)$this->option('task');
        $items = $training->all($task);
        if ($ids = array_filter(explode(',', (string)$this->option('ids')))) {
            $items = array_values(array_filter($items, fn ($i) => in_array($i['essay_id'], $ids, true)));
        }
        if ($split = $this->option('split')) {
            $items = array_values(array_filter($items, fn ($i) => ($i['split'] ?? null) === $split));
        }
        if ($limit = (int)$this->option('limit')) {
            $items = array_slice($items, 0, $limit);
        }

        $keys = CriteriaMap::criteriaKeys($task);
        $rows = [];
        $report = [];
        $agg = ['diff' => [], 'sub_total' => 0, 'sub_exact' => 0, 'err_gold' => 0, 'err_hit' => 0, 'err_ai' => 0, 'focus_hit' => 0, 'n' => 0];

        foreach ($items as $item) {
            $this->line("Chấm {$item['essay_id']}…");
            $submission = [
                'id' => 'eval_' . $item['essay_id'],
                'task' => $task,
                'task_type' => $item['task_type'],
                'prompt' => $item['prompt'],
                'essay' => $item['essay'],
                'chart_path' => $training->chartPath($item),
            ];

            try {
                $graded = [];
                foreach ($keys as $key) {
                    $graded[$key] = $grader->grade($submission, $key, [$item['essay_id']]);
                }
                $result = $assembler->assemble($submission, $graded);
            } catch (Throwable $e) {
                $this->error("  lỗi: {$e->getMessage()}");
                continue;
            }

            $agg['n']++;
            $row = [$item['essay_id']];
            $detail = ['essay_id' => $item['essay_id'], 'criteria' => []];

            foreach ($result['criteria'] as $c) {
                $group = CriteriaMap::datasetGroup($c['key']);
                $gold = $item['criteria'][$group];
                $diff = $c['band'] - $gold['band'];
                $agg['diff'][$c['code']][] = $diff;
                $row[] = sprintf('%.1f/%.1f', $c['band'], $gold['band']);

                $subAgree = 0;
                foreach ($c['sub_criteria'] as $i => $s) {
                    $goldLevel = $gold['sub_levels'][$group . ($i + 1)] ?? null;
                    $agg['sub_total']++;
                    if ($goldLevel === $s['level']) {
                        $agg['sub_exact']++;
                        $subAgree++;
                    }
                }

                // Lỗi: giám khảo có, AI có bắt trùng vị trí không
                $prefix = CriteriaMap::subPrefix($c['key'], $task);
                $aiSpans = collect($c['sub_criteria'])->flatMap(fn ($s) => $s['issues'])
                    ->filter(fn ($x) => $x['start'] !== null)->map(fn ($x) => [$x['start'], $x['end']])->all();
                $goldErrors = array_values(array_filter($item['errors'], fn ($e) => preg_match('/^' . $prefix . '\d$/', $e['sub_code'])));
                $hit = 0;
                foreach ($goldErrors as $e) {
                    $pos = mb_strpos($item['essay'], $e['anchor']);
                    if ($pos === false) {
                        continue;
                    }
                    $end = $pos + mb_strlen($e['anchor']);
                    foreach ($aiSpans as [$s, $t]) {
                        if ($s < $end && $t > $pos) {
                            $hit++;
                            break;
                        }
                    }
                }
                $agg['err_gold'] += count($goldErrors);
                $agg['err_hit'] += $hit;
                $agg['err_ai'] += $c['error_count'];

                $detail['criteria'][$c['code']] = [
                    'ai_band' => $c['band'], 'gold_band' => $gold['band'],
                    'sub_levels_agree' => "$subAgree/4",
                    'errors_ai' => $c['error_count'], 'errors_gold' => count($goldErrors), 'errors_matched' => $hit,
                    'ai_feedback' => $c['feedback'],
                    'gold_feedback' => $gold['comment'],
                ];
            }

            $goldOverall = (float)$item['overall_band'];
            $agg['diff']['Overall'][] = $result['overall_band'] - $goldOverall;
            $row[] = sprintf('%.1f/%.1f', $result['overall_band'], $goldOverall);

            $goldFocus = strtolower(str_replace('TR_TA', $task === 1 ? 'ta' : 'tr', (string)$item['priority_criterion']));
            $focusOk = $goldFocus === $result['focus_criterion'];
            $agg['focus_hit'] += $focusOk ? 1 : 0;
            $row[] = $focusOk ? '✓' : "✗ ({$result['focus_criterion']}≠$goldFocus)";

            $detail += ['ai_overall' => $result['overall_band'], 'gold_overall' => $goldOverall, 'guards' => $result['meta']['guards'], 'usage' => $result['meta']['usage']];
            $report[] = $detail;
            $rows[] = $row;
        }

        if (!$agg['n']) {
            $this->warn('Không có bài nào được chấm.');

            return self::FAILURE;
        }

        $codes = array_map(fn ($k) => config("ai_examiner.writing.criteria.$task.$k.code"), $keys);
        $this->newLine();
        $this->table(array_merge(['Bài'], array_map(fn ($c) => "$c AI/GK", $codes), ['Overall AI/GK', 'Ưu tiên']), $rows);

        $summary = [];
        foreach ($agg['diff'] as $code => $diffs) {
            $n = count($diffs);
            $summary[] = [
                $code,
                number_format(array_sum(array_map('abs', $diffs)) / $n, 2),
                round(count(array_filter($diffs, fn ($d) => $d == 0)) / $n * 100) . '%',
                round(count(array_filter($diffs, fn ($d) => abs($d) <= 0.5)) / $n * 100) . '%',
                round(count(array_filter($diffs, fn ($d) => abs($d) <= 1)) / $n * 100) . '%',
                sprintf('%+.2f', array_sum($diffs) / $n),
            ];
        }
        $this->table(['Tiêu chí', 'MAE', 'Khớp', '≤0.5', '≤1.0', 'Lệch TB (AI−GK)'], $summary);

        $this->info(sprintf(
            'Mức tiêu chí nhỏ khớp: %d%% | Lỗi của GK được AI bắt: %d%% (%d/%d) | AI báo %d lỗi | Tiêu chí ưu tiên khớp: %d/%d',
            round($agg['sub_exact'] / max(1, $agg['sub_total']) * 100),
            round($agg['err_hit'] / max(1, $agg['err_gold']) * 100), $agg['err_hit'], $agg['err_gold'], $agg['err_ai'],
            $agg['focus_hit'], $agg['n']
        ));

        $dir = storage_path('app/ai_examiner/eval');
        @mkdir($dir, 0775, true);
        $file = "$dir/task{$task}_" . date('Ymd_His') . '.json';
        file_put_contents($file, json_encode(['model' => config('ai_examiner.llm.model'), 'summary' => $summary, 'items' => $report], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->info("Báo cáo chi tiết: $file");

        return self::SUCCESS;
    }
}
