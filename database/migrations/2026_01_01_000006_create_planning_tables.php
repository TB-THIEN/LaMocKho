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

        Schema::create('nhan_vien', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('ten', 150);
            $t->string('nhom_tho', 30)->default('CHINH')->index();
            $t->string('chuc_vu', 120)->nullable();
            $t->string('dien_thoai', 30)->nullable();
            $t->string('email', 150)->nullable();
            $t->date('ngay_vao_lam')->nullable();
            $t->decimal('don_gia_gio', 18, 2)->default(0);
            $t->string('trang_thai', 30)->default('HOAT_DONG')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('nhan_vien_ky_nang', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('nhan_vien_id')->index();
            $t->string('nhom_tho', 30)->index();
            $t->string('muc_thanh_thao', 30)->default('TRUNG_BINH');
            $t->date('ngay_danh_gia')->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('lich_lam', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('nhan_vien_id')->index();
            $t->date('ngay')->index();
            $t->string('nhom_tho', 30)->index();
            $t->decimal('gio_kha_dung', 8, 2)->default(8);
            $t->string('loai_ngay', 30)->default('LAM_VIEC');
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('cham_cong', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('nhan_vien_id')->index();
            $t->date('ngay')->index();
            $t->time('gio_vao')->nullable();
            $t->time('gio_ra')->nullable();
            $t->decimal('gio_thuc_te', 8, 2)->default(0);
            $t->string('trang_thai', 30)->default('DU_MAT');
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('lich_san_xuat', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('lenh_id')->index();
            $t->unsignedBigInteger('nhan_vien_id')->nullable()->index();
            $t->date('ngay')->index();
            $t->string('nhom_tho', 30)->index();
            $t->decimal('gio_bo_tri', 8, 2)->default(0);
            $t->string('trang_thai', 30)->default('DU_KIEN')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('nhat_ky_cong', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('lenh_id')->nullable()->index();
            $t->unsignedBigInteger('nhan_vien_id')->nullable()->index();
            $t->string('nhom_tho', 30)->index();
            $t->date('ngay')->index();
            $t->string('loai_cong', 30)->default('TRUC_TIEP')->index();
            $t->string('cong_doan', 120)->nullable();
            $t->decimal('gio', 8, 2)->default(0);
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nhat_ky_cong');
        Schema::dropIfExists('lich_san_xuat');
        Schema::dropIfExists('cham_cong');
        Schema::dropIfExists('lich_lam');
        Schema::dropIfExists('nhan_vien_ky_nang');
        Schema::dropIfExists('nhan_vien');
    }
};
