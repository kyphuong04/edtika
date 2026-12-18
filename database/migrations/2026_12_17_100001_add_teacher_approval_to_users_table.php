<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Duyệt tài khoản giáo viên tự đăng ký.
 * - teacher_approval_status: null = không thuộc luồng duyệt (học viên, teacher do admin tạo, teacher cũ),
 *   'pending' = đang chờ Manager/CEO duyệt, 'approved' = đã duyệt.
 *   Đơn bị từ chối thì tài khoản bị xoá (email đăng ký lại được), nên không có trạng thái 'rejected'.
 * - teacher_reviewed_by / teacher_reviewed_at: ai duyệt, lúc nào (unix time, giống created_at của users).
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'teacher_approval_status')) {
                $table->string('teacher_approval_status', 20)->nullable()->index();
            }
            if (!Schema::hasColumn('users', 'teacher_reviewed_by')) {
                $table->unsignedInteger('teacher_reviewed_by')->nullable();
            }
            if (!Schema::hasColumn('users', 'teacher_reviewed_at')) {
                $table->unsignedInteger('teacher_reviewed_at')->nullable();
            }
        });
    }

    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (['teacher_approval_status', 'teacher_reviewed_by', 'teacher_reviewed_at'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    if ($column === 'teacher_approval_status') {
                        $table->dropIndex(['teacher_approval_status']);
                    }
                    $table->dropColumn($column);
                }
            }
        });
    }
};
