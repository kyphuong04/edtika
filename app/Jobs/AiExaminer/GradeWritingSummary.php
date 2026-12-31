<?php

namespace App\Jobs\AiExaminer;

use App\Services\AiExaminer\Llm\ResultAssembler;
use App\Services\AiExaminer\Llm\SummaryGrader;
use App\Services\AiExaminer\LlmWritingGrader;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Bước tổng hợp sau khi đủ 4 tiêu chí: tính điểm theo checklist, rồi nhờ AI viết lý do ưu tiên,
 * kế hoạch cải thiện, 5 điểm sửa trước và bài sửa. Lỗi ở bước này không chặn kết quả chấm.
 */
class GradeWritingSummary implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 300;
    public array $backoff = [10];

    public function __construct(public array $submission)
    {
    }

    public function handle(ResultAssembler $assembler, SummaryGrader $summary): void
    {
        $key = LlmWritingGrader::stepKey($this->submission['id'], LlmWritingGrader::SUMMARY);
        if (is_array(LlmWritingGrader::cache()->get($key))) {
            return;
        }

        $graded = [];
        foreach (array_keys(config('ai_examiner.writing.criteria.' . $this->submission['task'])) as $criterion) {
            $graded[$criterion] = LlmWritingGrader::cache()->get(LlmWritingGrader::stepKey($this->submission['id'], $criterion));
        }

        try {
            $scored = $assembler->score($this->submission, $graded);
            $output = $summary->grade($this->submission, $graded, $scored);
        } catch (Throwable $e) {
            if (!$this->job) {
                $this->failed($e);

                return;
            }
            throw $e;
        }

        LlmWritingGrader::cache()->put($key, ['scored' => $scored, 'output' => $output], (int)config('ai_examiner.llm.cache_ttl'));
    }

    public function failed(Throwable $e): void
    {
        Log::error('ai_examiner.summary_failed', ['submission' => $this->submission['id'], 'error' => $e->getMessage()]);
        LlmWritingGrader::cache()->put(
            LlmWritingGrader::stepKey($this->submission['id'], LlmWritingGrader::SUMMARY),
            ['error' => $e->getMessage()],
            3600
        );
    }
}
