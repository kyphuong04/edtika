<?php

namespace App\Services\AiExaminer\Llm;

/**
 * Dựng prompt chấm MỘT tiêu chí lớn theo Grading Checklist.
 *
 * AI không cho band. AI trả lời từng Q (số thứ tự câu Có đầu tiên + bằng chứng), liệt kê lỗi theo
 * các trường của tab Lỗi, và viết nhận xét. Band, trần, trừ điểm, overall, tiêu chí ưu tiên do
 * ChecklistScorer tính.
 *
 * Thứ tự (tối ưu prompt caching):
 *   system  : vai trò + hướng dẫn chung (guide.md)                       — giống nhau mọi request
 *   user[0] : các Q của tiêu chí (+ ví dụ mức lỗi với LR/GRA)              — giống nhau theo tiêu chí
 *   user[1] : bài mẫu đã chấm (văn phong nhận xét)
 *   user[2] : bài cần chấm + số liệu đếm sẵn
 */
class PromptBuilder
{
    public function __construct(private Checklist $checklist, private TrainingSet $training, private ?string $path = null)
    {
        $this->path = $path ?: config('ai_examiner.llm.checklist_path');
    }

    public function system(): string
    {
        return <<<TXT
Bạn là giám khảo IELTS Writing của EDTIKA. Bạn chấm theo Grading Checklist của EDTIKA, mỗi lần MỘT tiêu chí lớn.

Việc của bạn:
1. Trả lời MỌI Q của tiêu chí: xét các câu từ trên xuống, dừng ở câu Có đầu tiên, trả về số thứ tự câu đó ("option"); mọi câu đều Không thì option = 0. Ghi bằng chứng (trích nguyên văn, vị trí, phép đếm).
2. Liệt kê MỌI lỗi thuộc tiêu chí này theo thứ tự xuất hiện trong bài, mỗi lỗi gắn với đúng một Q.
3. Viết nhận xét cho học viên theo quy tắc ở mục E.

Bạn KHÔNG tính band. Hệ thống tự tính band từ câu trả lời Q: band tiêu chí nhỏ = band thấp nhất các Q của nó;
mức: 8 hoặc 8+ = Proficient, 7 = Competent, 6 = Average, ≤5 = Developing. Viết nhận xét khớp với mức suy ra từ câu trả lời của bạn.

{$this->file('guide.md')}
TXT;
    }

    /** Phần mô tả các Q của tiêu chí (+ ví dụ mức lỗi đã duyệt cho LR/GRA). */
    public function criterionPart(int $task, string $group): string
    {
        $cl = $this->checklist->load($task);
        $lines = ["# TIÊU CHÍ ĐANG CHẤM: $group (Task $task)", ''];
        if ($task === 1 && !empty($cl['status'])) {
            $lines[] = "Ghi chú: {$cl['status']}.";
            $lines[] = '';
        }

        $subNames = [];
        foreach (CriteriaMap::subs(self::uiKey($group), $task) as $code => $sub) {
            $subNames[$code] = $sub['name'];
        }

        $currentSub = null;
        foreach ($this->checklist->questions($task, $group) as $q) {
            if ($q['sub'] !== $currentSub) {
                $currentSub = $q['sub'];
                $lines[] = isset($subNames[$currentSub]) ? "## {$currentSub} · {$subNames[$currentSub]}" : "## {$currentSub} · Xác định dạng đề";
            }
            $lines[] = "### {$q['code']}" . ($q['key'] ? ' ★ Q TRỌNG ĐIỂM' : '') . " — {$q['question']}";
            foreach ($q['options'] as $i => $o) {
                $lines[] = '  ' . ($i + 1) . ". {$o['text']} → {$o['result']}";
            }
            $lines[] = "  0. {$q['default_text']} → {$q['default']}";
            if ($q['note']) {
                $lines[] = '  Cách đếm / lưu ý: ' . str_replace("\n", "\n  ", trim($q['note']));
            }
            if ($q['improve']) {
                $lines[] = '  Gợi ý cải thiện chuẩn của Q: ' . $q['improve'];
            }
            $lines[] = '';
        }

        $computed = array_values(array_filter(
            [$task === 1 ? 'TA1-Q2' : 'TR1-Q2', 'LR4-Q2', 'GRA4-Q1'],
            fn ($c) => ($this->checklist->question($task, $c)['criterion'] ?? null) === $group
        ));
        if ($computed) {
            $lines[] = 'Lưu ý: ' . implode(', ', $computed) . ' được hệ thống tự tính lại từ số từ và danh sách lỗi của bạn. Vẫn trả lời bình thường, nhưng phải xếp mức (Minor/Moderate/Severe) và nhãn group cho từng lỗi thật chính xác.';
            $lines[] = '';
        }

        if (in_array($group, ['LR', 'GRA'], true)) {
            $lines[] = $this->severityExamples($group);
        }

        return implode("\n", $lines);
    }

