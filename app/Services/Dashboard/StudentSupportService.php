<?php

namespace App\Services\Dashboard;

use App\Models\Support;
use App\Models\SupportConversation;
use App\Models\SupportDepartment;
use App\Models\Webinar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Yêu cầu hỗ trợ và Chat Mentor của học viên (PDF mục 16, 17), dùng chung hệ thống Support sẵn có:
 * - Nội dung học -> supports.webinar_id: giáo viên trả lời ở /panel/support.
 * - Việc khác    -> supports.department_id: Admin trả lời ở trang Supports.
 * - Chat Mentor  -> như nội dung học, thêm channel = 'chat', mỗi khóa một cuộc.
 */
class StudentSupportService
{
    const CHANNEL_CHAT = 'chat';

    private static $ready;

    /** false = chưa chạy migration: sidebar và dashboard dùng trang hỗ trợ cũ */
    public static function ready(): bool
    {
        if (is_null(self::$ready)) {
            self::$ready = Schema::hasColumn('supports', 'channel') && Schema::hasColumn('supports', 'student_seen_id');
        }

        return self::$ready;
    }

    /* ---------------- Mentor ---------------- */

    /**
     * Module dùng để liên hệ giáo viên của khóa: ưu tiên module do giáo viên chính của khóa dạy.
     */
    public function mentorWebinar(?array $course): ?Webinar
    {
        if (empty($course)) {
            return null;
        }

        if ($course['type'] === 'webinar') {
            return !empty($course['model']->teacher_id) ? $course['model'] : null;
        }

        return Webinar::query()
            ->join('bundle_webinars', 'bundle_webinars.webinar_id', '=', 'webinars.id')
            ->where('bundle_webinars.bundle_id', $course['id'])
            ->where('webinars.status', Webinar::$active)
            ->whereNotNull('webinars.teacher_id')
            ->orderByRaw('webinars.teacher_id = ? DESC', [(int)$course['model']->teacher_id])
            ->orderByRaw('bundle_webinars.`order` IS NULL, bundle_webinars.`order` ASC')
            ->orderBy('bundle_webinars.id')
            ->select('webinars.*')
            ->first();
    }

    /* ---------------- Số chưa đọc ---------------- */

    /** @return array ['support' => int, 'chat' => int] chat chỉ tính khóa đang chọn */
    public function unread($user, ?array $course): array
    {
        $base = DB::table('support_conversations')
            ->join('supports', 'supports.id', '=', 'support_conversations.support_id')
            ->where('supports.user_id', $user->id)
            ->whereColumn('support_conversations.id', '>', 'supports.student_seen_id')
            ->where(function ($query) use ($user) {
                $query->whereNull('support_conversations.sender_id')
                    ->orWhere('support_conversations.sender_id', '!=', $user->id);
            });

        $chat = $this->chatThread($user, $course);

        return [
            'support' => (clone $base)->whereNull('supports.channel')->count(),
            'chat' => empty($chat) ? 0 : (clone $base)
                ->where('supports.id', $chat->id)
                ->where('support_conversations.created_at', '>=', $this->chatSince())
                ->count(),
        ];
    }

    public function markSeen(Support $support, ?int $conversationId = null): void
    {
        $lastId = $conversationId ?: (int)SupportConversation::query()->where('support_id', $support->id)->max('id');

        // Chỉ tiến, không lùi (hai tab mở cùng lúc)
        Support::query()->where('id', $support->id)->where('student_seen_id', '<', $lastId)->update(['student_seen_id' => $lastId]);
    }

    /* ---------------- Yêu cầu hỗ trợ ---------------- */

    /** Nơi nhận: giáo viên của khóa (nội dung học) và các phòng ban Admin đã tạo */
    public function targets(?array $course): array
    {
        $targets = [];
        $webinar = $this->mentorWebinar($course);

        if (!empty($webinar)) {
            $targets[] = [
                'value' => 'teacher',
                'label' => trans('student_dashboard.support_to_teacher', ['teacher' => optional($webinar->teacher)->full_name]),
            ];
        }

        foreach (SupportDepartment::query()->orderBy('id')->get() as $department) {
            $targets[] = ['value' => 'department:' . $department->id, 'label' => $department->title];
        }

        return $targets;
    }

