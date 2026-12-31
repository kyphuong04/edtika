<?php

namespace App\Services\AiExaminer\Llm;

use Illuminate\Http\Client\PendingRequest;
use GuzzleHttp\Promise\Utils;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Gọi LLM và bắt buộc trả về JSON đúng schema.
 *
 * - anthropic: Messages API + Structured outputs (output_config.format = json_schema).
 *   Các model Claude hiện tại (Sonnet 5.x, Opus 5.x) luôn bật adaptive thinking và trả 400 nếu gửi
 *   temperature/top_p/top_k, ép dùng tool (tool_choice "tool"/"any") hoặc tắt thinking — nên client này
 *   không gửi các tham số đó. Độ sâu suy nghĩ chỉnh bằng output_config.effort.
 *   JSON nằm ở khối text cuối cùng; chỉ dùng khi stop_reason = end_turn.
 * - openai: Chat Completions + response_format json_schema.
 *
 * $parts: [['type' => 'text', 'text' => '...', 'cache' => bool], ['type' => 'image', 'media_type' => 'image/png', 'data' => base64]]
 */
class LlmClient
{
    public function __construct(private array $config = [])
    {
        $this->config = $config ?: config('ai_examiner.llm');
    }

    /**
     * @param array $options ['model' => …, 'effort' => …] — ghi đè cho request này (xem LlmSettings::for())
     * @return array{data: array, usage: array, model: string, requested_model: string}
     */
    public function json(string $system, array $parts, array $schema, string $schemaName = 'submit_grading', array $options = []): array
    {
        $prepared = $this->prepare($system, $parts, $schema, $schemaName, $options);
        $response = $this->http()->withHeaders($prepared['headers'])->post($prepared['url'], $prepared['body']);

        return $this->parse($prepared, $response);
    }

    /**
     * Gửi nhiều request CÙNG LÚC (bất đồng bộ) — dùng để chấm 4 tiêu chí song song trong 1 job,
     * không phụ thuộc số worker. $onEach được gọi NGAY khi từng request xong (để lưu kết quả và cập nhật
     * tiến độ từng mục), không chờ cả nhóm. Request lỗi mạng / 429 / 5xx được gửi lại tuần tự qua json() (có retry).
     *
     * @param array<string, array{0:string,1:array,2:array,3?:string,4?:array}> $calls key => [system, parts, schema, schemaName, options]
     * @param callable|null $onEach fn(string $key, array|\Throwable $result)
     * @return array<string, array|\Throwable> key => kết quả như json(), hoặc exception nếu vẫn lỗi
     */
    public function jsonMany(array $calls, ?callable $onEach = null): array
    {
        $prepared = $promises = $results = $retry = [];
        foreach ($calls as $key => $c) {
            $prepared[$key] = $this->prepare($c[0], $c[1], $c[2], $c[3] ?? 'submit_grading', $c[4] ?? []);
        }

        $timeout = (int)($this->config['timeout'] ?? 180);
        $done = function ($key, $result) use (&$results, $onEach) {
            $results[$key] = $result;
            if ($onEach) {
                $onEach($key, $result);
            }
        };

        foreach ($prepared as $key => $p) {
            $promises[$key] = Http::async()->timeout($timeout)->acceptJson()->withHeaders($p['headers'])
                ->post($p['url'], $p['body'])
                ->then(function ($response) use ($key, $p, $done, &$retry) {
                    if (!$response instanceof Response || $response->status() === 429 || $response->status() >= 500) {
                        $retry[] = $key; // gửi lại sau, tuần tự

                        return;
                    }
                    try {
                        $done($key, $this->parse($p, $response));
                    } catch (Throwable $e) {
                        $done($key, $e);
                    }
                }, function () use ($key, &$retry) {
                    $retry[] = $key;
                });
        }
        Utils::settle($promises)->wait();

        foreach ($prepared as $key => $p) {
            if (!array_key_exists($key, $results) && !in_array($key, $retry, true)) {
                $retry[] = $key;
            }
        }
        foreach ($retry as $key) {
            try {
                $done($key, $this->json($calls[$key][0], $calls[$key][1], $calls[$key][2], $calls[$key][3] ?? 'submit_grading', $calls[$key][4] ?? []));
            } catch (Throwable $e) {
                $done($key, $e);
            }
        }

        return $results;
    }

    /** Dựng URL, header, body cho 1 request (chưa gửi). */
    public function prepare(string $system, array $parts, array $schema, string $schemaName = 'submit_grading', array $options = []): array
    {
        if (empty($this->config['api_key'])) {
            throw new RuntimeException('Thiếu AI_EXAMINER_LLM_API_KEY.');
        }

        $model = $options['model'] ?? $this->config['model'];
        $effort = array_key_exists('effort', $options) ? $options['effort'] : ($this->config['effort'] ?? null);

        return ($this->config['provider'] ?? 'anthropic') === 'openai'
            ? $this->openaiRequest($system, $parts, $schema, $schemaName, $model)
            : $this->anthropicRequest($system, $parts, $schema, $model, $effort);
    }

    /** Đọc response thành ['data','usage','model','requested_model'] hoặc ném lỗi. */
    public function parse(array $prepared, Response $response): array
    {
        $result = $prepared['provider'] === 'openai'
            ? $this->openaiParse($response, $prepared['model'])
            : $this->anthropicParse($response, $prepared['model']);

        return $result + ['requested_model' => $prepared['model']];
    }

