<?php

namespace App\Services\Bundle;

use App\Models\Bundle;
use App\Models\BundleComboItem;
use App\Models\BundleVocabularySet;
use App\Models\Sale;
use App\Models\VocabularyFolder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Combo khóa học do Manager tạo (bundle có is_combo = 1).
 *
 * Mua combo -> sale của combo được tạo qua luồng thanh toán bình thường. ComboSaleObserver gọi grantIncludedCourses()
 * để tạo thêm sale 0đ cho từng khóa học trong combo (combo_sale_id = sale của combo), nhờ vậy mọi chỗ kiểm tra
 * "đã mua khóa" hiện có (học, tiến độ, Khóa học của tôi, bộ từ của khóa) dùng được ngay.
 * Hoàn tiền / khóa quyền sale của combo -> đồng bộ sang các sale con.
 * Folder bộ từ / bộ từ vựng trong combo: mở qua vocabularySetIdsForUser() (Dictionary & Flashcard).
 * Folder được tính lúc học viên mở Dictionary, nên bộ từ teacher thêm vào folder sau này (và đã được duyệt) cũng mở luôn.
 */
class ComboService
{
    /**
     * Tạo quyền học các khóa trong combo cho một sale của combo.
     */
    public function grantIncludedCourses(Sale $comboSale): int
    {
        if (empty($comboSale->bundle_id) or !empty($comboSale->combo_sale_id)) {
            return 0;
        }

        if (!empty($comboSale->refund_at) or !$comboSale->access_to_purchased_item) {
            return 0;
        }

        $combo = Bundle::query()->find($comboSale->bundle_id);

        if (empty($combo) or !$combo->is_combo) {
            return 0;
        }

        $bundleIds = $combo->comboItems()
            ->where('item_type', BundleComboItem::TYPE_BUNDLE)
            ->pluck('item_id')
            ->all();

        return $this->grantBundles($comboSale, $bundleIds);
    }

    /**
     * Combo vừa thêm khóa mới: mở luôn cho những học viên đã mua combo.
     */
    public function grantToExistingBuyers(Bundle $combo, array $bundleIds): int
    {
        if (empty($bundleIds)) {
            return 0;
        }

        $granted = 0;

        Sale::query()
            ->where('bundle_id', $combo->id)
            ->whereNull('combo_sale_id')
            ->whereNull('refund_at')
            ->where('access_to_purchased_item', true)
            ->orderBy('id')
            ->chunk(200, function ($sales) use ($bundleIds, &$granted) {
                foreach ($sales as $sale) {
                    $granted += $this->grantBundles($sale, $bundleIds);
                }
            });

        return $granted;
    }

    /**
     * Sale của combo đổi trạng thái (hoàn tiền / khóa quyền / mở lại) -> áp dụng cho các khóa trong combo.
     */
    public function syncChildSales(Sale $comboSale): void
    {
        if (!empty($comboSale->combo_sale_id)) {
            return;
        }

        $children = Sale::query()->where('combo_sale_id', $comboSale->id);

        if (!(clone $children)->exists()) {
            return;
        }

        (clone $children)->update([
            'refund_at' => $comboSale->refund_at,
            'access_to_purchased_item' => (bool)$comboSale->access_to_purchased_item,
        ]);
    }

