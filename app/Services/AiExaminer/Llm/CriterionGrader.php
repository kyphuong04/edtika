<?php

namespace App\Services\AiExaminer\Llm;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Chấm 1 tiêu chí lớn bằng LLM theo Grading Checklist và chuẩn hoá kết quả.
 *
 * Trả về (chưa có band — band do ChecklistScorer tính khi đủ 4 tiêu chí):
 * [
 *   'key' => 'tr', 'group' => 'TR',
 *   'answers' => ['TR1-Q3' => ['option' => 2, 'evidence' => '…'], …],
 *   'errors'  => [['q_code','sub_code','paragraph','anchor','start','end','error_type','group','severity',
 *                  'classification','priority','title','explanation','fix_tip','correction'], …],
 *   'summary' => '…', 'overview' => ['KL','ĐM','HC','CT'], 'improvements' => [3 gạch],
 *   'subs' => ['TR1' => ['comment_lines' => [], 'goal','steps','model','why'], …],
 *   'usage' => [...], 'model' => '…', 'examples' => [...], 'stats' => [...]
 * ]
 */
class CriterionGrader
{
    public function __construct(
        private LlmClient $client,
        private PromptBuilder $prompts,
        private TrainingSet $training,
        private Checklist $checklist,
    ) {
    }

    /**
     * @param array $submission ['task','prompt','essay','chart_url'?, 'chart_path'?, 'task_type'?]
     * @param array $exclude    essay_id loại khỏi bài mẫu (đánh giá leave-one-out)
     * @return array{call: array, ctx: array} request đã dựng (chưa gửi) + ngữ cảnh để chuẩn hoá
     */
    public function prepare(array $submission, string $key, array $exclude = []): array
    {
        $task = (int)$submission['task'];
        $group = Checklist::group($key, $task);
        // Vị trí lỗi tính trên bài GỐC (giao diện highlight trên bài gốc, có thể chứa \r\n);
        // bản chuẩn hoá chỉ dùng để hiển thị trong prompt.
        $original = (string)$submission['essay'];
        $submission['essay'] = EssayStats::normalize($original);
        $stats = EssayStats::make($submission['essay'], (string)$submission['prompt']);
        $taskType = $submission['task_type'] ?? $this->training->guessTaskType($task, (string)$submission['prompt']);
        $withCharts = $task === 1 && $group === 'TA';

        $examples = $this->training->examplesFor($task, (string)$submission['prompt'], $taskType, (int)config('ai_examiner.llm.examples', 2), $exclude);

        $parts = [['type' => 'text', 'text' => $this->prompts->criterionPart($task, $group), 'cache' => true]];
        foreach ($examples as $i => $example) {
            $text = $this->prompts->exampleText($example, $group, $task, $i + 1);
            if ($text === '') {
                continue;
            }
            if ($withCharts && config('ai_examiner.llm.example_charts') && ($img = $this->imageFromPath($this->training->chartPath($example)))) {
                $parts[] = ['type' => 'text', 'text' => 'Biểu đồ của bài mẫu số ' . ($i + 1) . ':'];
                $parts[] = $img;
            }
            $parts[] = ['type' => 'text', 'text' => $text];
        }

        if ($withCharts) {
            $img = !empty($submission['chart_path'])
                ? $this->imageFromPath($submission['chart_path'])
                : $this->imageFromUrl($submission['chart_url'] ?? null);
            $parts[] = ['type' => 'text', 'text' => $img
                ? 'Biểu đồ của bài cần chấm (đối chiếu số liệu ở TA4-Q1 với ảnh này):'
                : 'LƯU Ý: không đọc được ảnh biểu đồ của bài cần chấm. TA4-Q1 chọn 0 và ghi "không kiểm chứng được số liệu"; TA1-Q3, TA3 chỉ xét theo đề bài.'];
            if ($img) {
                $parts[] = $img;
            }
        }

        $parts[] = ['type' => 'text', 'text' => $this->prompts->submissionText($submission, $group, $task, $stats, $taskType)];

        $settings = LlmSettings::for($key);

        return [
            'call' => [$this->prompts->system(), $parts, $this->prompts->schema($task, $group), 'submit_grading', $settings],
            'ctx' => compact('key', 'task', 'group', 'original', 'settings', 'examples', 'stats'),
        ];
    }

