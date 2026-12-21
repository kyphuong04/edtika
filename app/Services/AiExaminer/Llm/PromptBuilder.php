<?php

namespace App\Services\AiExaminer\Llm;

/**
 * Dựng prompt chấm cho MỘT tiêu chí lớn.
 *
 * Cấu trúc (thứ tự tối ưu cho prompt caching):
 *   system  : vai trò + quy tắc viết nhận xét của EDTIKA + khung chấm chung        (giống nhau mọi request)
 *   user[0] : rubric tiêu chí                                                     (giống nhau theo tiêu chí)
 *   user[1] : k bài mẫu đã chấm (chỉ phần của tiêu chí này)
 *   user[2] : bài cần chấm + số liệu đếm sẵn
 */
class PromptBuilder
{
    public function __construct(private TrainingSet $training, private ?string $rubricPath = null)
    {
        $this->rubricPath = $rubricPath ?: config('ai_examiner.llm.rubric_path');
    }

    public function system(): string
    {
        $rules = collect($this->training->commentRules())
            ->groupBy('group')
            ->map(function ($items, $group) {
                return "### $group\n" . $items->map(function ($r) {
                    $line = "- **{$r['name']}**: {$r['rule']}";
                    if (!empty($r['good'])) {
                        $line .= " Ví dụ nên dùng: {$r['good']}";
                    }
                    if (!empty($r['avoid'])) {
                        $line .= " Tránh: {$r['avoid']}";
                    }

                    return $line;
                })->implode("\n");
            })->implode("\n\n");

        return <<<TXT
Bạn là giám khảo IELTS Writing của EDTIKA. Bạn chấm MỘT tiêu chí lớn của bài viết, giống hệt cách đội giám khảo EDTIKA chấm trong các bài mẫu được cung cấp: cùng thang band, cùng cách xếp mức tiêu chí nhỏ, cùng giọng văn, cùng cách đếm và cùng định dạng lỗi.

Nguyên tắc:
1. Bài mẫu là chuẩn hiệu chỉnh (calibration). So sánh bài cần chấm với bài mẫu để đặt band: bài yếu hơn bài mẫu band X ở tiêu chí này thì không cho cao hơn X.
2. Mọi nhận xét phải có bằng chứng trích từ bài (cụm trích nguyên văn trong “ ”) hoặc con số đếm được. Dùng đúng số liệu hệ thống đã đếm sẵn (số từ, số câu, số đoạn), không tự đếm lại số từ.
3. "anchor" của mỗi lỗi phải là đoạn trích NGUYÊN VĂN, liên tục, có thật trong bài làm (copy chính xác từng ký tự), ngắn nhất có thể nhưng đủ để định vị (thường 1–10 từ). Lỗi thiếu ý: anchor là chỗ cần thêm ý (vd cụm mở câu).
4. Mỗi lỗi chỉ thuộc một tiêu chí nhỏ của tiêu chí đang chấm. Không liệt kê lỗi của tiêu chí khác.
5. Liệt kê lỗi theo thứ tự xuất hiện trong bài. Lỗi lặp lại ở chỗ khác thì ghi thêm một dòng cho chỗ đó.
6. Viết nhận xét bằng tiếng Việt; giữ nguyên cụm tiếng Anh trích từ bài. "title" của lỗi là nhãn ngắn tiếng Anh 2–5 từ (vd: "Article with plural noun", "Missing key comparison").
7. Không nhắc tên bài mẫu, mã bài mẫu hay việc có bài mẫu trong nhận xét.

## Quy tắc viết nhận xét của EDTIKA
$rules

## Khung chấm chung
{$this->rubric('common')}
TXT;
    }

    public function rubricPart(string $key, int $task): string
    {
        $group = CriteriaMap::datasetGroup($key);
        $file = $group === 'TR_TA' ? "task{$task}_TR_TA" : $group;

        return "# TIÊU CHÍ ĐANG CHẤM\n\n" . $this->rubric($file);
    }

    /** Một bài mẫu, chỉ gồm phần chấm của tiêu chí $key. */
    public function exampleText(array $item, string $key, int $task, int $no): string
    {
        $group = CriteriaMap::datasetGroup($key);
        $prefix = CriteriaMap::subPrefix($key, $task);
        $c = $item['criteria'][$group];
        $stats = EssayStats::make($item['essay'], (string)$item['prompt']);

        $subs = [];
        foreach (CriteriaMap::subs($key, $task) as $code => $sub) {
            $level = $c['sub_levels'][$group . substr($code, -1)] ?? '?';
            $subs[] = "$code ($level): " . ($c['sub_comments'][$code] ?? '');
        }

        $errors = [];
        foreach ($item['errors'] as $e) {
            if (str_starts_with($e['sub_code'], $prefix) && strlen($e['sub_code']) === strlen($prefix) + 1) {
                [$why, $rule] = self::splitRule($e['explanation']);
                $errors[] = "{$e['sub_code']} | {$e['severity']} | {$e['anchor']} => {$e['correction']} | giải thích: $why | cách sửa: $rule";
            }
        }

        $comment = collect(['KL', 'ĐM', 'HC', 'CT'])->map(fn ($k) => "$k: " . ($c['comment'][$k] ?? ''))->implode("\n");

        return "<bai_mau so=\"$no\">\n"
            . "Dạng đề: {$item['task_type']}\n"
            . "ĐỀ BÀI:\n{$item['prompt']}\n\n"
            . "BÀI LÀM:\n" . EssayStats::normalize($item['essay']) . "\n\n"
            . "SỐ LIỆU: " . self::statsLine($stats, $task) . "\n\n"
            . "KẾT QUẢ CHẤM ({$group}):\n"
            . "band: " . self::fmtBand($c['band']) . "\n"
            . "$comment\n"
            . "Tiêu chí nhỏ:\n" . implode("\n", $subs) . "\n"
            . "Lỗi (" . count($errors) . "):\n" . (count($errors) ? implode("\n", $errors) : '(không có)') . "\n"
            . "</bai_mau>";
    }