    /** Bài mẫu đã chấm (Task 2: tab Bài của checklist; Task 1: bộ nhập liệu cũ). */
    public function exampleText(array $item, string $group, int $task, int $no): string
    {
        $head = "<bai_mau so=\"$no\">\nDạng đề: {$item['task_type']}\nĐỀ BÀI:\n{$item['prompt']}\n\nBÀI LÀM:\n" . EssayStats::normalize($item['essay']) . "\n\n";

        if (isset($item['output'])) {
            // Bài chấm theo checklist (giáo viên đã duyệt)
            $o = $item['output'][$group] ?? null;
            if (!$o) {
                return '';
            }

            return $head . "KẾT QUẢ CHẤM {$group} (band {$item['bands'][$group]}):\n"
                . "Tóm tắt: {$o['summary']}\n"
                . "Tổng quan:\n{$o['overview']}\n"
                . "Ưu tiên cải thiện:\n{$o['improvements']}\n"
                . "Tiêu chí nhỏ:\n{$o['subs']}\n</bai_mau>";
        }

        // Bộ nhập liệu cũ (Task 1): chỉ tham khảo văn phong nhận xét và cách ghi lỗi
        $c = $item['criteria'][$group === 'TA' ? 'TR_TA' : $group] ?? null;
        if (!$c) {
            return '';
        }
        $errors = [];
        foreach ($item['errors'] as $e) {
            if (preg_match('/^' . $group . '\d$/', $e['sub_code'])) {
                $errors[] = "{$e['sub_code']} | {$e['severity']} | {$e['anchor']} => {$e['correction']} | {$e['explanation']}";
            }
        }
        $subs = collect($c['sub_comments'])->map(fn ($t, $code) => "$code: $t")->implode("\n");

        return $head . "NHẬN XÉT THAM KHẢO ({$group}, chấm trước khi có checklist — chỉ tham khảo văn phong và cách ghi lỗi, không dùng để đặt mức):\n"
            . collect($c['comment'])->map(fn ($t, $k) => "$k: $t")->implode("\n") . "\n"
            . "Tiêu chí nhỏ:\n$subs\nLỗi:\n" . (implode("\n", $errors) ?: '(không có)') . "\n</bai_mau>";
    }

    public function submissionText(array $submission, string $group, int $task, array $stats, ?string $taskType): string
    {
        $codes = implode(', ', array_column($this->checklist->questions($task, $group), 'code'));
        $typeQ = $task === 1 ? 'TA0-Q1' : 'TR0-Q1';
        $text = "<bai_can_cham>\n"
            . ($taskType ? "Dạng đề (hệ thống đoán, kiểm tra lại ở $typeQ): $taskType\n" : '')
            . "ĐỀ BÀI:\n{$submission['prompt']}\n\n"
            . "BÀI LÀM:\n{$submission['essay']}\n\n"
            . 'SỐ LIỆU HỆ THỐNG: ' . self::statsLine($stats, $task, (int)$this->checklist->load($task)['word_threshold']) . "\n";

        if (in_array($group, ['GRA', 'CC', 'LR'], true)) {
            $text .= "\nCÁC CÂU (hệ thống tách, dùng để đếm %):\n";
            foreach (EssayStats::sentences($submission['essay']) as $i => $s) {
                $text .= ($i + 1) . '. ' . $s['text'] . "\n";
            }
        }

        return $text . "</bai_can_cham>\n\n"
            . "Chấm tiêu chí $group: trả lời đủ các Q ($codes), liệt kê mọi lỗi thuộc $group, viết tóm tắt, tổng quan 4 dòng, 3 gạch ưu tiên cải thiện, và box từng tiêu chí nhỏ. Trả kết quả bằng tool submit_grading.";
    }

