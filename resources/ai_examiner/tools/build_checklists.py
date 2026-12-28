"""Dựng cấu hình checklist cho AI Examiner từ Grading Checklist của EDTIKA.

Dùng:
    python3 -I build_checklists.py <Task_2_Grading_Checklist (bản xuất text)> <thư mục resources/ai_examiner>

Đầu vào là bản xuất "## Sheet name: <tên sheet>" + CSV của Google Sheet checklist.
Đầu ra:
    checklist/task2.json        35 Q của Task 2 (tab Chấm) + bảng 11 trần (tab Logic Chart)
    checklist/task1.json        Task 1: bộ Q Task Achievement do Webie đề xuất theo cùng cấu trúc,
                                CC / LR / GRA dùng chung Q của Task 2 (đã bỏ phần chỉ dành cho Task 2)
    dataset/task2_checklist.json 12 bài tab Bài (đã chấm theo checklist) — bài mẫu + bộ đánh giá
"""
import copy
import csv
import io
import json
import os
import re
import sys



def sheets(path):
    raw = open(path, encoding='utf-8').read()
    parts = re.split(r'^## Sheet name: (.+)$', raw, flags=re.M)
    return {parts[i].strip(): parts[i + 1] for i in range(1, len(parts), 2)}


def parse_cham(txt):
    lines = txt.split('\n')
    start = next(i for i, l in enumerate(lines) if l.startswith('Tiêu chí,Q,'))
    rows = list(csv.reader(io.StringIO('\n'.join(lines[start:]))))
    qs, order = {}, []
    for r in rows[1:]:
        if len(r) < 5 or not r[1].strip() or not r[2].strip():
            continue
        head = [h.strip() for h in r[1].split('\n')]
        m = re.search(r'([A-Z]+\d-Q\d)', r[1])
        if not m:
            continue
        code = m.group(1)
        if code not in qs:
            sub_title = next((h for h in head if '·' in h), None)
            qs[code] = {
                'code': code,
                'criterion': r[0].strip(),
                'sub': code.split('-')[0],
                'sub_title': sub_title.split('—')[0].strip() if sub_title else None,
                'question': '',
                'key': any('TRỌNG ĐIỂM' in h for h in head),
                'note': '',
                'improve': '',
                'options': [],
            }
            order.append(code)
        q = qs[code]
        if not q['question']:
            q['question'] = next((h for h in head if h and code not in h and '·' not in h and 'TRỌNG' not in h), '')
        if not q['note'] and len(r) > 7:
            q['note'] = r[7].strip()
        if not q['improve'] and len(r) > 11:
            q['improve'] = r[11].strip()
        q['options'].append({'text': re.sub(r'^\d+\.\s*', '', r[2].strip()), 'result': r[4].strip()})

    out = []
    for code in order:
        q = qs[code]
        opts = [o for o in q['options'] if not o['text'].startswith('(Đã bỏ')]
        default = opts.pop() if opts and re.match(r'^(→\s*)?(Không câu nào|Cả 4 câu)', opts[-1]['text']) else None
        q['options'] = opts
        q['default'] = default['result'] if default else None
        q['default_text'] = re.sub(r'^→\s*', '', default['text']) if default else None
        out.append(q)
    return out


# Bảng 11 trần (tab Logic Chart, bước 1a) — thứ tự dễ gỡ → khó gỡ.
# options: số thứ tự câu (1-based) trong Q mà khi trả lời Có thì kích hoạt dòng trần đó.
CAP_PRIORITY = [
    {'order': 1, 'label': 'Lập trường nước đôi', 'triggers': [['TR2-Q1', [5]]]},
    {'order': 2, 'label': '3-4 chỗ nhảy ý / 1 đoạn rối thứ tự', 'triggers': [['CC2-Q1', [3]]]},
    {'order': 3, 'label': '3-5 lỗi ngữ pháp VỪA hoặc 1 NẶNG', 'triggers': [['GRA4-Q1', [3]]]},
    {'order': 4, 'label': 'Lập trường đổi phía', 'triggers': [['TR2-Q1', [4]]]},
    {'order': 5, 'label': 'Mạch bài đứt / ngắt đoạn sai nhiều', 'triggers': [['CC2-Q1', [2]], ['CC1-Q1', [3]]]},
    {'order': 6, 'label': 'Văn nói / lỗi từ vựng ảnh hưởng', 'triggers': [['LR2-Q3', [2]], ['LR4-Q2', [4]]]},
    {'order': 7, 'label': 'Thiếu ví dụ / khẳng định tuyệt đối', 'triggers': [['TR3-Q2', [2, 3]], ['TR3-Q3', [1]]]},
    {'order': 8, 'label': 'Từ 2 ý chính không được giải thích', 'triggers': [['TR3-Q1', [2]]]},
    {'order': 9, 'label': 'Thiếu phần bắt buộc / sai hình thức', 'triggers': [['TR1-Q3', [2]], ['TR1-Q1', [1, 2]]]},
    {'order': 10, 'label': 'Lỗi ngữ pháp/từ vựng nặng, ít câu phức, văn nói nhiều',
     'triggers': [['GRA4-Q1', [1, 2]], ['GRA3-Q1', [1]], ['LR2-Q3', [1]], ['LR4-Q2', [1, 2, 3]], ['LR1-Q1', [1]]]},
]

