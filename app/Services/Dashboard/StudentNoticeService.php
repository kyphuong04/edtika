<?php

namespace App\Services\Dashboard;

use App\Models\Notification;
use App\Models\NotificationStatus;

/**
 * Thông báo hiện trên thanh EDTIKA NOTICE.
 *
 * Phạm vi nhìn thấy giống NotificationsController@index. Trạng thái "đã đọc" xét theo từng học viên:
 * User::getUnReadNotifications() coi thông báo chung là đã đọc ngay khi có MỘT người đọc, nên không dùng ở đây.
 */
class StudentNoticeService
{
    public function latest($user, int $limit = 6): array
    {
        $notifications = $this->query($user)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $seenIds = NotificationStatus::query()
            ->where('user_id', $user->id)
            ->whereIn('notification_id', $notifications->pluck('id'))
            ->pluck('notification_id')
            ->all();

        return $notifications->map(function ($notification) use ($seenIds) {
            return [
                'id' => $notification->id,
                'title' => $this->plain($notification->title),
                'message' => $this->plain($notification->message),
                'url' => $this->safeUrl($notification->action_url),
                'time' => dateTimeFormat($notification->created_at, 'd/m/Y H:i', false),
                'unread' => !in_array($notification->id, $seenIds),
            ];
        })->all();
    }

    public function markAsRead($user, int $notificationId): bool
    {
        if (!$this->query($user)->where('notifications.id', $notificationId)->exists()) {
            return false;
        }

        NotificationStatus::query()->firstOrCreate(
            ['user_id' => $user->id, 'notification_id' => $notificationId],
            ['seen_at' => time()]
        );

        return true;
    }

    private function query($user)
    {
        $groupId = optional($user->userGroup()->first())->group_id;
        $courseIds = $user->getPurchasedCoursesIds();

        $types = ['all_users'];
        if ($user->isUser()) {
            $types[] = 'students';
        }

        return Notification::query()->where(function ($query) use ($user, $groupId, $courseIds, $types) {
            $query->where(function ($query) use ($user) {
                $query->where('user_id', $user->id)->where('type', 'single');
            })->orWhere(function ($query) use ($types) {
                $query->whereNull('user_id')->whereNull('group_id')->whereIn('type', $types);
            });

            if (!empty($groupId)) {
                $query->orWhere(function ($query) use ($groupId) {
                    $query->where('group_id', $groupId)->where('type', 'group');
                });
            }

            if (!empty($courseIds)) {
                $query->orWhere(function ($query) use ($courseIds) {
                    $query->whereIn('webinar_id', $courseIds)->where('type', 'course_students');
                });
            }
        });
    }

    /** Nội dung thông báo soạn bằng trình soạn thảo HTML: chỉ lấy chữ */
    private function plain($html): string
    {
        $text = preg_replace('/<(br|\/p|\/div|\/li)[^>]*>/i', "\n", (string)$html);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace("/[ \t\u{00A0}]+/u", ' ', preg_replace("/\n\s*\n+/", "\n", $text)));
    }

    /** Chỉ cho link nội bộ */
    private function safeUrl($url): ?string
    {
        $url = trim((string)$url);
        if ($url === '') {
            return null;
        }

        if (preg_match('#^/(?![/\\\\])#', $url)) {
            return $url;
        }

        $host = parse_url($url, PHP_URL_HOST);
        $scheme = parse_url($url, PHP_URL_SCHEME);

        return (in_array($scheme, ['http', 'https'], true) && $host === request()->getHost()) ? $url : null;
    }
}