    public function schema(int $task, string $group): array
    {
        $qCodes = array_column($this->checklist->questions($task, $group), 'code');
        $errorQCodes = array_values(array_filter($qCodes, fn ($c) => !preg_match('/^(TR|TA)0-/', $c)));
        $subCodes = $this->checklist->load($task)['criteria'][$group];
        $str = fn ($d = null) => ['type' => 'string'] + ($d ? ['description' => $d] : []);
        $list = fn ($d) => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => $d];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['notes', 'answers', 'errors', 'summary', 'overview', 'brief', 'improvements', 'subs'],
            'properties' => [
                'notes' => $str('Nháp ngắn: các phép đếm, đối chiếu. Không hiển thị cho học viên.'),
                'answers' => [
                    'type' => 'array',
                    'description' => 'Đủ mọi Q của tiêu chí, theo thứ tự.',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['code', 'option', 'evidence'],
                        'properties' => [
                            'code' => ['type' => 'string', 'enum' => $qCodes],
                            'option' => ['type' => 'integer', 'description' => 'Số thứ tự câu Có đầu tiên (1, 2, …); 0 = không câu nào đúng'],
                            'evidence' => $str('Bằng chứng: trích nguyên văn, vị trí, phép đếm'),
                        ],
                    ],
                ],
                'errors' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['q_code', 'paragraph', 'anchor', 'error_type', 'group', 'severity', 'classification', 'priority', 'title', 'explanation', 'fix_tip', 'correction'],
                        'properties' => [
                            'q_code' => ['type' => 'string', 'enum' => $errorQCodes],
                            'paragraph' => $str('Introduction / Overview / Body 1 / Body 2 / Body 3 / Conclusion'),
                            'anchor' => $str('Cụm trích NGUYÊN VĂN, khớp từng chữ với bài'),
                            'error_type' => $str('Loại lỗi ngắn như checklist, vd: a/an/the; thiếu động từ; lặp từ; dựa vào chữ của đề; thiếu ví dụ'),
                            'group' => $str('Nhãn nhóm lỗi lặp: cùng từ/cụm sai (LR) hoặc cùng loại lỗi (GRA) dùng chung nhãn; lỗi đơn lẻ để trống'),
                            'severity' => ['type' => 'string', 'enum' => CriteriaMap::SEVERITIES],
                            'classification' => ['type' => 'string', 'enum' => ['Lỗi cần sửa', 'Điểm cần cải thiện', 'Gợi ý nâng cấp']],
                            'priority' => ['type' => 'string', 'enum' => ['Ưu tiên 1', 'Ưu tiên 2', 'Ưu tiên 3', 'Tùy chọn']],
                            'title' => $str('Nhãn ngắn tiếng Anh 2–5 từ cho giao diện'),
                            'explanation' => $str('Giải thích chi tiết: vì sao sai, tác động đến người đọc'),
                            'fix_tip' => $str('Đề xuất khắc phục: quy tắc hoặc hành động ngắn, 1 câu'),
                            'correction' => $str('Nội dung đề xuất: cụm/câu sửa giữ ý gốc; ý mới ghi "(thêm ý)"'),
                        ],
                    ],
                ],
                'summary' => $str('Tóm tắt thẻ điểm: 2–4 câu, có số liệu của bài'),
                'overview' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['KL', 'DM', 'HC', 'CT'],
                    'properties' => [
                        'KL' => $str('Kết luận chung, 1 câu'),
                        'DM' => $str('Điểm mạnh chính, 1-2 điểm, có dẫn chứng'),
                        'HC' => $str('Điểm hạn chế chính, 1-2 vấn đề, nêu rõ đoạn'),
                        'CT' => $str('Hướng cải thiện: 1 nhiệm vụ làm được ngay trên bài'),
                    ],
                ],
                'brief' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['KL', 'DM', 'HC', 'CT'],
                    'properties' => [
                        'KL' => $str('Bản rút gọn của KL, dưới 15 từ'),
                        'DM' => $str('Bản rút gọn của Điểm mạnh, dưới 15 từ'),
                        'HC' => $str('Bản rút gọn của Hạn chế, dưới 15 từ'),
                        'CT' => $str('Bản rút gọn của Hướng cải thiện, dưới 15 từ'),
                    ],
                ],
                'improvements' => $list('Đúng 3 gạch ưu tiên cải thiện, mỗi gạch một việc ngắn'),
                'subs' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['code', 'comment_lines', 'goal', 'steps', 'model', 'why', 'rules', 'model_source'],
                        'properties' => [
                            'code' => ['type' => 'string', 'enum' => $subCodes],
                            'comment_lines' => $list('Nhận xét chung 2-4 ý, mỗi Q một dòng, không trích lỗi cụ thể'),
                            'goal' => $str('Mục tiêu, 1 câu'),
                            'steps' => $list('2-3 bước làm được ngay'),
                            'model' => $str('1 mẫu lấy từ chính bài học viên, đã sửa'),
                            'why' => $str('Vì sao mẫu tốt hơn, 1 câu'),
                            'rules' => $list('1-2 quy tắc ngắn để nhớ (vd: "Sau giới từ dùng hai cụm động từ cùng dạng -ing.")'),
                            'model_source' => $list('Câu gốc NGUYÊN VĂN trong bài mà mẫu được sửa từ đó (1-2 câu)'),
                        ],
                    ],
                ],
            ],
        ];
    }

    public static function statsLine(array $s, int $task, int $threshold): string
    {
        $min = $task === 1 ? 150 : 250;
        $missing = $s['words'] < $min ? ' (thiếu ' . ($min - $s['words']) . " từ so với $min)" : '';

        return "{$s['words']} từ$missing; chép nguyên văn từ đề (chuỗi ≥4 từ): {$s['copied_from_prompt']} từ → còn {$s['words_excluding_copied']} từ (mốc trừ điểm: $threshold); "
            . "{$s['paragraphs']} đoạn; {$s['sentences']} câu; trung bình {$s['avg_sentence_length']} từ/câu.";
    }

    /** Nhóm checklist → khoá giao diện (ta/tr/cc/lr/gra) */
    public static function uiKey(string $group): string
    {
        return strtolower($group);
    }

    private function severityExamples(string $group, int $perLevel = 8): string
    {
        $file = "{$this->path}/severity_examples.csv";
        if (!is_file($file)) {
            return '';
        }
        $handle = fopen($file, 'r');
        fgetcsv($handle); // header
        $picked = [];
        while (($r = fgetcsv($handle)) !== false) {
            if (($r[0] ?? '') !== $group) {
                continue;
            }
            $level = $r[2] ?? '';
            if (count($picked[$level] ?? []) < $perLevel) {
                $picked[$level][] = "- {$r[1]} → $level. {$r[3]}";
            }
        }
        fclose($handle);

        $out = ["## Ví dụ mức lỗi đã duyệt ($group; Nhẹ = Minor, Vừa = Moderate, Nặng = Severe)"];
        foreach ($picked as $items) {
            $out = array_merge($out, $items);
        }

        return implode("\n", $out);
    }

    private function file(string $name): string
    {
        $f = "{$this->path}/$name";

        return is_file($f) ? trim(file_get_contents($f)) : '';
    }
}