COMMON = {
    'level_map': [[8, 'proficient'], [7, 'competent'], [6, 'average'], [0, 'developing']],
    'tie_order': ['GRA', 'CC', 'LR', 'TR'],
    'adjust_questions': ['TR1-Q2', 'TR1-Q4'],
    'max_band': 8,
}


def build_task2(s):
    return {
        'task': 2,
        'version': 'checklist v1 (EDTIKA)',
        'status': 'EDTIKA',
        'min_words': 250,
        'word_threshold': 240,
        'criteria': {'TR': ['TR1', 'TR2', 'TR3', 'TR4'], 'CC': ['CC1', 'CC2', 'CC3', 'CC4'],
                     'LR': ['LR1', 'LR2', 'LR3', 'LR4'], 'GRA': ['GRA1', 'GRA2', 'GRA3', 'GRA4']},
        'cap_priority': CAP_PRIORITY,
        # CC1-Q2 câu 1 = Có → TR3-Q1 cũng tính band 4 (ghi chú trong tab Chấm)
        'cross_rules': [{'if': ['CC1-Q2', 1], 'then': ['TR3-Q1', 4]}],
        # Không trừ TR khi đã bị phạt vì thiếu phần
        'no_deduct_when': [['TR1-Q1', 'cap'], ['TR1-Q3', [4, 5]], ['TR2-Q1', [3]]],
        'questions': parse_cham(s['Chấm']),
        **COMMON,
    }


