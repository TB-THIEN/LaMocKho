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

        Schema::create('chi_phi', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('loai_chi_phi', 60)->index();
            $t->string('doi_tuong', 40)->nullable()->index();
            $t->unsignedBigInteger('doi_tuong_id')->nullable()->index();
            $t->decimal('so_tien', 18, 2)->default(0);
            $t->string('ky', 20)->nullable()->index();
            $t->date('ngay_ghi_nhan')->nullable();
            $t->string('nguon_chung_tu', 120)->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('phan_bo_chi_phi', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('chi_phi_id')->index();
            $t->unsignedBigInteger('lenh_id')->nullable()->index();
            $t->string('khoan_chi_phi', 120)->nullable();
            $t->decimal('so_tien', 18, 2)->default(0);
            $t->decimal('ty_le', 5, 2)->default(0);
            $t->string('tieu_thuc', 120)->nullable();
            $t->string('dien_giai', 500)->nullable();
            $audit($t);
        });

        Schema::create('ky_ke_toan', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('loai_ky', 30)->default('THANG')->index();
            $t->date('ngay_bat_dau')->nullable();
            $t->date('ngay_ket_thuc')->nullable();
            $t->string('trang_thai', 30)->default('MO')->index();
            $t->unsignedBigInteger('nguoi_chot_id')->nullable()->index();
            $t->date('ngay_chot')->nullable();
            $audit($t);
        });

        Schema::create('kpi', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('ten', 180);
            $t->string('cong_thuc', 500)->nullable();
            $t->string('pham_vi', 60)->nullable();
            $t->string('don_vi', 30)->nullable();
            $t->decimal('nguong_canh_bao', 18, 2)->nullable();
            $t->string('trang_thai', 30)->default('HOAT_DONG')->index();
            $audit($t);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kpi');
        Schema::dropIfExists('ky_ke_toan');
        Schema::dropIfExists('phan_bo_chi_phi');
        Schema::dropIfExists('chi_phi');
    }
};
