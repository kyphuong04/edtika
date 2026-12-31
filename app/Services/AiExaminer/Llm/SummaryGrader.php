<?php

namespace App\Services\AiExaminer\Llm;

/**
 * Bước tổng hợp (sau khi đủ 4 tiêu chí và đã tính điểm) — các khối của giao diện kết quả EDTIKA:
 *  - priority_lines : 3 dòng "Vì sao ưu tiên" (Logic Chart bước 3)
 *  - fixes          : 5 điểm sửa trước {where, tag, original, fixed, why}
 *  - focus_plan     : kế hoạch cho tiêu chí nhỏ "Cải thiện trước" {target, proposals, method, exercises} (bước 4)
 *  - resources      : 4 tài liệu gợi ý [title, subtitle]
 *  - sample         : bài viết lại từ chính bài học viên (phần sửa trong **…**)
 *  - sample_band8   : bài mẫu Band 8 cùng đề
 * Không đổi band, mức hay tiêu chí ưu tiên — chỉ viết từ kết quả đã chấm.
 */
class SummaryGrader
{
    public function __construct(private LlmClient $client, private PromptBuilder $prompts, private Checklist $checklist)
    {
    }

    /**
     * @param array $graded  key => output CriterionGrader
     * @param array $scored  output ChecklistScorer::score()
     */
    public function grade(array $submission, array $graded, array $scored): array
    {
        $task = (int)$submission['task'];
        $cl = $this->checklist->load($task);
        $essay = EssayStats::normalize((string)$submission['essay']);
        $x = $scored['priority']['criterion'];
        $y = $scored['priority']['sub'];
        $bands = array_map(fn ($c) => $c['band'], $scored['criteria']);
        $lowest = array_keys(array_filter($bands, fn ($b) => $b == min($bands)));

        $lines = [];
        foreach ($scored['criteria'] as $group => $c) {
            $g = collect($graded)->firstWhere('group', $group);
            $lines[] = "## $group — band {$c['band']}" . ($group === $x ? ' (TIÊU CHÍ ƯU TIÊN)' : '');
            foreach ($cl['criteria'][$group] as $sub) {
                $lines[] = "- $sub: {$scored['subs'][$sub]['level']}" . ($sub === $y ? ' ← Cải thiện trước' : '');
            }
            $lines[] = 'Tổng quan: ' . implode(' / ', array_filter($g['overview'] ?? []));
            $lines[] = 'Lỗi:';
            foreach ($g['errors'] ?? [] as $e) {
                $lines[] = "  {$e['sub_code']} | {$e['severity']} | {$e['priority']} | {$e['paragraph']} | “{$e['anchor']}” => {$e['correction']} | {$e['fix_tip']}";
            }
        }

        $min = $task === 1 ? 150 : 250;
        $band8 = config('ai_examiner.llm.band8_sample', 'on_demand') === 'eager';
        $prompt = "<bai_can_cham>\nĐỀ BÀI:\n{$submission['prompt']}\n\nBÀI LÀM:\n$essay\n</bai_can_cham>\n\n"
            . "KẾT QUẢ ĐÃ CHẤM (không được đổi):\nOverall {$scored['overall']}\n"
            . 'Tiêu chí có band thấp nhất: ' . implode(', ', $lowest) . ' (band ' . min($bands) . ")\n"
            . "Tiêu chí ưu tiên: $x (chọn theo: {$scored['priority']['step']}); tiêu chí nhỏ cải thiện trước: $y ({$scored['subs'][$y]['level']})\n\n"
            . implode("\n", $lines) . "\n\n"
            . "Viết (tiếng Việt, xưng em, mỗi câu dưới 25 từ, có dẫn chứng từ bài):\n"
            . "1. priority_lines: đúng 3 dòng. Dòng 1: tiêu chí nào có band thấp nhất (nếu hoà thì nói các tiêu chí hoà và vì sao $x được sửa trước). Dòng 2: vì sao chọn $x — số lỗi/chỗ cần sửa, tính chất, trong đó bao nhiêu chỗ nặng ở đâu. Dòng 3: các tiêu chí còn lại vì sao chưa chọn (cần làm gì). Nếu chỉ có 1 tiêu chí, dòng 3 nói tiêu chí nhỏ $y bắt đầu trước.\n"
            . "2. fixes: đúng 5 điểm cần sửa trong cả bài, theo thứ tự ưu tiên (sai nghĩa, bỏ sót yêu cầu đề trước; lỗi nhỏ sau). Mỗi điểm: where (vd \"Body 2, câu 3\"), tag (nhãn ngắn, vd \"Sai nghĩa – sửa trước\", \"Mạo từ\"), original (trích nguyên văn, có thể dùng … ), fixed (câu sửa), why (1-2 câu).\n"
            . "3. focus_plan cho tiêu chí nhỏ $y: target (mục tiêu đo được, vd \"Band 6 → 7: tỷ lệ câu có lỗi dưới 30%\"); proposals 2-3 đề xuất sửa {title, old, new, why} lấy từ bài; method 3-4 bước luyện có thời lượng; exercises 3-4 bài tập {title, items, answers} — bài tập cuối là viết lại một đoạn của chính bài (answers để trống).\n"
            . "4. resources: 4 tài liệu gợi ý {title, subtitle} bám lỗi của bài (vd title \"Grammar self-check 2 lượt\", subtitle \"các vế cùng dạng · dấu câu · a/an/the\").\n"
            . "5. sample: bài viết lại TỪ CHÍNH BÀI CỦA HỌC VIÊN, giữ ý và bố cục, áp dụng các sửa đã nêu, đủ tối thiểu $min từ; mỗi đoạn cách nhau một dòng trống; phần sửa hoặc thêm đặt trong **…**.\n"
            . ($band8 ? self::band8Instruction($min, 6) : '')
            . 'Trả về JSON đúng schema.';

        $str = ['type' => 'string'];
        $list = ['type' => 'array', 'items' => ['type' => 'string']];
        $schema = [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => array_merge(['priority_lines', 'fixes', 'focus_plan', 'resources', 'sample'], $band8 ? ['sample_band8'] : []),
            'properties' => [
                'priority_lines' => $list,
                'fixes' => ['type' => 'array', 'items' => [
                    'type' => 'object', 'additionalProperties' => false,
                    'required' => ['where', 'tag', 'original', 'fixed', 'why'],
                    'properties' => ['where' => $str, 'tag' => $str, 'original' => $str, 'fixed' => $str, 'why' => $str],
                ]],
                'focus_plan' => [
                    'type' => 'object', 'additionalProperties' => false,
                    'required' => ['target', 'proposals', 'method', 'exercises'],
                    'properties' => [
                        'target' => $str,
                        'proposals' => ['type' => 'array', 'items' => [
                            'type' => 'object', 'additionalProperties' => false,
                            'required' => ['title', 'old', 'new', 'why'],
                            'properties' => ['title' => $str, 'old' => $str, 'new' => $str, 'why' => $str],
                        ]],
                        'method' => $list,
                        'exercises' => ['type' => 'array', 'items' => [
                            'type' => 'object', 'additionalProperties' => false,
                            'required' => ['title', 'items', 'answers'],
                            'properties' => ['title' => $str, 'items' => $list, 'answers' => $list],
                        ]],
                    ],
                ],
                'resources' => ['type' => 'array', 'items' => [
                    'type' => 'object', 'additionalProperties' => false,
                    'required' => ['title', 'subtitle'],
                    'properties' => ['title' => $str, 'subtitle' => $str],
                ]],
                'sample' => ['type' => 'string', 'description' => 'Bài viết lại từ bài học viên, phần sửa trong **…**'],
            ] + ($band8 ? ['sample_band8' => ['type' => 'string']] : []),
        ];

        $response = $this->client->json($this->prompts->system(), [['type' => 'text', 'text' => $prompt]], $schema, 'submit_summary', LlmSettings::for('summary'));
        $d = $response['data'];
        $strings = fn ($v) => array_values(array_filter(array_map(fn ($s) => trim((string)$s), (array)$v), 'strlen'));
        $plan = $d['focus_plan'] ?? [];
        $priorityLines = array_slice($strings($d['priority_lines'] ?? []), 0, 3);

        return [
            'priority_lines' => $priorityLines,
            'priority_reason' => $priorityLines[1] ?? ($priorityLines[0] ?? ''),
            'fixes' => array_slice(array_values(array_map(fn ($f) => [
                'where' => (string)($f['where'] ?? ''),
                'tag' => (string)($f['tag'] ?? ''),
                'original' => (string)($f['original'] ?? ''),
                'fixed' => (string)($f['fixed'] ?? ''),
                'why' => (string)($f['why'] ?? ''),
            ], (array)($d['fixes'] ?? []))), 0, 5),
            'focus_plan' => [
                'sub' => $y,
                'target' => (string)($plan['target'] ?? ''),
                'proposals' => array_values(array_map(fn ($p) => [
                    'title' => (string)($p['title'] ?? ''), 'old' => (string)($p['old'] ?? ''),
                    'new' => (string)($p['new'] ?? ''), 'why' => (string)($p['why'] ?? ''),
                ], (array)($plan['proposals'] ?? []))),
                'method' => $strings($plan['method'] ?? []),
                'exercises' => array_values(array_map(fn ($e) => [
                    'title' => (string)($e['title'] ?? ''), 'items' => $strings($e['items'] ?? []), 'answers' => $strings($e['answers'] ?? []),
                ], (array)($plan['exercises'] ?? []))),
            ],
            'resources' => array_slice(array_values(array_map(fn ($r) => ['title' => (string)($r['title'] ?? ''), 'subtitle' => (string)($r['subtitle'] ?? '')], (array)($d['resources'] ?? []))), 0, 4),
            'sample' => self::sample((string)($d['sample'] ?? '')),
            'sample_band8' => $band8 ? self::sample((string)($d['sample_band8'] ?? '')) : null,
            'usage' => $response['usage'] ?? [],
            'requested_model' => $response['requested_model'] ?? null,
            'cost_usd' => LlmSettings::cost($response['requested_model'] ?? null, $response['usage'] ?? []),
        ];
    }