    public function tickets($user, int $limit = 50): array
    {
        $supports = Support::query()
            ->where('user_id', $user->id)
            ->whereNull('channel')
            ->with(['department', 'webinar.teacher:id,full_name'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $unread = DB::table('support_conversations')
            ->join('supports', 'supports.id', '=', 'support_conversations.support_id')
            ->whereIn('supports.id', $supports->pluck('id'))
            ->whereColumn('support_conversations.id', '>', 'supports.student_seen_id')
            ->where(function ($query) use ($user) {
                $query->whereNull('support_conversations.sender_id')
                    ->orWhere('support_conversations.sender_id', '!=', $user->id);
            })
            ->groupBy('supports.id')
            ->selectRaw('supports.id, COUNT(*) as total')
            ->pluck('total', 'id');

        return $supports->map(function ($support) use ($unread) {
            return $this->formatTicket($support) + ['unread' => (int)($unread[$support->id] ?? 0)];
        })->all();
    }

    public function ticket($user, int $id): ?Support
    {
        return Support::query()
            ->where('user_id', $user->id)
            ->whereNull('channel')
            ->with(['department', 'webinar.teacher:id,full_name'])
            ->find($id);
    }

    public function formatTicket(Support $support): array
    {
        $status = $support->status === 'close' ? 'closed' : ($support->status === 'supporter_replied' ? 'replied' : 'open');

        return [
            'id' => $support->id,
            'code' => 'TK' . str_pad($support->id, 5, '0', STR_PAD_LEFT),
            'title' => $support->title,
            'to' => !empty($support->department)
                ? $support->department->title
                : (string)optional(optional($support->webinar)->teacher)->full_name,
            'date' => dateTimeFormat($support->created_at, 'd/m/Y', false),
            'status' => $status,
            'status_text' => trans('student_dashboard.support_status_' . $status),
        ];
    }

    /**
     * @return Support|null null = nơi nhận không hợp lệ
     */
    public function createTicket($user, ?array $course, string $target, string $title, string $message): ?Support
    {
        $data = ['title' => $title];

        if ($target === 'teacher') {
            $webinar = $this->mentorWebinar($course);
            if (empty($webinar)) {
                return null;
            }
            $data['webinar_id'] = $webinar->id;
        } else {
            $department = SupportDepartment::query()->find((int)str_replace('department:', '', $target));
            if (empty($department)) {
                return null;
            }
            $data['department_id'] = $department->id;
        }

        $support = $this->createSupport($user, $data);
        $this->addMessage($user, $support, $message);
        $this->notifyStaff($user, $support, true);

        return $support;
    }

    public function reply($user, Support $support, string $message): SupportConversation
    {
        $conversation = $this->addMessage($user, $support, $message);
        $this->notifyStaff($user, $support, false);

        return $conversation;
    }

    /* ---------------- Chat Mentor ---------------- */

    public function chatThread($user, ?array $course): ?Support
    {
        if (empty($course)) {
            return null;
        }

        $query = Support::query()->where('user_id', $user->id)->where('channel', self::CHANNEL_CHAT);

        if ($course['type'] === 'webinar') {
            $query->where('webinar_id', $course['id']);
        } else {
            $query->whereIn('webinar_id', $course['model']->bundleWebinars()->pluck('webinar_id'));
        }

        return $query->orderBy('id')->first();
    }

    public function sendChat($user, array $course, string $message): ?SupportConversation
    {
        $support = $this->chatThread($user, $course);
        // Mentor chưa trả lời tin trước thì không gửi thêm thông báo cho từng tin
        $waiting = !empty($support) && $support->status === 'open';

        if (empty($support)) {
            $webinar = $this->mentorWebinar($course);
            if (empty($webinar)) {
                return null;
            }

            // Khóa dòng học viên: gửi tin đầu tiên từ hai tab cùng lúc vẫn chỉ tạo một cuộc chat
            $support = DB::transaction(function () use ($user, $course, $webinar) {
                DB::table('users')->where('id', $user->id)->lockForUpdate()->first();

                return $this->chatThread($user, $course) ?: $this->createSupport($user, [
                    'webinar_id' => $webinar->id,
                    'channel' => self::CHANNEL_CHAT,
                    'title' => trans('student_dashboard.chat_thread_title', ['course' => $course['title']]),
                ]);
            });
        }

        $conversation = $this->addMessage($user, $support, $message);

        if (!$waiting) {
            $this->notifyStaff($user, $support, false);
        }

        return $conversation;
    }

    /** Học viên chỉ thấy tin trong số ngày cấu hình (30 ngày); dữ liệu gốc không bị xóa */
    public function chatSince(): int
    {
        return time() - max(1, (int)config('student_dashboard.chat_days', 30)) * 86400;
    }

    /* ---------------- Tin nhắn ---------------- */

    public function messages($user, Support $support, int $afterId = 0, ?int $since = null): array
    {
        return SupportConversation::query()
            ->where('support_id', $support->id)
            ->where('id', '>', $afterId)
            ->when($since, function ($query) use ($since) {
                $query->where('created_at', '>=', $since);
            })
            ->with(['sender:id,full_name', 'supporter:id,full_name'])
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->reverse()
            ->map(function ($conversation) use ($user) {
                return $this->formatMessage($user, $conversation);
            })
            ->values()
            ->all();
    }

    public function formatMessage($user, SupportConversation $conversation): array
    {
        return [
            'id' => $conversation->id,
            'mine' => (int)$conversation->sender_id === (int)$user->id,
            'name' => (string)optional($conversation->supporter ?: $conversation->sender)->full_name,
            'text' => $conversation->message,
            'attach' => !empty($conversation->attach) ? url($conversation->attach) : null,
            'time' => dateTimeFormat($conversation->created_at, 'd/m H:i', false),
        ];
    }

    private function createSupport($user, array $data): Support
    {
        return Support::query()->create($data + [
            'user_id' => $user->id,
            'status' => 'open',
            'created_at' => time(),
            'updated_at' => time(),
        ]);
    }

    private function addMessage($user, Support $support, string $message): SupportConversation
    {
        $conversation = SupportConversation::query()->create([
            'support_id' => $support->id,
            'sender_id' => $user->id,
            'message' => $message,
            'attach' => null,
            'created_at' => time(),
        ]);

        // Yêu cầu đã đóng mà học viên nhắn tiếp thì mở lại, như trang hỗ trợ cũ
        $support->update(['status' => 'open', 'updated_at' => time()]);

        return $conversation;
    }

    /**
     * Dùng lại đúng các mẫu thông báo của trang hỗ trợ cũ.
     * Lỗi khi gửi thông báo chỉ ghi log: tin nhắn đã lưu rồi, báo lỗi sẽ khiến học viên gửi lại lần nữa.
     */
    private function notifyStaff($user, Support $support, bool $isNew): void
    {
        try {
            $this->sendStaffNotification($user, $support, $isNew);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function sendStaffNotification($user, Support $support, bool $isNew): void
    {
        if (!empty($support->webinar_id)) {
            $webinar = Webinar::query()->find($support->webinar_id);
            if (!empty($webinar->teacher_id)) {
                sendNotification($isNew ? 'support_message' : 'support_message_replied', [
                    '[c.title]' => $webinar->title,
                    '[u.name]' => $user->full_name,
                ], $webinar->teacher_id);
            }
        } else {
            sendNotification($isNew ? 'support_message_admin' : 'support_message_replied_admin', [
                '[s.t.title]' => $support->title,
            ], 1);
        }
    }
}
