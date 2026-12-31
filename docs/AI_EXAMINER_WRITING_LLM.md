# AI Examiner – Chấm Writing theo Grading Checklist của EDTIKA

Module thay `MockWritingGrader` bằng bộ chấm thật. AI **không tự cho band**: AI trả lời từng câu hỏi
(Q) của Grading Checklist, liệt kê lỗi và viết nhận xét; band, trần, trừ điểm, Overall và tiêu chí ưu tiên
do code tính đúng theo các tab Tổng điểm và Logic Chart. Controller, route, giao diện giữ nguyên; chỉ đổi driver.

## Luồng chấm

```
Nộp bài ─► LlmWritingGrader::submit()
             ├─ 4 job GradeWritingCriterion (TR/TA, CC, LR, GRA), chạy song song
             │    └─ CriterionGrader: 1 request / tiêu chí
             │         prompt = guide.md + các Q của tiêu chí + ví dụ mức lỗi (LR/GRA) + 2 bài mẫu đã chấm + bài cần chấm
             │         AI trả: câu Có đầu tiên của từng Q + bằng chứng · danh sách lỗi · tóm tắt · tổng quan 4 dòng · 3 gạch · box tiêu chí nhỏ
             └─ job cuối xong ─► GradeWritingSummary (request thứ 5)
                  ├─ ChecklistScorer: tính band / mức / trần / trừ / Overall / tiêu chí ưu tiên (code, không AI)
                  └─ SummaryGrader: lý do ưu tiên · kế hoạch cải thiện · 5 điểm sửa trước · bài sửa từ chính bài học viên
Màn chờ ─► status()   5 bước (4 tiêu chí + tổng hợp); bước tổng hợp lỗi không chặn kết quả
Kết quả ─► result()   ResultAssembler ghép RESULT cho giao diện
```

## Cách tính điểm (ChecklistScorer)

| Bước | Quy tắc (theo checklist) |
|---|---|
| Band của Q | Kết quả câu Có đầu tiên; "8+" = 8, "≤3" = 3 |
| Tiêu chí nhỏ | Band thấp nhất các Q của nó (gồm trần của Q trong tiêu chí nhỏ đó) → 8 Proficient · 7 Competent · 6 Average · ≤5 Developing |
| Tiêu chí lớn | Band thấp nhất các Q → áp trần (nhiều trần lấy mức thấp nhất). Q chỉ đặt trần mà không ra trần, N/A, Q điều chỉnh không vào tổng |
| TR/TA và CC | Chênh ≥ 2 → hạ tiêu chí cao hơn còn hơn tiêu chí thấp đúng 1 band (so TR trước khi trừ) |
| Trừ TR | Tối đa 1 (gộp TR1-Q2 số từ, TR1-Q4 cân đối); không trừ khi TR1-Q1 ra trần, TR1-Q3 = 4/5, TR2-Q1 ≤ 3. ≤ 20 từ → TR = 1 |
| Overall | Trung bình 4 tiêu chí, **làm tròn xuống** .0/.5 (6.25 → 6.0; 6.75 → 6.5). Band 9 do giáo viên quyết → tối đa 8 |
| Tiêu chí ưu tiên | Band thấp nhất → hoà: 1a trần dễ gỡ nhất (bảng 11 trần) → 1b trung bình 4 tiêu chí nhỏ cao hơn → 1c ít chỗ cần sửa → 1d có lỗi ưu tiên cao hơn → 1e GRA → CC → LR → TR. Tiêu chí nhỏ "Cải thiện trước": mức thấp nhất → lỗi ưu tiên cao hơn → mã nhỏ trước |

Ba Q đếm được thì code tự tính và ghi đè câu trả lời của AI (câu AI chọn vẫn lưu trong `checklist.questions[].ai_option`):
- **TR1-Q2 / TA1-Q2** số từ (bỏ chuỗi ≥ 4 từ chép đề; mốc 240 với Task 2, 140 với Task 1).
- **LR4-Q2** từ lỗi LR2-Q1 + LR3-Q1 + LR4-Q1: tỉ lệ lỗi /100 từ (chỉ xét khi ≥ 4 lỗi), số lỗi VỪA/NẶNG, quy tắc nâng mức khi cùng lỗi lặp ≥ 3 lần.
- **GRA4-Q1** từ mọi lỗi ngữ pháp, cùng quy tắc nâng mức theo loại lỗi.

## Task 1

Checklist EDTIKA hiện chỉ có Task 2. Task 1 dùng:
- **TA**: bộ 9 Q do Webie soạn theo đúng cấu trúc checklist (dạng biểu đồ, hình thức, số từ < 140 trừ 1, bao phủ, overview, chọn đặc điểm chính, nhóm và so sánh, độ chính xác số liệu đối chiếu ảnh biểu đồ, thông tin ngoài biểu đồ).
- **CC / LR / GRA**: dùng chung Q của Task 2, bỏ phần chỉ dành cho Task 2.
- File `resources/ai_examiner/checklist/task1.json` ghi rõ trạng thái **chờ EDTIKA duyệt**.

