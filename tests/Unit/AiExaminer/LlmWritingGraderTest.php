<?php

namespace Tests\Unit\AiExaminer;

use App\Jobs\AiExaminer\GradeWritingCriterion;
use App\Services\AiExaminer\Llm\CriteriaMap;
use App\Services\AiExaminer\Llm\EssayStats;
use App\Services\AiExaminer\Llm\PromptBuilder;
use App\Services\AiExaminer\Llm\TrainingSet;
use App\Services\AiExaminer\LlmWritingGrader;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class LlmWritingGraderTest extends TestCase
{
    private array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'cache.default' => 'array',
            'ai_examiner.llm.cache_store' => 'array',
            'ai_examiner.llm.api_key' => 'test-key',
            'ai_examiner.llm.provider' => 'anthropic',
            'ai_examiner.llm.examples' => 2,
        ]);
    }

    /** Giả lập Anthropic: trả tool_use theo tiêu chí được hỏi. */
    private function fakeAnthropic(callable $bandFor): void
    {
        Http::fake(function (Request $request) use ($bandFor) {
            $this->requests[] = $request->data();
            $schema = $request->data()['tools'][0]['input_schema'];
            $codes = $schema['properties']['subs']['items']['properties']['code']['enum'];
            $prefix = rtrim($codes[0], '1');

            $input = [
                'notes' => 'test',
                'band' => $bandFor($prefix),
                'comment' => ['KL' => "KL $prefix", 'DM' => "ĐM $prefix", 'HC' => "HC $prefix", 'CT' => "CT $prefix"],
                'subs' => array_map(fn ($c, $i) => ['code' => $c, 'level' => CriteriaMap::LEVELS[$i % 4], 'comment' => "$c: nhận xét"], $codes, array_keys($codes)),
                'errors' => [
                    ['sub_code' => $codes[0], 'severity' => 'Minor', 'anchor' => 'free education can help many people', 'correction' => 'x', 'title' => 'T', 'description' => 'd', 'explanation' => 'e', 'suggestion' => 's'],
                    ['sub_code' => $codes[1], 'severity' => 'Moderate', 'anchor' => 'UNIVERSITY EDUCATION is very important', 'correction' => 'y', 'title' => 'T2', 'description' => 'd', 'explanation' => 'e', 'suggestion' => 's'],
                    ['sub_code' => $codes[2], 'severity' => 'Minor', 'anchor' => 'không có trong bài', 'correction' => 'z', 'title' => 'T3', 'description' => 'd', 'explanation' => 'e', 'suggestion' => 's'],
                    ['sub_code' => 'XX9', 'severity' => 'Minor', 'anchor' => 'University', 'correction' => '', 'title' => '', 'description' => '', 'explanation' => '', 'suggestion' => ''],
                ],
            ];

            return Http::response([
                'model' => 'claude-test',
                'stop_reason' => 'tool_use',
                'content' => [['type' => 'tool_use', 'name' => 'submit_grading', 'input' => $input]],
                'usage' => ['input_tokens' => 1000, 'output_tokens' => 200],
            ]);
        });
    }

    private function essay(): string
    {
        return "University education is very important for young people because it can help them get a better job in the future. Some people believe that university should be free for all students. I partly agree with this idea because free education can help many people, but I think the government should not pay everything for everyone.\n\nFirstly, free university education can give more chances for poor students.";
    }

    public function test_dataset_loaded_and_examples_exclude_self(): void
    {
        $training = app(TrainingSet::class);
        $this->assertCount(11, $training->all(1));
        $this->assertCount(13, $training->all(2));

        $item = $training->all(2)[0];
        $examples = $training->examplesFor(2, $item['prompt'], $item['task_type'], 3, [$item['essay_id']]);
        $this->assertCount(3, $examples);
        $this->assertNotContains($item['essay_id'], array_column($examples, 'essay_id'));
        $this->assertNotNull($training->chartPath($training->all(1)[0]));
    }

    public function test_essay_stats_and_locate(): void
    {
        $essay = "Many citizens believe that the news and people’s lives are separate.\n\nThis is a waste of time.";
        $stats = EssayStats::make($essay, 'Some people think it is a waste of time to read the news.');
        $this->assertSame(17, $stats['words']);
        $this->assertSame(2, $stats['paragraphs']);
        $this->assertSame(5, $stats['copied_from_prompt']); // "is a waste of time"

        [$s, $e] = EssayStats::locate($essay, "people's lives"); // nháy thẳng vs nháy cong
        $this->assertSame('people’s lives', mb_substr($essay, $s, $e - $s));
        $this->assertSame([null, null], EssayStats::locate($essay, 'không tồn tại'));
    }

    public function test_split_rule_sentence(): void
    {
        [$why, $rule] = PromptBuilder::splitRule('Mạo từ a chỉ đi với danh từ số ít; jobs là số nhiều. Bỏ a trước danh từ số nhiều.');
        $this->assertSame('Mạo từ a chỉ đi với danh từ số ít; jobs là số nhiều.', $why);
        $this->assertSame('Bỏ a trước danh từ số nhiều.', $rule);
    }

    public function test_full_flow_task2(): void
    {
        // LR band 8 nhưng 3 lỗi LR / 67 từ ≥ 3/100 → guard hạ còn 6
        $this->fakeAnthropic(fn ($prefix) => ['TR' => 5, 'CC' => 7, 'LR' => 8, 'GRA' => 6][$prefix]);
        config(['queue.default' => 'database']); // có worker → job được đẩy vào queue
        Queue::fake();

        $grader = app(LlmWritingGrader::class);
        $submission = $grader->submit([
            'id' => 'aiw_test1', 'user_id' => 1, 'task' => 2,
            'prompt' => 'Some people think that university education should be free for everyone. To what extent do you agree or disagree?',
            'essay' => $this->essay(), 'chart_url' => null, 'created_at' => microtime(true),
        ]);

        Queue::assertPushed(GradeWritingCriterion::class, 4);
        $this->assertSame('processing', $grader->status($submission)['status']);

        foreach (['tr', 'cc', 'lr', 'gra'] as $key) {
            (new GradeWritingCriterion($submission, $key))->handle(app(\App\Services\AiExaminer\Llm\CriterionGrader::class));
        }

        $status = $grader->status($submission);
        $this->assertSame('done', $status['status']);
        $this->assertSame(100, $status['progress']);

        $result = $grader->result($submission);
        $this->assertSame(['tr', 'cc', 'gra', 'lr'], array_column($result['criteria'], 'key'));

        $bands = array_column($result['criteria'], 'band', 'key');
        $this->assertSame(6.0, $bands['lr']);
        $this->assertSame('lr_error_density_cap', $result['meta']['guards'][0]['rule']);
        $this->assertSame(6.0, $result['overall_band']); // (5+7+6+6)/4 = 6
        $this->assertSame('tr', $result['focus_criterion']);

        $tr = $result['criteria'][0];
        $this->assertSame('KL TR', $tr['summary']);
        $this->assertSame('ĐM TR', $tr['feedback']['ĐM']);
        $this->assertCount(4, $tr['sub_criteria']);
        $this->assertSame('proficient', $tr['sub_criteria'][0]['level']);
        $this->assertSame('nhận xét', $tr['sub_criteria'][0]['comment']); // bỏ tiền tố "TR1:"

        // Lỗi: mã lạ bị loại; anchor được định vị (kể cả khác hoa thường); số thứ tự theo vị trí trong bài
        $issues = collect($tr['sub_criteria'])->flatMap(fn ($s) => $s['issues'])->sortBy('no')->values();
        $this->assertCount(3, $issues);
        $this->assertSame(0, $issues[0]['start']);
        $this->assertSame('University education is very important', $issues[0]['anchor']);
        $this->assertSame(1, $issues[0]['no']);
        $this->assertNull($issues[2]['start']);

        // Prompt: có rubric, có bài mẫu, không lộ API key trong nội dung, schema đúng tiêu chí
        $first = $this->requests[0];
        $text = collect($first['messages'][0]['content'])->where('type', 'text')->pluck('text')->implode("\n");
        $this->assertStringContainsString('<bai_mau so="1">', $text);
        $this->assertStringContainsString('<bai_can_cham>', $text);
        $this->assertStringContainsString('Task Fulfillment', $text);
        $this->assertStringContainsString('Quy tắc viết nhận xét', $first['system'][0]['text']);
    }

    public function test_task1_ta_sends_chart_images_only_for_ta(): void
    {
        $this->fakeAnthropic(fn () => 6);
        $training = app(TrainingSet::class);
        $item = $training->all(1)[0];
        $grader = app(\App\Services\AiExaminer\Llm\CriterionGrader::class);
        $submission = ['task' => 1, 'prompt' => $item['prompt'], 'essay' => $item['essay'], 'chart_path' => $training->chartPath($item)];

        $grader->grade($submission, 'ta', [$item['essay_id']]);
        $grader->grade($submission, 'cc', [$item['essay_id']]);

        $images = fn ($req) => collect($req['messages'][0]['content'])->where('type', 'image')->count();
        $this->assertSame(3, $images($this->requests[0])); // 2 bài mẫu + bài cần chấm
        $this->assertSame(0, $images($this->requests[1]));
    }

    public function test_offsets_match_original_essay_with_crlf(): void
    {
        $this->fakeAnthropic(fn () => 6);
        $essay = str_replace("\n", "\r\n", $this->essay());
        $out = app(\App\Services\AiExaminer\Llm\CriterionGrader::class)
            ->grade(['task' => 2, 'prompt' => 'p', 'essay' => $essay], 'cc');

        foreach ($out['errors'] as $e) {
            if ($e['start'] !== null) {
                $this->assertSame($e['anchor'], mb_substr($essay, $e['start'], $e['end'] - $e['start']));
            }
        }
        // Prompt gửi đi đã chuẩn hoá xuống dòng
        $text = collect($this->requests[0]['messages'][0]['content'])->where('type', 'text')->pluck('text')->implode('');
        $this->assertStringNotContainsString("\r", $text);
    }

    public function test_failed_job_marks_status_failed(): void
    {
        Http::fake(['*' => Http::response(['error' => 'bad'], 400)]);
        $submission = ['id' => 'aiw_fail', 'task' => 2, 'prompt' => 'p', 'essay' => $this->essay(), 'created_at' => microtime(true)];

        // Chạy không qua worker → job tự ghi lỗi
        (new GradeWritingCriterion($submission, 'tr'))->handle(app(\App\Services\AiExaminer\Llm\CriterionGrader::class));

        $status = app(LlmWritingGrader::class)->status($submission);
        $this->assertSame('failed', $status['status']);
        $this->assertSame('failed', $status['criteria'][0]['status']);
    }
}
