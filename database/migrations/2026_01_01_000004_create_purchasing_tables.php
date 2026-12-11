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

        Schema::create('nha_cung_cap', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('ten', 180);
            $t->string('dien_thoai', 30)->nullable();
            $t->string('email', 150)->nullable();
            $t->string('dia_chi', 255)->nullable();
            $t->string('ma_so_thue', 40)->nullable();
            $t->string('trang_thai', 30)->default('HOAT_DONG')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('nha_cung_cap_vat_tu', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('nha_cung_cap_id')->index();
            $t->unsignedBigInteger('vat_tu_id')->nullable()->index();
            $t->unsignedBigInteger('quy_cach_id')->nullable()->index();
            $t->decimal('don_gia', 18, 2)->default(0);
            $t->integer('thoi_gian_giao_ngay')->nullable();
            $t->decimal('moq', 14, 3)->nullable();
            $t->boolean('uu_tien')->default(false);
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('yeu_cau_mua', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->unsignedBigInteger('nguoi_yeu_cau_id')->nullable()->index();
            $t->date('ngay_yeu_cau')->nullable();
            $t->date('ngay_can')->nullable();
            $t->string('trang_thai', 30)->default('NHAP')->index();
            $t->string('ly_do', 255)->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('yeu_cau_mua_vat_tu', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('yeu_cau_mua_id')->index();
            $t->unsignedBigInteger('vat_tu_id')->nullable()->index();
            $t->unsignedBigInteger('quy_cach_id')->nullable()->index();
            $t->decimal('so_luong_can', 14, 3)->default(0);
            $t->decimal('so_luong_da_dat', 14, 3)->default(0);
            $t->date('ngay_can')->nullable();
            $t->string('trang_thai', 30)->default('CHO_DUYET')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('don_mua', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->unsignedBigInteger('nha_cung_cap_id')->index();
            $t->unsignedBigInteger('yeu_cau_mua_id')->nullable()->index();
            $t->date('ngay_dat')->nullable();
            $t->date('ngay_giao_du_kien')->nullable();
            $t->string('trang_thai', 30)->default('NHAP')->index();
            $t->decimal('tong_tien', 18, 2)->default(0);
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('don_mua_dong', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('don_mua_id')->index();
            $t->unsignedBigInteger('vat_tu_id')->nullable()->index();
            $t->unsignedBigInteger('quy_cach_id')->nullable()->index();
            $t->decimal('so_luong_dat', 14, 3)->default(0);
            $t->decimal('so_luong_nhan', 14, 3)->default(0);
            $t->decimal('don_gia', 18, 2)->default(0);
            $t->decimal('thanh_tien', 18, 2)->default(0);
            $t->date('ngay_giao_du_kien')->nullable();
            $t->string('trang_thai', 30)->default('DANG_MUA')->index();
            $audit($t);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('don_mua_dong');
        Schema::dropIfExists('don_mua');
        Schema::dropIfExists('yeu_cau_mua_vat_tu');
        Schema::dropIfExists('yeu_cau_mua');
        Schema::dropIfExists('nha_cung_cap_vat_tu');
        Schema::dropIfExists('nha_cung_cap');
    }
};
