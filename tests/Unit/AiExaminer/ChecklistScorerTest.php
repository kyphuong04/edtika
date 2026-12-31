<?php

namespace Tests\Unit\AiExaminer;

use App\Services\AiExaminer\Llm\Checklist;
use App\Services\AiExaminer\Llm\ChecklistScorer;
use App\Services\AiExaminer\Llm\EssayStats;
use Tests\TestCase;

/** Kiểm tra phần tính điểm theo Grading Checklist (không gọi AI). */
class ChecklistScorerTest extends TestCase
{
    private function scorer(): ChecklistScorer
    {
        return app(ChecklistScorer::class);
    }

    /** Đổi kết quả dạng chữ ở tab Q ("6", "8+", "N/A"…) thành số thứ tự câu Có đầu tiên. */
    private function optionFor(int $task, string $code, string $result): int
    {
        $q = app(Checklist::class)->question($task, $code);
        foreach ($q['options'] as $i => $o) {
            if ($o['result'] === $result) {
                return $i + 1;
            }
        }

        return 0;
    }

    private function answers(int $task, array $results): array
    {
        $out = [];
        foreach ($results as $code => $result) {
            $out[$code] = ['option' => $this->optionFor($task, $code, $result), 'evidence' => 'test'];
        }

        return $out;
    }

    private function stats(int $words = 275, int $copied = 0): array
    {
        return ['words' => $words, 'copied_from_prompt' => $copied, 'words_excluding_copied' => $words - $copied, 'paragraphs' => 4, 'sentences' => 11, 'avg_sentence_length' => 25];
    }

    public function test_parse_result_labels(): void
    {
        $this->assertSame(8, Checklist::parseResult('8+')['band']);
        $this->assertTrue(Checklist::parseResult('8+')['plus']);
        $this->assertSame(3, Checklist::parseResult('≤3')['band']);
        $this->assertSame(5, Checklist::parseResult('Trần 5')['cap']);
        $this->assertSame(1, Checklist::parseResult('Trừ 1')['deduct']);
        $this->assertSame(1, Checklist::parseResult('TR = 1')['override']);
        $this->assertTrue(Checklist::parseResult('N/A')['na']);
        $this->assertNull(Checklist::parseResult('Đạt')['band']);
    }

    public function test_checklist_files_load(): void
    {
        $cl = app(Checklist::class);
        $this->assertCount(35, $cl->load(2)['questions']);
        $this->assertCount(32, $cl->load(1)['questions']);
        $this->assertSame('Opinion', $cl->result(2, 'TR0-Q1', 1)['type']);
        $this->assertSame(5, $cl->result(2, 'TR1-Q3', 2)['band']);
        $this->assertSame(8, $cl->result(2, 'TR1-Q3', 0)['band']); // "8+"
    }

