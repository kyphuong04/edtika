<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Combo khóa học do Manager tạo.
 * - Combo là một bundle có is_combo = 1, bán qua đúng luồng giỏ hàng / thanh toán của bundle.
 * - bundle_combo_items: các khóa học (bundle) và bộ từ vựng (bundle_vocabulary_sets) trong combo.
 * - bundles.catalog_visible: Manager bật / tắt hiển thị combo ở trang /classes.
 * - sales.combo_sale_id: quyền học các khóa trong combo (sale 0đ) gắn với sale của combo để thu hồi khi hoàn tiền.
 */
return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('bundles', 'catalog_visible')) {
            Schema::table('bundles', function (Blueprint $table) {
                $table->boolean('catalog_visible')->default(true)->after('is_combo');
            });
        }

        if (!Schema::hasTable('bundle_combo_items')) {
            Schema::create('bundle_combo_items', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('combo_id');
                $table->string('item_type', 32)->comment('bundle | vocabulary_set');
                $table->unsignedBigInteger('item_id');
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->unique(['combo_id', 'item_type', 'item_id'], 'bundle_combo_items_unique');
                $table->index(['item_type', 'item_id']);
                $table->foreign('combo_id')->references('id')->on('bundles')->cascadeOnDelete();
            });
        }

        if (!Schema::hasColumn('sales', 'combo_sale_id')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->unsignedInteger('combo_sale_id')->nullable()->index();
            });
        }

        // Nút "Đây là khóa combo" của teacher đã bỏ: combo giờ chỉ do Manager tạo
        DB::table('bundles')->where('is_combo', true)->update(['is_combo' => false]);
    }

    public function down()
    {
        Schema::dropIfExists('bundle_combo_items');

        if (Schema::hasColumn('sales', 'combo_sale_id')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->dropIndex(['combo_sale_id']);
                $table->dropColumn('combo_sale_id');
            });
        }

        if (Schema::hasColumn('bundles', 'catalog_visible')) {
            Schema::table('bundles', function (Blueprint $table) {
                $table->dropColumn('catalog_visible');
            });
        }
    }
};