## Giao diện

- Thẻ điểm xếp GRA → LR → CC → TR/TA (tab Quy tắc viết HTML).
- Tiêu chí nhỏ hiện **mức** (Proficient / Competent / Average / Developing); nhận xét chung dạng gạch đầu dòng; "Đề xuất cải thiện" gồm mục tiêu, các bước, mẫu, vì sao mẫu tốt hơn.
- Mỗi lỗi: vị trí (tô trong bài), loại lỗi dạng "GRA1 - Grammar Accuracy (a/an/the)", mức, giải thích, đề xuất khắc phục, nội dung đề xuất. Phân loại và mức ưu tiên lưu trong dữ liệu nhưng không hiển thị (theo checklist).
- Khối gợi ý ở tiêu chí ưu tiên = lý do ưu tiên + kế hoạch cải thiện. Bài sửa đặt ở mục Bài mẫu, mức band kế tiếp trên Overall.
- Dữ liệu cho giáo viên rà soát: `criteria[].checklist` (band gốc, trần, trừ, câu trả lời + bằng chứng từng Q), `meta.priority`, `meta.fix_first`.

## Đầu ra ↔ giao diện kết quả EDTIKA (file "giao diện chấm chữa .html")

Tên bên trái là biến trong file HTML mẫu của EDTIKA; bên phải là trường trong RESULT (`$result`, JSON truyền vào view).

| File HTML mẫu | RESULT |
|---|---|
| `reviewMeta.overall` | `overall_band` |
| `reviewMeta.priority` | `priority.criterion` (= `focus_criterion`) |
| `reviewMeta.improve` (3 dòng "Vì sao ưu tiên") | `priority.lines` |
| `reviewMeta.fixes[] {where, tag, original, fixed, why}` | `priority.fixes[]` (cùng tên trường, 5 điểm) |
| `reviewMeta.exerciseUrl` | `priority.exercise_url` (null — EDTIKA gắn trang bài tập nếu có) |
| `criterionDataByTask[k].band / title / desc / tips` | `criteria[].band / name / summary / priorities` |
| `points` → descriptor "Mô tả Band N" | `criteria[].descriptor` (từ `checklist/descriptors.json`, EDTIKA điền) |
| `points` → 4 dòng Kết luận / Điểm mạnh / Hạn chế / Hướng cải thiện | `criteria[].feedback` {KL, ĐM, HC, CT} |
| `brief` (4 dòng rút gọn) | `criteria[].brief` |
| `subs[].title / level / general` | `sub_criteria[].name / level / comment_lines` |
| `subs[].proposal` (mục tiêu · bước · **Mẫu** · vì sao) | `sub_criteria[].proposal` {goal, steps, model, why} (bản text: `improvements`) |
| `subs[].tips` | `sub_criteria[].rules` |
| `subs[].issueIds` | `sub_criteria[].issue_nos` / `issues[]` |
| `subs[].plan {target, proposals[{t, old, new, why}], method, exercises[{title, items, answers}]}` | `sub_criteria[].plan` {target, proposals[{title, old, new, why}], method, exercises} — chỉ ở tiêu chí nhỏ "Cải thiện trước" |
| `subs[].sampleRef [{p, t}]` | `sub_criteria[].sample_refs [{p, t}]` |
| `issueRecordsByTask[] anchor / paragraphIndex / type / context / explanation / suggestion / rewrite / severity / kind / priority` | `issues[]` cùng nghĩa: `anchor`, `paragraph_index`, `type`, `context`, `explanation`, `suggestion`, `rewrite`, `severity` (+ `severity_note` = SEV), `kind`, `priority`; thêm `start`/`end` để tô trong bài |
| `resourcesByTask [[title, subtitle]]` | `resources[] {title, subtitle}` |
| `sampleEssays` (đoạn có `**…**`) | `sample_essays.own.paragraphs` (bản text: `.text`) |
| `sampleBand8` | `sample_essays.band8.paragraphs` |

Giao diện Laravel hiện tại trong repo đọc các trường cũ (`samples['6.5'|'7.0'|'8.0']`, `tips`, `improvements`, `issues[].title/description/category/suggestion/correction`) — vẫn được điền đủ.
Các khối dựa vào bước tổng hợp (`priority.lines/fixes/plan`, `resources`, `sample_essays`) để trống nếu bước tổng hợp lỗi (`meta.summary_ready = false`).

## Cài đặt

