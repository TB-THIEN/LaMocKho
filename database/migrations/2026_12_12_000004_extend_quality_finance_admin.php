<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lenh_nhu_cau', function (Blueprint $t) {
            if (! Schema::hasColumn('lenh_nhu_cau', 'so_luong_da_giao')) {
                $t->decimal('so_luong_da_giao', 14, 3)->default(0);
            }
        });

        Schema::table('ban_giao', function (Blueprint $t) {
            if (! Schema::hasColumn('ban_giao', 'kiem_tra_id')) {
                $t->unsignedBigInteger('kiem_tra_id')->nullable()->index();
            }
        });

        Schema::table('chi_phi', function (Blueprint $t) {
            if (! Schema::hasColumn('chi_phi', 'trang_thai')) {
                $t->string('trang_thai', 30)->default('NHAP')->index();
            }
            if (! Schema::hasColumn('chi_phi', 'ngay_duyet')) {
                $t->date('ngay_duyet')->nullable();
            }
            if (! Schema::hasColumn('chi_phi', 'nguoi_duyet_id')) {
                $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
            }
        });

        Schema::table('vai_tro', function (Blueprint $t) {
            if (! Schema::hasColumn('vai_tro', 'la_he_thong')) {
                $t->boolean('la_he_thong')->default(false);
            }
        });
    }

    public function down(): void
    {
        Schema::table('vai_tro', function (Blueprint $t) {
            if (Schema::hasColumn('vai_tro', 'la_he_thong')) {
                $t->dropColumn('la_he_thong');
            }
        });

        Schema::table('chi_phi', function (Blueprint $t) {
            if (Schema::hasColumn('chi_phi', 'nguoi_duyet_id')) {
                $t->dropColumn('nguoi_duyet_id');
            }
            if (Schema::hasColumn('chi_phi', 'ngay_duyet')) {
                $t->dropColumn('ngay_duyet');
            }
            if (Schema::hasColumn('chi_phi', 'trang_thai')) {
                $t->dropColumn('trang_thai');
            }
        });

        Schema::table('ban_giao', function (Blueprint $t) {
            if (Schema::hasColumn('ban_giao', 'kiem_tra_id')) {
                $t->dropColumn('kiem_tra_id');
            }
        });

        Schema::table('lenh_nhu_cau', function (Blueprint $t) {
            if (Schema::hasColumn('lenh_nhu_cau', 'so_luong_da_giao')) {
                $t->dropColumn('so_luong_da_giao');
            }
        });
    }
};