    /**
     * Bộ từ vựng học viên được dùng nhờ đã mua combo.
     */
    public function vocabularySetIdsForUser($user, ?array $purchasedBundleIds = null): array
    {
        if (empty($user)) {
            return [];
        }

        $purchasedBundleIds = $purchasedBundleIds ?? $user->getPurchasedBundlesIds();

        if (empty($purchasedBundleIds)) {
            return [];
        }

        $comboIds = Bundle::query()
            ->whereIn('id', $purchasedBundleIds)
            ->where('is_combo', true)
            ->pluck('id');

        if ($comboIds->isEmpty()) {
            return [];
        }

        $items = BundleComboItem::query()
            ->whereIn('combo_id', $comboIds)
            ->whereIn('item_type', [BundleComboItem::TYPE_VOCABULARY_SET, BundleComboItem::TYPE_VOCABULARY_FOLDER])
            ->get(['item_type', 'item_id']);

        $setIds = $items->where('item_type', BundleComboItem::TYPE_VOCABULARY_SET)->pluck('item_id');
        $folderIds = $items->where('item_type', BundleComboItem::TYPE_VOCABULARY_FOLDER)->pluck('item_id');

        if ($folderIds->isNotEmpty()) {
            $setIds = $setIds->merge(
                BundleVocabularySet::query()->approved()->whereIn('folder_id', $folderIds)->pluck('id')
            );
        }

        return $setIds
            ->map(function ($id) {
                return (int)$id;
            })
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Lưu danh sách mục của combo theo đúng thứ tự Manager chọn.
     *
     * @return array id các khóa học mới được thêm (để mở cho học viên đã mua)
     */
    public function syncItems(Bundle $combo, array $bundleIds, array $vocabularySetIds, array $folderIds = []): array
    {
        $bundleIds = $this->cleanIds($bundleIds);
        $vocabularySetIds = $this->cleanIds($vocabularySetIds);
        $folderIds = $this->cleanIds($folderIds);

        $existingBundleIds = $combo->comboItems()
            ->where('item_type', BundleComboItem::TYPE_BUNDLE)
            ->pluck('item_id')
            ->map(function ($id) {
                return (int)$id;
            })
            ->all();

        DB::transaction(function () use ($combo, $bundleIds, $vocabularySetIds, $folderIds) {
            BundleComboItem::query()->where('combo_id', $combo->id)->delete();

            $rows = [];
            $now = now();
            $order = 0;

            foreach ($bundleIds as $id) {
                $rows[] = ['combo_id' => $combo->id, 'item_type' => BundleComboItem::TYPE_BUNDLE, 'item_id' => $id, 'sort_order' => $order++, 'created_at' => $now, 'updated_at' => $now];
            }

            foreach ($folderIds as $id) {
                $rows[] = ['combo_id' => $combo->id, 'item_type' => BundleComboItem::TYPE_VOCABULARY_FOLDER, 'item_id' => $id, 'sort_order' => $order++, 'created_at' => $now, 'updated_at' => $now];
            }

            foreach ($vocabularySetIds as $id) {
                $rows[] = ['combo_id' => $combo->id, 'item_type' => BundleComboItem::TYPE_VOCABULARY_SET, 'item_id' => $id, 'sort_order' => $order++, 'created_at' => $now, 'updated_at' => $now];
            }

            if (!empty($rows)) {
                BundleComboItem::query()->insert($rows);
            }
        });

        $combo->unsetRelation('comboItems');

        return array_values(array_diff($bundleIds, $existingBundleIds));
    }

    /**
     * Khóa học Manager được đưa vào combo: khóa đã duyệt, không phải combo khác.
     */
    public function selectableBundles(): Collection
    {
        return Bundle::query()
            ->where('status', Bundle::$active)
            ->where('is_combo', false)
            ->whereNull('hidden_at')
            ->with(['teacher:id,full_name'])
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * Bộ từ vựng teacher tạo, đã được duyệt.
     */
    public function selectableVocabularySets(): Collection
    {
        return BundleVocabularySet::query()
            ->approved()
            ->where('words_count', '>', 0)
            ->with(['bundle', 'creator:id,full_name'])
            ->orderByDesc('approved_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Folder bộ từ của teacher có ít nhất 1 bộ từ đã duyệt (có từ), kèm các bộ đó (approved_sets).
     */
    public function selectableVocabularyFolders(): Collection
    {
        $sets = BundleVocabularySet::query()
            ->approved()
            ->whereNotNull('folder_id')
            ->where('words_count', '>', 0)
            ->orderBy('id')
            ->get();

        if ($sets->isEmpty()) {
            return collect();
        }

        $setsByFolder = $sets->groupBy('folder_id');

        return VocabularyFolder::query()
            ->whereIn('id', $setsByFolder->keys())
            ->with('creator:id,full_name')
            ->orderBy('created_by')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->each(function (VocabularyFolder $folder) use ($setsByFolder) {
                $folder->setAttribute('approved_sets', $setsByFolder->get($folder->id, collect())->values());
            });
    }

    /**
     * Đơn vị tiền của một bộ từ (mặc định VND).
     */
    public static function vocabularySetCurrency(BundleVocabularySet $set): string
    {
        return in_array($set->currency_code, BundleVocabularySet::$currencies, true) ? $set->currency_code : BundleVocabularySet::CURRENCY_VND;
    }

    /**
     * Giá lẻ của cả folder = tổng giá các bộ từ đã duyệt trong folder (cùng đơn vị tiền).
     */
    public static function folderPrice($sets, string $currency): float
    {
        $total = 0.0;

        foreach ($sets as $set) {
            if (self::vocabularySetCurrency($set) === $currency) {
                $total += self::vocabularySetPrice($set);
            }
        }

        return $total;
    }

    /**
     * Giá bán lẻ của một bộ từ (giá bán nếu có, không thì giá gốc).
     */
    public static function vocabularySetPrice(BundleVocabularySet $set): float
    {
        if (!is_null($set->sale_price) and (float)$set->sale_price > 0) {
            return (float)$set->sale_price;
        }

        return (float)($set->original_price ?? 0);
    }

    /**
     * Giá gốc combo = tổng giá bán lẻ các khóa học + bộ từ bên trong (chỉ cộng mục cùng đơn vị tiền với combo).
     */
    public function sumItemPrices(array $bundleIds, array $vocabularySetIds, string $currency, array $folderIds = []): float
    {
        $total = 0.0;

        Bundle::query()->whereIn('id', $this->cleanIds($bundleIds))->get()->each(function (Bundle $bundle) use (&$total, $currency) {
            if ($bundle->getPriceCurrency() === $currency) {
                $total += (float)$bundle->price;
            }
        });

        // Bộ lẻ + các bộ đã duyệt trong folder (bộ nằm trong folder đã chọn không cộng 2 lần)
        $sets = BundleVocabularySet::query()
            ->where(function ($query) use ($vocabularySetIds, $folderIds) {
                $query->whereIn('id', $this->cleanIds($vocabularySetIds));

                if (!empty($folderIds)) {
                    $query->orWhere(function ($query) use ($folderIds) {
                        $query->approved()->whereIn('folder_id', $this->cleanIds($folderIds));
                    });
                }
            })
            ->get();

        return $total + self::folderPrice($sets, $currency);
    }

    /**
     * Band của combo (dùng cho bộ lọc band ở /classes): từ band thấp nhất tới cao nhất của các khóa bên trong.
     */
    public function bandRange(array $bundleIds): array
    {
        $bundles = Bundle::query()->whereIn('id', $this->cleanIds($bundleIds))->get(['band_from', 'band_to']);

        $from = $bundles->pluck('band_from')->filter(function ($value) {
            return !is_null($value);
        })->min();
        $to = $bundles->pluck('band_to')->filter(function ($value) {
            return !is_null($value);
        })->max();

        return [is_null($from) ? null : (float)$from, is_null($to) ? null : (float)$to];
    }

    private function grantBundles(Sale $comboSale, array $bundleIds): int
    {
        $bundleIds = $this->cleanIds($bundleIds);

        if (empty($bundleIds)) {
            return 0;
        }

        // Đã có quyền (mua lẻ trước đó / combo khác) thì không tạo thêm
        $owned = Sale::query()
            ->where('buyer_id', $comboSale->buyer_id)
            ->whereIn('bundle_id', $bundleIds)
            ->whereNull('refund_at')
            ->where('access_to_purchased_item', true)
            ->pluck('bundle_id')
            ->map(function ($id) {
                return (int)$id;
            })
            ->all();

        $bundles = Bundle::query()->whereIn('id', array_diff($bundleIds, $owned))->get(['id', 'creator_id', 'teacher_id']);
        $granted = 0;

        foreach ($bundles as $bundle) {
            Sale::query()->create([
                'buyer_id' => $comboSale->buyer_id,
                'seller_id' => $bundle->teacher_id ?: $bundle->creator_id,
                'order_id' => $comboSale->order_id,
                'bundle_id' => $bundle->id,
                'type' => Sale::$bundle,
                'payment_method' => $comboSale->payment_method,
                'manual_added' => (bool)$comboSale->manual_added,
                'access_to_purchased_item' => true,
                'amount' => 0,
                'tax' => 0,
                'commission' => 0,
                'discount' => 0,
                'total_amount' => 0,
                'combo_sale_id' => $comboSale->id,
                'created_at' => time(),
            ]);
            $granted++;
        }

        return $granted;
    }

    private function cleanIds(array $ids): array
    {
        return collect($ids)
            ->map(function ($id) {
                return (int)$id;
            })
            ->filter(function ($id) {
                return $id > 0;
            })
            ->unique()
            ->values()
            ->all();
    }
}
