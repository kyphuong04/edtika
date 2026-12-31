<?php

namespace App\Services\AiExaminer\Llm;

/**
 * Ánh xạ giữa khoá tiêu chí của giao diện (config ai_examiner.writing.criteria: ta/tr, cc, lr, gra)
 * và mã trong file nhập liệu của EDTIKA (TR_TA / CC / LR / GRA, tiêu chí nhỏ TA1..4, TR1..4, CC1..4…).
 */
class CriteriaMap
{
    public const LEVELS = ['proficient', 'competent', 'average', 'developing'];

    public const LEVEL_LABELS = [
        'proficient' => 'Proficient',
        'competent' => 'Competent',
        'average' => 'Average',
        'developing' => 'Developing',
    ];

    public const SEVERITIES = ['Minor', 'Moderate', 'Severe'];

    /** Khoá giao diện → nhóm trong dataset */
    public static function datasetGroup(string $key): string
    {
        return in_array($key, ['ta', 'tr'], true) ? 'TR_TA' : strtoupper($key);
    }

    /** Tiền tố mã tiêu chí nhỏ: TA (Task 1) / TR (Task 2) / CC / LR / GRA */
    public static function subPrefix(string $key, int $task): string
    {
        if (in_array($key, ['ta', 'tr'], true)) {
            return $task === 1 ? 'TA' : 'TR';
        }

        return strtoupper($key);
    }

    /**
     * Danh sách tiêu chí nhỏ của 1 tiêu chí lớn, theo đúng thứ tự trong config.
     * @return array<string, array{key:string,name:string}>  code (vd TA2) => [key giao diện, tên]
     */
    public static function subs(string $key, int $task): array
    {
        $definition = config("ai_examiner.writing.criteria.$task.$key");
        $prefix = self::subPrefix($key, $task);
        $out = [];
        $i = 0;
        foreach ($definition['subs'] as $subKey => $name) {
            $out[$prefix . (++$i)] = ['key' => $subKey, 'name' => $name];
        }

        return $out;
    }

    public static function criteriaKeys(int $task): array
    {
        return array_keys(config("ai_examiner.writing.criteria.$task"));
    }

    public static function levelScore(?string $level): int
    {
        return ['developing' => 1, 'average' => 2, 'competent' => 3, 'proficient' => 4][$level] ?? 3;
    }
}