    /** Kết quả Q của bài AIW_T2_03 (tab Q của checklist). */
    public function test_aiw_t2_03_from_q_tab(): void
    {
        $answers = $this->answers(2, [
            'TR0-Q1' => 'Opinion', 'TR1-Q1' => 'Đạt', 'TR1-Q3' => '8', 'TR1-Q4' => 'N/A',
            'TR2-Q1' => '6', 'TR2-Q2' => '8', 'TR3-Q1' => '5', 'TR3-Q2' => '5', 'TR3-Q3' => '0 chỗ', 'TR3-Q4' => '8', 'TR4-Q1' => '6',
            'CC1-Q1' => '6', 'CC1-Q2' => '8', 'CC2-Q1' => '7', 'CC3-Q1' => '8', 'CC3-Q2' => '6', 'CC3-Q3' => '7', 'CC4-Q1' => '6', 'CC4-Q2' => '5',
            'GRA1-Q1' => '6', 'GRA1-Q2' => 'Không', 'GRA2-Q1' => '7', 'GRA3-Q1' => '8', 'GRA3-Q2' => '6',
            'LR1-Q1' => '7', 'LR1-Q2' => '5', 'LR1-Q3' => '5', 'LR2-Q1' => '8', 'LR2-Q2' => '8', 'LR2-Q3' => 'Đạt', 'LR3-Q1' => '8', 'LR4-Q1' => '8',
        ]);
        $errors = [
            ['q_code' => 'GRA1-Q1', 'sub_code' => 'GRA1', 'severity' => 'Moderate', 'priority' => 'Ưu tiên 1', 'classification' => 'Lỗi cần sửa', 'group' => 'thiếu động từ', 'anchor' => 'help students to'],
            ['q_code' => 'GRA1-Q1', 'sub_code' => 'GRA1', 'severity' => 'Minor', 'priority' => 'Ưu tiên 3', 'classification' => 'Lỗi cần sửa', 'group' => 'động từ -ed', 'anchor' => 'knowledge acquire'],
            ['q_code' => 'LR2-Q1', 'sub_code' => 'LR2', 'severity' => 'Minor', 'priority' => 'Ưu tiên 3', 'classification' => 'Lỗi cần sửa', 'group' => 'study', 'anchor' => 'study'],
            ['q_code' => 'TR3-Q1', 'sub_code' => 'TR3', 'severity' => 'Moderate', 'priority' => 'Ưu tiên 2', 'classification' => 'Điểm cần cải thiện', 'group' => '', 'anchor' => 'in real life'],
        ];

        $s = $this->scorer()->score(2, $answers, $errors, $this->stats(275));

        $this->assertSame('Opinion', $s['task_type']);
        $this->assertSame(5.0, $s['criteria']['TR']['band']);
        $this->assertSame(5.0, $s['criteria']['CC']['band']);
        $this->assertSame(5.0, $s['criteria']['LR']['band']);
        $this->assertSame(6.0, $s['criteria']['GRA']['band']);
        $this->assertSame(5.0, $s['overall']); // 5.25 làm tròn xuống
        $this->assertSame(0, $s['questions']['TR1-Q2']['option']); // 275 từ ≥ 240
        $this->assertSame('computed', $s['questions']['TR1-Q2']['source']);
        $this->assertSame(0, $s['questions']['GRA4-Q1']['option']); // 1 VỪA → chưa ra trần
        // Mức tiêu chí nhỏ
        $this->assertSame('developing', $s['subs']['TR3']['level']); // 5
        $this->assertSame('average', $s['subs']['TR2']['level']);    // min(6, 8)
        $this->assertSame('proficient', $s['subs']['TR1']['level']); // 8 (TR1-Q2, Q4 không tính)
        $this->assertSame('competent', $s['subs']['GRA4']['level']); // chỉ lỗi nhẹ/vừa, chưa trần
        // Hoà TR/CC/LR ở 5 → 1a: TR3-Q1 câu 2 (từ 2 ý chính không giải thích) đang kìm TR
        $this->assertSame('TR', $s['priority']['criterion']);
        $this->assertStringStartsWith('1a', $s['priority']['step']);
        $this->assertSame('TR3', $s['priority']['sub']);
    }

    public function test_word_count_deduction_and_exceptions(): void
    {
        $base = ['TR0-Q1' => 'Opinion', 'TR1-Q3' => '8+', 'TR2-Q1' => '7', 'TR3-Q1' => '7', 'CC2-Q1' => '7'];

        // 229 từ (sau khi bỏ 5 từ chép đề) → TR trừ 1
        $s = $this->scorer()->score(2, $this->answers(2, $base), [], $this->stats(234, 5));
        $this->assertSame(2, $s['questions']['TR1-Q2']['option']);
        $this->assertSame(6.0, $s['criteria']['TR']['band']);
        $this->assertSame(1, $s['criteria']['TR']['deduct']);

        // Thiếu phần bắt buộc (TR1-Q3 = 5) → không trừ chồng
        $s = $this->scorer()->score(2, $this->answers(2, ['TR1-Q3' => '5'] + $base), [], $this->stats(200));
        $this->assertSame(5.0, $s['criteria']['TR']['band']);
        $this->assertSame(0, $s['criteria']['TR']['deduct']);

        // ≤ 20 từ → TR = 1
        $s = $this->scorer()->score(2, $this->answers(2, $base), [], $this->stats(18));
        $this->assertSame(1.0, $s['criteria']['TR']['band']);
    }

