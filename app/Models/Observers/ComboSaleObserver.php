<?php

namespace App\Models\Observers;

use App\Models\Sale;
use App\Services\Bundle\ComboService;

/**
 * Mua combo khóa học -> mở quyền các khóa bên trong; hoàn tiền / khóa quyền combo -> đồng bộ sang các khóa đó.
 * Chạy với mọi cách tạo sale (thanh toán, khóa 0đ, admin thêm học viên thủ công...).
 */
class ComboSaleObserver
{
    public function created(Sale $sale)
    {
        if (!empty($sale->bundle_id) and empty($sale->combo_sale_id)) {
            $this->safely(function () use ($sale) {
                app(ComboService::class)->grantIncludedCourses($sale);
            });
        }
    }

    public function updated(Sale $sale)
    {
        if (empty($sale->bundle_id) or !empty($sale->combo_sale_id)) {
            return;
        }

        if ($sale->wasChanged('refund_at') or $sale->wasChanged('access_to_purchased_item')) {
            $this->safely(function () use ($sale) {
                $service = app(ComboService::class);
                $service->syncChildSales($sale);

                // Mở lại quyền combo: cấp lại các khóa chưa có
                if (empty($sale->refund_at) and $sale->access_to_purchased_item) {
                    $service->grantIncludedCourses($sale);
                }
            });
        }
    }

    /**
     * Lỗi ở phần combo (VD: chưa chạy migration) không được làm hỏng luồng thanh toán / hoàn tiền.
     */
    private function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
