<?php

namespace App\Services\AiExaminer\Llm;

/**
 * Tính điểm theo Grading Checklist — hoàn toàn bằng code, không dùng AI.
 * AI chỉ trả lời Q (câu Có đầu tiên) và liệt kê lỗi; mọi phép tính dưới đây theo tab Tổng điểm và Logic Chart:
 *
 *  1. Band của Q = kết quả câu Có đầu tiên ("8+" = 8; "≤3" = 3).
 *  2. Band tiêu chí nhỏ = band thấp nhất các Q của nó (gồm cả trần của Q trong tiêu chí nhỏ đó) → mức
 *     8 Proficient · 7 Competent · 6 Average · ≤5 Developing.
 *  3. Band tiêu chí lớn = band thấp nhất các Q → áp trần (nhiều trần lấy mức thấp nhất).
 *     Q chỉ đặt trần mà không ra trần, N/A, và Q điều chỉnh (TR1-Q2, TR1-Q4) không vào tổng.
 *  4. TR (chưa trừ) và CC chênh ≥ 2 → hạ tiêu chí cao hơn còn hơn tiêu chí thấp đúng 1 band.
 *  5. Trừ TR tối đa 1 (gộp TR1-Q2 số từ và TR1-Q4 cân đối); không trừ khi TR1-Q1 ra trần, TR1-Q3 = 4/5, TR2-Q1 ≤ 3.
 *  6. Overall = trung bình 4 tiêu chí, làm tròn XUỐNG tới .0/.5. Band 9 do giáo viên quyết → tối đa 8.
 *  7. Tiêu chí ưu tiên (Logic Chart): band thấp nhất → hoà: 1a trần dễ gỡ nhất → 1b trung bình 4 tiêu chí nhỏ
 *     cao hơn → 1c ít chỗ cần sửa hơn → 1d có lỗi ưu tiên cao hơn → 1e GRA → CC → LR → TR.
 *     Tiêu chí nhỏ "Cải thiện trước": mức thấp nhất → lỗi ưu tiên cao hơn → mã nhỏ trước.
 *
 * Ba Q đếm được từ dữ liệu thì code tự tính, ghi đè câu trả lời của AI:
 *  - TR1-Q2 / TA1-Q2 (số từ, từ EssayStats)
 *  - LR4-Q2 và GRA4-Q1 (mức ảnh hưởng của lỗi, từ danh sách lỗi + quy tắc nâng mức khi lặp ≥ 3 lần)
 */
class ChecklistScorer
{
    private const PRIORITY_RANK = ['Ưu tiên 1' => 1, 'Ưu tiên 2' => 2, 'Ưu tiên 3' => 3, 'Tùy chọn' => 4];

    public function __construct(private Checklist $checklist)
    {
    }

