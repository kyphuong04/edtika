<?php

namespace App\Services\AiExaminer\Llm;

/**
 * Chọn model + effort cho từng bước chấm (tr/ta, cc, lr, gra, summary, band8).
 *
 * Thứ tự ưu tiên:
 *   1. ghi đè riêng từng bước   (AI_EXAMINER_LLM_MODEL_<BƯỚC>, AI_EXAMINER_LLM_EFFORT_<BƯỚC>)
 *   2. profile                  (AI_EXAMINER_LLM_PROFILE = quality | balanced | economy) — dòng của bước, rồi dòng '*'
 *   3. mặc định                 (AI_EXAMINER_LLM_MODEL, AI_EXAMINER_LLM_EFFORT)
 * Profile rỗng / "custom", hoặc provider khác anthropic → bỏ qua profile, mọi bước dùng mặc định (trừ ghi đè).
 */
class LlmSettings
{
    /** @return array{model:string, effort:?string, profile:?string} */
    public static function for(string $step): array
    {
        $cfg = config('ai_examiner.llm');
        $model = $cfg['model'];
        $effort = $cfg['effort'] ?? null;
        $profileName = (string)($cfg['profile'] ?? '');
        $profile = ($cfg['provider'] ?? 'anthropic') === 'anthropic' ? ($cfg['profiles'][$profileName] ?? null) : null;

        if ($profile) {
            foreach ([$profile['*'] ?? [], $profile[$step] ?? []] as $row) {
                $model = $row['model'] ?? $model;
                $effort = array_key_exists('effort', $row) ? $row['effort'] : $effort;
            }
        }

        $override = $cfg['overrides'][$step] ?? [];
        if (!empty($override['model'])) {
            $model = $override['model'];
        }
        if (!empty($override['effort'])) {
            $effort = $override['effort'];
        }

        return ['model' => $model, 'effort' => $effort ?: null, 'profile' => $profile ? $profileName : null];
    }

    /**
     * Ước tính chi phí (USD) từ usage của API theo bảng giá config ai_examiner.llm.prices.
     * Anthropic: input_tokens (chưa cache) + cache_creation_input_tokens + cache_read_input_tokens; output_tokens gồm cả thinking.
     */
    public static function cost(?string $model, array $usage): ?float
    {
        $price = config('ai_examiner.llm.prices.' . $model);
        if (!$model || !$price) {
            return null;
        }
        $m = 1_000_000;

        return round(
            ((int)($usage['input_tokens'] ?? 0) + (int)($usage['prompt_tokens'] ?? 0)) * $price['input'] / $m
            + (int)($usage['cache_creation_input_tokens'] ?? 0) * ($price['cache_write'] ?? $price['input']) / $m
            + (int)($usage['cache_read_input_tokens'] ?? 0) * ($price['cache_read'] ?? $price['input']) / $m
            + ((int)($usage['output_tokens'] ?? 0) + (int)($usage['completion_tokens'] ?? 0)) * $price['output'] / $m,
            5
        );
    }
}
