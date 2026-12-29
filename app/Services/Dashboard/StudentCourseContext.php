<?php

namespace App\Services\Dashboard;

use App\Models\Bundle;
use App\Models\BundleWebinar;
use App\Models\UserMeta;
use App\Models\Webinar;
use Illuminate\Support\Collection;

/**
 * Khóa học học viên đang có quyền học và khóa đang được chọn (ô chuyển khóa ở sidebar).
 *
 * Mỗi khóa có một key dạng "bundle:12" hoặc "webinar:5" (module mua lẻ).
 * Khóa đang chọn lưu ở users_metas (name = dashboard_course) nên giữ nguyên khi đổi thiết bị.
 */
class StudentCourseContext
{
    const META_NAME = 'dashboard_course';

    /** Sidebar và dashboard cùng dùng trong một request nên chỉ truy vấn một lần */
    private static $cache = [];

    /**
     * @return Collection [['key', 'type', 'id', 'title', 'slug', 'url', 'model'], ...]
     */
    public function courses($user): Collection
    {
        if (isset(self::$cache[$user->id])) {
            return self::$cache[$user->id];
        }

        $bundleIds = $user->getPurchasedBundlesIds();

        // checkUserHasBought: loại khóa đã hết hạn, tránh chọn xong bị 403 ở trang khóa học
        $bundles = empty($bundleIds) ? collect() : Bundle::query()
            ->whereIn('id', $bundleIds)
            ->where('status', 'active')
            ->where('is_combo', false)
            ->get()
            ->filter(function ($bundle) use ($user) {
                return $bundle->checkUserHasBought($user);
            });

        $courses = $bundles->map(function ($bundle) {
            return $this->format('bundle', $bundle);
        })->values();

        // Module mua lẻ; module đã nằm trong khóa ở trên thì không liệt kê lại
        $webinarIds = array_diff(
            $user->getPurchasedCoursesIds(),
            BundleWebinar::query()->whereIn('bundle_id', $bundleIds)->pluck('webinar_id')->all()
        );

        if (!empty($webinarIds)) {
            $courses = $courses->concat(
                Webinar::query()
                    ->whereIn('id', $webinarIds)
                    ->where('status', Webinar::$active)
                    ->get()
                    ->filter(function ($webinar) use ($user) {
                        return $webinar->checkUserHasBought($user);
                    })
                    ->map(function ($webinar) {
                        return $this->format('webinar', $webinar);
                    })
            )->values();
        }

        return self::$cache[$user->id] = $courses;
    }

    /**
     * Khóa đang chọn; chưa chọn (hoặc khóa cũ không còn quyền) thì lấy khóa đầu tiên.
     */
    public function current($user): ?array
    {
        $courses = $this->courses($user);

        if ($courses->isEmpty()) {
            return null;
        }

        $key = UserMeta::query()
            ->where('user_id', $user->id)
            ->where('name', self::META_NAME)
            ->value('value');

        return $courses->firstWhere('key', $key) ?: $courses->first();
    }

    public function select($user, string $key): bool
    {
        if (!$this->courses($user)->contains('key', $key)) {
            return false;
        }

        UserMeta::query()->updateOrCreate(
            ['user_id' => $user->id, 'name' => self::META_NAME],
            ['value' => $key]
        );

        return true;
    }

    private function format(string $type, $model): array
    {
        return [
            'key' => $type . ':' . $model->id,
            'type' => $type,
            'id' => (int)$model->id,
            'title' => $model->title,
            'slug' => $model->slug,
            'url' => '/panel/courses/purchases/' . $model->slug,
            'model' => $model,
        ];
    }
}