TA_QUESTIONS = [
    {
        'code': 'TA0-Q1', 'criterion': 'TA', 'sub': 'TA0', 'sub_title': None, 'key': False,
        'question': 'Đề thuộc dạng biểu đồ nào, và các nhóm / hạng mục / mốc chính bắt buộc phải mô tả là gì?',
        'note': 'Chọn đúng một dạng. Ghi vào Bằng chứng danh sách các biểu đồ, nhóm, hạng mục, mốc thời gian hoặc giai đoạn chính mà bài bắt buộc phải bao phủ; TA1-Q3 và TA3-Q1 dùng danh sách này.',
        'improve': '',
        'options': [
            {'text': 'Đề có từ 2 biểu đồ / bảng khác loại hoặc cùng loại?', 'result': 'Mixed'},
            {'text': 'Line graph?', 'result': 'Line Graph'},
            {'text': 'Bar chart?', 'result': 'Bar Chart'},
            {'text': 'Pie chart?', 'result': 'Pie Chart'},
            {'text': 'Table?', 'result': 'Table'},
            {'text': 'Process (quy trình)?', 'result': 'Process'},
            {'text': 'Map (bản đồ)?', 'result': 'Map'},
        ],
        'default': 'Chưa xác định', 'default_text': 'Không câu nào đúng',
    },
    {
        'code': 'TA1-Q1', 'criterion': 'TA', 'sub': 'TA1', 'sub_title': 'TA1 · Task Fulfillment', 'key': False,
        'question': 'Bài có đúng hình thức một bài báo cáo không (đoạn văn, có mở bài giới thiệu biểu đồ, không gạch đầu dòng, không viết thành thư hay bài luận)?',
        'note': 'Chỉ xét hình thức. Ngắt đoạn đúng hay sai chấm ở CC1-Q1. Ý kiến cá nhân, suy diễn nguyên nhân chấm ở TA4-Q2.',
        'improve': 'Viết theo khung: mở bài paraphrase đề → overview → 2 thân bài mô tả số liệu; không gạch đầu dòng.',
        'options': [
            {'text': 'Từ một nửa số câu trở lên là gạch đầu dòng hoặc ghi chú, hoặc bài viết sai thể loại (thư, bài luận nêu quan điểm)?', 'result': 'Trần 4'},
            {'text': 'Thiếu mở bài giới thiệu biểu đồ, hoặc có 1 đoạn viết dạng ghi chú, gạch đầu dòng?', 'result': 'Trần 5'},
        ],
        'default': 'Đạt', 'default_text': 'Không câu nào đúng',
    },
    {
        'code': 'TA1-Q2', 'criterion': 'TA', 'sub': 'TA1', 'sub_title': None, 'key': False,
        'question': 'Bài có đủ số từ không?',
        'note': 'Đếm cả bài nhưng bỏ mọi chuỗi từ 4 từ liền nhau trở lên chép nguyên văn từ đề (hệ thống đã đếm sẵn). Mốc đạt là 140 từ (đề yêu cầu 150). Dưới mốc thì trừ TỐI ĐA 1 band TA. Không trừ nếu TA đã bị trần vì hình thức (TA1-Q1) hoặc TA1-Q3 ra band 4/5.',
        'improve': 'Đủ 150 từ bằng cách thêm số liệu so sánh cho nhóm còn thiếu, không thêm câu lặp ý.',
        'options': [
            {'text': 'Bài có từ 20 từ trở xuống?', 'result': 'TR = 1'},
            {'text': 'Bài có dưới 140 từ (không tính chuỗi chép đề)?', 'result': 'Trừ 1'},
        ],
        'default': 'Đạt', 'default_text': 'Không câu nào đúng',
    },
    {
        'code': 'TA1-Q3', 'criterion': 'TA', 'sub': 'TA1', 'sub_title': None, 'key': True,
        'question': 'Bài có mô tả đủ mọi biểu đồ, nhóm, hạng mục, mốc hoặc giai đoạn chính của đề không?',
        'note': 'Danh sách lấy từ TA0-Q1. "Nhắc lướt" = chỉ gọi tên, không có số liệu hay đặc điểm. Dạng Process: mỗi giai đoạn là một phần. Dạng Map: mỗi khu vực thay đổi chính là một phần.',
        'improve': 'Trước khi viết: liệt kê mọi biểu đồ / nhóm / mốc chính và gán mỗi mục vào một thân bài.',
        'options': [
            {'text': 'Bỏ sót cả một biểu đồ (dạng kết hợp), hoặc bỏ sót từ một nửa số nhóm / hạng mục / giai đoạn trở lên?', 'result': '4'},
            {'text': 'Bỏ sót 1 nhóm, hạng mục, mốc thời gian chính hoặc 1 giai đoạn; hoặc chỉ mô tả một phần thời gian của đề?', 'result': '5'},
            {'text': 'Có 1 nhóm hoặc hạng mục chính chỉ được nhắc lướt, không có số liệu hay đặc điểm?', 'result': '6'},
            {'text': 'Có 1 chi tiết phụ quan trọng (đơn vị, mốc giữa kỳ, nhóm nhỏ nổi bật) không được nhắc tới?', 'result': '7'},
            {'text': 'Phân bổ chưa cân đối: một nhóm được tả dài hơn hẳn mức cần thiết so với nhóm khác?', 'result': '8'},
        ],
        'default': '8+', 'default_text': 'Không câu nào đúng',
    },
    {
        'code': 'TA2-Q1', 'criterion': 'TA', 'sub': 'TA2', 'sub_title': 'TA2 · Overview Quality', 'key': True,
        'question': 'Bài có overview nêu rõ các đặc điểm nổi bật nhất không?',
        'note': 'Overview = câu/đoạn khái quát xu hướng chung, nhóm cao nhất/thấp nhất, thay đổi lớn nhất, điểm giao nhau; không chứa số liệu chi tiết. Đặc điểm "nổi bật nhất" là điều người đọc thấy đầu tiên khi nhìn biểu đồ. Dạng kết hợp: overview phải bao quát mọi biểu đồ.',
        'improve': 'Viết overview 1-2 câu ngay sau mở bài: nêu 2 đặc điểm lớn nhất, có so sánh, không có số.',
        'options': [
            {'text': 'Không có overview; hoặc overview chỉ là số liệu chi tiết; hoặc nêu sai đặc điểm chính?', 'result': '5'},
            {'text': 'Overview chỉ chép lại đề hoặc nói chung chung (không nêu được đặc điểm nào cụ thể)?', 'result': '5'},
            {'text': 'Overview chỉ nêu 1 đặc điểm; hoặc (dạng kết hợp) chỉ bao quát 1 biểu đồ; hoặc nằm lẫn trong thân bài, khó nhận ra?', 'result': '6'},
            {'text': 'Overview có từ 2 đặc điểm nhưng bỏ đặc điểm nổi bật nhất, hoặc chèn số liệu chi tiết?', 'result': '7'},
            {'text': 'Overview rõ nhưng chưa có so sánh trực tiếp giữa các nhóm, hoặc diễn đạt dài, chưa gọn?', 'result': '8'},
        ],
        'default': '8+', 'default_text': 'Không câu nào đúng',
    },
    {
        'code': 'TA3-Q1', 'criterion': 'TA', 'sub': 'TA3', 'sub_title': 'TA3 · Key Feature Selection & Coverage', 'key': True,
        'question': 'Bài có chọn đúng các đặc điểm chính và có số liệu minh hoạ đi kèm không?',
        'note': 'Mốc then chốt: đầu kỳ, cuối kỳ, đỉnh, đáy, điểm giao nhau, thay đổi lớn nhất. "Liệt kê máy móc" = tả lần lượt gần như mọi con số theo thứ tự trong biểu đồ, không nhóm, không so sánh.',
        'improve': 'Mỗi thân bài chọn 2-3 mốc then chốt, mỗi mốc có 1 số liệu và 1 so sánh.',
        'options': [
            {'text': 'Phần lớn bài nhầm chi tiết phụ với đặc điểm chính?', 'result': '4'},
            {'text': 'Liệt kê máy móc gần như mọi số liệu; hoặc từ 2 thân bài không có số liệu minh hoạ?', 'result': '5'},
            {'text': 'Có 1 thân bài không có số liệu; hoặc bỏ 1 mốc then chốt; hoặc có chi tiết không liên quan?', 'result': '6'},
            {'text': 'Có 2 chỗ chọn số liệu chưa cần thiết hoặc chọn mốc chưa tối ưu?', 'result': '7'},
            {'text': 'Có 1 chỗ như vậy?', 'result': '8'},
        ],
        'default': '8+', 'default_text': 'Không câu nào đúng',
    },
    {
        'code': 'TA3-Q2', 'criterion': 'TA', 'sub': 'TA3', 'sub_title': None, 'key': False,
        'question': 'Số liệu có được nhóm và so sánh hợp lý không?',
        'note': 'Câu so sánh trực tiếp = một câu đặt ít nhất 2 nhóm cạnh nhau (higher than, twice as much as, while, whereas, compared with). Nhóm hợp lý = mỗi thân bài một biểu đồ, hoặc một nhóm cùng xu hướng, hoặc một giai đoạn.',
        'improve': 'Gom các nhóm cùng xu hướng vào một đoạn và nối bằng while / whereas / compared with.',
        'options': [
            {'text': 'Mô tả từng nhóm riêng lẻ, cả bài không có câu so sánh trực tiếp nào?', 'result': '5'},
            {'text': 'Chỉ có 1 câu so sánh trực tiếp, hoặc cách nhóm số liệu không theo logic nào?', 'result': '6'},
            {'text': 'Có 2-3 câu so sánh nhưng 1 thân bài trộn các nhóm khác xu hướng?', 'result': '7'},
            {'text': 'Nhóm hợp lý, so sánh đủ nhưng có 1 chỗ có thể gộp so sánh gọn hơn?', 'result': '8'},
        ],
        'default': '8+', 'default_text': 'Không câu nào đúng',
    },
    {
        'code': 'TA4-Q1', 'criterion': 'TA', 'sub': 'TA4', 'sub_title': 'TA4 · Accuracy of Data / Information', 'key': True,
        'question': 'Số liệu và xu hướng trong bài có khớp với biểu đồ không?',
        'note': 'Đối chiếu từng con số và từng xu hướng với ảnh biểu đồ. Tính là sai: số lệch rõ so với biểu đồ, nhầm đơn vị (% với percentage points, thousand với million), nhầm nhóm, mô tả ngược chiều xu hướng. Ước lượng có around / approximately vẫn chấp nhận nếu sát. Không có ảnh biểu đồ: chọn "Không câu nào đúng" và ghi "không kiểm chứng được số liệu" vào Bằng chứng.',
        'improve': 'Sau khi viết, dò lại từng con số với biểu đồ: đúng nhóm, đúng năm, đúng đơn vị.',
        'options': [
            {'text': 'Phần lớn số liệu sai, hoặc mô tả sai xu hướng chính của cả biểu đồ?', 'result': '4'},
            {'text': 'Có từ 3 số liệu sai, hoặc 1 xu hướng chính bị mô tả ngược chiều?', 'result': '5'},
            {'text': 'Có 2 số liệu sai, hoặc nhầm đơn vị?', 'result': '6'},
            {'text': 'Có 1 số liệu sai?', 'result': '7'},
            {'text': 'Có 1 chỗ ước lượng hơi lệch (around / approximately chưa sát)?', 'result': '8'},
        ],
        'default': '8+', 'default_text': 'Không câu nào đúng',
    },
    {
        'code': 'TA4-Q2', 'criterion': 'TA', 'sub': 'TA4', 'sub_title': None, 'key': False,
        'question': 'Bài có thông tin không có trong biểu đồ không (ý kiến cá nhân, suy diễn nguyên nhân, dự đoán)?',
        'note': 'Tính mỗi câu hoặc mệnh đề đưa thông tin ngoài biểu đồ là 1 chỗ. Dự đoán chỉ được phép khi biểu đồ có số liệu dự báo.',
        'improve': 'Chỉ viết điều nhìn thấy trên biểu đồ; bỏ "because", "this shows that people…".',
        'options': [
            {'text': 'Có từ 3 chỗ?', 'result': '5'},
            {'text': 'Có 2 chỗ?', 'result': '6'},
            {'text': 'Có 1 chỗ?', 'result': '7'},
        ],
        'default': '8+', 'default_text': 'Không câu nào đúng',
    },
]

