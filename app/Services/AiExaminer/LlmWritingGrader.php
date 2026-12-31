<?php

namespace App\Services\AiExaminer;

use App\Jobs\AiExaminer\GradeWritingCriterion;
use App\Jobs\AiExaminer\GradeWritingSummary;
use App\Services\AiExaminer\Llm\ResultAssembler;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

/**
 * Bộ chấm thật theo Grading Checklist của EDTIKA.
 *  - 4 job GradeWritingCriterion (mỗi tiêu chí lớn 1 job, chạy song song nếu có ≥ 2 worker)
 *  - job cuối xong sẽ dispatch GradeWritingSummary (kế hoạch cải thiện + bài sửa)
 *  - status() đọc cache từng bước; result() ghép RESULT khi xong.
 *
 * Bật: AI_EXAMINER_DRIVER=llm (+ AI_EXAMINER_LLM_API_KEY, queue worker).
 */
class LlmWritingGrader implements WritingGraderInterface
{
    public const SUMMARY = 'summary';

    public function __construct(private ResultAssembler $assembler)
    {
    }

    public static function cache(): Repository
    {
        return Cache::store(config('ai_examiner.llm.cache_store'));
    }

    public static function stepKey(string $submissionId, string $step): string
    {
        return "ai_examiner:writing:$submissionId:$step";
    }

    /** Giữ tên cũ cho các chỗ gọi trước đây */
    public static function criterionKey(string $submissionId, string $criterion): string
    {
        return self::stepKey($submissionId, $criterion);
    }

    public static function dispatchJob($job): void
    {
        if (config('queue.default') === 'sync') {
            // Không có queue worker: chạy sau khi đã trả response để không treo request nộp bài
            dispatch($job)->afterResponse();
        } else {
            dispatch($job->onQueue(config('ai_examiner.llm.queue')));
        }
    }

    public function submit(array $submission): array
    {
        $submission['job_id'] = 'llm_' . $submission['id'];
        $submission['status'] = 'processing';

        // Chỉ gửi sang job các trường cần thiết
        $payload = array_intersect_key($submission, array_flip(['id', 'task', 'prompt', 'essay', 'chart_url', 'task_type']));

        foreach (array_keys(config('ai_examiner.writing.criteria.' . $submission['task'])) as $key) {
            self::dispatchJob(new GradeWritingCriterion($payload, $key));
        }

        return $submission;
    }

    /**
     * Gọi sau khi 1 tiêu chí chấm xong: nếu đã đủ 4 tiêu chí thì dispatch bước tổng hợp (đúng 1 lần).
     */
    public static function afterCriterion(array $payload): void
    {
        foreach (array_keys(config('ai_examiner.writing.criteria.' . $payload['task'])) as $key) {
            $stored = self::cache()->get(self::stepKey($payload['id'], $key));
            if (!is_array($stored) || isset($stored['error'])) {
                return;
            }
        }
        if (self::cache()->add(self::stepKey($payload['id'], 'summary_dispatched'), true, 3600)) {
            if (config('queue.default') === 'sync') {
                // Đang chạy sau response (không có worker): chạy luôn, không đăng ký thêm afterResponse.
                // Lỗi ở bước tổng hợp đã được ghi qua failed(), không để nó làm hỏng job tiêu chí.
                try {
                    dispatch_sync(new GradeWritingSummary($payload));
                } catch (\Throwable $e) {
                    report($e);
                }
            } else {
                self::dispatchJob(new GradeWritingSummary($payload));
            }
        }
    }

    public function status(array $submission): array
    {
        $items = [];
        $done = 0;
        $error = null;

        $steps = config('ai_examiner.writing.criteria.' . $submission['task']);
        $steps[self::SUMMARY] = ['name' => 'Kế hoạch cải thiện & bài sửa'];

        foreach ($steps as $key => $step) {
            $stored = self::cache()->get(self::stepKey($submission['id'], $key));
            $state = 'processing';
            if (is_array($stored) && isset($stored['error'])) {
                if ($key === self::SUMMARY) {
                    // Bước tổng hợp lỗi không chặn kết quả: vẫn hiện điểm và nhận xét
                    $state = 'done';
                    $done++;
                } else {
                    $state = 'failed';
                    $error = ['code' => 'grading_failed', 'message' => 'Chưa chấm được tiêu chí ' . $step['name'] . '. Vui lòng nộp lại sau ít phút.'];
                }
            } elseif (is_array($stored)) {
                $state = 'done';
                $done++;
            }
            $items[] = ['key' => $key, 'name' => $step['name'], 'status' => $state];
        }

        $total = count($items);
        $elapsed = max(0, microtime(true) - (float)($submission['created_at'] ?? microtime(true)));
        // Thanh tiến trình: phần đã xong + phần "đang chạy" ước lượng theo thời gian
        $progress = $done >= $total ? 100 : (int)min(95, round($done / $total * 100 + min(20, $elapsed / 4)));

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
        $resultKey = self::stepKey($submission['id'], 'result');
        if ($cached = self::cache()->get($resultKey)) {
            return $cached;
        }

        $graded = [];
        foreach (array_keys(config('ai_examiner.writing.criteria.' . $submission['task'])) as $key) {
            $graded[$key] = self::cache()->get(self::stepKey($submission['id'], $key));
        }
        $summary = self::cache()->get(self::stepKey($submission['id'], self::SUMMARY));
        $summary = is_array($summary) && !isset($summary['error']) ? $summary : null;

        $result = $this->assembler->assemble($submission, $graded, $summary['output'] ?? null, $summary['scored'] ?? null);
        self::cache()->put($resultKey, $result, (int)config('ai_examiner.llm.cache_ttl'));

        return $result;
    }
}
