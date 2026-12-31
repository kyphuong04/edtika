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
AI_EXAMINER_LLM_API_KEY=sk-ant-...
AI_EXAMINER_LLM_PROFILE=economy            # quality | balanced | economy | custom — xem mục Chi phí
AI_EXAMINER_BAND8_SAMPLE=on_demand         # bài mẫu Band 8: on_demand | eager | off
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

## Chi phí — chọn model theo từng bước

Mỗi bài = 4 request tiêu chí + 1 request tổng hợp (+ 1 request bài mẫu Band 8 nếu học viên chọn xem).
Giá (USD / 1 triệu token, tháng 12/2026): Sonnet 5.6 $2 vào / $10 ra; Haiku 5.5 $0,10 vào / $0,50 ra (prompt ≤ 100K token).
Token suy nghĩ tính là token ra. Bảng giá nằm ở `config('ai_examiner.llm.prices')` — cập nhật khi Anthropic đổi giá.

| `AI_EXAMINER_LLM_PROFILE` | TR/TA | CC · LR · GRA | Tổng hợp | Ước tính / bài |
|---|---|---|---|---|
| `quality` | Sonnet 5.6 | Sonnet 5.6 | Sonnet 5.6 | ~$0,30 |
| `balanced` | Sonnet 5.6 | Haiku 5.5 | Haiku 5.5 · effort low | ~$0,08 |
| `economy` (mặc định) | Haiku 5.5 | Haiku 5.5 | Haiku 5.5 · effort low | ~$0,02 |

Ghi đè từng bước (thắng profile): `AI_EXAMINER_LLM_MODEL_<BƯỚC>`, `AI_EXAMINER_LLM_EFFORT_<BƯỚC>` với BƯỚC = TR, TA, CC, LR, GRA, SUMMARY, BAND8.
Ví dụ: `AI_EXAMINER_LLM_MODEL_GRA=claude-sonnet-5-6`, `AI_EXAMINER_LLM_EFFORT_CC=low`.
`AI_EXAMINER_LLM_PROFILE=custom` → mọi bước dùng `AI_EXAMINER_LLM_MODEL` / `AI_EXAMINER_LLM_EFFORT`.

**Chọn profile bằng số liệu** (cùng 10 bài giáo viên đã chấm):

```bash
php artisan ai-examiner:evaluate --task=2 --profile=economy
php artisan ai-examiner:evaluate --task=2 --profile=balanced
php artisan ai-examiner:evaluate --task=2 --profile=quality
php artisan ai-examiner:evaluate --task=2 --model=claude-haiku-5-5   # 1 model cho mọi tiêu chí
```

Mỗi lần in model từng tiêu chí, độ lệch so với giáo viên và chi phí thật (`Chi phí ước tính 4 tiêu chí: $… / bài`).
Chọn profile rẻ nhất mà độ lệch chấp nhận được; nếu chỉ một tiêu chí kém thì nâng riêng tiêu chí đó bằng biến ghi đè.

Các cách giảm thêm:
- **Bài mẫu Band 8** (`AI_EXAMINER_BAND8_SAMPLE`): `on_demand` (mặc định) — chỉ tạo khi học viên chọn "Band 8.0+", 1 lần / bài, có cache;
  `eager` — tạo luôn ở bước tổng hợp; `off` — không tạo.
- `AI_EXAMINER_LLM_EXAMPLES=1`: bớt một bài mẫu few-shot (khoảng 4–6k token vào mỗi request).
- Hướng dẫn chung và phần Q từng tiêu chí được cache (prompt caching): đọc cache chỉ tốn 5% giá token vào.
- Batch API giảm 50% nhưng trả kết quả chậm (tới vài giờ) — không dùng cho học viên chờ điểm; hợp cho chấm hàng loạt / evaluate.

Chi phí thực tế từng bài: `result.meta.cost_usd`; model từng bước: `result.meta.models`.

## Test

```bash
php artisan test tests/Unit/AiExaminer
```

- `ChecklistScorerTest`: cách tính điểm (dùng kết quả Q của bài AIW_T2_03 trong tab Q), trần, trừ số từ, chênh TR/CC, làm tròn xuống, nâng mức lỗi lặp, tiêu chí ưu tiên, Task 1.
- `LlmWritingGraderTest`: luồng đầy đủ với API giả lập (`Http::fake`), không tốn token.


## Tốc độ chấm (chế độ song song)

Mặc định `AI_EXAMINER_LLM_DISPATCH=parallel`: mỗi bài là **1 job** `GradeWritingAll`, gửi 4 tiêu chí **cùng lúc** (request bất đồng bộ); tiêu chí nào xong được **lưu ngay** nên màn hình chấm tick từng mục, sau đó chạy luôn bước tổng hợp trong job đó.

`AI_EXAMINER_LLM_DISPATCH=sequential`: cùng 1 job nhưng chấm lần lượt TR/TA → CC → GRA → LR → tổng hợp (đúng thứ tự trên màn hình, chậm hơn ~3 lần).
Thời gian ≈ tiêu chí chậm nhất + bước tổng hợp, không phụ thuộc số worker — hợp với hosting chỉ chạy được cron.

- Request lỗi mạng / 429 / 5xx trong pool được gửi lại tuần tự (có retry); lỗi 4xx đánh dấu riêng tiêu chí đó là failed.
- `AI_EXAMINER_LLM_DISPATCH=jobs`: kiểu cũ, mỗi tiêu chí 1 job — chỉ dùng khi có ≥4 worker supervisor.

Worker trên hosting cPanel (cron mỗi phút): dùng `--max-time` để worker sống gần trọn phút và nhặt job trong vài giây,
thay vì `--stop-when-empty` (job phải chờ tới lần cron sau, mất tới 60 giây):

```
* * * * * cd /path/to/edtika && php artisan queue:work --queue=ai-examiner --max-time=55 --sleep=2 --timeout=600 --tries=1 >> storage/logs/ai-worker.log 2>&1
```

Muốn nhanh hơn nữa (đổi lại độ kỹ khi trả lời checklist): `AI_EXAMINER_LLM_EFFORT_TR=low` … (`_TA`, `_CC`, `_LR`, `_GRA`).


## Bài kẹt ở màn "đang chấm"

```
php artisan ai-examiner:doctor          # kiểm tra driver, key, bảng jobs, job chờ quá lâu, failed_jobs, cache, retry_after
php artisan ai-examiner:doctor --ping   # thêm 1 request API rất nhỏ để thử key (< $0.001)
```

Nguyên nhân hay gặp: worker không chạy hoặc thiếu `--queue=ai-examiner`; `retry_after` của queue database ≤ thời gian job
(mặc định Laravel 90s — repo đã nâng lên 900s, chỉnh bằng `DB_QUEUE_RETRY_AFTER`); web và worker chạy khác user nên không đọc được cache file.
