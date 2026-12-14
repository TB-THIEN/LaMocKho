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

        /*
        | Module 17 — APS/MES (Nhóm 12 + 13).
        | Lịch dự kiến không tự cập nhật cam kết khách hàng.
        */

        Schema::create('aps_routing', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->unsignedBigInteger('phien_ban_id')->nullable()->index();
            $t->string('cong_doan_truoc', 120);
            $t->string('cong_doan_sau', 120);
            $t->integer('thoi_gian_cho_phut')->default(0);
            $t->decimal('lo_chuyen_tiep_toi_thieu', 14, 3)->default(0);
            $t->string('trang_thai', 30)->default('HOAT_DONG')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('aps_uu_tien', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('ten', 180);
            $t->decimal('trong_so_tien_do', 6, 2)->default(40);
            $t->decimal('trong_so_chi_phi', 6, 2)->default(20);
            $t->decimal('trong_so_loi_nhuan', 6, 2)->default(20);
            $t->decimal('trong_so_tai', 6, 2)->default(20);
            $t->string('pham_vi', 30)->default('MAC_DINH')->index();
            $t->date('hieu_luc_tu')->nullable();
            $t->date('hieu_luc_den')->nullable();
            $t->unsignedBigInteger('nguoi_thiet_lap_id')->nullable()->index();
            $t->string('trang_thai', 30)->default('HOAT_DONG')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('aps_lich', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('ten', 180);
            $t->date('tu_ngay');
            $t->date('den_ngay');
            $t->integer('phien_ban')->default(1);
            $t->string('trang_thai', 30)->default('DU_KIEN')->index();
            $t->unsignedBigInteger('uu_tien_id')->nullable()->index();
            $t->unsignedBigInteger('nguoi_tao_id')->nullable()->index();
            $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
            $t->dateTime('ngay_duyet')->nullable();
            $t->string('ly_do', 500)->nullable();
            $t->longText('snapshot')->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('aps_lich_dong', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('lich_id')->index();
            $t->unsignedBigInteger('lenh_id')->index();
            $t->unsignedBigInteger('lenh_cong_id')->nullable()->index();
            $t->string('cong_doan', 120);
            $t->string('nhom_tho', 30)->index();
            $t->date('ngay_bat_dau');
            $t->date('ngay_ket_thuc');
            $t->decimal('so_luong', 14, 3)->default(0);
            $t->decimal('gio_du_kien', 10, 3)->default(0);
            $t->string('nguon_luc', 120)->nullable();
            $t->string('trang_thai', 30)->default('DU_KIEN')->index();
            $t->integer('thu_tu')->default(1);
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('aps_cam_ket', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->unsignedBigInteger('lich_id')->nullable()->index();
            $t->unsignedBigInteger('lenh_id')->index();
            $t->unsignedBigInteger('don_hang_id')->nullable()->index();
            $t->date('moc_cam_ket_goc')->nullable();
            $t->date('moc_du_kien_moi')->nullable();
            $t->string('ly_do', 500)->nullable();
            $t->unsignedBigInteger('nguoi_xac_nhan_id')->nullable()->index();
            $t->dateTime('thoi_diem')->nullable();
            $t->string('trang_thai', 30)->default('DU_KIEN')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('mes_nhiem_vu', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->unsignedBigInteger('lich_dong_id')->nullable()->index();
            $t->unsignedBigInteger('lenh_id')->index();
            $t->unsignedBigInteger('lenh_cong_id')->nullable()->index();
            $t->string('cong_doan', 120);
            $t->string('nhom_tho', 30)->index();
            $t->unsignedBigInteger('nguoi_thuc_hien_id')->nullable()->index();
            $t->string('nguoi_thuc_hien_ten', 120)->nullable();
            $t->unsignedBigInteger('nguoi_nhap_id')->nullable()->index();
            $t->decimal('so_luong_giao', 14, 3)->default(0);
            $t->decimal('so_luong_dat', 14, 3)->default(0);
            $t->decimal('so_luong_loi', 14, 3)->default(0);
            $t->date('ngay_bat_dau')->nullable();
            $t->date('han_hoan_thanh')->nullable();
            $t->string('trang_thai', 30)->default('CHUA_LAM')->index();
            $t->string('phien_ban_ky_thuat', 60)->nullable();
            $t->string('anh_ban_ve', 500)->nullable();
            $t->string('tieu_chuan', 500)->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('mes_nhat_ky', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('nhiem_vu_id')->index();
            $t->dateTime('thoi_diem')->nullable();
            $t->decimal('so_luong_hoan_thanh', 14, 3)->default(0);
            $t->decimal('so_luong_dat', 14, 3)->default(0);
            $t->decimal('so_luong_loi', 14, 3)->default(0);
            $t->decimal('gio_thuc_te', 10, 3)->default(0);
            $t->unsignedBigInteger('nguoi_thuc_hien_id')->nullable()->index();
            $t->string('nguoi_thuc_hien_ten', 120)->nullable();
            $t->unsignedBigInteger('nguoi_nhap_id')->nullable()->index();
            $t->unsignedBigInteger('nguoi_xac_nhan_id')->nullable()->index();
            $t->string('trang_thai', 30)->default('NHAP')->index();
            $t->string('ly_do_sua', 500)->nullable();
            $t->longText('lich_su')->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('mes_su_co', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('nhiem_vu_id')->index();
            $t->string('loai', 30)->default('KHAC')->index();
            $t->string('mo_ta', 500);
            $t->string('anh', 500)->nullable();
            $t->string('anh_huong', 500)->nullable();
            $t->unsignedBigInteger('nguoi_xu_ly_id')->nullable()->index();
            $t->string('trang_thai', 30)->default('MO')->index();
            $t->dateTime('thoi_diem')->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mes_su_co');
        Schema::dropIfExists('mes_nhat_ky');
        Schema::dropIfExists('mes_nhiem_vu');
        Schema::dropIfExists('aps_cam_ket');
        Schema::dropIfExists('aps_lich_dong');
        Schema::dropIfExists('aps_lich');
        Schema::dropIfExists('aps_uu_tien');
        Schema::dropIfExists('aps_routing');
    }
};
