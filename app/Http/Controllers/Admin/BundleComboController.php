<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bundle;
use App\Models\BundleComboItem;
use App\Models\Sale;
use App\Models\Translation\BundleTranslation;
use App\Services\Bundle\ComboService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Manager / CEO tạo combo khóa học (nhiều khóa học + nhiều folder bộ từ của teacher) và bật / tắt hiển thị ở trang /classes.
 * Combo được lưu là một bundle (is_combo = 1) để dùng chung giỏ hàng, thanh toán, mã giảm giá, đơn hàng.
 */
class BundleComboController extends Controller
{
    /** @var ComboService */
    private $combos;

    public function __construct(ComboService $combos)
    {
        $this->combos = $combos;

        $this->middleware(function (Request $request, $next) {
            $user = auth()->user();

            if (!$user || !method_exists($user, 'canManageBundleCombos') || !$user->canManageBundleCombos()) {
                abort(403, 'Bạn không có quyền truy cập mục này.');
            }

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $combos = Bundle::query()
            ->where('is_combo', true)
            ->with(['comboItems'])
            ->orderByDesc('created_at')
            ->get();

        $salesCount = Sale::query()
            ->whereIn('bundle_id', $combos->pluck('id'))
            ->whereNull('combo_sale_id')
            ->whereNull('refund_at')
            ->select('bundle_id', DB::raw('count(*) as total'))
            ->groupBy('bundle_id')
            ->pluck('total', 'bundle_id');

        return view('admin.bundle_combos.index', [
            'pageTitle' => 'Combo khóa học',
            'combos' => $combos,
            'salesCount' => $salesCount,
        ]);
    }

    public function create()
    {
        return view('admin.bundle_combos.form', $this->formData(null));
    }

    public function store(Request $request)
    {
        $data = $this->validateCombo($request);
        $user = auth()->user();

        $combo = DB::transaction(function () use ($data, $user) {
            $combo = Bundle::query()->create($this->comboColumns($data) + [
                'creator_id' => $user->id,
                'teacher_id' => $user->id,
                'slug' => Bundle::makeSlug($data['title']),
                'status' => Bundle::$active,
                'is_combo' => true,
                'bundle_type' => Bundle::TYPE_COMBO,
                'exam_type' => 'ielts',
                'created_at' => time(),
            ]);

            $this->saveTranslation($combo, $data);
            $this->combos->syncItems($combo, $data['bundles'], $data['vocabulary_sets'], $data['vocabulary_folders']);

            return $combo;
        });

        return redirect(getAdminPanelUrl('/bundle-combos'))->with('toast', [
            'status' => 'success',
            'title' => 'Đã tạo combo',
            'msg' => '"' . $data['title'] . '" ' . ($combo->catalog_visible ? 'đang hiển thị ở trang khóa học.' : 'đang ẩn với học viên.'),
        ]);
    }

    public function edit($id)
    {
        $combo = $this->findCombo($id);

        return view('admin.bundle_combos.form', $this->formData($combo));
    }

    public function update(Request $request, $id)
    {
        $combo = $this->findCombo($id);
        $data = $this->validateCombo($request);

        $addedBundleIds = DB::transaction(function () use ($combo, $data) {
            $combo->update($this->comboColumns($data) + ['updated_at' => time()]);
            $this->saveTranslation($combo, $data);

            return $this->combos->syncItems($combo, $data['bundles'], $data['vocabulary_sets'], $data['vocabulary_folders']);
        });

        // Học viên đã mua combo được học luôn khóa vừa thêm
        $granted = $this->combos->grantToExistingBuyers($combo, $addedBundleIds);

        return redirect(getAdminPanelUrl('/bundle-combos'))->with('toast', [
            'status' => 'success',
            'title' => 'Đã lưu combo',
            'msg' => $granted > 0 ? "Đã mở {$granted} quyền học khóa mới cho học viên đã mua combo." : 'Thay đổi đã được áp dụng.',
        ]);
    }

    /**
     * Bật / tắt hiển thị combo ở trang /classes.
     */
    public function toggle(Request $request, $id)
    {
        $combo = $this->findCombo($id);
        $visible = !$combo->catalog_visible;
        $combo->update(['catalog_visible' => $visible, 'updated_at' => time()]);

        if ($request->expectsJson()) {
            return response()->json(['code' => 200, 'visible' => $visible]);
        }

        return back()->with('toast', [
            'status' => 'success',
            'title' => $visible ? 'Đã hiển thị' : 'Đã ẩn',
            'msg' => '"' . $combo->title . '" ' . ($visible ? 'đang hiển thị ở trang khóa học.' : 'không còn hiển thị với học viên.'),
        ]);
    }

    public function destroy($id)
    {
        $combo = $this->findCombo($id);

        // Đã có người mua: chỉ ẩn để giữ lịch sử đơn hàng và quyền học
        $hasSales = Sale::query()->where('bundle_id', $combo->id)->exists();

        if ($hasSales) {
            $combo->update(['catalog_visible' => false, 'updated_at' => time()]);

            return back()->with('toast', [
                'status' => 'warning',
                'title' => 'Không thể xóa',
                'msg' => 'Combo đã có học viên mua nên chỉ được ẩn khỏi trang khóa học.',
            ]);
        }

        DB::transaction(function () use ($combo) {
            BundleComboItem::query()->where('combo_id', $combo->id)->delete();
            BundleTranslation::query()->where('bundle_id', $combo->id)->delete();
            $combo->delete();
        });

        return redirect(getAdminPanelUrl('/bundle-combos'))->with('toast', [
            'status' => 'success',
            'title' => 'Đã xóa',
            'msg' => 'Combo đã được xóa.',
        ]);
    }

    private function findCombo($id): Bundle
    {
        return Bundle::query()->where('id', $id)->where('is_combo', true)->with('comboItems')->firstOrFail();
    }

    private function formData(?Bundle $combo): array
    {
        $selectedBundleIds = old('bundles', !empty($combo)
            ? $combo->comboItems->where('item_type', BundleComboItem::TYPE_BUNDLE)->pluck('item_id')->all()
            : []);
        $selectedFolderIds = old('vocabulary_folders', !empty($combo)
            ? $combo->comboItems->where('item_type', BundleComboItem::TYPE_VOCABULARY_FOLDER)->pluck('item_id')->all()
            : []);
        // Bộ từ lẻ của combo tạo trước khi chuyển sang chọn folder: vẫn giữ, Manager có thể bỏ
        $legacySetIds = old('vocabulary_sets', !empty($combo)
            ? $combo->comboItems->where('item_type', BundleComboItem::TYPE_VOCABULARY_SET)->pluck('item_id')->all()
            : []);

        return [
            'pageTitle' => !empty($combo) ? 'Sửa combo khóa học' : 'Tạo combo khóa học',
            'combo' => $combo,
            'bundles' => $this->combos->selectableBundles(),
            'vocabularyFolders' => $this->combos->selectableVocabularyFolders(),
            'legacySets' => empty($legacySetIds) ? collect() : \App\Models\BundleVocabularySet::query()->whereIn('id', $legacySetIds)->get(),
            'selectedBundleIds' => array_map('intval', (array)$selectedBundleIds),
            'selectedFolderIds' => array_map('intval', (array)$selectedFolderIds),
        ];
    }

    private function validateCombo(Request $request): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'summary' => 'nullable|string|max:1000',
            'description' => 'nullable|string|max:20000',
            'price' => 'required|numeric|min:0',
            'price_currency' => 'required|in:' . implode(',', Bundle::PRICE_CURRENCIES),
            'original_price' => 'nullable|numeric|min:0',
            'roadmap_months' => 'nullable|integer|min:1|max:36',
            'catalog_visible' => 'nullable|boolean',
            'bundles' => 'nullable|array',
            'bundles.*' => 'integer|exists:bundles,id',
            'vocabulary_folders' => 'nullable|array',
            'vocabulary_folders.*' => 'integer|exists:vocabulary_folders,id',
            'vocabulary_sets' => 'nullable|array',
            'vocabulary_sets.*' => 'integer|exists:bundle_vocabulary_sets,id',
        ], [
            'title.required' => 'Vui lòng nhập tên combo.',
            'price.required' => 'Vui lòng nhập giá bán combo.',
        ]);