    /**
     * @param array $answers code => ['option' => int, 'evidence' => string]
     * @param array $errors  danh sách lỗi đã chuẩn hoá (q_code, sub_code, severity, priority, classification, group, anchor)
     * @param array $stats   EssayStats::make()
     */
    public function score(int $task, array $answers, array $errors, array $stats): array
    {
        $cl = $this->checklist->load($task);
        $answers = $this->computeDeterministic($task, $cl, $answers, $errors, $stats);

        // 1. Kết quả từng Q
        $questions = [];
        foreach ($cl['questions'] as $q) {
            $a = $answers[$q['code']] ?? ['option' => 0, 'evidence' => '', 'missing' => true];
            $res = $this->checklist->result($task, $q['code'], (int)$a['option']);
            $questions[$q['code']] = $res + [
                'code' => $q['code'],
                'criterion' => $q['criterion'],
                'sub' => $q['sub'],
                'option' => (int)$a['option'],
                'evidence' => (string)($a['evidence'] ?? ''),
                'source' => $a['source'] ?? 'ai',
                'ai_option' => $a['ai_option'] ?? null,
                'missing' => !empty($a['missing']),
            ];
        }

        // Quy tắc chéo (vd CC1-Q2 câu 1 → TR3-Q1 band 4)
        foreach ($cl['cross_rules'] ?? [] as $rule) {
            [$ifCode, $ifOption] = $rule['if'];
            [$thenCode, $thenBand] = $rule['then'];
            if (($questions[$ifCode]['option'] ?? null) === $ifOption && isset($questions[$thenCode])) {
                $current = $questions[$thenCode]['band'];
                if ($current === null || $current > $thenBand) {
                    $questions[$thenCode]['band'] = $thenBand;
                    $questions[$thenCode]['cross_rule'] = "$ifCode câu $ifOption";
                }
            }
        }

        $taskType = null;
        foreach ($questions as $r) {
            if ($r['type'] !== null) {
                $taskType = $r['type'];
            }
        }

        // 2. Tiêu chí nhỏ
        $subs = [];
        foreach ($cl['criteria'] as $group => $subCodes) {
            foreach ($subCodes as $sub) {
                $values = [];
                foreach ($questions as $r) {
                    if ($r['sub'] !== $sub || in_array($r['code'], $cl['adjust_questions'], true)) {
                        continue;
                    }
                    if ($r['band'] !== null) {
                        $values[] = $r['band'];
                    }
                    if ($r['cap'] !== null) {
                        $values[] = $r['cap'];
                    }
                }
                if (!$values && str_starts_with($sub, 'GRA4')) {
                    // GRA4 chỉ có trần: không lỗi đáng kể = Proficient, chỉ lỗi nhẹ = Competent
                    $hasGrammarErrors = (bool)array_filter($errors, fn ($e) => str_starts_with($e['sub_code'], 'GRA'));
                    $values[] = $hasGrammarErrors ? 7 : 8;
                }
                $band = $values ? min($values) : $cl['max_band'];
                $subs[$sub] = ['band' => $band, 'level' => Checklist::level($band, $cl['level_map'])];
            }
        }

        // 3. Tiêu chí lớn: band thấp nhất → trần
        $criteria = [];
        foreach ($cl['criteria'] as $group => $subCodes) {
            $bands = [];
            $caps = [];
            foreach ($questions as $r) {
                if ($r['criterion'] !== $group || in_array($r['code'], $cl['adjust_questions'], true)) {
                    continue;
                }
                if ($r['band'] !== null) {
                    $bands[$r['code']] = $r['band'];
                }
                if ($r['cap'] !== null) {
                    $caps[$r['code']] = $r['cap'];
                }
            }
            $base = $bands ? min($bands) : $cl['max_band'];
            $cap = $caps ? min($caps) : null;
            $band = min($base, $cap ?? 9, $cl['max_band']);
            $criteria[$group] = [
                'base' => $base,
                'cap' => $cap,
                'caps' => $caps,
                'band_before_adjust' => $band,
                'gap_adjusted' => null,
                'deduct' => 0,
                'band' => $band,
                'remaining' => count(array_filter($questions, fn ($r) => $r['criterion'] === $group && $r['missing'])),
            ];
        }

        // 4. TR/TA và CC không chênh quá 1 band (so TR trước khi trừ)
        $content = isset($criteria['TR']) ? 'TR' : 'TA';
        if (isset($criteria[$content], $criteria['CC'])) {
            $t = $criteria[$content]['band'];
            $c = $criteria['CC']['band'];
            if (abs($t - $c) >= 2) {
                $high = $t > $c ? $content : 'CC';
                $criteria[$high]['gap_adjusted'] = $criteria[$high]['band'];
                $criteria[$high]['band'] = min($t, $c) + 1;
            }
        }

        // 5. Trừ TR/TA (tối đa 1) và TR = 1
        $deduct = 0;
        $override = null;
        foreach ($cl['adjust_questions'] as $code) {
            if (isset($questions[$code])) {
                $deduct += $questions[$code]['deduct'];
                $override = $questions[$code]['override'] ?? $override;
            }
        }
        $deduct = min(1, $deduct);
        foreach ($cl['no_deduct_when'] ?? [] as [$code, $condition]) {
            $r = $questions[$code] ?? null;
            if (!$r) {
                continue;
            }
            if (($condition === 'cap' && $r['cap'] !== null) || (is_array($condition) && in_array($r['band'], $condition, true))) {
                $deduct = 0;
            }
        }
        if ($deduct) {
            $criteria[$content]['deduct'] = $deduct;
            $criteria[$content]['band'] = max(1, $criteria[$content]['band'] - $deduct);
        }
        if ($override !== null) {
            $criteria[$content]['band'] = $override;
            $criteria[$content]['override'] = $override;
        }

        foreach ($criteria as &$c) {
            $c['band'] = (float)$c['band'];
        }
        unset($c);

        // 6. Overall: làm tròn xuống .0/.5
        $avg = array_sum(array_column($criteria, 'band')) / count($criteria);
        $overall = floor($avg * 2) / 2;

        // 7. Tiêu chí ưu tiên
        $priority = $this->priority($cl, $criteria, $subs, $questions, $errors);

        return [
            'task_type' => $taskType,
            'questions' => $questions,
            'subs' => $subs,
            'criteria' => $criteria,
            'overall' => $overall,
            'priority' => $priority,
        ];
    }

