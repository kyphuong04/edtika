<?php

namespace App\Services\AiExaminer\Llm;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Chấm 1 tiêu chí lớn bằng LLM và chuẩn hoá kết quả.
 *
 * Trả về:
 * [
 *   'key' => 'ta', 'group' => 'TR_TA', 'band' => 6.0,
 *   'comment' => ['KL' => .., 'ĐM' => .., 'HC' => .., 'CT' => ..],
 *   'subs' => ['TA1' => ['level' => 'proficient', 'comment' => '...'], ...],
 *   'errors' => [ ['sub_code','severity','anchor','correction','title','description','explanation','suggestion'], ...],
 *   'usage' => [...], 'model' => '...',
 * ]
 */
class CriterionGrader
{
    public function __construct(
        private LlmClient $client,
        private PromptBuilder $prompts,
        private TrainingSet $training,
    ) {
    }

    /**
     * @param array $submission ['task','prompt','essay','chart_url'?, 'chart_path'?, 'task_type'?]
     * @param array $exclude    essay_id loại khỏi bài mẫu (đánh giá leave-one-out)
     */
    public function grade(array $submission, string $key, array $exclude = []): array
    {
        $task = (int)$submission['task'];
        // Vị trí lỗi tính trên bài GỐC (giao diện highlight trên bài gốc, có thể chứa \r\n);
        // bản chuẩn hoá chỉ dùng để hiển thị trong prompt.
        $original = (string)$submission['essay'];
        $submission['essay'] = EssayStats::normalize($original);
        $stats = EssayStats::make($submission['essay'], (string)$submission['prompt']);
        $taskType = $submission['task_type'] ?? $this->training->guessTaskType($task, (string)$submission['prompt']);
        $withCharts = $task === 1 && in_array($key, ['ta', 'tr'], true);

        $examples = $this->training->examplesFor($task, (string)$submission['prompt'], $taskType, (int)config('ai_examiner.llm.examples', 3), $exclude);

        $parts = [['type' => 'text', 'text' => $this->prompts->rubricPart($key, $task), 'cache' => true]];
        foreach ($examples as $i => $example) {
            if ($withCharts && config('ai_examiner.llm.example_charts') && ($img = $this->imageFromPath($this->training->chartPath($example)))) {
                $parts[] = ['type' => 'text', 'text' => 'Biểu đồ của bài mẫu số ' . ($i + 1) . ':'];
                $parts[] = $img;
            }
            $parts[] = ['type' => 'text', 'text' => $this->prompts->exampleText($example, $key, $task, $i + 1)];
        }

        if ($withCharts) {
            $img = !empty($submission['chart_path'])
                ? $this->imageFromPath($submission['chart_path'])
                : $this->imageFromUrl($submission['chart_url'] ?? null);
            $parts[] = ['type' => 'text', 'text' => $img
                ? 'Biểu đồ của bài cần chấm (đối chiếu số liệu với ảnh này):'
                : 'LƯU Ý: không đọc được ảnh biểu đồ của bài cần chấm. Không kết luận số liệu đúng/sai; chỉ đánh giá cách chọn và trình bày số liệu.'];
            if ($img) {
                $parts[] = $img;
            }
        }

        $parts[] = ['type' => 'text', 'text' => $this->prompts->submissionText($submission, $key, $task, $stats, $taskType)];

        $response = $this->client->json($this->prompts->system(), $parts, $this->prompts->schema($key, $task));

        return $this->normalize($response, $key, $task, $original) + [
            'examples' => array_column($examples, 'essay_id'),
            'stats' => $stats,
        ];
    }

