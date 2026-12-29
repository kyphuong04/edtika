<?php

/**
 * Cấu hình Bảng điều khiển học viên (theo demo V32 của khách).
 */
return [
    // false = quay lại dashboard cũ (dashboard/student/index.blade.php) mà không cần sửa code
    'new_ui' => env('STUDENT_DASHBOARD_NEW_UI', true),

    // Cho phép xem giao diện với dữ liệu mẫu qua /panel?preview=1 (luôn hiện nhãn "Dữ liệu mẫu").
    // Mặc định chỉ bật ở máy dev (APP_ENV=local).
    'allow_preview' => env('STUDENT_DASHBOARD_PREVIEW', env('APP_ENV') === 'local'),

    // Số bài gợi ý trong "Kế hoạch hôm nay" và số từ trong "Từ vựng hôm nay"
    'plan_items' => 4,
    'vocabulary_words' => 5,

    // Mở nút "Vào lớp" trước giờ học bao nhiêu phút
    'join_before_minutes' => 15,

    // Khung Chat Mentor chỉ hiện tin trong số ngày này (dữ liệu gốc vẫn giữ trong bảng support_conversations)
    'chat_days' => 30,
];
