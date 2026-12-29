<?php

namespace App\Services\Dashboard;

use App\Models\GroupUser;
use App\Models\LiveCourse;
use App\Models\Session;
use App\Models\Webinar;
use Illuminate\Support\Carbon;

/**
 * Lịch sự kiện theo tháng trên dashboard: lớp trực tuyến (live_courses) và buổi học trong khóa (sessions).
 * Quyền xem live_courses giống EventsController::getLiveCourseEvent().
 */
class StudentCalendarService
{
    public function month($user, ?string $month = null): array
    {
        $timezone = getTimezone() ?: 'UTC';
        $start = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)$month)
            ? Carbon::createFromFormat('Y-m-d H:i:s', $month . '-01 00:00:00', $timezone)
            : Carbon::now($timezone)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $events = array_merge(
            $this->liveCourses($user, $start->timestamp, $end->timestamp),
            $this->sessions($user, $start->timestamp, $end->timestamp)
        );

        usort($events, function ($a, $b) {
            return $a['start'] <=> $b['start'];
        });

        $byDay = [];
        foreach ($events as $event) {
            $at = Carbon::createFromTimestamp($event['start'], $timezone);
            $event['time'] = $at->format('H:i')
                . (!empty($event['end']) ? '–' . Carbon::createFromTimestamp($event['end'], $timezone)->format('H:i') : '');
            $event['date'] = $at->format('d/m/Y');
            $byDay[(int)$at->format('j')][] = $event;
        }

        $today = Carbon::now($timezone);

        return [
            'month' => $start->format('Y-m'),
            'label' => trans('student_dashboard.month_label', ['month' => $start->format('m'), 'year' => $start->format('Y')]),
            'prev' => $start->copy()->subMonthNoOverflow()->format('Y-m'),
            'next' => $start->copy()->addMonthNoOverflow()->format('Y-m'),
            // Số ô trống trước ngày 1 (tuần bắt đầu từ thứ Hai)
            'offset' => $start->dayOfWeekIso - 1,
            'days' => $start->daysInMonth,
            'today' => $today->format('Y-m') === $start->format('Y-m') ? (int)$today->format('j') : null,
            // object để JSON luôn là {} kể cả khi rỗng
            'events' => (object)$byDay,
        ];
    }

    private function liveCourses($user, int $from, int $to): array
    {
        $groupIds = GroupUser::query()->where('user_id', $user->id)->pluck('group_id')->all();
        $bundleIds = $user->getPurchasedBundlesIds();

        return LiveCourse::query()
            ->where('status', LiveCourse::$Active)
            ->approved() // sự kiện giáo viên tạo phải được Manager duyệt mới lên lịch
            ->whereBetween('date', [$from, $to])
            ->where(function ($query) use ($user, $groupIds, $bundleIds) {
                $query->where('creator_id', $user->id)
                    ->orWhereIn('group_id', $groupIds)
                    ->orWhereIn('bundle_id', $bundleIds)
                    ->orWhereHas('students', function ($query) use ($user) {
                        $query->where('users.id', $user->id);
                    });
            })
            ->with(['creator:id,full_name', 'bundle'])
            ->get()
            ->map(function ($live) {
                return $this->event($live->event_type === LiveCourse::TYPE_WORKSHOP ? 'workshop' : 'live', $live->title, $live, $live->getJoinLink(), optional($live->bundle)->title);
            })
            ->all();
    }

    private function sessions($user, int $from, int $to): array
    {
        $webinarIds = $user->getPurchasedCoursesIds();

        if (empty($webinarIds)) {
            return [];
        }

        return Session::query()
            ->whereIn('webinar_id', $webinarIds)
            ->where('status', Session::$Active)
            ->whereBetween('date', [$from, $to])
            ->whereHas('webinar', function ($query) {
                $query->where('status', Webinar::$active);
            })
            ->with(['creator:id,full_name', 'webinar'])
            ->get()
            ->map(function ($session) {
                return $this->event('session', $session->title, $session, $session->getJoinLink(), optional($session->webinar)->title);
            })
            ->all();
    }

    private function event(string $type, $title, $model, $joinUrl, $courseTitle): array
    {
        $start = (int)$model->date;
        $end = !empty($model->duration) ? $start + (int)$model->duration * 60 : null;
        $openFrom = $start - (int)config('student_dashboard.join_before_minutes', 15) * 60;
        $openTo = ($end ?: $start + 3600) + (int)$model->extra_time_to_join * 60;

        if (time() < $openFrom) {
            $state = 'upcoming';
        } elseif (time() <= $openTo) {
            $state = 'open';
        } else {
            $state = 'ended';
        }

        return [
            'id' => (int)$model->id,
            'type' => $type,
            'description' => trim(strip_tags((string)$model->description)),
            'title' => (string)$title,
            'course' => (string)$courseTitle,
            'teacher' => (string)optional($model->creator)->full_name,
            'start' => $start,
            'end' => $end,
            'state' => $state,
            'has_link' => !empty($joinUrl),
            // Link vào lớp chỉ gửi xuống trình duyệt khi lớp đang mở
            'join_url' => ($state === 'open' && !empty($joinUrl)) ? $joinUrl : null,
        ];
    }
}