# Phần của Q CC/LR/GRA chỉ đúng với Task 2 → bỏ / thay khi dùng cho Task 1
TASK1_EDITS = {
    'CC1-Q2': [('(Nếu Có, TR3-Q1 “Mỗi ý chính có được giải thích (vì sao, như thế nào) cho tới kết quả không?” cũng tính band 4)', '')],
    'CC2-Q1': [('; hoặc (đề có lập trường) hơn một nửa số câu của thân bài sát kết bài nhất bàn phía đối lập với lập trường', '')],
    'LR1-Q1': [('từ vựng chủ đề', 'từ vựng mô tả số liệu, xu hướng và so sánh')],
}

TASK1_NOTE = ('Task 1: Q của CC, LR, GRA dùng chung với Task 2 (ngưỡng đếm giữ nguyên). '
              '"Thân bài" = các đoạn mô tả số liệu; "câu chủ đề" = câu nêu nhóm hoặc xu hướng chính của đoạn. '
              'LR1: "cụm được tính" là cụm mô tả xu hướng, mức độ, so sánh, tỉ lệ dùng đúng và tự nhiên '
              '(rise sharply, account for, a quarter of, peak at…). Bản đề xuất của Webie — chờ EDTIKA duyệt.')


def build_task1(task2):
    qs = copy.deepcopy(TA_QUESTIONS)
    for q in task2['questions']:
        if q['criterion'] == 'TR':
            continue
        q = copy.deepcopy(q)
        for old, new in TASK1_EDITS.get(q['code'], []):
            for o in q['options']:
                o['text'] = o['text'].replace(old, new).replace('  ', ' ').strip()
            q['question'] = q['question'].replace(old, new)
            q['note'] = q['note'].replace(old, new)
        q['note'] = (q['note'] + '\n\n' + TASK1_NOTE).strip()
        qs.append(q)

    caps = []
    for c in CAP_PRIORITY:
        trig = [t for t in c['triggers'] if not t[0].startswith('TR')]
        if trig:
            caps.append({**c, 'triggers': trig})
    # TA: thiếu phần / sai hình thức xếp cùng mức khó gỡ với TR (dòng 9)
    caps.append({'order': 9, 'label': 'Thiếu phần bắt buộc / sai hình thức (Task 1)', 'triggers': [['TA1-Q3', [1, 2]], ['TA1-Q1', [1, 2]]]})
    caps.sort(key=lambda c: c['order'])

    return {
        'task': 1,
        'version': 'checklist v1 (EDTIKA Task 2) + TA đề xuất của Webie',
        'status': 'Webie đề xuất — chờ EDTIKA duyệt phần TA và ngưỡng Task 1',
        'min_words': 150,
        'word_threshold': 140,
        'criteria': {'TA': ['TA1', 'TA2', 'TA3', 'TA4'], 'CC': ['CC1', 'CC2', 'CC3', 'CC4'],
                     'LR': ['LR1', 'LR2', 'LR3', 'LR4'], 'GRA': ['GRA1', 'GRA2', 'GRA3', 'GRA4']},
        'cap_priority': caps,
        'cross_rules': [],
        'no_deduct_when': [['TA1-Q1', 'cap'], ['TA1-Q3', [4, 5]]],
        'questions': qs,
        **{**COMMON, 'tie_order': ['GRA', 'CC', 'LR', 'TA'], 'adjust_questions': ['TA1-Q2']},
    }


