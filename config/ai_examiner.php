<?php

/*
|--------------------------------------------------------------------------
| EDTIKA AI Examiner (Writing / Speaking) — cấu hình bản mẫu UI
|--------------------------------------------------------------------------
| Đây là cấu hình cho BẢN MẪU giao diện. Phần chấm hiện dùng dữ liệu giả
| (App\Services\AiExaminer\MockWritingGrader). Khi team AI bàn giao service
| thật, chỉ cần viết class mới implement WritingGraderInterface và đổi
| 'driver' bên dưới — controller và giao diện giữ nguyên.
*/

return [

    // 'mock' = dữ liệu giả cho bản mẫu UI.
    // 'llm'  = chấm thật bằng LLM, học theo bộ bài đã chấm của EDTIKA (App\Services\AiExaminer\LlmWritingGrader).
    'driver' => env('AI_EXAMINER_DRIVER', 'mock'),

    /*
     | Bộ chấm LLM (driver = llm) — theo Grading Checklist của EDTIKA
     | - Mỗi tiêu chí lớn (TR/TA, CC, LR, GRA) là 1 request: AI trả lời từng Q của checklist + liệt kê lỗi + viết nhận xét.
     | - Band, trần, trừ điểm, overall (làm tròn xuống), tiêu chí ưu tiên: tính bằng code (ChecklistScorer).
     | - Request thứ 5 (tổng hợp): lý do ưu tiên, kế hoạch cải thiện, 5 điểm sửa trước, bài sửa.
     | - Checklist: resources/ai_examiner/checklist; bài mẫu đã chấm: resources/ai_examiner/dataset.
     */
    'llm' => [
        // anthropic | openai
        'provider' => env('AI_EXAMINER_LLM_PROVIDER', 'anthropic'),
        // Model mặc định (dùng cho mọi bước nếu profile / ghi đè bên dưới không chỉ định)
        'model' => env('AI_EXAMINER_LLM_MODEL', 'claude-sonnet-5-6'),

        /*
         | Profile chọn model + effort cho từng bước (tr/ta, cc, lr, gra, summary, band8):
         |   quality  : Sonnet 5.6 mọi bước                                   (~$0,30 / bài)
         |   balanced : Sonnet cho TR/TA, Haiku 5.5 cho CC/LR/GRA + tổng hợp    (~$0,08 / bài)
         |   economy  : Haiku 5.5 mọi bước — MẶC ĐỊNH                          (~$0,02 / bài)
         | Ghi đè từng bước: AI_EXAMINER_LLM_MODEL_<BƯỚC>, AI_EXAMINER_LLM_EFFORT_<BƯỚC>
         | (vd AI_EXAMINER_LLM_MODEL_GRA=claude-sonnet-5-6, AI_EXAMINER_LLM_EFFORT_SUMMARY=low).
         | Đo trước bằng: php artisan ai-examiner:evaluate --task=2 --profile=economy
         */
        'profile' => env('AI_EXAMINER_LLM_PROFILE', 'economy'),
        'profiles' => [
            'quality' => [
                '*' => ['model' => 'claude-sonnet-5-6', 'effort' => 'medium'],
            ],
            'balanced' => [
                '*' => ['model' => 'claude-haiku-5-5', 'effort' => 'medium'],
                'tr' => ['model' => 'claude-sonnet-5-6', 'effort' => 'medium'],
                'ta' => ['model' => 'claude-sonnet-5-6', 'effort' => 'medium'],
                'summary' => ['model' => 'claude-haiku-5-5', 'effort' => 'low'],
            ],
            'economy' => [
                '*' => ['model' => 'claude-haiku-5-5', 'effort' => 'medium'],
                'summary' => ['model' => 'claude-haiku-5-5', 'effort' => 'low'],
                'band8' => ['model' => 'claude-haiku-5-5', 'effort' => 'low'],
            ],
        ],
        'steps' => ['tr', 'ta', 'cc', 'lr', 'gra', 'summary', 'band8'],
        // Ghi đè từng bước qua .env (để trống = theo profile)
        'overrides' => array_combine(
            ['tr', 'ta', 'cc', 'lr', 'gra', 'summary', 'band8'],
            array_map(fn ($step) => [
                'model' => env('AI_EXAMINER_LLM_MODEL_' . strtoupper($step)),
                'effort' => env('AI_EXAMINER_LLM_EFFORT_' . strtoupper($step)),
            ], ['tr', 'ta', 'cc', 'lr', 'gra', 'summary', 'band8'])
        ),

        // Giá USD / 1 triệu token (để lệnh evaluate và meta.cost ước tính chi phí). Cập nhật khi Anthropic đổi giá.
        'prices' => [
            'claude-sonnet-5-6' => ['input' => 2.0, 'output' => 10.0, 'cache_write' => 2.5, 'cache_read' => 0.10],
            'claude-haiku-5-5' => ['input' => 0.10, 'output' => 0.50, 'cache_write' => 0.125, 'cache_read' => 0.01],
            'claude-opus-5-6' => ['input' => 4.0, 'output' => 20.0, 'cache_write' => 5.0, 'cache_read' => 0.20],
        ],

        /*
         | Bài mẫu Band 8 (output dài nhất của bước tổng hợp):
         |   on_demand : chỉ tạo khi học viên chọn "Band 8.0+" ở mục Bài mẫu (mặc định — tiết kiệm nhất)
         |   eager     : tạo luôn trong bước tổng hợp
         |   off       : không tạo
         */
        'band8_sample' => env('AI_EXAMINER_BAND8_SAMPLE', 'on_demand'),
        'api_key' => env('AI_EXAMINER_LLM_API_KEY'),
        'base_url' => env('AI_EXAMINER_LLM_BASE_URL'), // để trống = endpoint mặc định của provider
        // Model Claude hiện tại luôn bật adaptive thinking và trả lỗi 400 nếu gửi temperature → để null.
        // Độ sâu suy nghĩ chỉnh bằng effort: low | medium | high | xhigh | max (để trống = mặc định của model).
        'temperature' => env('AI_EXAMINER_LLM_TEMPERATURE'),
        'effort' => env('AI_EXAMINER_LLM_EFFORT', 'medium'),
        'anthropic_version' => env('AI_EXAMINER_ANTHROPIC_VERSION', '2023-06-01'),
        // Gồm cả token suy nghĩ (thinking) → để dư
        'max_output_tokens' => (int)env('AI_EXAMINER_LLM_MAX_OUTPUT_TOKENS', 32000),
        'timeout' => 180,
        'retries' => 2,

        // Số bài mẫu đưa vào prompt cho mỗi tiêu chí
        'examples' => (int)env('AI_EXAMINER_LLM_EXAMPLES', 2),

        // Task 1: gửi ảnh biểu đồ của bài mẫu kèm theo (chỉ ở tiêu chí TA). Tắt để giảm token.
        'example_charts' => true,

        // Host được phép tải ảnh biểu đồ từ xa (ngoài host của APP_URL), vd CDN/S3
        'chart_hosts' => array_filter(explode(',', (string)env('AI_EXAMINER_CHART_HOSTS', ''))),

        'dataset_path' => resource_path('ai_examiner/dataset'),
        // Grading Checklist của EDTIKA (Q từng tiêu chí, bảng trần, hướng dẫn mức lỗi + cách viết nhận xét)
        'checklist_path' => resource_path('ai_examiner/checklist'),

        // Kết quả chấm lưu trong cache (bản mẫu chưa có bảng DB)
        'cache_store' => env('AI_EXAMINER_CACHE_STORE'),
        'cache_ttl' => 60 * 60 * 24 * 30,

        // Hàng đợi chạy job chấm. Cần worker: php artisan queue:work --queue=ai-examiner
        'queue' => env('AI_EXAMINER_QUEUE', 'ai-examiner'),

        // parallel (mặc định): 1 job gửi 4 tiêu chí song song, mục nào xong lưu ngay (tiến độ tick từng mục), rồi tổng hợp.
        // sequential: 1 job chấm lần lượt TR/TA → CC → LR → GRA → tổng hợp (chậm hơn ~3 lần).
        // jobs: mỗi tiêu chí 1 job (kiểu cũ) — chỉ nên dùng khi có ≥4 worker supervisor.
        'dispatch' => env('AI_EXAMINER_LLM_DISPATCH', 'parallel'),
    ],

    // Endpoint AI service thật (chưa dùng ở bản mẫu)
    'service_url' => env('AI_EXAMINER_SERVICE_URL'),
    'service_key' => env('AI_EXAMINER_SERVICE_KEY'),

    // Mock: số giây giả lập để chấm xong MỖI tiêu chí (màn "Đang chấm bài của bạn...")
    'mock_seconds_per_criterion' => 2,

    // Video demo trên trang giới thiệu (theo yêu cầu: do Manager quản lý).
    // Bản mẫu đọc từ .env; sau này chuyển vào trang quản trị.
    'intro_video_url' => env('AI_EXAMINER_INTRO_VIDEO_URL'),

    // Có bật nút "Giáo viên chấm" hay không (prototype V4 của khách có, ảnh mẫu chưa chốt)
    'teacher_grading_enabled' => false,

    'writing' => [
        'tasks' => [
            1 => [
                'label' => 'Task 1 (biểu đồ, bảng, bản đồ)',
                'short' => 'Writing Task 1',
                'min_words' => 150,
                'has_chart' => true,
                'placeholder' => 'Viết bài Task 1 của bạn tại đây...',
            ],
            2 => [
                'label' => 'Task 2 (bài luận)',
                'short' => 'Writing Task 2',
                'min_words' => 250,
                'has_chart' => false,
                'placeholder' => 'Viết bài Task 2 của bạn tại đây...',
            ],
        ],

        // Mức bài mẫu (dropdown "Band 7.0+")
        'sample_bands' => ['6.5', '7.0', '8.0'],

        /*
         | 4 tiêu chí lớn + tiêu chí con. Đây là "khung cứng" cần CHỐT với team AI:
         | AI phải trả kết quả đúng các key này.
         | Ghi chú: danh sách tiêu chí con của LR trong ảnh mẫu và prototype V4 của khách
         | đang khác nhau — tạm dùng theo ảnh mẫu.
         */
        'criteria' => [
            1 => [
                'ta' => ['code' => 'TA', 'name' => 'Task Achievement', 'icon' => 'chart', 'subs' => [
                    'task_fulfillment' => 'Task Fulfillment',
                    'overview_quality' => 'Overview Quality',
                    'key_features' => 'Key feature selection & coverage',
                    'data_accuracy' => 'Accuracy of data / information',
                ]],
                'cc' => ['code' => 'CC', 'name' => 'Coherence & Cohesion', 'icon' => 'link', 'subs' => [
                    'paragraph_organization' => 'Paragraph Organization',
                    'logical_progression' => 'Logical Progression',
                    'cohesive_devices' => 'Cohesive Devices',
                    'referencing' => 'Referencing & Substitution',
                ]],
                'gra' => ['code' => 'GRA', 'name' => 'Grammatical Range & Accuracy', 'icon' => 'doc', 'subs' => [
                    'grammar_accuracy' => 'Grammar Accuracy',
                    'sentence_variety' => 'Sentence Variety',
                    'grammatical_complexity' => 'Grammatical Complexity',
                    'error_impact' => 'Error Impact',
                ]],
                'lr' => ['code' => 'LR', 'name' => 'Lexical Resource', 'icon' => 'book', 'subs' => [
                    'vocabulary_range' => 'Vocabulary Range & Sophistication',
                    'lexical_precision' => 'Lexical Precision',
                    'collocation' => 'Collocation & Naturalness',
                    'lexical_accuracy' => 'Lexical Accuracy',
                ]],
            ],
            2 => [
                'tr' => ['code' => 'TR', 'name' => 'Task Response', 'icon' => 'chart', 'subs' => [
                    'task_fulfillment' => 'Task Fulfillment',
                    'position_clarity' => 'Position Clarity & Consistency',
                    'idea_development' => 'Idea Development',
                    'relevance' => 'Relevance',
                ]],
                'cc' => ['code' => 'CC', 'name' => 'Coherence & Cohesion', 'icon' => 'link', 'subs' => [
                    'paragraph_organization' => 'Paragraph Organization',
                    'logical_progression' => 'Logical Progression',
                    'cohesive_devices' => 'Cohesive Devices',
                    'referencing' => 'Referencing & Substitution',
                ]],
                'gra' => ['code' => 'GRA', 'name' => 'Grammatical Range & Accuracy', 'icon' => 'doc', 'subs' => [
                    'grammar_accuracy' => 'Grammar Accuracy',
                    'sentence_variety' => 'Sentence Variety',
                    'grammatical_complexity' => 'Grammatical Complexity',
                    'error_impact' => 'Error Impact',
                ]],
                'lr' => ['code' => 'LR', 'name' => 'Lexical Resource', 'icon' => 'book', 'subs' => [
                    'vocabulary_range' => 'Vocabulary Range & Sophistication',
                    'lexical_precision' => 'Lexical Precision',
                    'collocation' => 'Collocation & Naturalness',
                    'lexical_accuracy' => 'Lexical Accuracy',
                ]],
            ],
        ],
    ],
];