    /** Ghi đè các Q đếm được bằng code. */
    private function computeDeterministic(int $task, array $cl, array $answers, array $errors, array $stats): array
    {
        $set = function (string $code, int $option, string $evidence) use (&$answers) {
            $ai = $answers[$code]['option'] ?? null;
            $answers[$code] = ['option' => $option, 'evidence' => $evidence, 'source' => 'computed', 'ai_option' => $ai];
        };

        // Số từ
        $wordQ = $task === 1 ? 'TA1-Q2' : 'TR1-Q2';
        if (isset($cl['by_code'][$wordQ])) {
            $w = (int)$stats['words'];
            $eff = (int)$stats['words_excluding_copied'];
            $option = $w <= 20 ? 1 : ($eff < $cl['word_threshold'] ? 2 : 0);
            $set($wordQ, $option, "Bài có $w từ; bỏ {$stats['copied_from_prompt']} từ chép đề còn $eff từ (mốc {$cl['word_threshold']}).");
        }

        // LR4-Q2: lỗi của LR2-Q1, LR3-Q1, LR4-Q1; cùng một từ/cụm sai lặp lại tính 1
        if (isset($cl['by_code']['LR4-Q2'])) {
            $lex = array_values(array_filter($errors, fn ($e) => in_array($e['q_code'] ?? '', ['LR2-Q1', 'LR3-Q1', 'LR4-Q1'], true)));
            [$minor, $moderate, $severe, $total] = $this->impact($lex, true);
            $rate = $total ? round($total * 100 / max(1, (int)$stats['words_excluding_copied']), 1) : 0.0;
            $useRate = $total >= 4;
            $option = match (true) {
                $useRate && $rate >= 6.0 => 1,
                $severe >= 4 => 2,
                $moderate >= 5 || ($severe >= 2 && $severe <= 3) || ($useRate && $rate >= 4.0) => 3,
                ($moderate >= 3 && $moderate <= 4) || $severe === 1 || ($useRate && $rate >= 2.5) => 4,
                default => 0,
            };
            $set('LR4-Q2', $option, sprintf('Tổng lỗi từ vựng (LR2-Q1 + LR3-Q1 + LR4-Q1) = %d; %d × 100 / %d = %s%s. Sau quy tắc lặp: NHẸ %d, VỪA %d, NẶNG %d.',
                $total, $total, (int)$stats['words_excluding_copied'], number_format($rate, 1, ',', ''), $useRate ? '' : ' (dưới 4 lỗi, không xét tỉ lệ)', $minor, $moderate, $severe));
        }

        // GRA4-Q1: mọi lỗi ngữ pháp; nhóm theo loại lỗi
        if (isset($cl['by_code']['GRA4-Q1'])) {
            $gra = array_values(array_filter($errors, fn ($e) => str_starts_with($e['sub_code'] ?? '', 'GRA')));
            [$minor, $moderate, $severe] = $this->impact($gra, false);
            $option = match (true) {
                $severe >= 4 => 1,
                $moderate >= 6 || ($severe >= 2 && $severe <= 3) => 2,
                ($moderate >= 3 && $moderate <= 5) || $severe === 1 => 3,
                default => 0,
            };
            $set('GRA4-Q1', $option, sprintf('%d lỗi ngữ pháp. Sau quy tắc lặp: NHẸ %d, VỪA %d, NẶNG %d.', count($gra), $minor, $moderate, $severe));
        }

        return $answers;
    }

