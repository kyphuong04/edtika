<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Một mục trong combo khóa học (Manager tạo): khóa học (bundle) hoặc bộ từ vựng của teacher.
 */
class BundleComboItem extends Model
{
    const TYPE_BUNDLE = 'bundle';
    const TYPE_VOCABULARY_SET = 'vocabulary_set';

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
}