    public function test_caps_gap_rule_and_rounding(): void
    {
        // Trần 5 ở TR1-Q1 kìm TR dù các Q khác 8; CC 8 → chênh 3 → CC hạ còn 6
        $s = $this->scorer()->score(2, $this->answers(2, ['TR1-Q1' => 'Trần 5', 'TR1-Q3' => '8+', 'CC1-Q1' => '8+']), [], $this->stats(300));
        $this->assertSame(5.0, $s['criteria']['TR']['band']);
        $this->assertSame(6.0, $s['criteria']['CC']['band']);
        $this->assertSame(8, $s['criteria']['CC']['gap_adjusted']);
        // (5 + 6 + 8 + 8) / 4 = 6.75 → 6.5
        $this->assertSame(6.5, $s['overall']);
    }

    public function test_lexical_impact_ceiling_from_errors(): void
    {
        $err = fn ($code, $sev, $anchor) => ['q_code' => $code, 'sub_code' => substr($code, 0, 3), 'severity' => $sev, 'priority' => 'Ưu tiên 2', 'classification' => 'Lỗi cần sửa', 'group' => '', 'anchor' => $anchor];
        // 5 lỗi từ vựng / 100 từ = 5,0 → trần 5
        $errors = [$err('LR2-Q1', 'Minor', 'a'), $err('LR3-Q1', 'Minor', 'b'), $err('LR4-Q1', 'Minor', 'c'), $err('LR4-Q1', 'Minor', 'd'), $err('LR2-Q1', 'Minor', 'e')];
        $s = $this->scorer()->score(2, $this->answers(2, ['LR1-Q1' => '8+']), $errors, $this->stats(100));
        $this->assertSame(3, $s['questions']['LR4-Q2']['option']);
        $this->assertSame(5, $s['criteria']['LR']['cap']);
        $this->assertSame(5.0, $s['criteria']['LR']['band']);

        // Lỗi chung chung (LR2-Q2) không tính vào tỉ lệ
        $errors = array_map(fn ($e) => ['q_code' => 'LR2-Q2'] + $e, $errors);
        $s = $this->scorer()->score(2, $this->answers(2, ['LR1-Q1' => '8+']), $errors, $this->stats(100));
        $this->assertSame(0, $s['questions']['LR4-Q2']['option']);
    }

    public function test_grammar_repeat_upgrade(): void
    {
        // 3 lỗi mạo từ NHẸ cùng loại → tính thêm 1 VỪA; cộng 2 VỪA khác = 3 VỪA → trần 6
        $e = fn ($sev, $group) => ['q_code' => 'GRA1-Q1', 'sub_code' => 'GRA1', 'severity' => $sev, 'priority' => 'Ưu tiên 3', 'classification' => 'Lỗi cần sửa', 'group' => $group, 'anchor' => 'x'];
        $errors = [$e('Minor', 'a/an/the'), $e('Minor', 'a/an/the'), $e('Minor', 'a/an/the'), $e('Moderate', 'thiếu động từ'), $e('Moderate', 'câu ghép sai')];
        $s = $this->scorer()->score(2, [], $errors, $this->stats(300));
        $this->assertSame(3, $s['questions']['GRA4-Q1']['option']);
        $this->assertSame(6, $s['criteria']['GRA']['cap']);
    }

    public function test_tie_break_fixed_order(): void
    {
        // Mọi tiêu chí 8 (mặc định) → hoà hoàn toàn → GRA đứng đầu thứ tự cố định
        $s = $this->scorer()->score(2, [], [], $this->stats(300));
        $this->assertSame(8.0, $s['overall']);
        $this->assertSame('GRA', $s['priority']['criterion']);
        $this->assertSame('GRA1', $s['priority']['sub']);
    }

    public function test_task1_checklist(): void
    {
        $answers = $this->answers(1, ['TA0-Q1' => 'Line Graph', 'TA2-Q1' => '5', 'TA4-Q1' => '7']);
        $s = $this->scorer()->score(1, $answers, [], $this->stats(130, 0));
        $this->assertSame('Line Graph', $s['task_type']);
        // Không overview → 5; dưới 140 từ → trừ 1 → 4. CC 8 chênh 3 → CC 6 (so TA trước khi trừ: 5 → CC 6)
        $this->assertSame(4.0, $s['criteria']['TA']['band']);
        $this->assertSame(6.0, $s['criteria']['CC']['band']);
        $this->assertSame('developing', $s['subs']['TA2']['level']);
        $this->assertSame('TA', $s['priority']['criterion']);
        $this->assertSame('TA2', $s['priority']['sub']);
    }
}
