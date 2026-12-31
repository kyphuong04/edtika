<?php

namespace App\Jobs\AiExaminer;

use App\Services\AiExaminer\Llm\CriterionGrader;
use App\Services\AiExaminer\LlmWritingGrader;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Chấm 1 tiêu chí lớn của 1 bài Writing theo Grading Checklist. */
class GradeWritingCriterion implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 300;
    public array $backoff = [10];

    public function __construct(public array $submission, public string $criterion)
    {
    }

    public function handle(CriterionGrader $grader): void
    {
        $key = LlmWritingGrader::stepKey($this->submission['id'], $this->criterion);
        if (!is_array(LlmWritingGrader::cache()->get($key))) {
            try {
                $result = $grader->grade($this->submission, $this->criterion);
            } catch (Throwable $e) {
                // Chạy không qua queue worker (sync / afterResponse): worker sẽ không gọi failed()
                if (!$this->job) {
                    $this->failed($e);

                    return;
                }
                throw $e;
            }
            LlmWritingGrader::cache()->put($key, $result, (int)config('ai_examiner.llm.cache_ttl'));
        }

        LlmWritingGrader::afterCriterion($this->submission);
    }

    public function failed(Throwable $e): void
    {
        Log::error('ai_examiner.grading_failed', [
            'submission' => $this->submission['id'],
            'criterion' => $this->criterion,
            'error' => $e->getMessage(),
        ]);

        LlmWritingGrader::cache()->put(
            LlmWritingGrader::stepKey($this->submission['id'], $this->criterion),
            ['error' => $e->getMessage()],
            3600
        );
    }
}