    public function submissionText(array $submission, string $key, int $task, array $stats, ?string $taskType): string
    {
        $group = CriteriaMap::datasetGroup($key);
        $codes = implode(', ', array_keys(CriteriaMap::subs($key, $task)));

        return "<bai_can_cham>\n"
            . ($taskType ? "Dạng đề (hệ thống đoán): $taskType\n" : '')
            . "ĐỀ BÀI:\n{$submission['prompt']}\n\n"
            . "BÀI LÀM:\n{$submission['essay']}\n\n"
            . "SỐ LIỆU: " . self::statsLine($stats, $task) . "\n"
            . "</bai_can_cham>\n\n"
            . "Chấm tiêu chí {$group} (Task $task) cho bài trên: band, 4 dòng KL/ĐM/HC/CT, nhận xét + mức cho từng tiêu chí nhỏ ($codes), và toàn bộ lỗi thuộc tiêu chí này. Trả kết quả bằng tool submit_grading.";
    }

    public function schema(string $key, int $task): array
    {
        $codes = array_keys(CriteriaMap::subs($key, $task));

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['notes', 'band', 'comment', 'subs', 'errors'],
            'properties' => [
                'notes' => ['type' => 'string', 'description' => 'Ghi chú nháp ngắn: đối chiếu với bài mẫu, các con số đếm được. Không hiển thị cho học viên.'],
                'band' => ['type' => 'number', 'description' => 'Band của tiêu chí lớn, 0–9, bước 0.5'],
                'comment' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['KL', 'DM', 'HC', 'CT'],
                    'properties' => [
                        'KL' => ['type' => 'string', 'description' => 'Kết luận — 1 câu'],
                        'DM' => ['type' => 'string', 'description' => 'Điểm mạnh (ĐM) — có trích dẫn'],
                        'HC' => ['type' => 'string', 'description' => 'Hạn chế — tối đa 2'],
                        'CT' => ['type' => 'string', 'description' => 'Cải thiện — câu mệnh lệnh'],
                    ],
                ],
                'subs' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['code', 'level', 'comment'],
                        'properties' => [
                            'code' => ['type' => 'string', 'enum' => $codes],
                            'level' => ['type' => 'string', 'enum' => CriteriaMap::LEVELS],
                            'comment' => ['type' => 'string', 'description' => 'Nhận xét tiêu chí nhỏ, không có tiền tố mã'],
                        ],
                    ],
                ],
                'errors' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['sub_code', 'severity', 'anchor', 'correction', 'title', 'description', 'explanation', 'suggestion'],
                        'properties' => [
                            'sub_code' => ['type' => 'string', 'enum' => $codes],
                            'severity' => ['type' => 'string', 'enum' => CriteriaMap::SEVERITIES],
                            'anchor' => ['type' => 'string', 'description' => 'Trích NGUYÊN VĂN từ bài làm'],
                            'correction' => ['type' => 'string', 'description' => 'Cụm/câu sửa; lỗi thiếu ý ghi “(thêm câu …)” hoặc “…, <phần thêm>”'],
                            'title' => ['type' => 'string', 'description' => 'Nhãn ngắn tiếng Anh 2–5 từ'],
                            'description' => ['type' => 'string', 'description' => 'Tóm tắt lỗi 1 câu tiếng Việt, ≤ 20 từ'],
                            'explanation' => ['type' => 'string', 'description' => 'Vì sao sai + hệ quả với người đọc'],
                            'suggestion' => ['type' => 'string', 'description' => 'Câu mệnh lệnh ngắn nêu quy tắc/cách sửa, không chép lại cụm sửa'],
                        ],
                    ],
                ],
            ],
        ];
    }

    public static function statsLine(array $s, int $task): string
    {
        $min = $task === 1 ? 150 : 250;

        return "{$s['words']} từ (yêu cầu tối thiểu $min); chép nguyên cụm từ đề: {$s['copied_from_prompt']} từ → còn {$s['words_excluding_copied']} từ; "
            . "{$s['paragraphs']} đoạn; {$s['sentences']} câu; trung bình {$s['avg_sentence_length']} từ/câu.";
    }

    public static function fmtBand($band): string
    {
        return number_format((float)$band, 1);
    }

    /** Tách câu cuối (câu mệnh lệnh nêu quy tắc) khỏi phần giải thích. */
    public static function splitRule(string $text): array
    {
        $text = trim($text);
        $parts = preg_split('/(?<=[.!?])\s+(?=\p{Lu}|[“"(])/u', $text);
        if (count($parts) < 2) {
            return [$text, ''];
        }
        $rule = array_pop($parts);

        return [trim(implode(' ', $parts)), trim($rule)];
    }

    private function rubric(string $name): string
    {
        $file = "{$this->rubricPath}/$name.md";

        return is_file($file) ? trim(file_get_contents($file)) : '';
    }
}