def build_eval_set(s):
    rows = list(csv.reader(io.StringIO(s['Bài'].strip())))
    header = rows[0]
    items = []
    for r in rows[1:]:
        d = dict(zip(header, r))
        if not d.get('bài làm'):
            continue
        levels = {}
        for crit in ('TR', 'CC', 'LR', 'GRA'):
            for m in re.finditer(r'【((?:TR|CC|LR|GRA)\d)[^—】]*—\s*(\w+)】', d.get(f'{crit} 4 tiêu chí nhỏ (gom)', '')):
                levels[m.group(1)] = m.group(2).lower()
        num = lambda v: float(v) if re.match(r'^\d+(\.\d+)?$', (v or '').strip()) else None
        items.append({
            'essay_id': d['essay_id'],
            'task': 2,
            'task_type': d['dạng đề'],
            'prompt': d['đề bài'],
            'essay': d['bài làm'].replace('\r\n', '\n'),
            'word_count': int(d['số từ']) if d['số từ'].isdigit() else None,
            'overall_band': num(d['Overall']),
            'bands': {c: num(d[f'{c} band']) for c in ('TR', 'CC', 'LR', 'GRA')},
            'sub_levels': levels,
            'priority': (d['tiêu chí ưu tiên'] or '').split(' ')[0],
            'status': d['trạng thái'],
            'output': {c: {
                'summary': d.get(f'{c} tóm tắt (thẻ điểm)', ''),
                'overview': d.get(f'{c} tổng quan (4 dòng)', ''),
                'improvements': d.get(f'{c} ưu tiên cải thiện (3 gạch)', ''),
                'subs': d.get(f'{c} 4 tiêu chí nhỏ (gom)', ''),
            } for c in ('TR', 'CC', 'LR', 'GRA')},
            'priority_reason': d.get('lý do ưu tiên', ''),
            'fix_first': d.get('5 điểm sửa trước', ''),
            'sample': d.get('bài mẫu', ''),
        })
    return items


