<?php

namespace App\Services\AiExaminer\Llm;

/**
 * Số liệu đếm được của bài làm — tính bằng code để LLM không phải tự đếm (LLM đếm hay sai).
 * Các con số này được đưa vào prompt như "dữ kiện", giám khảo EDTIKA cũng dùng đúng các số này
 * trong nhận xét (vd: "Bài có 234 từ…", "8/12 câu (67%)…", "9 × 100 / 209 = 4,3").
 */
class EssayStats
{
    public static function make(string $essay, string $prompt = ''): array
    {
        $essay = self::normalize($essay);
        $paragraphs = array_values(array_filter(preg_split('/\n\s*\n/u', $essay), fn ($p) => trim($p) !== ''));
        $sentences = self::sentences($essay);
        $words = self::wordCount($essay);
        $copied = $prompt !== '' ? self::copiedWords($essay, $prompt) : 0;

        return [
            'words' => $words,
            'copied_from_prompt' => $copied,
            'words_excluding_copied' => max(0, $words - $copied),
            'paragraphs' => count($paragraphs),
            'sentences' => count($sentences),
            'avg_sentence_length' => count($sentences) ? round($words / count($sentences), 1) : 0,
        ];
    }

    public static function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        $text = preg_replace("/[ \t]+\n/u", "\n", $text);   // khoảng trắng cuối dòng
        $text = preg_replace("/\n[ \t]+/u", "\n", $text);   // thụt đầu dòng

        return trim($text);
    }

    public static function wordCount(string $text): int
    {
        return (int)preg_match_all('/\S+/u', $text);
    }

    /** Câu kèm vị trí ký tự (offset theo mb_*, khớp JS Array.from). */
    public static function sentences(string $text): array
    {
        $result = [];
        if (preg_match_all('/[^.!?\n]+[.!?]*/u', $text, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [$chunk, $byte]) {
                $trimmed = trim($chunk);
                if (self::wordCount($trimmed) < 3) {
                    continue;
                }
                $start = mb_strlen(substr($text, 0, $byte)) + (mb_strlen($chunk) - mb_strlen(ltrim($chunk)));
                $result[] = ['text' => $trimmed, 'start' => $start, 'end' => $start + mb_strlen($trimmed)];
            }
        }

        return $result;
    }

    /**
     * Số từ chép nguyên cụm từ đề: các chuỗi ≥ 4 từ liên tiếp trùng đề bài.
     * (Giám khảo: "Sau khi bỏ 5 từ chép đề, còn 229 từ")
     */
    public static function copiedWords(string $essay, string $prompt, int $minRun = 4): int
    {
        $tok = fn ($s) => preg_split('/\s+/u', trim(mb_strtolower(preg_replace('/[^\p{L}\p{N}\s\']/u', ' ', $s))), -1, PREG_SPLIT_NO_EMPTY);
        $e = $tok($essay);
        $p = $tok($prompt);
        if (count($e) < $minRun || count($p) < $minRun) {
            return 0;
        }

        $grams = [];
        for ($i = 0; $i + $minRun <= count($p); $i++) {
            $grams[implode(' ', array_slice($p, $i, $minRun))] = true;
        }

        $marked = array_fill(0, count($e), false);
        for ($i = 0; $i + $minRun <= count($e); $i++) {
            if (isset($grams[implode(' ', array_slice($e, $i, $minRun))])) {
                for ($j = $i; $j < $i + $minRun; $j++) {
                    $marked[$j] = true;
                }
            }
        }

        return count(array_filter($marked));
    }

    /** Đoạn thứ mấy (0-based) chứa vị trí ký tự $offset; đoạn ngăn bởi dòng trống. */
    public static function paragraphIndex(string $essay, int $offset): int
    {
        // Cắt trên bài gốc (offset tính theo bài gốc) rồi mới chuẩn hoá xuống dòng
        $before = ltrim(str_replace(["\r\n", "\r"], "\n", mb_substr($essay, 0, $offset)));

        return (int)preg_match_all('/\n[ \t]*\n(?:[ \t]*\n)*/u', $before);
    }

    /**
     * Tìm vị trí đoạn trích (anchor) trong bài: khớp chính xác → không phân biệt hoa thường
     * → bỏ qua khác biệt khoảng trắng/dấu nháy. Trả [start, end] hoặc [null, null].
     */
    public static function locate(string $essay, string $anchor, int $from = 0): array
    {
        $anchor = trim($anchor);
        if ($anchor === '') {
            return [null, null];
        }

        foreach ([false, true] as $ci) {
            $pos = $ci ? mb_stripos($essay, $anchor, $from) : mb_strpos($essay, $anchor, $from);
            if ($pos === false && $from > 0) {
                $pos = $ci ? mb_stripos($essay, $anchor) : mb_strpos($essay, $anchor);
            }
            if ($pos !== false) {
                return [$pos, $pos + mb_strlen($anchor)];
            }
        }

        // So khớp mềm: chuẩn hoá nháy cong/thẳng và khoảng trắng
        $quote = fn ($s) => str_replace(['’', '‘', '“', '”'], ["'", "'", '"', '"'], $s);
        $parts = array_map(fn ($w) => preg_quote($quote($w), '/'), preg_split('/\s+/u', $quote($anchor)));
        $pattern = '/' . implode('\s+', $parts) . '/iu';
        if (preg_match($pattern, $quote($essay), $m, PREG_OFFSET_CAPTURE)) {
            $start = mb_strlen(substr($quote($essay), 0, $m[0][1]));

            return [$start, $start + mb_strlen($m[0][0])];
        }

        return [null, null];
    }
}
