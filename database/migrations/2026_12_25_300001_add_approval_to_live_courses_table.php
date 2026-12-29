<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Giáo viên tạo sự kiện -> Manager / CEO duyệt -> hiện lên lịch học viên.
 * Sự kiện cũ và sự kiện do Admin / Manager / CEO tạo mặc định là "approved".
 */
return new class extends Migration {
    public function up()
    {
        Schema::table('live_courses', function (Blueprint $table) {
            $table->string('event_type', 16)->default('class')->after('creator_id'); // class | workshop
            $table->string('approval_status', 16)->default('approved')->index()->after('status'); // pending | approved | rejected
            $table->unsignedInteger('submitted_at')->nullable();
            $table->unsignedInteger('reviewed_by')->nullable();
            $table->unsignedInteger('reviewed_at')->nullable();
            $table->string('reject_reason', 1000)->nullable();
            // Link chủ phòng Zoom, chỉ dành cho người tạo. Cột link chỉ còn chứa link tham gia.
            $table->text('zoom_start_link')->nullable();
        });
    }

    public function down()
    {
        Schema::table('live_courses', function (Blueprint $table) {
            $table->dropColumn([
                'event_type', 'approval_status', 'submitted_at', 'reviewed_by', 'reviewed_at', 'reject_reason', 'zoom_start_link',
            ]);
        });
    }
};
