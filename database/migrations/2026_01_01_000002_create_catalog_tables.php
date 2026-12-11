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

        Schema::create('nhom_tho', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 40)->unique();
            $t->string('ten', 120);
            $t->string('mo_ta', 255)->nullable();
            $audit($t);
        });

        Schema::create('quy_cach', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('ten', 150);
            $t->string('loai_vat_tu', 40)->nullable();
            $t->decimal('dai_mm', 12, 2)->nullable();
            $t->decimal('rong_mm', 12, 2)->nullable();
            $t->decimal('day_mm', 12, 2)->nullable();
            $t->string('don_vi', 30)->nullable();
            $t->string('mo_ta', 255)->nullable();
            $audit($t);
        });

        Schema::create('san_pham', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('ten', 180);
            $t->string('nhom', 80)->nullable()->index();
            $t->string('loai', 40)->default('SAN_XUAT_MOI')->index();
            $t->string('don_vi_tinh', 30)->default('cai');
            $t->string('mo_ta', 500)->nullable();
            $t->string('anh', 255)->nullable();
            $t->string('trang_thai', 30)->default('HOAT_DONG')->index();
            $audit($t);
        });

        Schema::create('bien_the', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('san_pham_id')->index();
            $t->string('ma', 80)->unique();
            $t->string('ten', 180);
            $t->string('kich_thuoc', 120)->nullable();
            $t->string('mau_sac', 80)->nullable();
            $t->string('do_bong', 80)->nullable();
            $audit($t);
        });

        Schema::create('phien_ban', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('bien_the_id')->index();
            $t->string('ma', 80)->unique();
            $t->string('ten', 180);
            $t->string('phien_ban_so', 20)->default('V1');
            $t->string('trang_thai', 30)->default('NHAP')->index();
            $t->dateTime('ngay_duyet')->nullable();
            $t->unsignedBigInteger('nguoi_duyet_id')->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('cau_tao', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('phien_ban_id')->index();
            $t->string('ten_chi_tiet', 180);
            $t->decimal('so_luong', 12, 3)->default(1);
            $t->string('kich_thuoc', 120)->nullable();
            $t->unsignedBigInteger('quy_cach_id')->nullable()->index();
            $t->string('cach_lien_ket', 255)->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('dinh_muc_nvl', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('phien_ban_id')->index();
            $t->unsignedBigInteger('vat_tu_id')->nullable()->index();
            $t->unsignedBigInteger('quy_cach_id')->nullable()->index();
            $t->decimal('so_luong_moi_chiec', 14, 4)->default(0);
            $t->decimal('so_luong_moi_lo', 14, 4)->default(0);
            $t->decimal('hao_hut_pct', 5, 2)->default(0);
            $t->decimal('don_gia', 18, 2)->default(0);
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('dinh_muc_cong', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('phien_ban_id')->index();
            $t->string('nhom_tho', 30)->index();
            $t->string('cong_doan', 120);
            $t->decimal('gio_moi_chiec', 10, 3)->default(0);
            $t->decimal('gio_moi_lo', 10, 3)->default(0);
            $t->decimal('don_gia_gio', 18, 2)->default(0);
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dinh_muc_cong');
        Schema::dropIfExists('dinh_muc_nvl');
        Schema::dropIfExists('cau_tao');
        Schema::dropIfExists('phien_ban');
        Schema::dropIfExists('bien_the');
        Schema::dropIfExists('san_pham');
        Schema::dropIfExists('quy_cach');
        Schema::dropIfExists('nhom_tho');
    }
};
