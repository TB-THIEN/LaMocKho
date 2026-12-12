<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('don_hang', function (Blueprint $t) {
            if (! Schema::hasColumn('don_hang', 'yeu_cau_id')) {
                $t->unsignedBigInteger('yeu_cau_id')->nullable()->index();
            }
        });

        Schema::table('lenh', function (Blueprint $t) {
            if (! Schema::hasColumn('lenh', 'don_hang_id')) {
                $t->unsignedBigInteger('don_hang_id')->nullable()->index();
            }
        });

        Schema::table('nhan_vien', function (Blueprint $t) {
            if (! Schema::hasColumn('nhan_vien', 'gio_chuan_ngay')) {
                $t->decimal('gio_chuan_ngay', 8, 2)->default(8);
            }
        });

        Schema::table('cham_cong', function (Blueprint $t) {
            $t->index(['nhan_vien_id', 'ngay'], 'cham_cong_nhan_vien_ngay_index');
        });

        Schema::table('nhat_ky_cong', function (Blueprint $t) {
            $t->index(['lenh_id', 'nhom_tho'], 'nhat_ky_cong_lenh_nhom_index');
        });
    }

    public function down(): void
    {
        Schema::table('cham_cong', function (Blueprint $t) {
            $t->dropIndex('cham_cong_nhan_vien_ngay_index');
        });

        Schema::table('nhat_ky_cong', function (Blueprint $t) {
            $t->dropIndex('nhat_ky_cong_lenh_nhom_index');
        });

        Schema::table('nhan_vien', function (Blueprint $t) {
            if (Schema::hasColumn('nhan_vien', 'gio_chuan_ngay')) {
                $t->dropColumn('gio_chuan_ngay');
            }
        });

        Schema::table('lenh', function (Blueprint $t) {
            if (Schema::hasColumn('lenh', 'don_hang_id')) {
                $t->dropColumn('don_hang_id');
            }
        });

        Schema::table('don_hang', function (Blueprint $t) {
            if (Schema::hasColumn('don_hang', 'yeu_cau_id')) {
                $t->dropColumn('yeu_cau_id');
            }
        });
    }
};