    private function http(): PendingRequest
    {
        return Http::timeout((int)($this->config['timeout'] ?? 180))
            ->retry((int)($this->config['retries'] ?? 2), 2000, function ($exception) {
                // Thử lại khi lỗi mạng, 429 (rate limit), 5xx/529 (quá tải)
                $status = optional($exception->response ?? null)->status();

                return $status === null || $status === 429 || $status >= 500;
            }, false)
            ->acceptJson();
    }

    private function anthropicRequest(string $system, array $parts, array $schema, string $model, ?string $effort): array
    {
        $content = array_map(function ($p) {
            return $p['type'] === 'image'
                ? ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $p['media_type'], 'data' => $p['data']]]
                : ['type' => 'text', 'text' => $p['text']] + (!empty($p['cache']) ? ['cache_control' => ['type' => 'ephemeral']] : []);
        }, $parts);

        $outputConfig = ['format' => ['type' => 'json_schema', 'schema' => $schema]];
        if (!empty($effort)) {
            $outputConfig['effort'] = $effort; // low | medium | high | xhigh | max
        }

        $body = [
            'model' => $model,
            // Thinking tính vào max_tokens → để dư chỗ
            'max_tokens' => (int)$this->config['max_output_tokens'],
            // system cố định giữa các request → cache để giảm chi phí
            'system' => [['type' => 'text', 'text' => $system, 'cache_control' => ['type' => 'ephemeral']]],
            'messages' => [['role' => 'user', 'content' => $content]],
            'output_config' => $outputConfig,
        ];
        // Chỉ gửi temperature khi cấu hình rõ (model đời cũ). Model Claude hiện tại trả 400 nếu có tham số này.
        if (isset($this->config['temperature']) && $this->config['temperature'] !== null && $this->config['temperature'] !== '') {
            $body['temperature'] = (float)$this->config['temperature'];
        }

        return [
            'provider' => 'anthropic',
            'model' => $model,
            'url' => rtrim($this->config['base_url'] ?: 'https://api.anthropic.com', '/') . '/v1/messages',
            'headers' => [
                'x-api-key' => $this->config['api_key'],
                'anthropic-version' => $this->config['anthropic_version'] ?? '2023-06-01',
            ],
            'body' => $body,
        ];
    }

    private function anthropicParse(Response $response, string $model): array
    {
        if ($response->failed()) {
            throw new RuntimeException('Anthropic API ' . $response->status() . ': ' . mb_substr($response->body(), 0, 500));
        }

        $body = $response->json();
        $stop = $body['stop_reason'] ?? null;
        if ($stop === 'max_tokens') {
            throw new RuntimeException('LLM output bị cắt (max_tokens). Tăng ai_examiner.llm.max_output_tokens.');
        }
        if ($stop === 'refusal') {
            throw new RuntimeException('LLM từ chối trả lời (stop_reason=refusal).');
        }

        // JSON nằm ở khối text cuối cùng (khối trước có thể là thinking)
        $data = null;
        foreach (array_reverse($body['content'] ?? []) as $block) {
            if (($block['type'] ?? null) === 'text') {
                $data = json_decode(trim($block['text'] ?? ''), true);
                break;
            }
            if (($block['type'] ?? null) === 'tool_use') { // tương thích proxy/model cũ trả tool_use
                $data = $block['input'] ?? null;
                break;
            }
        }
        if (!is_array($data)) {
            throw new RuntimeException('Anthropic không trả JSON hợp lệ. stop_reason=' . ($stop ?? '?'));
        }

        return ['data' => $data, 'usage' => $body['usage'] ?? [], 'model' => $body['model'] ?? $model];
    }

    private function openaiRequest(string $system, array $parts, array $schema, string $name, string $model): array
    {
        $content = array_map(function ($p) {
            return $p['type'] === 'image'
                ? ['type' => 'image_url', 'image_url' => ['url' => "data:{$p['media_type']};base64,{$p['data']}"]]
                : ['type' => 'text', 'text' => $p['text']];
        }, $parts);

        $body = [
            'model' => $model,
            'max_completion_tokens' => (int)$this->config['max_output_tokens'],
            'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => $name, 'schema' => $schema]],
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $content],
            ],
        ];
        if (isset($this->config['temperature']) && $this->config['temperature'] !== null && $this->config['temperature'] !== '') {
            $body['temperature'] = (float)$this->config['temperature'];
        }

        return [
            'provider' => 'openai',
            'model' => $model,
            'url' => rtrim($this->config['base_url'] ?: 'https://api.openai.com', '/') . '/v1/chat/completions',
            'headers' => ['Authorization' => 'Bearer ' . $this->config['api_key']],
            'body' => $body,
        ];
    }

    private function openaiParse(Response $response, string $model): array
    {
        if ($response->failed()) {
            throw new RuntimeException('OpenAI API ' . $response->status() . ': ' . mb_substr($response->body(), 0, 500));
        }

        $body = $response->json();
        $choice = $body['choices'][0] ?? [];
        if (($choice['finish_reason'] ?? null) === 'length') {
            throw new RuntimeException('LLM output bị cắt (length). Tăng ai_examiner.llm.max_output_tokens.');
        }
        $data = json_decode($choice['message']['content'] ?? '', true);
        if (!is_array($data)) {
            throw new RuntimeException('OpenAI trả JSON không hợp lệ.');
        }

        return ['data' => $data, 'usage' => $body['usage'] ?? [], 'model' => $body['model'] ?? $model];
    }
}
