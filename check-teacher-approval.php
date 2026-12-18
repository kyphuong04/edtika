<?php
/**
 * Kiểm tra bản cập nhật "Duyệt giáo viên" (commit 6e030a0) đã được áp dụng đủ chưa.
 * Chạy ở thư mục gốc project:   php check-teacher-approval.php
 * Xoá file này sau khi kiểm tra xong.
 */
$files = [
    ['app/Http/Controllers/Admin/TeacherApprovalController.php', '507151ad6c8cd9d10577a5e0d9a4f07920c541c9', ''],
    ['app/Http/Controllers/Api/Auth/LoginController.php', 'f7e3a5fd2d0691dea1b9374146c3fb0457594a3c', 'teacher_pending_approval'],
    ['app/Http/Controllers/Auth/LoginController.php', '02095d23538af765fc0f367a83091ce5b9256f82', 'sendTeacherPendingResponse'],
    ['app/Http/Controllers/Auth/RegisterController.php', '4780e0a76919376056a8f8d485f3c2656f55d280', 'teacherPendingResponse'],
    ['app/Notifications/TeacherRegistrationStatus.php', '8606aee2f6791c1c81999e8ed2a28bfd3f1a7ef4', ''],
    ['app/User.php', '046d3fc960e6cd80fb0396a47ecb4dde261d32ea', 'isPendingTeacherApproval'],
    ['database/migrations/2026_12_17_100001_add_teacher_approval_to_users_table.php', 'efbc1f1a16bc7b51e29b29409de96f1a2bb8863d', ''],
    ['public/assets/design_1/css/edtika-auth-otp.css', 'd273a677027f2d4734cacb82b2c814393d543c07', 'edtika-auth-pending'],
    ['public/assets/design_1/js/edtika-auth-otp.js', '18f79333adc12428665f1803f13720f532dcd11e', 'openTeacherPendingPane'],
    ['resources/views/admin/includes/sidebar/users.blade.php', 'b743b16f454e84554aea7d2c07beccc6ecf2e882', 'canReviewTeachers'],
    ['resources/views/admin/teacher_approvals/index.blade.php', '2be41b6e50d8ef97951b141b6394eafee444865a', ''],
    ['resources/views/design_1/web/emails/teacher_registration_status.blade.php', 'de03a0d0c32439f1123e2d8380a74c230e687f86', ''],
    ['resources/views/design_1/web/layouts/app.blade.php', '1c9c48a67563eb6cea96c1917bd619722ee47751', 'edtika-auth-otp.js?v=2'],
    ['routes/admin.php', 'ee62391b0e012932713eb4b48a49abb1697889ce', 'teacher-approvals'],
];

$root = __DIR__;
$ok = 0; $bad = 0;
echo "== Kiem tra file ==\n";
foreach ($files as [$path, $hash, $marker]) {
    $full = $root . '/' . $path;
    if (!is_file($full)) {
        echo "[THIEU]     $path\n"; $bad++; continue;
    }
    $content = str_replace("\r\n", "\n", file_get_contents($full));
    if (sha1($content) === $hash) {
        echo "[OK]        $path\n"; $ok++; continue;
    }
    if ($marker !== '' && strpos($content, $marker) !== false) {
        echo "[KHAC BAN]  $path  (da co thay doi moi nhung noi dung khong giong het - co the do ban da sua them / merge)\n"; $ok++; continue;
    }
    echo "[CU / SAI]  $path  (chua ap dung ban moi)\n"; $bad++;
}

echo "\n== Kiem tra database & cache ==\n";
try {
    require $root . '/vendor/autoload.php';
    $app = require $root . '/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

    $hasColumn = Illuminate\Support\Facades\Schema::hasColumn('users', 'teacher_approval_status');
    echo $hasColumn ? "[OK]        Cot users.teacher_approval_status da co\n"
                    : "[CHUA]      Chua chay migration -> php artisan migrate\n";
    if (!$hasColumn) $bad++;

    if (file_exists($app->getCachedRoutesPath())) {
        echo "[CANH BAO]  Dang co route cache -> php artisan route:clear\n"; $bad++;
    }
    if (file_exists($app->getCachedConfigPath())) {
        echo "[CANH BAO]  Dang co config cache -> php artisan config:clear\n";
    }

    $last = Illuminate\Support\Facades\DB::table('users')->where('role_name', 'teacher')->orderByDesc('id')
        ->first(['id', 'email', 'status'] + ($hasColumn ? [3 => 'teacher_approval_status'] : []));
    if ($last) {
        echo "            Teacher moi nhat: #{$last->id} {$last->email} | status={$last->status}"
            . ($hasColumn ? " | duyet=" . ($last->teacher_approval_status ?? 'NULL') : '') . "\n";
    }
} catch (\Throwable $e) {
    echo "[LOI]       Khong boot duoc Laravel: " . $e->getMessage() . "\n";
}

if (function_exists('opcache_get_status') && @opcache_get_status(false)) {
    echo "[LUU Y]     OPcache dang bat cho CLI; neu web van chay code cu hay Stop/Start lai Laragon\n";
}

echo "\n== Ket qua: $ok OK, $bad can xu ly ==\n";
