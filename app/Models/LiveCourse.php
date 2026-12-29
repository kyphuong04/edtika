<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class LiveCourse extends Model
{
    const TYPE_CLASS = 'class';
    const TYPE_WORKSHOP = 'workshop';

    const APPROVAL_PENDING = 'pending';
    const APPROVAL_APPROVED = 'approved';
    const APPROVAL_REJECTED = 'rejected';

    public $timestamps = false;

    protected $table = 'live_courses';

    protected $guarded = ['id'];

    public static $Active   = 'active';
    public static $Inactive = 'inactive';

    private static $approvalReady;

    public function creator()
    {
        return $this->belongsTo('App\User', 'creator_id', 'id');
    }

    public function reviewer()
    {
        return $this->belongsTo('App\User', 'reviewed_by', 'id');
    }

    public function group()
    {
        return $this->belongsTo(Group::class, 'group_id', 'id');
    }

    public function bundle()
    {
        return $this->belongsTo(Bundle::class, 'bundle_id', 'id');
    }

    public function students()
    {
        return $this->belongsToMany('App\\User', 'live_course_students', 'live_course_id', 'user_id');
    }

    /** false = chưa chạy migration duyệt sự kiện: mọi thứ hoạt động như trước */
    public static function approvalReady(): bool
    {
        if (is_null(self::$approvalReady)) {
            self::$approvalReady = Schema::hasColumn('live_courses', 'approval_status');
        }

        return self::$approvalReady;
    }

    /** Sự kiện học viên được thấy */
    public function scopeApproved($query)
    {
        return self::approvalReady() ? $query->where('live_courses.approval_status', self::APPROVAL_APPROVED) : $query;
    }

    public function isApproved(): bool
    {
        return !self::approvalReady() || $this->approval_status === self::APPROVAL_APPROVED;
    }

    public function endsAt(): int
    {
        return (int)$this->date + (int)$this->duration * 60;
    }

    public function getJoinLink()
    {
        $isCreator = auth()->check() && (int)auth()->id() === (int)$this->creator_id;

        if ($isCreator && !empty($this->zoom_start_link)) {
            return $this->zoom_start_link;
        }

        // Lớp Zoom tạo trước đây lưu nhầm link chủ phòng (/s/{id}?zak=...) vào cột link: đổi sang link tham gia
        if (!$isCreator && $this->session_api === 'zoom'
            && preg_match('#^(https?://[^/]+)/s/(\d+)#', (string)$this->link, $match)) {
            return $match[1] . '/j/' . $match[2];
        }

        return $this->link;
    }
}