if __name__ == '__main__':
    src, out = sys.argv[1], sys.argv[2]
    s = sheets(src)
    t2 = build_task2(s)
    t1 = build_task1(t2)
    os.makedirs(f'{out}/checklist', exist_ok=True)
    for t in (t1, t2):
        with open(f"{out}/checklist/task{t['task']}.json", 'w', encoding='utf-8') as fh:
            json.dump(t, fh, ensure_ascii=False, indent=1)
        print(f"task{t['task']}.json:", len(t['questions']), 'Q')
    ev = build_eval_set(s)
    with open(f'{out}/dataset/task2_checklist.json', 'w', encoding='utf-8') as fh:
        json.dump(ev, fh, ensure_ascii=False, indent=1)
    print('task2_checklist.json:', len(ev), 'bài')

    # Ví dụ mức lỗi đã duyệt + quy ước mức lỗi (đưa vào prompt LR/GRA).
    # Quy tắc viết nhận xét được tóm tắt tay trong checklist/guide.md.
    with open(f'{out}/checklist/severity_examples.csv', 'w', encoding='utf-8') as fh:
        fh.write(s['Mức độ lỗi'].strip() + '\n')
    with open(f'{out}/checklist/severity_rules.csv', 'w', encoding='utf-8') as fh:
        fh.write(s['Quy ước mức lỗi'].strip() + '\n')
