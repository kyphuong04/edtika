<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Một mục trong combo khóa học (Manager tạo): khóa học (bundle), folder bộ từ hoặc bộ từ vựng lẻ của teacher.
 */
class BundleComboItem extends Model
{
    const TYPE_BUNDLE = 'bundle';
    // Bộ từ lẻ (combo tạo trước khi có chọn folder - vẫn được giữ và mở quyền)
    const TYPE_VOCABULARY_SET = 'vocabulary_set';
    // Nguyên folder bộ từ của teacher: học viên được dùng mọi bộ từ đã duyệt trong folder (kể cả bộ thêm sau)
    const TYPE_VOCABULARY_FOLDER = 'vocabulary_folder';

    protected $table = 'bundle_combo_items';

    protected $guarded = ['id'];

    public function combo()
    {
        return $this->belongsTo(Bundle::class, 'combo_id', 'id');
    }

    public function bundle()
    {
        return $this->belongsTo(Bundle::class, 'item_id', 'id');
    }

    public function vocabularySet()
    {
        return $this->belongsTo(BundleVocabularySet::class, 'item_id', 'id');
    }

    public function vocabularyFolder()
    {
        return $this->belongsTo(VocabularyFolder::class, 'item_id', 'id');
    }
}
