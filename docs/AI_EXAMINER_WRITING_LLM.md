# AI Examiner – Module chấm Writing bằng LLM

Module thay `MockWritingGrader` bằng bộ chấm thật, "học" cách chấm từ bộ bài EDTIKA đã chấm
(file *IELTS Writing Nhap Lieu* Task 1 / Task 2). Controller, route và giao diện giữ nguyên;
chỉ đổi driver.

## Cách hoạt động

```
Nộp bài ─► LlmWritingGrader::submit()
             └─ 4 job GradeWritingCriterion (TR/TA, CC, LR, GRA) ─► queue "ai-examiner"
                  └─ CriterionGrader
                       ├─ EssayStats      đếm từ / câu / đoạn / số từ chép đề (code đếm, không để AI đếm)
                       ├─ TrainingSet     chọn k bài mẫu giống nhất (cùng dạng đề, gần đề, trải đều band)
                       ├─ PromptBuilder   rubric + quy tắc nhận xét EDTIKA + bài mẫu + bài cần chấm
                       └─ LlmClient       Anthropic / OpenAI, bắt buộc trả JSON đúng schema
Màn chờ ─► status()  đọc cache từng tiêu chí (done / processing / failed)
Kết quả ─► result()  ResultAssembler: ghép 4 tiêu chí, áp quy tắc cứng, overall, tiêu chí ưu tiên
```

- **Học từ dữ liệu = few-shot có hiệu chỉnh**, không fine-tune: 24 bài hiện có chưa đủ để fine-tune.
  Mỗi tiêu chí, AI thấy 3 bài mẫu cùng dạng đề kèm band, mức 16 tiêu chí nhỏ, nhận xét KL/ĐM/HC/CT
  và danh sách lỗi của giám khảo → chấm và viết nhận xét theo đúng giọng EDTIKA.
  EDTIKA gửi thêm bài → chạy lại lệnh import, AI tự có thêm bài mẫu, không sửa code.
- **Task 1**: ảnh biểu đồ được gửi kèm (chỉ ở tiêu chí TA) để AI đối chiếu số liệu.
- **Quy tắc cứng** (`config/ai_examiner.php` → `guards`): lỗi từ vựng ≥ 3/100 từ → LR tối đa 6
  (khớp cả 24 bài mẫu). Quy tắc độ dài Task 2 (< 240 từ sau khi bỏ cụm chép đề → TR −1) nằm trong rubric.
- **Tiêu chí ưu tiên**: band thấp nhất; hoà thì ưu tiên TR/TA, rồi tiêu chí có mức tiêu chí nhỏ thấp hơn.

## Dữ liệu ↔ giao diện

| File nhập liệu | Kết quả trả cho giao diện |
|---|---|
| `TR_TA_band`… | `criteria[].band` |
| `*_nhan_xet` KL / ĐM / HC / CT | `summary` = KL, `feedback` = cả 4 dòng, `tips` = HC + CT |
| `TR_TA1…GRA4` (mức) | `sub_criteria[].level` (+ `level_label`), `band` = null |
| `*_tieu_chi_nho` | `sub_criteria[].comment` |
| `loi` (mã \| mức \| sai => sửa \| giải thích) | `sub_criteria[].issues[]` + vị trí `start/end` để highlight |
| `uu_tien_tieu_chi(_nho)` | `focus_criterion`, `focus_sub_criterion` |

Giao diện breakdown hiển thị mức (Proficient/Competent/…) thay cho band ở tiêu chí nhỏ, và khối
Điểm mạnh / Hạn chế / Cách cải thiện của tiêu chí lớn. Bài mẫu band 6.5/7/8 (`samples`) chưa có
trong dữ liệu nên đang để trống (giao diện hiện "Chưa có bài mẫu cho mức band này").

## Cài đặt

```env
AI_EXAMINER_DRIVER=llm
AI_EXAMINER_LLM_PROVIDER=anthropic        # hoặc openai
AI_EXAMINER_LLM_MODEL=claude-sonnet-5-5   # model hỗ trợ ảnh + tool/JSON schema
AI_EXAMINER_LLM_API_KEY=...
QUEUE_CONNECTION=database                  # hoặc redis
# AI_EXAMINER_CHART_HOSTS=cdn.edtika.vn    # nếu ảnh biểu đồ nằm trên host khác APP_URL
```

```bash
php artisan queue:table && php artisan migrate      # nếu dùng queue database và chưa có bảng jobs
php artisan queue:work --queue=ai-examiner --timeout=300   # chạy ≥ 2 worker để 4 tiêu chí chấm song song
```

Không có worker (`QUEUE_CONNECTION=sync`): job chạy sau khi trả response, vẫn hoạt động nhưng chậm
(4 tiêu chí nối tiếp) — chỉ dùng khi thử.

## Cập nhật dữ liệu huấn luyện

```bash
php artisan ai-examiner:import-dataset "IELTS Writing Nhap Lieu task 1.xlsx" "_IELTS Writing Nhap Lieu Task 2.xlsx"
```

Ghi vào `resources/ai_examiner/dataset/` (task1.json, task2.json, charts/, comment_rules.json).
Dòng có `split = test` không được dùng làm bài mẫu — dành để đánh giá.

Rubric từng tiêu chí: `resources/ai_examiner/rubric/*.md` — dán Grading Checklist chính thức vào đây.

## Đo độ chính xác

```bash
php artisan ai-examiner:evaluate --task=2
php artisan ai-examiner:evaluate --task=1 --ids=T1-HV1,T1-HV3
```

Leave-one-out: chấm lại từng bài đã có điểm (bài đó bị loại khỏi bài mẫu), so với giám khảo:
MAE từng tiêu chí, % khớp / lệch ≤ 0.5, % mức tiêu chí nhỏ khớp, % lỗi của giám khảo được AI bắt,
tiêu chí ưu tiên. Báo cáo JSON chi tiết (kèm nhận xét AI vs giám khảo) ở `storage/app/ai_examiner/eval/`.

Mục tiêu đề xuất trước khi mở cho học viên: MAE ≤ 0.5 từng tiêu chí, overall lệch ≤ 0.5 ở ≥ 90% bài.

## Chi phí

Mỗi bài = 4 request. Đo trên dữ liệu hiện tại (3 bài mẫu/tiêu chí): ~6.5–7.5k token văn bản vào mỗi
request; Task 1 tiêu chí TA thêm 4 ảnh biểu đồ (3 bài mẫu + bài cần chấm). Token ra phụ thuộc số lỗi
(bài mẫu có 5–38 lỗi/bài). System prompt và rubric được đánh dấu cache (Anthropic prompt caching).
Số token thực tế của từng bài nằm trong `result.meta.usage`. Giảm chi phí: `AI_EXAMINER_LLM_EXAMPLES=2`,
tắt `example_charts`.

## Test

```bash
php artisan test tests/Unit/AiExaminer
```

Test dùng `Http::fake`, không gọi API thật.