```env
AI_EXAMINER_DRIVER=llm
AI_EXAMINER_LLM_PROVIDER=anthropic        # hoặc openai
AI_EXAMINER_LLM_MODEL=claude-sonnet-5-6   # model hỗ trợ ảnh + structured outputs
AI_EXAMINER_LLM_API_KEY=sk-ant-...
AI_EXAMINER_LLM_EFFORT=medium              # độ sâu suy nghĩ: low | medium | high (cao hơn = kỹ hơn, tốn token hơn)
QUEUE_CONNECTION=database                  # hoặc redis
# AI_EXAMINER_CHART_HOSTS=cdn.edtika.vn    # nếu ảnh biểu đồ nằm trên host khác APP_URL
```

```bash
php artisan queue:table && php artisan migrate               # nếu dùng queue database và chưa có bảng jobs
php artisan queue:work --queue=ai-examiner --timeout=300     # chạy ≥ 2 worker để 4 tiêu chí chấm song song
```

Lưu ý API: các model Claude hiện tại luôn bật adaptive thinking và trả lỗi 400 nếu gửi `temperature`, ép dùng tool hoặc tắt thinking.
Client dùng Structured outputs (`output_config.format` = JSON schema) và không gửi các tham số đó. Chỉ đặt `AI_EXAMINER_LLM_TEMPERATURE`
khi dùng model đời cũ hoặc OpenAI.

Không có worker (`QUEUE_CONNECTION=sync`): các bước chạy sau khi trả response, nối tiếp nhau — chỉ dùng khi thử.

## Cập nhật checklist và dữ liệu

| Việc | Cách làm |
|---|---|
| EDTIKA sửa Grading Checklist | Xuất Google Sheet (bản text "## Sheet name" như file Task_2_Grading_Checklist), chạy `python3 -I resources/ai_examiner/tools/build_checklists.py <file> resources/ai_examiner` |
| Sửa hướng dẫn mức lỗi / cách viết nhận xét | `resources/ai_examiner/checklist/guide.md` |
| Sửa Q Task 1 | `TA_QUESTIONS` trong `build_checklists.py` rồi chạy lại |
| Thêm bài đã chấm theo checklist | Thêm dòng vào tab Bài rồi chạy lại script → `dataset/task2_checklist.json`; bài "Giáo viên đã chấm" được dùng làm bài mẫu và bộ đánh giá |
| Bộ nhập liệu cũ (xlsx) | `php artisan ai-examiner:import-dataset <file.xlsx>` (Task 1 dùng làm bài mẫu văn phong cho tới khi có bài chấm theo checklist) |

## Đo độ chính xác

```bash
php artisan ai-examiner:evaluate --task=2 --limit=3   # chạy thử 3 bài
php artisan ai-examiner:evaluate --task=2             # 10 bài giáo viên đã chấm theo checklist
php artisan ai-examiner:evaluate --task=1             # Task 1: so với bộ nhập liệu cũ
```

Leave-one-out (bài đang chấm bị loại khỏi bài mẫu). In bảng band AI / giáo viên, MAE từng tiêu chí, % mức tiêu chí nhỏ khớp,
tiêu chí ưu tiên, số token. Báo cáo JSON có câu trả lời và bằng chứng từng Q ở `storage/app/ai_examiner/eval/` — gửi EDTIKA rà
những Q AI trả lời khác giáo viên. Lưu ý: tab "So sánh cách tính" cho thấy chính checklist cũng lệch so với giáo viên ở vài bài,
nên lệch có thể đến từ checklist chứ không chỉ từ AI.

## Chi phí

Mỗi bài = 5 request. Đo trên prompt thật: Task 2 khoảng 11–14k token vào mỗi request tiêu chí; Task 1 7–12k (tiêu chí TA thêm
3 ảnh biểu đồ). Hướng dẫn chung và phần Q của từng tiêu chí được đánh dấu cache (Anthropic prompt caching) nên lần chấm sau rẻ hơn.
Theo giá Sonnet 5.6 ($2 / triệu token vào, $10 / triệu token ra, đọc cache $0,10 / triệu), ước tính khoảng $0,2–0,35 mỗi bài
(token suy nghĩ tính là token ra). Số token thực tế từng bài: `result.meta.usage`; lệnh evaluate in tổng token để tính chính xác. Giảm chi phí: `AI_EXAMINER_LLM_EXAMPLES=1`, tắt `example_charts`.

## Test

```bash
php artisan test tests/Unit/AiExaminer
```

- `ChecklistScorerTest`: cách tính điểm (dùng kết quả Q của bài AIW_T2_03 trong tab Q), trần, trừ số từ, chênh TR/CC, làm tròn xuống, nâng mức lỗi lặp, tiêu chí ưu tiên, Task 1.
- `LlmWritingGraderTest`: luồng đầy đủ với API giả lập (`Http::fake`), không tốn token.