        $data['bundles'] = array_values(array_unique(array_map('intval', $data['bundles'] ?? [])));
        $data['vocabulary_sets'] = array_values(array_unique(array_map('intval', $data['vocabulary_sets'] ?? [])));
        $data['vocabulary_folders'] = array_values(array_unique(array_map('intval', $data['vocabulary_folders'] ?? [])));

        // Không cho đưa combo vào combo
        $data['bundles'] = Bundle::query()->whereIn('id', $data['bundles'])->where('is_combo', false)->pluck('id')
            ->map(function ($id) {
                return (int)$id;
            })
            ->filter(function ($id) use ($data) {
                return in_array($id, $data['bundles'], true);
            })
            ->sortBy(function ($id) use ($data) {
                return array_search($id, $data['bundles'], true);
            })
            ->values()
            ->all();

        if (count($data['bundles']) + count($data['vocabulary_folders']) + count($data['vocabulary_sets']) < 2) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'bundles' => 'Combo cần ít nhất 2 mục (khóa học và/hoặc folder từ vựng).',
            ]);
        }

        if (empty($data['original_price'])) {
            $data['original_price'] = $this->combos->sumItemPrices($data['bundles'], $data['vocabulary_sets'], $data['price_currency'], $data['vocabulary_folders']);
        }

        return $data;
    }

    private function comboColumns(array $data): array
    {
        [$bandFrom, $bandTo] = $this->combos->bandRange($data['bundles']);
        $originalPrice = (int)round((float)($data['original_price'] ?? 0));

        return [
            'price' => (int)round((float)$data['price']),
            'price_currency' => $data['price_currency'],
            'original_price' => $originalPrice > 0 ? $originalPrice : null,
            'roadmap_months' => !empty($data['roadmap_months']) ? (int)$data['roadmap_months'] : null,
            'band_from' => $bandFrom,
            'band_to' => $bandTo,
            'catalog_visible' => !empty($data['catalog_visible']),
        ];
    }

    private function saveTranslation(Bundle $combo, array $data): void
    {
        // Lưu cho cả ngôn ngữ mặc định của site và ngôn ngữ đang dùng ở trang quản trị
        $locales = array_unique([mb_strtolower(getDefaultLocale()), mb_strtolower(app()->getLocale())]);

        foreach ($locales as $locale) {
            BundleTranslation::query()->updateOrCreate([
                'bundle_id' => $combo->id,
                'locale' => $locale,
            ], [
                'title' => $data['title'],
                'summary' => $data['summary'] ?? null,
                'description' => $data['description'] ?? '',
            ]);
        }
    }
}
