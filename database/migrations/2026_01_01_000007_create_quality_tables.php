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

        Schema::create('kiem_tra', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->unsignedBigInteger('lenh_id')->index();
            $t->unsignedBigInteger('san_pham_id')->nullable()->index();
            $t->integer('so_thu_tu')->nullable();
            $t->decimal('so_luong_kiem', 14, 3)->default(0);
            $t->decimal('so_luong_dat', 14, 3)->default(0);
            $t->decimal('so_luong_loi', 14, 3)->default(0);
            $t->string('ket_qua', 30)->default('CHO_KIEM')->index();
            $t->date('ngay_kiem')->nullable();
            $t->unsignedBigInteger('nguoi_kiem_id')->nullable()->index();
            $t->string('tieu_chi', 500)->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('loi_chat_luong', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('kiem_tra_id')->index();
            $t->string('ma_loi', 40)->nullable();
            $t->string('mo_ta', 500);
            $t->string('nguyen_nhan', 500)->nullable();
            $t->decimal('so_luong', 14, 3)->default(0);
            $t->string('phuong_an', 255)->nullable();
            $t->decimal('chi_phi', 18, 2)->default(0);
            $t->string('trang_thai', 30)->default('MO')->index();
            $audit($t);
        });

        Schema::create('ban_giao', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->unsignedBigInteger('lenh_id')->index();
            $t->integer('so_thu_tu')->nullable();
            $t->decimal('so_luong', 14, 3)->default(0);
            $t->date('ngay_ban_giao')->nullable();
            $t->unsignedBigInteger('nguoi_nhan_id')->nullable()->index();
            $t->decimal('gia_noi_bo', 18, 2)->default(0);
            $t->string('trang_thai', 30)->default('CHO_NGHIEM_THU')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('phan_bo_nghiem_thu', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('ban_giao_id')->index();
            $t->unsignedBigInteger('lenh_nhu_cau_id')->index();
            $t->decimal('so_luong', 14, 3)->default(0);
            $t->decimal('gia_ap_dung', 18, 2)->default(0);
            $t->decimal('thanh_tien', 18, 2)->default(0);
            $audit($t);
        });

        Schema::create('phat_sinh', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('loai', 30)->default('LAM_LAI')->index();
            $t->unsignedBigInteger('lenh_id')->nullable()->index();
            $t->unsignedBigInteger('khach_hang_id')->nullable()->index();
            $t->string('mo_ta', 500);
            $t->string('nguyen_nhan', 500)->nullable();
            $t->string('trang_thai', 30)->default('MO')->index();
            $t->decimal('chi_phi', 18, 2)->default(0);
            $t->date('ngay_mo')->nullable();
            $t->date('ngay_dong')->nullable();
            $audit($t);
        });

        Schema::create('phan_bo_trach_nhiem', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('phat_sinh_id')->index();
            $t->string('ben_chiu', 40)->default('XUONG');
            $t->decimal('ty_le', 5, 2)->default(0);
            $t->decimal('so_tien', 18, 2)->default(0);
            $t->string('can_cu', 500)->nullable();
            $t->string('trang_thai', 30)->default('DE_XUAT')->index();
            $audit($t);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('phan_bo_trach_nhiem');
        Schema::dropIfExists('phat_sinh');
        Schema::dropIfExists('phan_bo_nghiem_thu');
        Schema::dropIfExists('ban_giao');
        Schema::dropIfExists('loi_chat_luong');
        Schema::dropIfExists('kiem_tra');
    }
};
