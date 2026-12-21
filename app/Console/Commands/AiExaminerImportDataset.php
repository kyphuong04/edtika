<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;

/**
 * Nạp file "IELTS Writing Nhap Lieu" (xlsx) của EDTIKA thành dataset cho bộ chấm LLM.
 *
 *   php artisan ai-examiner:import-dataset "IELTS Writing Nhap Lieu task 1.xlsx" "_IELTS Writing Nhap Lieu Task 2.xlsx"
 *
 * - Sheet Nhap_lieu: header dòng 2, dữ liệu từ dòng 4; bỏ dòng thiếu essay_id/essay_text.
 * - Ảnh biểu đồ Task 1 nhúng trong sheet → charts/<essay_id>.png (theo dòng neo ảnh).
 * - Sheet Quy_tac_nhan_xet → comment_rules.json.
 * - Ô overall_band bị Excel đổi thành ngày → tính lại từ 4 band.
 */
class AiExaminerImportDataset extends Command
{
    protected $signature = 'ai-examiner:import-dataset {files* : Đường dẫn file xlsx} {--out= : Thư mục dataset (mặc định config ai_examiner.llm.dataset_path)}';

    protected $description = 'Nạp file nhập liệu IELTS Writing (xlsx) thành dataset cho AI Examiner';

    private const GROUPS = ['TR_TA', 'CC', 'LR', 'GRA'];

    public function handle(): int
    {
        $out = $this->option('out') ?: config('ai_examiner.llm.dataset_path');
        @mkdir("$out/charts", 0775, true);

        foreach ($this->argument('files') as $file) {
            if (!is_file($file)) {
                $this->error("Không thấy file: $file");

                return self::FAILURE;
            }
            $this->importFile($file, $out);
        }

        return self::SUCCESS;
    }

