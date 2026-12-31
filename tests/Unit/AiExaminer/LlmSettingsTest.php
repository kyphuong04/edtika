<?php

namespace Tests\Unit\AiExaminer;

use App\Services\AiExaminer\Llm\LlmSettings;
use Tests\TestCase;

/** Chọn model / effort theo bước và ước tính chi phí. */
class LlmSettingsTest extends TestCase
{
    public function test_default_profile_is_economy(): void
    {
        $this->assertSame('economy', config('ai_examiner.llm.profile'));
        foreach (['tr', 'ta', 'cc', 'lr', 'gra', 'summary', 'band8'] as $step) {
            $this->assertSame('claude-haiku-5-5', LlmSettings::for($step)['model']);
        }
    }

    public function test_balanced_profile_uses_sonnet_for_content_only(): void
    {
        config(['ai_examiner.llm.profile' => 'balanced']);
        $this->assertSame('claude-sonnet-5-6', LlmSettings::for('tr')['model']);
        $this->assertSame('claude-sonnet-5-6', LlmSettings::for('ta')['model']);
        $this->assertSame('claude-haiku-5-5', LlmSettings::for('cc')['model']);
        $this->assertSame('claude-haiku-5-5', LlmSettings::for('gra')['model']);
        $this->assertSame('low', LlmSettings::for('summary')['effort']);
        $this->assertSame('medium', LlmSettings::for('lr')['effort']);
    }

    public function test_economy_and_quality_profiles(): void
    {
        config(['ai_examiner.llm.profile' => 'economy']);
        foreach (['tr', 'cc', 'lr', 'gra', 'summary', 'band8'] as $step) {
            $this->assertSame('claude-haiku-5-5', LlmSettings::for($step)['model']);
        }
        config(['ai_examiner.llm.profile' => 'quality']);
        foreach (['tr', 'cc', 'lr', 'gra', 'summary'] as $step) {
            $this->assertSame('claude-sonnet-5-6', LlmSettings::for($step)['model']);
        }
    }

    public function test_per_step_override_beats_profile(): void
    {
        config([
            'ai_examiner.llm.profile' => 'economy',
            'ai_examiner.llm.overrides.gra' => ['model' => 'claude-sonnet-5-6', 'effort' => 'high'],
        ]);
        $this->assertSame(['model' => 'claude-sonnet-5-6', 'effort' => 'high', 'profile' => 'economy'], LlmSettings::for('gra'));
        $this->assertSame('claude-haiku-5-5', LlmSettings::for('cc')['model']);
    }

    public function test_custom_profile_or_openai_uses_default_model(): void
    {
        config(['ai_examiner.llm.profile' => 'custom', 'ai_examiner.llm.model' => 'claude-haiku-5-5', 'ai_examiner.llm.effort' => 'low']);
        $this->assertSame(['model' => 'claude-haiku-5-5', 'effort' => 'low', 'profile' => null], LlmSettings::for('tr'));

        config(['ai_examiner.llm.profile' => 'balanced', 'ai_examiner.llm.provider' => 'openai', 'ai_examiner.llm.model' => 'gpt-x']);
        $this->assertSame('gpt-x', LlmSettings::for('tr')['model']);
    }

    public function test_cost_estimate(): void
    {
        // Sonnet: 10k vào ($0,02) + 3k ra ($0,03) + 8k đọc cache ($0,0008)
        $this->assertSame(0.0508, LlmSettings::cost('claude-sonnet-5-6', ['input_tokens' => 10000, 'output_tokens' => 3000, 'cache_read_input_tokens' => 8000]));
        // Haiku cùng lượng token: rẻ hơn 20 lần
        $this->assertSame(0.00258, LlmSettings::cost('claude-haiku-5-5', ['input_tokens' => 10000, 'output_tokens' => 3000, 'cache_read_input_tokens' => 8000]));
        $this->assertNull(LlmSettings::cost('model-khong-co-gia', ['input_tokens' => 1]));
    }
}