    /** Chuẩn hoá response của LLM thành kết quả 1 tiêu chí. */
    public function finish(array $ctx, array $response): array
    {
        return $this->normalize($response, $ctx['key'], $ctx['task'], $ctx['group'], $ctx['original'], $ctx['settings']) + [
            'examples' => array_column($ctx['examples'], 'essay_id'),
            'stats' => $ctx['stats'],
        ];
    }

    /** Chấm 1 tiêu chí (1 request). */
    public function grade(array $submission, string $key, array $exclude = []): array
    {
        $prepared = $this->prepare($submission, $key, $exclude);

        return $this->finish($prepared['ctx'], $this->client->json(...$prepared['call']));
    }

    /**
     * Chấm nhiều tiêu chí, gửi các request song song. $onEach(key, kết quả|Throwable) gọi ngay khi từng tiêu chí xong.
     *
     * @return array<string, array|\Throwable> key => kết quả, hoặc exception của tiêu chí đó
     */
    public function gradeMany(array $submission, array $keys, array $exclude = [], ?callable $onEach = null): array
    {
        $prepared = $calls = $results = [];
        $emit = function ($key, $result) use (&$results, $onEach) {
            $results[$key] = $result;
            if ($onEach) {
                $onEach($key, $result);
            }
        };
        foreach ($keys as $key) {
            try {
                $prepared[$key] = $this->prepare($submission, $key, $exclude);
                $calls[$key] = $prepared[$key]['call'];
            } catch (\Throwable $e) {
                $emit($key, $e);
            }
        }

        if ($calls) {
            $this->client->jsonMany($calls, function ($key, $response) use ($prepared, $emit) {
                try {
                    $emit($key, $response instanceof \Throwable ? $response : $this->finish($prepared[$key]['ctx'], $response));
                } catch (\Throwable $e) {
                    $emit($key, $e);
                }
            });
        }

        return $results;
    }

