<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $audit = function (Blueprint $t): void {
            $t->boolean('deleted')->default(false)->index();
            $t->dateTime('created_date')->nullable();
            $t->unsignedBigInteger('created_user')->nullable();
            $t->dateTime('updated_date')->nullable();
            $t->unsignedBigInteger('updated_user')->nullable();
        };

        Schema::create('vat_tu', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('ten', 180);
            $t->string('loai', 40)->default('GO')->index();
            $t->string('don_vi_tinh', 30)->default('tam');
            $t->unsignedBigInteger('quy_cach_id')->nullable()->index();
            $t->decimal('ton_toi_thieu', 14, 3)->default(0);
            $t->string('trang_thai', 30)->default('HOAT_DONG')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('lo_vat_tu', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma_lo', 60)->unique();
            $t->unsignedBigInteger('vat_tu_id')->index();
            $t->unsignedBigInteger('quy_cach_id')->nullable()->index();
            $t->unsignedBigInteger('nha_cung_cap_id')->nullable()->index();
            $t->string('vi_tri', 120)->nullable();
            $t->decimal('so_luong_nhap', 14, 3)->default(0);
            $t->decimal('so_luong_con', 14, 3)->default(0);
            $t->integer('so_tam')->nullable();
            $t->decimal('don_gia', 18, 2)->default(0);
            $t->date('ngay_nhap')->nullable();
            $t->string('trang_thai', 30)->default('KHADUNG')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('giao_dich_kho', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma_gd', 60)->unique();
            $t->unsignedBigInteger('lo_vat_tu_id')->index();
            $t->unsignedBigInteger('lenh_id')->nullable()->index();
            $t->unsignedBigInteger('don_mua_id')->nullable()->index();
            $t->string('loai', 30)->default('NHAP')->index();
            $t->decimal('so_luong', 14, 3)->default(0);
            $t->decimal('don_gia', 18, 2)->default(0);
            $t->date('ngay_gd')->nullable();
            $t->string('ly_do', 255)->nullable();
            $t->string('doi_tuong', 150)->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('giu_vat_tu', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('lenh_id')->index();
            $t->unsignedBigInteger('lo_vat_tu_id')->index();
            $t->decimal('so_luong_giu', 14, 3)->default(0);
            $t->decimal('so_luong_da_xuat', 14, 3)->default(0);
            $t->date('ngay_can')->nullable();
            $t->string('trang_thai', 30)->default('DANG_GIU')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('kiem_ke', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('ky', 40)->nullable();
            $t->date('ngay_kiem')->nullable();
            $t->unsignedBigInteger('nguoi_kiem_id')->nullable()->index();
            $t->string('trang_thai', 30)->default('NHAP')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('kiem_ke_dong', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('kiem_ke_id')->index();
            $t->unsignedBigInteger('lo_vat_tu_id')->index();
            $t->decimal('so_luong_he_thong', 14, 3)->default(0);
            $t->decimal('so_luong_thuc_te', 14, 3)->default(0);
            $t->decimal('chenh_lech', 14, 3)->default(0);
            $t->string('ly_do', 255)->nullable();
            $audit($t);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kiem_ke_dong');
        Schema::dropIfExists('kiem_ke');
        Schema::dropIfExists('giu_vat_tu');
        Schema::dropIfExists('giao_dich_kho');
        Schema::dropIfExists('lo_vat_tu');
        Schema::dropIfExists('vat_tu');
    }
};