    private function importFile(string $file, string $out): void
    {
        $book = IOFactory::load($file);
        $sheet = $book->getSheetByName('Nhap_lieu');
        if (!$sheet) {
            $this->error("$file: không có sheet Nhap_lieu");

            return;
        }

        $rows = $sheet->toArray(null, true, false, true);
        $header = [];
        foreach ($rows[2] ?? [] as $col => $name) {
            if ($name) {
                $header[trim((string)$name)] = $col;
            }
        }
        $get = fn ($row, $name) => isset($header[$name]) ? ($row[$header[$name]] ?? null) : null;

        // Ảnh theo dòng
        $images = [];
        foreach ($sheet->getDrawingCollection() as $drawing) {
            [, $row] = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::coordinateFromString($drawing->getCoordinates());
            $images[(int)$row] ??= $drawing;
        }

        $items = [];
        $task = null;
        foreach ($rows as $rowNo => $row) {
            if ($rowNo < 4 || !$get($row, 'essay_id') || !$get($row, 'essay_text')) {
                continue;
            }
            $id = trim((string)$get($row, 'essay_id'));
            $task = (int)$get($row, 'task');

            $bands = [];
            foreach (self::GROUPS as $g) {
                $bands[$g] = is_numeric($get($row, "{$g}_band")) ? (float)$get($row, "{$g}_band") : null;
            }
            $overall = $get($row, 'overall_band');
            if (!is_numeric($overall) || $overall > 9) {
                $overall = !in_array(null, $bands, true) ? $this->roundBand(array_sum($bands) / 4) : null;
            }

            $chart = null;
            if (isset($images[$rowNo]) && ($bytes = $this->imageBytes($images[$rowNo]))) {
                $chart = "charts/$id.png";
                file_put_contents("$out/$chart", $bytes);
            }

            $criteria = [];
            foreach (self::GROUPS as $g) {
                $levels = [];
                for ($i = 1; $i <= 4; $i++) {
                    $levels["$g$i"] = $get($row, "$g$i") ? strtolower(trim((string)$get($row, "$g$i"))) : null;
                }
                $criteria[$g] = [
                    'band' => $bands[$g],
                    'comment' => $this->parseLines((string)$get($row, "{$g}_nhan_xet"), '/^\s*(KL|ĐM|HC|CT)\s*:\s*(.*)$/u'),
                    'sub_comments' => $this->parseLines((string)$get($row, "{$g}_tieu_chi_nho"), '/^\s*((?:TR|TA|CC|LR|GRA)\d)\s*:\s*(.*)$/u'),
                    'sub_levels' => $levels,
                ];
            }

            $items[] = [
                'essay_id' => $id,
                'task' => $task,
                'task_type' => $get($row, 'task_type'),
                'topic' => $get($row, 'topic'),
                'prompt' => $get($row, 'prompt_text'),
                'chart' => $chart,
                'essay' => str_replace("\r\n", "\n", (string)$get($row, 'essay_text')),
                'word_count' => (int)$get($row, 'word_count'),
                'overall_band' => $overall !== null ? (float)$overall : null,
                'criteria' => $criteria,
                'errors' => $this->parseErrors((string)$get($row, 'loi')),
                'error_count' => (int)$get($row, 'so_loi'),
                'priority_criterion' => $get($row, 'uu_tien_tieu_chi'),
                'priority_sub' => $get($row, 'uu_tien_tieu_chi_nho'),
                'priority_override' => $get($row, 'ghi_de_uu_tien'),
                'split' => $get($row, 'split'),
            ];
        }

        if (!$task) {
            $this->warn("$file: không có bài nào");

            return;
        }

        file_put_contents("$out/task$task.json", json_encode($items, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
        $this->info(sprintf('%s → task%d.json: %d bài, %d ảnh', basename($file), $task, count($items), count(array_filter(array_column($items, 'chart')))));

        if ($rules = $book->getSheetByName('Quy_tac_nhan_xet')) {
            $list = [];
            $group = null;
            foreach ($rules->toArray(null, true, false, false) as $i => $r) {
                if ($i === 0) {
                    continue;
                }
                if ($r[0] === null && $r[1]) {
                    $group = $r[1];
                    continue;
                }
                if (!empty($r[2])) {
                    $list[] = ['group' => $group, 'name' => $r[1], 'rule' => $r[2], 'good' => $r[3] ?? null, 'avoid' => $r[4] ?? null];
                }
            }
            file_put_contents("$out/comment_rules.json", json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $this->info('comment_rules.json: ' . count($list) . ' quy tắc');
        }
    }

    private function parseLines(string $text, string $pattern): array
    {
        $out = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            if (preg_match($pattern, $line, $m)) {
                $out[$m[1]] = trim($m[2]);
            }
        }

        return $out;
    }

    /** "LR4 | Minor | sai => đúng | giải thích" */
    private function parseErrors(string $text): array
    {
        $errors = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            $parts = array_map('trim', explode('|', $line));
            if (count($parts) < 4) {
                continue;
            }
            [$code, $severity, $change] = $parts;
            [$wrong, $fix] = array_pad(explode('=>', $change, 2), 2, '');
            $errors[] = [
                'sub_code' => $code,
                'severity' => $severity,
                'anchor' => trim($wrong),
                'correction' => trim($fix),
                'explanation' => implode(' | ', array_slice($parts, 3)),
            ];
        }

        return $errors;
    }

    private function imageBytes($drawing): ?string
    {
        if ($drawing instanceof Drawing) {
            return @file_get_contents($drawing->getPath()) ?: null;
        }
        if ($drawing instanceof MemoryDrawing) {
            ob_start();
            imagepng($drawing->getImageResource());

            return ob_get_clean() ?: null;
        }

        return null;
    }

    private function roundBand(float $v): float
    {
        $w = floor($v);
        $f = $v - $w;

        return $f < 0.25 ? $w : ($f < 0.75 ? $w + 0.5 : $w + 1);
    }
}
