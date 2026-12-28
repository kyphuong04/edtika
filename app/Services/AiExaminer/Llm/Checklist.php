<?php

namespace App\Services\AiExaminer\Llm;

use RuntimeException;

/**
 * Grading Checklist của EDTIKA (resources/ai_examiner/checklist/task{1,2}.json).
 *
 * Mỗi tiêu chí nhỏ có 1-3 Q. Mỗi Q là danh sách câu Có/Không xếp từ lỗi nặng đến nhẹ;
 * câu Có đầu tiên cho kết quả của Q: band (4…8, "8+", "≤3"), "Trần N", "Trừ 1", "N/A"…
 */
class Checklist
{
    private static array $cache = [];

    public function __construct(private ?string $path = null)
    {
        $this->path = $path ?: config('ai_examiner.llm.checklist_path');
    }

    public function load(int $task): array
    {
        $key = $this->path . ':' . $task;
        if (!isset(self::$cache[$key])) {
            $file = "{$this->path}/task{$task}.json";
            if (!is_file($file)) {
                throw new RuntimeException("Thiếu checklist Task $task: $file");
            }
            $data = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            $data['by_code'] = [];
            foreach ($data['questions'] as $q) {
                $data['by_code'][$q['code']] = $q;
            }
            self::$cache[$key] = $data;
        }

        return self::$cache[$key];
    }

    /** Nhóm tiêu chí lớn trong checklist: TR | TA | CC | LR | GRA */
    public static function group(string $key, int $task): string
    {
        return match ($key) {
            'tr', 'ta' => $task === 1 ? 'TA' : 'TR',
            default => strtoupper($key),
        };
    }

    public static function key(string $group): string
    {
        return strtolower($group);
    }

    /** Các Q của một tiêu chí lớn (gồm Q xác định dạng đề TR0/TA0). */
    public function questions(int $task, string $group): array
    {
        return array_values(array_filter($this->load($task)['questions'], fn ($q) => $q['criterion'] === $group));
    }

    public function question(int $task, string $code): ?array
    {
        return $this->load($task)['by_code'][$code] ?? null;
    }

    /**
     * Kết quả của Q khi chọn câu số $option (1-based; 0 = "Không câu nào đúng").
     * @return array{label:string, band:?int, cap:?int, deduct:int, override:?int, plus:bool, na:bool, type:?string}
     */
    public function result(int $task, string $code, int $option): array
    {
        $q = $this->question($task, $code);
        if (!$q) {
            throw new RuntimeException("Không có Q $code");
        }
        $label = $option >= 1 && isset($q['options'][$option - 1])
            ? $q['options'][$option - 1]['result']
            : (string)$q['default'];

        return self::parseResult($label, str_ends_with($q['sub'], '0'));
    }

    public static function parseResult(string $label, bool $isTypeQuestion = false): array
    {
        $r = ['label' => $label, 'band' => null, 'cap' => null, 'deduct' => 0, 'override' => null, 'plus' => false, 'na' => false, 'type' => null];
        $l = trim($label);

        if ($isTypeQuestion) {
            $r['type'] = $l;
        } elseif (preg_match('/^(\d)(\+)?$/u', $l, $m)) {
            $r['band'] = (int)$m[1];
            $r['plus'] = !empty($m[2]);
        } elseif (preg_match('/^≤\s*(\d)$/u', $l, $m)) {
            $r['band'] = (int)$m[1];
        } elseif (preg_match('/^Trần\s*(\d)/u', $l, $m)) {
            $r['cap'] = (int)$m[1];
        } elseif (preg_match('/^Trừ\s*(\d)/u', $l, $m)) {
            $r['deduct'] = (int)$m[1];
        } elseif (preg_match('/^(TR|TA)\s*=\s*(\d)/u', $l, $m)) {
            $r['override'] = (int)$m[2];
        } elseif ($l === 'N/A') {
            $r['na'] = true;
        }
        // Còn lại: "Đạt", "Không", "Mọi lỗi nhẹ", "0 chỗ", "1 chỗ" → không ảnh hưởng band

        return $r;
    }

    public static function level(int $band, array $levelMap): string
    {
        foreach ($levelMap as [$min, $level]) {
            if ($band >= $min) {
                return $level;
            }
        }

        return 'developing';
    }
}
