<?php

namespace App\Services\AiExaminer;

use App\Jobs\AiExaminer\GradeWritingAll;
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

        if (config('ai_examiner.llm.dispatch', 'parallel') === 'jobs') {
            // Mỗi tiêu chí 1 job — chỉ nhanh khi có ≥4 worker chạy song song
            foreach (array_keys(config('ai_examiner.writing.criteria.' . $submission['task'])) as $key) {
                self::dispatchJob(new GradeWritingCriterion($payload, $key));
            }
        } else {
            // parallel (mặc định) / sequential: 1 job chấm cả bài rồi tổng hợp luôn — chạy tốt với 1 worker / cron
            self::dispatchJob(new GradeWritingAll($payload));
        }

        return $submission;
    }

    /**
     * Gọi sau khi 1 tiêu chí chấm xong: nếu đã đủ 4 tiêu chí thì dispatch bước tổng hợp (đúng 1 lần).
     */
    public static function allCriteriaDone(array $payload): bool
    {
        foreach (array_keys(config('ai_examiner.writing.criteria.' . $payload['task'])) as $key) {
            $stored = self::cache()->get(self::stepKey($payload['id'], $key));
            if (!is_array($stored) || isset($stored['error'])) {
                return false;
            }
        }

        return true;
    }

    public static function afterCriterion(array $payload): void
    {
        if (!self::allCriteriaDone($payload)) {
            return;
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

    /**
     * Bài mẫu Band 8 tạo khi học viên chọn "Band 8.0+" (band8_sample = on_demand).
     * Cache theo bài; khoá để không gọi API 2 lần khi bấm liên tiếp. Cập nhật luôn vào RESULT đã cache.
     * @return array|null sample ['text','marked','paragraphs','words'] hoặc null nếu tắt / chưa chấm xong
     */
    public function sampleBand8(array $submission): ?array
    {
        if (config('ai_examiner.llm.band8_sample', 'on_demand') === 'off') {
            return null;
        }
        $key = self::stepKey($submission['id'], 'band8');
        if ($cached = self::cache()->get($key)) {
            return $cached;
        }

        $lock = self::cache()->lock($key . ':lock', 120);
        if (!$lock->get()) {
            return null; // đang tạo ở request khác
        }
        try {
            $result = $this->result($submission);
            $out = app(\App\Services\AiExaminer\Llm\SummaryGrader::class)->band8($submission, $result['overall_band'] ?? null);
            $sample = $out['sample'];
            if (!$sample) {
                return null;
            }
            $sample += ['source' => 'band8'];
            self::cache()->put($key, $sample, (int)config('ai_examiner.llm.cache_ttl'));

            // Ghi vào RESULT đã cache để lần mở sau có sẵn
            $result['samples']['8.0'] = $sample;
            $result['sample_essays']['band8'] = $sample;
            $result['meta']['cost_usd'] = round(($result['meta']['cost_usd'] ?? 0) + ($out['cost_usd'] ?? 0), 5);
            self::cache()->put(self::stepKey($submission['id'], 'result'), $result, (int)config('ai_examiner.llm.cache_ttl'));

            return $sample;
        } finally {
            $lock->release();
        }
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
