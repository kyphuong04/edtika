<?php

namespace App\Console\Commands;

use App\Services\AiExaminer\Llm\LlmClient;
use App\Services\AiExaminer\LlmWritingGrader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Kiểm tra nhanh cấu hình chấm AI trên server: driver, key, hàng đợi, bảng jobs, worker, cache, gọi thử API.
 * Dùng khi bài bị kẹt ở màn "đang chấm".
 */
class AiExaminerDoctor extends Command
{
    protected $signature = 'ai-examiner:doctor {--ping : Gọi thử API 1 request rất nhỏ (tốn < $0.001)}';

    protected $description = 'Kiểm tra cấu hình chấm Writing bằng AI (queue, worker, cache, API key)';

    public function handle(): int
    {
        $ok = true;
        $line = function (bool $pass, string $label, string $detail = '') use (&$ok) {
            $ok = $ok && $pass;
            $this->line(($pass ? '<info>  OK </info>' : '<error> LỖI </error>') . " $label" . ($detail !== '' ? " — $detail" : ''));
        };
        $warn = fn (string $label, string $detail = '') => $this->line("<comment>  !! </comment> $label" . ($detail !== '' ? " — $detail" : ''));

        $llm = config('ai_examiner.llm');
        $line(config('ai_examiner.driver') === 'llm', 'AI_EXAMINER_DRIVER', (string)config('ai_examiner.driver') . ' (cần llm)');
        $key = (string)($llm['api_key'] ?? '');
        $line($key !== '', 'AI_EXAMINER_LLM_API_KEY', $key !== '' ? 'có (…' . substr($key, -4) . ')' : 'chưa đặt');
        $this->line('       profile=' . ($llm['profile'] ?? '?') . ', dispatch=' . ($llm['dispatch'] ?? '?') . ', queue=' . $llm['queue']);

        $conn = config('queue.default');
        $line($conn !== 'sync', 'QUEUE_CONNECTION', $conn . ($conn === 'sync' ? ' (chấm chạy trong request web → dễ timeout; nên dùng database)' : ''));

        if ($conn === 'database') {
            $table = config('queue.connections.database.table', 'jobs');
            $hasTable = Schema::hasTable($table);
            $line($hasTable, "Bảng $table", $hasTable ? 'có' : 'chưa có → php artisan queue:table && php artisan migrate');

            $retryAfter = (int)config('queue.connections.database.retry_after');
            $line($retryAfter > 600, 'queue.connections.database.retry_after', "$retryAfter giây (cần > 600, nếu không job đang chấm bị nhặt lại → chấm trùng)");

            if ($hasTable) {
                $now = time();
                $pending = DB::table($table)->where('queue', $llm['queue'])->whereNull('reserved_at')->get(['id', 'attempts', 'created_at']);
                $running = DB::table($table)->where('queue', $llm['queue'])->whereNotNull('reserved_at')->get(['id', 'attempts', 'reserved_at']);
                $oldest = $pending->min('created_at');
                $this->line('       Job chờ: ' . $pending->count() . ($oldest ? ' (lâu nhất ' . ($now - $oldest) . ' giây)' : '') . ', đang chạy: ' . $running->count());
                if ($oldest && $now - $oldest > 90) {
                    $line(false, 'Worker', 'có job chờ quá 90 giây → worker KHÔNG chạy hoặc không nghe queue "' . $llm['queue'] . '". Lệnh worker phải có --queue=' . $llm['queue']);
                }
                $other = DB::table($table)->where('queue', '!=', $llm['queue'])->count();
                if ($other) {
                    $warn("Có $other job ở queue khác", 'nếu là job chấm cũ thì worker đang nghe sai queue');
                }
                foreach ($running as $r) {
                    if ($now - $r->reserved_at > 600) {
                        $warn("Job #{$r->id} đang chạy " . ($now - $r->reserved_at) . ' giây', 'có thể worker đã bị kill giữa chừng');
                    }
                }
            }
        }

        if (Schema::hasTable('failed_jobs')) {
            $failed = DB::table('failed_jobs')->where('payload', 'like', '%AiExaminer%')->orderByDesc('id')->limit(3)->get(['id', 'failed_at', 'exception']);
            if ($failed->count()) {
                $warn('Job chấm thất bại gần đây (failed_jobs)');
                foreach ($failed as $f) {
                    $this->line("       #{$f->id} {$f->failed_at}: " . mb_substr(strtok((string)$f->exception, "\n"), 0, 220));
                }
            }
        }

        try {
            $probe = 'ai_examiner:doctor:' . uniqid();
            LlmWritingGrader::cache()->put($probe, ['x' => 1], 60);
            $read = LlmWritingGrader::cache()->get($probe);
            LlmWritingGrader::cache()->forget($probe);
            $line(is_array($read), 'Cache ' . ($llm['cache_store'] ?: config('cache.default')), 'đọc/ghi');
        } catch (Throwable $e) {
            $line(false, 'Cache', $e->getMessage());
        }
        if (($llm['cache_store'] ?: config('cache.default')) === 'file') {
            $warn('Cache file', 'web và worker phải chạy cùng user để đọc được file của nhau (storage/framework/cache)');
        }

        if ($this->option('ping') && $key !== '') {
            try {
                $t = microtime(true);
                $r = app(LlmClient::class)->json('Trả lời JSON.', [['type' => 'text', 'text' => 'Trả về {"ok": true}.']],
                    ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean']], 'required' => ['ok'], 'additionalProperties' => false],
                    'ping', ['model' => 'claude-haiku-5-5', 'effort' => 'low']);
                $line(!empty($r['data']['ok']), 'Gọi API', $r['model'] . ', ' . round(microtime(true) - $t, 1) . ' giây');
            } catch (Throwable $e) {
                $line(false, 'Gọi API', mb_substr($e->getMessage(), 0, 300));
            }
        }

        $this->newLine();
        $this->line($ok ? '<info>Không thấy lỗi cấu hình.</info>' : '<error>Có lỗi ở trên — sửa rồi chạy lại.</error>');

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
