<?php

namespace App\Services\AiExaminer;

use App\Jobs\AiExaminer\GradeWritingCriterion;
use App\Services\AiExaminer\Llm\ResultAssembler;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

/**
 * Bộ chấm thật: mỗi tiêu chí lớn là 1 job (chạy song song nếu có ≥ 2 queue worker),
 * kết quả từng tiêu chí lưu cache; khi đủ 4 tiêu chí thì ghép thành RESULT.
 *
 * Bật: AI_EXAMINER_DRIVER=llm (+ AI_EXAMINER_LLM_API_KEY, queue worker).
 */
class LlmWritingGrader implements WritingGraderInterface
{
    public function __construct(private ResultAssembler $assembler)
    {
    }

    public static function cache(): Repository
    {
        return Cache::store(config('ai_examiner.llm.cache_store'));
    }

    public static function criterionKey(string $submissionId, string $criterion): string
    {
        return "ai_examiner:writing:$submissionId:$criterion";
    }

    public function submit(array $submission): array
    {
        $submission['job_id'] = 'llm_' . $submission['id'];
        $submission['status'] = 'processing';

        // Chỉ gửi sang job các trường cần thiết
        $payload = array_intersect_key($submission, array_flip(['id', 'task', 'prompt', 'essay', 'chart_url', 'task_type']));

        foreach (array_keys(config('ai_examiner.writing.criteria.' . $submission['task'])) as $key) {
            $job = new GradeWritingCriterion($payload, $key);

            if (config('queue.default') === 'sync') {
                // Không có queue worker: chạy sau khi đã trả response để không treo request nộp bài
                dispatch($job)->afterResponse();
            } else {
                dispatch($job->onQueue(config('ai_examiner.llm.queue')));
            }
        }

        return $submission;
    }

    public function status(array $submission): array
    {
        $items = [];
        $done = 0;
        $error = null;

        foreach (config('ai_examiner.writing.criteria.' . $submission['task']) as $key => $criterion) {
            $stored = self::cache()->get(self::criterionKey($submission['id'], $key));
            $state = 'processing';
            if (is_array($stored) && isset($stored['error'])) {
                $state = 'failed';
                $error = ['code' => 'grading_failed', 'message' => 'Chưa chấm được tiêu chí ' . $criterion['name'] . '. Vui lòng nộp lại sau ít phút.'];
            } elseif (is_array($stored)) {
                $state = 'done';
                $done++;
            }
            $items[] = ['key' => $key, 'name' => $criterion['name'], 'status' => $state];
        }

        $total = count($items);
        $elapsed = max(0, microtime(true) - (float)($submission['created_at'] ?? microtime(true)));
        // Thanh tiến trình: phần đã xong + phần "đang chạy" ước lượng theo thời gian (~60s / bài)
        $progress = $done >= $total ? 100 : (int)min(95, round($done / $total * 100 + min(20, $elapsed / 3)));

        return [
            'status' => $error ? 'failed' : ($done >= $total ? 'done' : 'processing'),
            'progress' => max(6, $progress),
            'done' => $done,
            'total' => $total,
            'criteria' => $items,
            'error' => $error,
        ];
    }

    public function result(array $submission): array
    {
        $resultKey = "ai_examiner:writing:{$submission['id']}:result";
        if ($cached = self::cache()->get($resultKey)) {
            return $cached;
        }

        $graded = [];
        foreach (array_keys(config('ai_examiner.writing.criteria.' . $submission['task'])) as $key) {
            $graded[$key] = self::cache()->get(self::criterionKey($submission['id'], $key));
        }

        $result = $this->assembler->assemble($submission, $graded);
        self::cache()->put($resultKey, $result, (int)config('ai_examiner.llm.cache_ttl'));

        return $result;
    }
}
