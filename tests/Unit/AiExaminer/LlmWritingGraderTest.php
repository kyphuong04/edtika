<?php

namespace Tests\Unit\AiExaminer;

use App\Jobs\AiExaminer\GradeWritingCriterion;
use App\Jobs\AiExaminer\GradeWritingSummary;
use App\Services\AiExaminer\Llm\CriterionGrader;
use App\Services\AiExaminer\Llm\EssayStats;
use App\Services\AiExaminer\Llm\TrainingSet;
use App\Services\AiExaminer\LlmWritingGrader;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Luồng chấm đầy đủ với API giả lập (không tốn token). */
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

    /**
     * Giả lập Anthropic. $options: Q code => option. Mọi Q khác trả 0 ("không câu nào đúng" → 8+).
     */
    private function fakeAnthropic(array $options = [], bool $summaryFails = false, array $failGroups = []): void
    {
        Http::fake(function (Request $request) use ($options, $summaryFails, $failGroups) {
            $data = $request->data();
            $this->requests[] = $data;
            $schema = $data['output_config']['format']['schema'];
            $text = collect($data['messages'][0]['content'] ?? [])->where('type', 'text')->pluck('text')->implode('');
            foreach ($failGroups as $g) {
                if (str_contains($text, 'TIÊU CHÍ ĐANG CHẤM: ' . $g)) {
                    return Http::response(['type' => 'error', 'error' => ['message' => 'bad request']], 400);
                }
            }

            if (array_keys($schema['properties']) === ['sample_band8']) {
                return $this->apiJson(['sample_band8' => "A band eight essay.\n\nWith two paragraphs."]);
            }

            if (isset($schema['properties']['priority_lines'])) {
                if ($summaryFails) {
                    return Http::response(['error' => 'overloaded'], 400);
                }

                $fix = fn ($i) => ['where' => "Body 1, câu $i", 'tag' => 'Mạo từ', 'original' => 'a jobs', 'fixed' => 'jobs', 'why' => 'Số nhiều.'];

                return $this->apiJson([
                    'priority_lines' => ['TR có band thấp nhất.', 'Chọn TR vì TR3 có 2 ý chưa giải thích.', 'Bắt đầu từ TR3.'],
                    'fixes' => array_map($fix, range(1, 6)),
                    'focus_plan' => [
                        'target' => 'Band 5 → 6',
                        'proposals' => [['title' => 'Giải thích ý', 'old' => 'a', 'new' => 'b', 'why' => 'c']],
                        'method' => ['Viết lại Body 2 (10 phút)'],
                        'exercises' => [['title' => 'Bài 1', 'items' => ['x'], 'answers' => ['y']]],
                    ],
                    'resources' => [['title' => 'Grammar self-check', 'subtitle' => 'a/an/the'], ['title' => 'R2', 'subtitle' => ''], ['title' => 'R3', 'subtitle' => ''], ['title' => 'R4', 'subtitle' => ''], ['title' => 'R5', 'subtitle' => '']],
                    'sample' => "University education **matters** for young people.\n\nSecond **paragraph**.",
                    'sample_band8' => "A band eight essay.\n\nWith two paragraphs.",
                ]);
            }

            $props = $schema['properties'];
            $qCodes = $props['answers']['items']['properties']['code']['enum'];
            $errorQ = $props['errors']['items']['properties']['q_code']['enum'];
            $subCodes = $props['subs']['items']['properties']['code']['enum'];
            $first = $errorQ[1] ?? $errorQ[0];

            return $this->apiJson([
                'notes' => 'test',
                'answers' => array_map(fn ($c) => ['code' => $c, 'option' => $options[$c] ?? 0, 'evidence' => "ev $c"], $qCodes),
                'errors' => [
                    $this->error($first, 'University education is very important', 'Moderate', 'Ưu tiên 1'),
                    $this->error($first, 'free education can help many people', 'Minor', 'Ưu tiên 3'),
                    $this->error($first, 'không có trong bài', 'Minor', 'Ưu tiên 3'),
                    $this->error('XX9-Q9', 'University', 'Minor', 'Ưu tiên 3'),
                ],
                'summary' => 'Tóm tắt ' . $subCodes[0],
                'overview' => ['KL' => 'KL', 'DM' => 'ĐM', 'HC' => 'HC', 'CT' => 'CT'],
                'brief' => ['KL' => 'kl', 'DM' => 'đm', 'HC' => 'hc', 'CT' => 'ct'],
                'improvements' => ['- việc 1', 'việc 2', 'việc 3'],
                'subs' => array_map(fn ($c) => ['code' => $c, 'comment_lines' => ["• $c dòng 1", "$c dòng 2"], 'goal' => 'Mục tiêu', 'steps' => ['1. bước'], 'model' => 'mẫu', 'why' => 'vì',
                    'rules' => ['- quy tắc'], 'model_source' => ['Firstly, free university education can give more chances for poor students.']], $subCodes),
            ]);
        });
    }

    /** Phản hồi Structured outputs: khối thinking rồi khối text chứa JSON. */
    private function apiJson(array $input)
    {
        return Http::response([
            'model' => 'claude-test',
            'stop_reason' => 'end_turn',
            'content' => [
                ['type' => 'thinking', 'thinking' => '…'],
                ['type' => 'text', 'text' => json_encode($input, JSON_UNESCAPED_UNICODE)],
            ],
            'usage' => ['input_tokens' => 1000, 'output_tokens' => 200],
        ]);
    }

    private function error(string $q, string $anchor, string $severity, string $priority): array
    {
        return ['q_code' => $q, 'paragraph' => 'Introduction', 'anchor' => $anchor, 'error_type' => 'loại', 'group' => '', 'severity' => $severity,
            'classification' => 'Lỗi cần sửa', 'priority' => $priority, 'title' => 'T', 'explanation' => 'e', 'fix_tip' => 'f', 'correction' => 'c'];
    }

    private function essay(): string
    {
        return "University education is very important for young people because it can help them get a better job in the future. Some people believe that university should be free for all students. I partly agree with this idea because free education can help many people, but I think the government should not pay everything for everyone.\n\nFirstly, free university education can give more chances for poor students.";
    }

    private function submission(string $id, string $essay = null): array
    {
        return [
            'id' => $id, 'user_id' => 1, 'task' => 2,
            'prompt' => 'Some people think that university education should be free for everyone. To what extent do you agree or disagree?',
            'essay' => $essay ?? $this->essay(), 'chart_url' => null, 'created_at' => microtime(true),
        ];
    }

    private function runCriteria(array $submission): void
    {
        foreach (array_keys(config('ai_examiner.writing.criteria.' . $submission['task'])) as $key) {
            (new GradeWritingCriterion($submission, $key))->handle(app(CriterionGrader::class));
        }
    }

    public function test_examples_come_from_checklist_set_and_exclude_self(): void
    {
        $training = app(TrainingSet::class);
        $set = $training->checklistSet(2, true);
        $this->assertCount(10, $set); // 10 bài "Giáo viên đã chấm" (bỏ bài AI nháp và bài chấm bằng skill)
        $item = $set[0];
        $examples = $training->examplesFor(2, $item['prompt'], $item['task_type'], 2, [$item['essay_id']]);
        $this->assertCount(2, $examples);
        $this->assertNotContains($item['essay_id'], array_column($examples, 'essay_id'));
        $this->assertArrayHasKey('output', $examples[0]);
        // Task 1 chưa có bài chấm theo checklist → dùng bộ nhập liệu
        $this->assertArrayHasKey('criteria', $training->examplesFor(1, 'The line graph shows', 'Line Graph', 2)[0]);
    }

    public function test_essay_stats_and_locate(): void
    {
        $essay = "Many citizens believe that the news and people’s lives are separate.\n\nThis is a waste of time.";
        $stats = EssayStats::make($essay, 'Some people think it is a waste of time to read the news.');
        $this->assertSame(17, $stats['words']);
        $this->assertSame(5, $stats['copied_from_prompt']);
        [$s, $e] = EssayStats::locate($essay, "people's lives");
        $this->assertSame('people’s lives', mb_substr($essay, $s, $e - $s));
    }

    public function test_full_flow_task2(): void
    {
        // TR3-Q1 câu 2 → 5; CC2-Q1 câu 4 → 7; LR1-Q1 câu 5 → 7; GRA1-Q1 câu 3 → 6
        $this->fakeAnthropic(['TR0-Q1' => 1, 'TR3-Q1' => 2, 'CC2-Q1' => 4, 'LR1-Q1' => 5, 'GRA1-Q1' => 3]);
        // Kiểm tra cả việc trộn model: dùng profile balanced cho test này (mặc định hệ thống là economy)
        // Kiểu cũ (mỗi tiêu chí 1 job) — chế độ song song mặc định có test riêng bên dưới
        config(['queue.default' => 'database', 'ai_examiner.llm.profile' => 'balanced', 'ai_examiner.llm.dispatch' => 'jobs']);
        Queue::fake();

        $grader = app(LlmWritingGrader::class);
        $submission = $grader->submit($this->submission('aiw_t1'));
        Queue::assertPushed(GradeWritingCriterion::class, 4);

        $status = $grader->status($submission);
        $this->assertSame('processing', $status['status']);
        $this->assertSame(5, $status['total']); // 4 tiêu chí + tổng hợp

        $this->runCriteria($submission);
        Queue::assertPushed(GradeWritingSummary::class, 1); // job cuối kích hoạt tổng hợp đúng 1 lần
        $this->assertSame('processing', $grader->status($submission)['status']);

        (new GradeWritingSummary($submission))->handle(app(\App\Services\AiExaminer\Llm\ResultAssembler::class), app(\App\Services\AiExaminer\Llm\SummaryGrader::class));
        $status = $grader->status($submission);
        $this->assertSame('done', $status['status']);
        $this->assertSame(100, $status['progress']);

        $result = $grader->result($submission);

        // Thẻ điểm xếp GRA → LR → CC → TR
        $this->assertSame(['gra', 'lr', 'cc', 'tr'], array_column($result['criteria'], 'key'));
        $bands = array_column($result['criteria'], 'band', 'key');
        // TR 5 (TR3-Q1); 67 từ < 240 nhưng TR đã… không: TR1-Q3 = 8+ → vẫn trừ 1 → 4. CC 7 → chênh 2 so với TR 5 (trước trừ) → CC 6
        $this->assertSame(4.0, $bands['tr']);
        $this->assertSame(6.0, $bands['cc']);
        $this->assertSame(7.0, $bands['lr']);
        $this->assertSame(6.0, $bands['gra']);
        $this->assertSame(5.5, $result['overall_band']); // 23/4 = 5.75 → làm tròn xuống 5.5
        $this->assertSame('tr', $result['focus_criterion']);
        $this->assertSame('idea_development', $result['focus_sub_criterion']);
        $this->assertSame('Opinion', $result['meta']['task_type']);

        $tr = collect($result['criteria'])->firstWhere('key', 'tr');
        $this->assertSame('KL', $tr['feedback']['KL']);
        $this->assertSame(['việc 1', 'việc 2', 'việc 3'], $tr['priorities']);
        $this->assertSame('developing', collect($tr['sub_criteria'])->firstWhere('code', 'TR3')['level']);
        $sub1 = $tr['sub_criteria'][0];
        $this->assertSame(['TR1 dòng 1', 'TR1 dòng 2'], $sub1['comment_lines']);
        $this->assertSame('Mục tiêu: Mục tiêu', $sub1['improvements'][0]);
        // Giao diện hiện tại: khối gợi ý ở tiêu chí ưu tiên = 3 dòng vì sao ưu tiên + mục tiêu + cách luyện
        $this->assertSame('TR có band thấp nhất.', $tr['tips'][0]['text']);
        // Bài sửa ở mức 6.5 (Overall 5.5), bài mẫu Band 8 ở mức 8.0; bỏ dấu ** khi hiển thị
        $this->assertSame("University education matters for young people.\n\nSecond paragraph.", $result['samples']['6.5']['text']);
        $this->assertSame('own', $result['samples']['6.5']['source']);
        // Band 8 mặc định tạo khi học viên chọn (on_demand) → chưa có trong kết quả, bước tổng hợp không yêu cầu
        $this->assertArrayNotHasKey('8.0', $result['samples']);
        $summaryReq = collect($this->requests)->first(fn ($r) => isset($r['output_config']['format']['schema']['properties']['priority_lines']));
        $this->assertArrayNotHasKey('sample_band8', $summaryReq['output_config']['format']['schema']['properties']);

        // ===== Trường cho giao diện kết quả EDTIKA (file HTML chấm chữa) =====
        // reviewMeta: priority / improve / fixes
        $this->assertSame('tr', $result['priority']['criterion']);
        $this->assertSame('TR3', $result['priority']['sub_code']);
        $this->assertCount(3, $result['priority']['lines']);
        $this->assertCount(5, $result['priority']['fixes']);
        $this->assertSame(['where', 'tag', 'original', 'fixed', 'why'], array_keys($result['priority']['fixes'][0]));
        $this->assertSame('Band 5 → 6', $result['priority']['plan']['target']);
        // criterionDataByTask: band, desc, tips, points (descriptor + 4 dòng), brief
        $gra = collect($result['criteria'])->firstWhere('key', 'gra');
        $this->assertSame(6.0, $gra['band']);
        $this->assertStringStartsWith('Dùng kết hợp câu đơn và câu phức', $gra['descriptor']); // descriptors.json, band 6
        $this->assertSame('kl', $tr['brief']['KL']);
        // subs: title, level, general, proposal, tips (rules), issueIds, plan, sampleRef
        $tr3 = collect($tr['sub_criteria'])->firstWhere('code', 'TR3');
        $this->assertSame(['goal', 'steps', 'model', 'why'], array_keys($tr3['proposal']));
        $this->assertSame(['quy tắc'], $tr3['rules']);
        $this->assertSame([['p' => 1, 't' => 'Firstly, free university education can give more chances for poor students.']], $tr3['sample_refs']);
        $this->assertSame('Bài 1', $tr3['plan']['exercises'][0]['title']); // kế hoạch đầy đủ ở tiêu chí nhỏ cải thiện trước
        $this->assertNull(collect($tr['sub_criteria'])->firstWhere('code', 'TR1')['plan']);
        // resources (4), sampleEssays (đoạn có **), sampleBand8
        $this->assertCount(4, $result['resources']);
        $this->assertSame(['University education **matters** for young people.', 'Second **paragraph**.'], $result['sample_essays']['own']['paragraphs']);
        $this->assertNull($result['sample_essays']['band8']);

        // Profile balanced: TR dùng Sonnet, CC/LR/GRA + tổng hợp dùng Haiku
        $modelOf = fn ($needle) => collect($this->requests)->first(fn ($r) => str_contains(collect($r['messages'][0]['content'])->where('type', 'text')->pluck('text')->implode(''), $needle))['model'];
        $this->assertSame('claude-sonnet-5-6', $modelOf('TIÊU CHÍ ĐANG CHẤM: TR'));
        $this->assertSame('claude-haiku-5-5', $modelOf('TIÊU CHÍ ĐANG CHẤM: GRA'));
        $this->assertSame('claude-haiku-5-5', $summaryReq['model']);
        $this->assertSame('low', $summaryReq['output_config']['effort']);
        $this->assertSame('claude-sonnet-5-6 · medium', $result['meta']['models']['tr']);
        // Mỗi request giả lập 1000 token vào / 200 ra
        $this->assertEqualsWithDelta(0.0040 + 4 * 0.0002, $result['meta']['cost_usd'], 0.00001); // 1 request Sonnet (TR) + 4 Haiku (CC, LR, GRA, tổng hợp)

        // Học viên chọn "Band 8.0+" → tạo 1 lần, cache, ghi vào RESULT
        $count = count($this->requests);
        $sample = $grader->sampleBand8($submission);
        $this->assertSame('band8', $sample['source']);
        $this->assertCount(2, $sample['paragraphs']);
        $grader->sampleBand8($submission);
        $this->assertCount($count + 1, $this->requests); // lần 2 lấy cache
        $again = $grader->result($submission);
        $this->assertSame("A band eight essay.\n\nWith two paragraphs.", $again['samples']['8.0']['text']);
        $this->assertSame('claude-haiku-5-5', end($this->requests)['model']);

        // Lỗi: Q lạ bị loại; anchor định vị được; đánh số theo vị trí; loại lỗi theo checklist
        $issues = collect($tr['sub_criteria'])->flatMap(fn ($s) => $s['issues'])->sortBy('no')->values();
        $this->assertCount(3, $issues);
        $this->assertSame(0, $issues[0]['start']);
        $this->assertSame(1, $issues[0]['no']);
        $this->assertStringStartsWith('TR1 - Task Fulfillment', $issues[0]['description']);
        $this->assertNull($issues[2]['start']);
        // issueRecordsByTask: anchor, paragraphIndex, type, context, explanation, suggestion, rewrite, severity, kind, priority
        foreach (['anchor', 'paragraph_index', 'type', 'context', 'explanation', 'suggestion', 'rewrite', 'severity', 'severity_note', 'kind', 'priority'] as $field) {
            $this->assertArrayHasKey($field, $issues[0]);
        }
        $this->assertSame(0, $issues[0]['paragraph_index']);
        $this->assertSame('Người đọc phải suy đoán hoặc câu bị sai nghĩa', $issues[0]['severity_note']);
        $this->assertSame([1, 2, 3], collect($tr['sub_criteria'])->flatMap(fn ($s) => $s['issue_nos'])->sort()->values()->all());

        // Checklist: TR1-Q2 do code tính
        $q = collect($tr['checklist']['questions'])->firstWhere('code', 'TR1-Q2');
        $this->assertSame('computed', $q['source']);
        $this->assertSame(2, $q['option']);

        // Prompt có Q của checklist, ví dụ mức lỗi ở LR/GRA, bài mẫu
        $texts = collect($this->requests)->map(fn ($r) => collect($r['messages'][0]['content'])->where('type', 'text')->pluck('text')->implode("\n"));
        $trPrompt = $texts->first(fn ($t) => str_contains($t, 'TIÊU CHÍ ĐANG CHẤM: TR'));
        $this->assertStringContainsString('### TR1-Q3 ★ Q TRỌNG ĐIỂM', $trPrompt);
        $this->assertStringContainsString('<bai_mau so="1">', $trPrompt);
        $this->assertStringContainsString('Ví dụ mức lỗi đã duyệt (GRA', $texts->first(fn ($t) => str_contains($t, 'TIÊU CHÍ ĐANG CHẤM: GRA')));
        $this->assertStringContainsString('Phép thử sửa', $this->requests[0]['system'][0]['text']);
        // Model Claude hiện tại: không gửi temperature, không ép tool; dùng structured outputs
        $this->assertArrayNotHasKey('temperature', $this->requests[0]);
        $this->assertArrayNotHasKey('tool_choice', $this->requests[0]);
        $this->assertSame('json_schema', $this->requests[0]['output_config']['format']['type']);
        $this->assertSame('medium', $this->requests[0]['output_config']['effort']);
    }

    public function test_summary_failure_does_not_block_result(): void
    {
        $this->fakeAnthropic([], true);
        $submission = $this->submission('aiw_t2');
        $this->runCriteria($submission); // queue sync trong test → tổng hợp chạy ngay và lỗi

        $grader = app(LlmWritingGrader::class);
        $this->assertSame('done', $grader->status($submission)['status']);
        $result = $grader->result($submission);
        $this->assertSame([], $result['samples']);
        $this->assertCount(4, $result['criteria']);
    }

    public function test_task1_ta_sends_chart_images_only_for_ta(): void
    {
        $this->fakeAnthropic();
        $training = app(TrainingSet::class);
        $item = $training->all(1)[0];
        $grader = app(CriterionGrader::class);
        $submission = ['task' => 1, 'prompt' => $item['prompt'], 'essay' => $item['essay'], 'chart_path' => $training->chartPath($item)];

        $out = $grader->grade($submission, 'ta', [$item['essay_id']]);
        $grader->grade($submission, 'cc', [$item['essay_id']]);

        $images = fn ($req) => collect($req['messages'][0]['content'])->where('type', 'image')->count();
        $this->assertSame(3, $images($this->requests[0])); // 2 bài mẫu + bài cần chấm
        $this->assertSame(0, $images($this->requests[1]));
        $this->assertSame('TA', $out['group']);
        $this->assertArrayHasKey('TA2-Q1', $out['answers']);
    }

    public function test_offsets_match_original_essay_with_crlf(): void
    {
        $this->fakeAnthropic();
        $essay = str_replace("\n", "\r\n", $this->essay());
        $out = app(CriterionGrader::class)->grade(['task' => 2, 'prompt' => 'p', 'essay' => $essay], 'cc');

        foreach ($out['errors'] as $e) {
            if ($e['start'] !== null) {
                $this->assertSame($e['anchor'], mb_substr($essay, $e['start'], $e['end'] - $e['start']));
            }
        }
        $text = collect($this->requests[0]['messages'][0]['content'])->where('type', 'text')->pluck('text')->implode('');
        $this->assertStringNotContainsString("\r", $text);
    }

    public function test_failed_criterion_marks_status_failed(): void
    {
        Http::fake(['*' => Http::response(['error' => 'bad'], 400)]);
        $submission = $this->submission('aiw_fail');

        (new GradeWritingCriterion($submission, 'tr'))->handle(app(CriterionGrader::class));

        $status = app(LlmWritingGrader::class)->status($submission);
        $this->assertSame('failed', $status['status']);
        $this->assertSame('failed', $status['criteria'][0]['status']);
    }

    public function test_parallel_mode_grades_all_criteria_in_one_job(): void
    {
        $this->fakeAnthropic(['TR0-Q1' => 1, 'TR3-Q1' => 2, 'CC2-Q1' => 4, 'LR1-Q1' => 5, 'GRA1-Q1' => 3]);
        config(['queue.default' => 'database', 'ai_examiner.llm.profile' => 'balanced']);
        Queue::fake();

        $grader = app(LlmWritingGrader::class);
        $submission = $grader->submit($this->submission('aiw_par'));
        Queue::assertPushed(\App\Jobs\AiExaminer\GradeWritingAll::class, 1);
        Queue::assertNotPushed(GradeWritingCriterion::class);

        (new \App\Jobs\AiExaminer\GradeWritingAll($submission))->handle(
            app(CriterionGrader::class),
            app(\App\Services\AiExaminer\Llm\ResultAssembler::class),
            app(\App\Services\AiExaminer\Llm\SummaryGrader::class)
        );

        // 4 request tiêu chí (gửi song song) + 1 tổng hợp, không job phụ nào được đẩy thêm
        $this->assertCount(5, $this->requests);
        Queue::assertNotPushed(GradeWritingSummary::class);
        $status = $grader->status($submission);
        $this->assertSame('done', $status['status']);

        $result = $grader->result($submission);
        $bands = array_column($result['criteria'], 'band', 'key');
        $this->assertSame(['gra' => 6.0, 'lr' => 7.0, 'cc' => 6.0, 'tr' => 4.0], $bands);
        $this->assertSame(5.5, $result['overall_band']);
        $this->assertSame('claude-sonnet-5-6 · medium', $result['meta']['models']['tr']);
    }

    public function test_parallel_mode_marks_failed_criterion(): void
    {
        // GRA trả lỗi 400 (không thử lại) → chỉ GRA báo lỗi, 3 tiêu chí kia vẫn lưu, không chạy tổng hợp
        $this->fakeAnthropic(['TR0-Q1' => 1], false, ['GRA']);
        config(['queue.default' => 'database']);
        Queue::fake();

        $grader = app(LlmWritingGrader::class);
        $submission = $grader->submit($this->submission('aiw_fail'));
        (new \App\Jobs\AiExaminer\GradeWritingAll($submission))->handle(
            app(CriterionGrader::class),
            app(\App\Services\AiExaminer\Llm\ResultAssembler::class),
            app(\App\Services\AiExaminer\Llm\SummaryGrader::class)
        );

        $status = $grader->status($submission);
        $this->assertSame('failed', $status['status']);
        $states = array_column($status['criteria'], 'status', 'key');
        $this->assertSame('failed', $states['gra']);
        $this->assertSame('done', $states['tr']);
        $this->assertSame('processing', $states['summary']);
    }

    public function test_sequential_mode_grades_in_display_order(): void
    {
        $this->fakeAnthropic(['TR0-Q1' => 1, 'TR3-Q1' => 2, 'CC2-Q1' => 4, 'LR1-Q1' => 5, 'GRA1-Q1' => 3]);
        config(['queue.default' => 'database', 'ai_examiner.llm.dispatch' => 'sequential']);
        Queue::fake();

        $grader = app(LlmWritingGrader::class);
        $submission = $grader->submit($this->submission('aiw_seq'));
        Queue::assertPushed(\App\Jobs\AiExaminer\GradeWritingAll::class, 1);
        (new \App\Jobs\AiExaminer\GradeWritingAll($submission))->handle(
            app(CriterionGrader::class),
            app(\App\Services\AiExaminer\Llm\ResultAssembler::class),
            app(\App\Services\AiExaminer\Llm\SummaryGrader::class)
        );

        $order = array_map(function ($r) {
            $text = collect($r['messages'][0]['content'])->where('type', 'text')->pluck('text')->implode('');
            preg_match('/TIÊU CHÍ ĐANG CHẤM: ([A-Z]+)/u', $text, $m);

            return $m[1] ?? 'SUMMARY';
        }, $this->requests);
        $this->assertSame(['TR', 'CC', 'GRA', 'LR', 'SUMMARY'], $order); // đúng thứ tự các bước trên màn hình chấm
        $this->assertSame('done', $grader->status($submission)['status']);
        $this->assertSame(5.5, $grader->result($submission)['overall_band']);
    }
}