    /**
     * Đếm mức lỗi có áp quy tắc nâng mức: trong một nhóm lặp từ 3 lần, NHẸ → thêm 1 VỪA; VỪA gốc → thêm 1 NẶNG.
     * $dedupe = true (LR): cùng một từ/cụm sai lặp lại chỉ tính 1 lỗi.
     * @return array{0:int,1:int,2:int,3:int} [minor, moderate, severe, total]
     */
    private function impact(array $errors, bool $dedupe): array
    {
        $groups = [];
        foreach ($errors as $e) {
            $key = mb_strtolower(trim($e['group'] ?? '') ?: trim($e['anchor'] ?? ''));
            $groups[$key][] = $e['severity'] ?? 'Minor';
        }

        $count = ['Minor' => 0, 'Moderate' => 0, 'Severe' => 0];
        $total = 0;
        foreach ($groups as $severities) {
            $occurrences = count($severities);
            if ($dedupe) {
                // một lỗi, lấy mức cao nhất trong các lần xuất hiện
                $worst = in_array('Severe', $severities, true) ? 'Severe' : (in_array('Moderate', $severities, true) ? 'Moderate' : 'Minor');
                $count[$worst]++;
                $total++;
            } else {
                foreach ($severities as $s) {
                    $count[$s] = ($count[$s] ?? 0) + 1;
                    $total++;
                }
            }
            if ($occurrences >= 3) {
                $minorN = count(array_filter($severities, fn ($s) => $s === 'Minor'));
                $moderateN = count(array_filter($severities, fn ($s) => $s === 'Moderate'));
                if ($dedupe ? $minorN === $occurrences : $minorN >= 3) {
                    $count['Moderate']++;
                }
                if ($dedupe ? $moderateN === $occurrences : $moderateN >= 3) {
                    $count['Severe']++;
                }
            }
        }

        return [$count['Minor'], $count['Moderate'], $count['Severe'], $total];
    }

