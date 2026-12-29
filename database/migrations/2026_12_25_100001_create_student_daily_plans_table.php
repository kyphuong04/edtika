<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kế hoạch hôm nay của học viên: danh sách nhiệm vụ được cố định theo ngày + khóa học.
 * Chỉ lưu "nhiệm vụ nào", KHÔNG lưu trạng thái hoàn thành (luôn đọc từ tiến độ thật của khóa).
 */
return new class extends Migration {
    public function up()
    {
        if (Schema::hasTable('student_daily_plans')) {
            return;
        }

        Schema::create('student_daily_plans', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('user_id');
            $table->string('course_key', 40); // bundle:12
            $table->date('plan_date'); // theo múi giờ của học viên
            $table->text('items'); // ["pre:15", "video:20", "quiz:7", "post:3"]
            $table->unsignedInteger('created_at');

            $table->unique(['user_id', 'course_key', 'plan_date'], 'student_daily_plans_unique');
        });
    }

    public function down()
    {
        Schema::dropIfExists('student_daily_plans');
    }
};
