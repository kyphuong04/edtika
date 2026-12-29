<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hỗ trợ + Chat Mentor trên dashboard học viên, dùng chung bảng supports:
 * - channel: 'chat' = cuộc chat với Mentor (mỗi khóa một cuộc), NULL = yêu cầu hỗ trợ như trước.
 * - student_seen_id: id tin nhắn cuối học viên đã xem, để đếm phản hồi chưa đọc.
 */
return new class extends Migration {
    public function up()
    {
        Schema::table('supports', function (Blueprint $table) {
            if (!Schema::hasColumn('supports', 'channel')) {
                $table->string('channel', 16)->nullable()->after('department_id');
            }
            if (!Schema::hasColumn('supports', 'student_seen_id')) {
                $table->unsignedInteger('student_seen_id')->default(0)->after('status');
            }
        });

        // Yêu cầu cũ coi như đã xem, tránh hiện số chưa đọc dồn từ trước
        DB::statement('UPDATE supports SET student_seen_id = COALESCE((SELECT MAX(id) FROM support_conversations WHERE support_id = supports.id), 0)');
    }

    public function down()
    {
        Schema::table('supports', function (Blueprint $table) {
            $table->dropColumn(['channel', 'student_seen_id']);
        });
    }
};