    /**
     * Bài mẫu Band 8 tạo riêng (khi band8_sample = on_demand: học viên chọn "Band 8.0+").
     * Request ngắn, không cần bài mẫu few-shot hay checklist.
     */
    public function band8(array $submission, ?float $overall = null): array
    {
        $task = (int)$submission['task'];
        $min = $task === 1 ? 150 : 250;
        $essay = EssayStats::normalize((string)$submission['essay']);
        $prompt = "<bai_hoc_vien>\nĐỀ BÀI:\n{$submission['prompt']}\n\nBÀI LÀM (Overall " . ($overall ?? '?') . "):\n$essay\n</bai_hoc_vien>\n\n"
            . self::band8Instruction($min, 1)
            . ($task === 1 ? "Task 1: chỉ mô tả số liệu có trong đề/biểu đồ mà bài học viên đã nêu; không bịa số liệu mới.\n" : '')
            . 'Trả về JSON đúng schema.';

        $schema = [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['sample_band8'],
            'properties' => ['sample_band8' => ['type' => 'string']],
        ];
        $system = 'Bạn là giáo viên IELTS Writing của EDTIKA, viết bài mẫu chuẩn Band 8 cho học viên tham khảo.';
        $settings = LlmSettings::for('band8');
        $response = $this->client->json($system, [['type' => 'text', 'text' => $prompt]], $schema, 'submit_band8', $settings);

        return [
            'sample' => self::sample((string)($response['data']['sample_band8'] ?? '')),
            'usage' => $response['usage'] ?? [],
            'requested_model' => $response['requested_model'] ?? null,
            'cost_usd' => LlmSettings::cost($response['requested_model'] ?? null, $response['usage'] ?? []),
        ];
    }

    private static function band8Instruction(int $min, int $no): string
    {
        return "$no. sample_band8: một bài mẫu Band 8 cho cùng đề, giữ lập trường và các ý chính của học viên nếu hợp lý, đủ tối thiểu $min từ, mỗi đoạn cách nhau một dòng trống, không dùng **.\n";
    }

    /** Bài mẫu: text thuần (giao diện hiện tại), bản có **…** và danh sách đoạn (giao diện EDTIKA). */
    private static function sample(string $marked): ?array
    {
        $marked = trim(str_replace(["\r\n", "\r"], "\n", $marked));
        if ($marked === '') {
            return null;
        }
        $plain = str_replace('**', '', $marked);
        $paragraphs = array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/u', $marked)), 'strlen'));

        return ['text' => $plain, 'marked' => $marked, 'paragraphs' => $paragraphs, 'words' => EssayStats::wordCount($plain)];
    }
}
