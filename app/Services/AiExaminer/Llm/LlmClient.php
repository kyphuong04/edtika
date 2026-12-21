<?php

namespace App\Services\AiExaminer\Llm;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Gọi LLM và bắt buộc trả về JSON đúng schema.
 * - anthropic: Messages API + tool_use (tool_choice ép gọi tool "submit_grading").
 * - openai:    Chat Completions + response_format json_schema (strict).
 *
 * $parts: [['type' => 'text', 'text' => '...'], ['type' => 'image', 'media_type' => 'image/png', 'data' => base64]]
 */
class LlmClient
{
    public function __construct(private array $config = [])
    {
        $this->config = $config ?: config('ai_examiner.llm');
    }

    /** @return array{data: array, usage: array, model: string} */
    public function json(string $system, array $parts, array $schema, string $schemaName = 'submit_grading'): array
    {
        if (empty($this->config['api_key'])) {
            throw new RuntimeException('Thiếu AI_EXAMINER_LLM_API_KEY.');
        }

        return match ($this->config['provider']) {
            'openai' => $this->openai($system, $parts, $schema, $schemaName),
            default => $this->anthropic($system, $parts, $schema, $schemaName),
        };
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

    private function anthropic(string $system, array $parts, array $schema, string $name): array
    {
        $content = array_map(function ($p) {
            return $p['type'] === 'image'
                ? ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $p['media_type'], 'data' => $p['data']]]
                : ['type' => 'text', 'text' => $p['text']] + (!empty($p['cache']) ? ['cache_control' => ['type' => 'ephemeral']] : []);
        }, $parts);

        $response = $this->http()
            ->withHeaders([
                'x-api-key' => $this->config['api_key'],
                'anthropic-version' => '2023-06-01',
            ])
            ->post(rtrim($this->config['base_url'] ?: 'https://api.anthropic.com', '/') . '/v1/messages', [
                'model' => $this->config['model'],
                'max_tokens' => (int)$this->config['max_output_tokens'],
                'temperature' => (float)$this->config['temperature'],
                // system cố định giữa các request → cache để giảm chi phí
                'system' => [['type' => 'text', 'text' => $system, 'cache_control' => ['type' => 'ephemeral']]],
                'tools' => [['name' => $name, 'description' => 'Trả kết quả chấm theo đúng schema.', 'input_schema' => $schema]],
                'tool_choice' => ['type' => 'tool', 'name' => $name],
                'messages' => [['role' => 'user', 'content' => $content]],
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Anthropic API ' . $response->status() . ': ' . mb_substr($response->body(), 0, 500));
        }

        $body = $response->json();
        foreach ($body['content'] ?? [] as $block) {
            if (($block['type'] ?? null) === 'tool_use') {
                if (($body['stop_reason'] ?? null) === 'max_tokens') {
                    throw new RuntimeException('LLM output bị cắt (max_tokens). Tăng ai_examiner.llm.max_output_tokens.');
                }

                return ['data' => $block['input'], 'usage' => $body['usage'] ?? [], 'model' => $body['model'] ?? $this->config['model']];
            }
        }

        throw new RuntimeException('Anthropic không trả tool_use. stop_reason=' . ($body['stop_reason'] ?? '?'));
    }

    private function openai(string $system, array $parts, array $schema, string $name): array
    {
        $content = array_map(function ($p) {
            return $p['type'] === 'image'
                ? ['type' => 'image_url', 'image_url' => ['url' => "data:{$p['media_type']};base64,{$p['data']}"]]
                : ['type' => 'text', 'text' => $p['text']];
        }, $parts);

        $response = $this->http()
            ->withToken($this->config['api_key'])
            ->post(rtrim($this->config['base_url'] ?: 'https://api.openai.com', '/') . '/v1/chat/completions', [
                'model' => $this->config['model'],
                'temperature' => (float)$this->config['temperature'],
                'max_completion_tokens' => (int)$this->config['max_output_tokens'],
                'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => $name, 'schema' => $schema]],
                'messages' => [
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user', 'content' => $content],
                ],
            ]);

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

        return ['data' => $data, 'usage' => $body['usage'] ?? [], 'model' => $body['model'] ?? $this->config['model']];
    }
}