    private function normalize(array $response, string $key, int $task, string $group, string $essay, array $settings = []): array
    {
        $data = $response['data'];
        $questions = $this->checklist->questions($task, $group);
        $subCodes = $this->checklist->load($task)['criteria'][$group];

        // Câu trả lời Q: số thứ tự hợp lệ 0…n; thiếu Q nào thì đánh dấu thiếu (scorer coi như 0 và báo)
        $answers = [];
        foreach ($data['answers'] ?? [] as $a) {
            $q = $this->checklist->question($task, $a['code'] ?? '');
            if (!$q || ($q['criterion'] ?? null) !== $group || isset($answers[$q['code']])) {
                continue;
            }
            $option = (int)($a['option'] ?? 0);
            $answers[$q['code']] = [
                'option' => $option >= 0 && $option <= count($q['options']) ? $option : 0,
                'evidence' => trim((string)($a['evidence'] ?? '')),
            ];
        }
        $missing = array_values(array_diff(array_column($questions, 'code'), array_keys($answers)));
        foreach ($missing as $code) {
            $answers[$code] = ['option' => 0, 'evidence' => '', 'missing' => true];
        }
        if ($missing) {
            Log::warning('ai_examiner.missing_answers', ['criterion' => $group, 'codes' => $missing]);
        }

        $errors = [];
        foreach ($data['errors'] ?? [] as $e) {
            $q = $this->checklist->question($task, $e['q_code'] ?? '');
            if (!$q || $q['criterion'] !== $group || !in_array($q['sub'], $subCodes, true)) {
                continue;
            }
            $anchor = trim((string)($e['anchor'] ?? ''));
            [$start, $end] = EssayStats::locate($essay, $anchor);
            if ($start === null) {
                Log::info('ai_examiner.anchor_not_found', ['criterion' => $group, 'anchor' => Str::limit($anchor, 120)]);
            }
            $errors[] = [
                'q_code' => $q['code'],
                'sub_code' => $q['sub'],
                'paragraph' => (string)($e['paragraph'] ?? ''),
                'paragraph_index' => $start !== null ? EssayStats::paragraphIndex($essay, $start) : null,
                'anchor' => $start !== null ? mb_substr($essay, $start, $end - $start) : $anchor,
                'start' => $start,
                'end' => $end,
                'error_type' => (string)($e['error_type'] ?? ''),
                'group' => trim((string)($e['group'] ?? '')),
                'severity' => in_array($e['severity'] ?? '', CriteriaMap::SEVERITIES, true) ? $e['severity'] : 'Minor',
                'classification' => (string)($e['classification'] ?? 'Lỗi cần sửa'),
                'priority' => (string)($e['priority'] ?? 'Ưu tiên 3'),
                'title' => (string)($e['title'] ?? ''),
                'explanation' => (string)($e['explanation'] ?? ''),
                'fix_tip' => (string)($e['fix_tip'] ?? ''),
                'correction' => (string)($e['correction'] ?? ''),
            ];
        }

        $subs = [];
        foreach ($data['subs'] ?? [] as $s) {
            if (in_array($s['code'] ?? '', $subCodes, true) && !isset($subs[$s['code']])) {
                $subs[$s['code']] = [
                    'comment_lines' => array_values(array_filter(array_map(fn ($l) => self::stripBullet((string)$l), (array)($s['comment_lines'] ?? [])))),
                    'goal' => (string)($s['goal'] ?? ''),
                    'steps' => array_values(array_filter(array_map(fn ($l) => self::stripBullet((string)$l), (array)($s['steps'] ?? [])))),
                    'model' => (string)($s['model'] ?? ''),
                    'why' => (string)($s['why'] ?? ''),
                    'rules' => array_values(array_filter(array_map(fn ($l) => self::stripBullet((string)$l), (array)($s['rules'] ?? [])))),
                    // Câu gốc của mẫu → vị trí đoạn trong bài (mock: sampleRef [{p, t}])
                    'sample_refs' => array_values(array_filter(array_map(function ($t) use ($essay) {
                        [$start] = EssayStats::locate($essay, (string)$t);

                        return $start === null ? null : ['p' => EssayStats::paragraphIndex($essay, $start), 't' => trim((string)$t)];
                    }, (array)($s['model_source'] ?? [])))),
                ];
            }
        }
        foreach ($subCodes as $code) {
            $subs[$code] ??= ['comment_lines' => [], 'goal' => '', 'steps' => [], 'model' => '', 'why' => '', 'rules' => [], 'sample_refs' => []];
        }

        $o = $data['overview'] ?? [];

        return [
            'key' => $key,
            'group' => $group,
            'answers' => $answers,
            'missing_answers' => $missing,
            'errors' => $errors,
            'summary' => (string)($data['summary'] ?? ''),
            'overview' => [
                'KL' => (string)($o['KL'] ?? ''),
                'ĐM' => (string)($o['DM'] ?? $o['ĐM'] ?? ''),
                'HC' => (string)($o['HC'] ?? ''),
                'CT' => (string)($o['CT'] ?? ''),
            ],
            'brief' => [
                'KL' => (string)($data['brief']['KL'] ?? ''),
                'ĐM' => (string)($data['brief']['DM'] ?? ''),
                'HC' => (string)($data['brief']['HC'] ?? ''),
                'CT' => (string)($data['brief']['CT'] ?? ''),
            ],
            'improvements' => array_values(array_filter(array_map(fn ($l) => self::stripBullet((string)$l), (array)($data['improvements'] ?? [])))),
            'subs' => $subs,
            'notes' => (string)($data['notes'] ?? ''),
            'usage' => $response['usage'] ?? [],
            'model' => $response['model'] ?? null,
            'requested_model' => $response['requested_model'] ?? null,
            'effort' => $settings['effort'] ?? null,
            'cost_usd' => LlmSettings::cost($response['requested_model'] ?? null, $response['usage'] ?? []),
        ];
    }

    private static function stripBullet(string $s): string
    {
        return trim(preg_replace('/^\s*([-•*]|\d+[.)])\s*/u', '', $s));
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
            $res = Http::timeout(20)->withOptions(['allow_redirects' => false])->get($url);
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