    private function normalize(array $response, string $key, int $task, string $essay): array
    {
        $data = $response['data'];
        $codes = CriteriaMap::subs($key, $task);

        $band = self::clampBand($data['band'] ?? null);

        $subs = [];
        foreach ($data['subs'] ?? [] as $s) {
            if (isset($codes[$s['code'] ?? '']) && !isset($subs[$s['code']])) {
                $subs[$s['code']] = [
                    'level' => in_array($s['level'] ?? '', CriteriaMap::LEVELS, true) ? $s['level'] : 'competent',
                    'comment' => self::stripCode(trim((string)($s['comment'] ?? ''))),
                ];
            }
        }
        foreach ($codes as $code => $_) {
            $subs[$code] ??= ['level' => 'competent', 'comment' => ''];
        }
        ksort($subs, SORT_NATURAL);

        $errors = [];
        foreach ($data['errors'] ?? [] as $e) {
            if (!isset($codes[$e['sub_code'] ?? ''])) {
                continue;
            }
            $anchor = trim((string)($e['anchor'] ?? ''));
            [$start, $end] = EssayStats::locate($essay, $anchor);
            if ($start === null) {
                Log::info('ai_examiner.anchor_not_found', ['criterion' => $key, 'anchor' => Str::limit($anchor, 120)]);
            }
            $errors[] = [
                'sub_code' => $e['sub_code'],
                'severity' => in_array($e['severity'] ?? '', CriteriaMap::SEVERITIES, true) ? $e['severity'] : 'Minor',
                'anchor' => $start !== null ? mb_substr($essay, $start, $end - $start) : $anchor,
                'start' => $start,
                'end' => $end,
                'correction' => (string)($e['correction'] ?? ''),
                'title' => (string)($e['title'] ?? ''),
                'description' => (string)($e['description'] ?? ''),
                'explanation' => (string)($e['explanation'] ?? ''),
                'suggestion' => (string)($e['suggestion'] ?? ''),
            ];
        }

        $c = $data['comment'] ?? [];

        return [
            'key' => $key,
            'group' => CriteriaMap::datasetGroup($key),
            'band' => $band,
            'comment' => [
                'KL' => (string)($c['KL'] ?? ''),
                'ĐM' => (string)($c['DM'] ?? $c['ĐM'] ?? ''),
                'HC' => (string)($c['HC'] ?? ''),
                'CT' => (string)($c['CT'] ?? ''),
            ],
            'subs' => $subs,
            'errors' => $errors,
            'notes' => (string)($data['notes'] ?? ''),
            'usage' => $response['usage'] ?? [],
            'model' => $response['model'] ?? null,
        ];
    }

    public static function clampBand($value): float
    {
        $v = is_numeric($value) ? (float)$value : 5.0;

        return max(0.0, min(9.0, round($v * 2) / 2));
    }

    private static function stripCode(string $s): string
    {
        return preg_replace('/^(TA|TR|CC|LR|GRA)\d\s*:\s*/u', '', $s);
    }

    private function imageFromPath(?string $path): ?array
    {
        if (!$path || !is_file($path)) {
            return null;
        }
        $mime = mime_content_type($path) ?: 'image/png';
        if (!in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true)) {
            return null; // SVG… không gửi được cho LLM
        }

        return ['type' => 'image', 'media_type' => $mime, 'data' => base64_encode(file_get_contents($path))];
    }

    private function imageFromUrl(?string $url): ?array
    {
        if (!$url) {
            return null;
        }

        // Ảnh nằm trên chính server: đọc file trực tiếp (chỉ trong public/ hoặc storage/app/public, chống ../)
        $path = rawurldecode(parse_url($url, PHP_URL_PATH) ?: '');
        $roots = [public_path(), storage_path('app/public')];
        foreach ([public_path(ltrim($path, '/')), storage_path('app/public/' . ltrim(Str::after($path, '/storage/'), '/'))] as $candidate) {
            $real = realpath($candidate);
            if ($real && collect($roots)->contains(fn ($root) => ($r = realpath($root)) && str_starts_with($real, $r . DIRECTORY_SEPARATOR))
                && ($img = $this->imageFromPath($real))) {
                return $img;
            }
        }

        // Tải ảnh từ xa: chỉ host của chính site hoặc host được cho phép (chống SSRF — chart_url do người dùng gửi)
        $host = parse_url($url, PHP_URL_HOST);
        $allowed = array_filter(array_merge([parse_url((string)config('app.url'), PHP_URL_HOST)], (array)config('ai_examiner.llm.chart_hosts', [])));
        if (!Str::startsWith($url, 'https://') || !$host || !in_array($host, $allowed, true)) {
            return null;
        }

        try {
            $res = Http::timeout(20)->get($url);
            $mime = strtok((string)$res->header('Content-Type'), ';');
            if ($res->successful() && in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true)) {
                return ['type' => 'image', 'media_type' => $mime, 'data' => base64_encode($res->body())];
            }
        } catch (\Throwable $e) {
            Log::warning('ai_examiner.chart_fetch_failed', ['url' => $url, 'error' => $e->getMessage()]);
        }

        return null;
    }
}
