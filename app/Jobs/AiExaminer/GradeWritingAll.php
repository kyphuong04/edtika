<?php

namespace App\Jobs\AiExaminer;

use App\Services\AiExaminer\Llm\CriterionGrader;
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
 * Chấm cả bài trong 1 job: gửi 4 tiêu chí SONG SONG (Http::pool), rồi chạy bước tổng hợp.
 * Thời gian ≈ tiêu chí chậm nhất + bước tổng hợp, kể cả khi chỉ có 1 worker (cron trên hosting).
 */
class GradeWritingAll implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // Từng request đã tự thử lại bên trong (LlmClient), job không chạy lại cả bài để tránh tốn tiền gấp đôi
    public int $tries = 1;
    public int $timeout = 600;

    public function __construct(public array $submission)
    {
    }

    public function handle(CriterionGrader $grader, ResultAssembler $assembler, SummaryGrader $summary): void
    {
        $ttl = (int)config('ai_examiner.llm.cache_ttl');
        $todo = [];
        foreach (array_keys(config('ai_examiner.writing.criteria.' . $this->submission['task'])) as $key) {
            if (!is_array(LlmWritingGrader::cache()->get(LlmWritingGrader::stepKey($this->submission['id'], $key)))) {
                $todo[] = $key;
            }
        }

        foreach ($todo ? $grader->gradeMany($this->submission, $todo) : [] as $key => $result) {
            if ($result instanceof Throwable) {
                Log::error('ai_examiner.grading_failed', [
                    'submission' => $this->submission['id'],
                    'criterion' => $key,
                    'error' => $result->getMessage(),
                ]);
                LlmWritingGrader::cache()->put(LlmWritingGrader::stepKey($this->submission['id'], $key), ['error' => $result->getMessage()], 3600);
            } else {
                LlmWritingGrader::cache()->put(LlmWritingGrader::stepKey($this->submission['id'], $key), $result, $ttl);
            }
        }

        // Đủ 4 tiêu chí thì tổng hợp luôn trong job này (không chờ worker nhặt job mới)
        if (LlmWritingGrader::allCriteriaDone($this->submission)
            && LlmWritingGrader::cache()->add(LlmWritingGrader::stepKey($this->submission['id'], 'summary_dispatched'), true, 3600)) {
            (new GradeWritingSummary($this->submission))->handle($assembler, $summary);
        }
    }

    public function failed(Throwable $e): void
    {
        Log::error('ai_examiner.grading_failed', ['submission' => $this->submission['id'], 'error' => $e->getMessage()]);
        foreach (array_keys(config('ai_examiner.writing.criteria.' . $this->submission['task'])) as $key) {
            $k = LlmWritingGrader::stepKey($this->submission['id'], $key);
            if (!is_array(LlmWritingGrader::cache()->get($k))) {
                LlmWritingGrader::cache()->put($k, ['error' => $e->getMessage()], 3600);
            }
        }
    }
}