    private function priority(array $cl, array $criteria, array $subs, array $questions, array $errors): array
    {
        $bands = array_map(fn ($c) => $c['band'], $criteria);
        $min = min($bands);
        $tied = array_keys(array_filter($bands, fn ($b) => $b == $min));
        $step = 'band thấp nhất';
        $capLabel = null;

        $errorsOf = fn (string $group) => array_filter($errors, fn ($e) => in_array($e['sub_code'], $cl['criteria'][$group], true));
        $bestRank = function (array $list) {
            $ranks = array_map(fn ($e) => self::PRIORITY_RANK[$e['priority'] ?? ''] ?? 5, $list);

            return $ranks ? min($ranks) : 5;
        };
        $pickUnique = function (array $tied, callable $score, bool $higherWins) {
            $scores = [];
            foreach ($tied as $g) {
                $scores[$g] = $score($g);
            }
            $best = $higherWins ? max($scores) : min($scores);
            $winners = array_keys(array_filter($scores, fn ($s) => $s == $best));

            return $winners;
        };

        if (count($tied) > 1) {
            // 1a: trần đang kìm thật sự, chọn trần dễ gỡ nhất
            $fired = [];
            foreach ($tied as $g) {
                foreach ($cl['cap_priority'] as $row) {
                    foreach ($row['triggers'] as [$code, $options]) {
                        $r = $questions[$code] ?? null;
                        if (!$r || $r['criterion'] !== $g || !in_array($r['option'], $options, true)) {
                            continue;
                        }
                        $holding = $r['cap'] !== null
                            ? $criteria[$g]['base'] > $r['cap'] && $criteria[$g]['band_before_adjust'] == $r['cap']
                            : $r['band'] !== null && $r['band'] == $criteria[$g]['band_before_adjust'];
                        if ($holding) {
                            $fired[$g] = min($fired[$g] ?? 99, $row['order']);
                            $capLabel ??= [];
                            $capLabel[$g] = $row['label'];
                        }
                    }
                }
            }
            if ($fired) {
                $best = min($fired);
                $winners = array_keys(array_filter($fired, fn ($o) => $o === $best));
                if (count($winners) === 1) {
                    $tied = $winners;
                    $step = '1a trần dễ gỡ nhất: ' . $capLabel[$winners[0]];
                }
            }
        }

        if (count($tied) > 1) {
            // 1b: trung bình band 4 tiêu chí nhỏ cao nhất (gần band kế tiếp nhất)
            $w = $pickUnique($tied, fn ($g) => array_sum(array_map(fn ($s) => $subs[$s]['band'], $cl['criteria'][$g])) / 4, true);
            if (count($w) === 1) {
                $tied = $w;
                $step = '1b trung bình tiêu chí nhỏ cao hơn';
            } else {
                $tied = $w;
            }
        }

        if (count($tied) > 1) {
            // 1c: ít chỗ cần sửa hơn (không tính gợi ý nâng cấp)
            $w = $pickUnique($tied, fn ($g) => count(array_filter($errorsOf($g), fn ($e) => ($e['classification'] ?? '') !== 'Gợi ý nâng cấp')), false);
            if (count($w) === 1) {
                $tied = $w;
                $step = '1c ít chỗ cần sửa hơn';
            } else {
                $tied = $w;
            }
        }

        if (count($tied) > 1) {
            // 1d: có lỗi ưu tiên cao hơn
            $w = $pickUnique($tied, fn ($g) => $bestRank($errorsOf($g)), false);
            if (count($w) === 1) {
                $tied = $w;
                $step = '1d có lỗi ưu tiên cao hơn';
            } else {
                $tied = $w;
            }
        }

        if (count($tied) > 1) {
            foreach ($cl['tie_order'] as $g) {
                if (in_array($g, $tied, true)) {
                    $tied = [$g];
                    $step = '1e thứ tự cố định ' . implode(' → ', $cl['tie_order']);
                    break;
                }
            }
        }

        $x = $tied[0];

        // Bước 2: tiêu chí nhỏ "Cải thiện trước"
        $candidates = $cl['criteria'][$x];
        usort($candidates, function ($a, $b) use ($subs, $errors, $bestRank) {
            $la = CriteriaMap::levelScore($subs[$a]['level']);
            $lb = CriteriaMap::levelScore($subs[$b]['level']);
            if ($la !== $lb) {
                return $la <=> $lb;
            }
            $ra = $bestRank(array_filter($errors, fn ($e) => $e['sub_code'] === $a));
            $rb = $bestRank(array_filter($errors, fn ($e) => $e['sub_code'] === $b));
            if ($ra !== $rb) {
                return $ra <=> $rb;
            }

            return (int)substr($a, -1) <=> (int)substr($b, -1);
        });

        return ['criterion' => $x, 'sub' => $candidates[0], 'step' => $step];
    }
}
