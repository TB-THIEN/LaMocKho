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
        | Module 10 — Báo giá nội bộ & phê duyệt giá (đặc tả nhóm 06).
        */
        Schema::create('bao_gia', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->unsignedBigInteger('bao_gia_goc_id')->nullable()->index();
            $t->unsignedBigInteger('khach_hang_id')->nullable()->index();
            $t->unsignedBigInteger('yeu_cau_id')->nullable()->index();
            $t->unsignedBigInteger('don_hang_id')->nullable()->index();
            $t->unsignedBigInteger('san_pham_id')->nullable()->index();
            $t->unsignedBigInteger('bien_the_id')->nullable()->index();
            $t->unsignedBigInteger('phien_ban_id')->nullable()->index();
            $t->string('pham_vi', 500)->nullable();
            $t->string('don_vi_tien', 10)->default('VND');
            $t->decimal('so_luong', 14, 3)->default(0);
            $t->date('ngay_can')->nullable();
            $t->string('trang_thai', 30)->default('NHAP')->index();
            $t->integer('phien_ban_so')->default(1);
            $t->decimal('gia_von_he_thong', 18, 2)->default(0);
            $t->decimal('gia_von_du_kien', 18, 2)->default(0);
            $t->decimal('gia_xuong', 18, 2)->default(0);
            $t->decimal('gia_vp', 18, 2)->default(0);
            $t->decimal('gia_thong_nhat', 18, 2)->default(0);
            $t->decimal('gia_chot', 18, 2)->default(0);
            $t->decimal('chi_phi_vp', 18, 2)->default(0);
            $t->decimal('bien_loi_nhuan_pct', 8, 2)->default(0);
            $t->string('ly_do_ngoai_le', 500)->nullable();
            $t->unsignedBigInteger('nguoi_phu_trach_id')->nullable()->index();
            $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
            $t->date('ngay_duyet')->nullable();
            $t->string('ly_do_tra_sua', 500)->nullable();
            $t->string('ly_do_tu_choi', 500)->nullable();
            $t->longText('khoa_snapshot')->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('bao_gia_dong', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('bao_gia_id')->index();
            $t->string('loai_chi_phi', 30)->default('NVL')->index();
            $t->string('mo_ta', 255)->nullable();
            $t->decimal('dinh_muc', 14, 3)->default(1);
            $t->decimal('so_luong', 14, 3)->default(1);
            $t->decimal('don_gia', 18, 2)->default(0);
            $t->decimal('thanh_tien', 18, 2)->default(0);
            $t->string('nguon_du_lieu', 120)->nullable();
            $t->boolean('la_tam_tinh')->default(false);
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('bao_gia_de_xuat', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('bao_gia_id')->index();
            $t->integer('vong')->default(1);
            $t->string('ben_de_xuat', 30)->default('XUONG')->index();
            $t->decimal('gia', 18, 2)->default(0);
            $t->string('dieu_kien', 500)->nullable();
            $t->string('ly_do', 500)->nullable();
            $t->boolean('la_thong_nhat')->default(false);
            $t->unsignedBigInteger('nguoi_de_xuat_id')->nullable()->index();
            $t->dateTime('thoi_diem')->nullable();
            $audit($t);
        });

        Schema::create('bao_gia_phe_duyet', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('bao_gia_id')->index();
            $t->string('quyet_dinh', 30)->default('DUYET')->index();
            $t->decimal('gia_duyet', 18, 2)->default(0);
            $t->string('y_kien', 500)->nullable();
            $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
            $t->dateTime('thoi_diem')->nullable();
            $t->longText('snapshot')->nullable();
            $audit($t);
        });

        /*
        | Module 11 — Bảo hành, làm lại, thay đổi & phục chế (đặc tả nhóm 16).
        */
        Schema::create('ho_so_phat_sinh', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('loai', 30)->default('BAO_HANH')->index();
            $t->unsignedBigInteger('lenh_id')->nullable()->index();
            $t->unsignedBigInteger('khach_hang_id')->nullable()->index();
            $t->unsignedBigInteger('san_pham_id')->nullable()->index();
            $t->string('tieu_de', 180);
            $t->string('mo_ta', 500)->nullable();
            $t->string('hien_trang', 500)->nullable();
            $t->string('bang_chung', 500)->nullable();
            $t->string('ben_yeu_cau', 120)->nullable();
            $t->date('ngay_tiep_nhan')->nullable();
            $t->date('han_xu_ly')->nullable();
            $t->string('trang_thai', 30)->default('MOI')->index();
            $t->decimal('chi_phi_uoc_tinh', 18, 2)->default(0);
            $t->decimal('chi_phi_thuc_te', 18, 2)->default(0);
            $t->boolean('is_thu_phi')->default(false);
            $t->decimal('gia_thu', 18, 2)->default(0);
            $t->unsignedBigInteger('nguoi_phu_trach_id')->nullable()->index();
            $t->date('ngay_dong')->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('danh_gia_nguyen_nhan', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('ho_so_id')->index();
            $t->string('nhom_nguyen_nhan', 40)->default('CHUA_XAC_DINH')->index();
            $t->string('nguyen_nhan', 500);
            $t->string('muc_do', 30)->default('TRUNG_BINH');
            $t->string('bang_chung', 500)->nullable();
            $t->string('ket_luan', 500)->nullable();
            $t->unsignedBigInteger('nguoi_danh_gia_id')->nullable()->index();
            $t->date('ngay_danh_gia')->nullable();
            $t->string('trang_thai', 30)->default('CHUA_XAC_DINH')->index();
            $audit($t);
        });

        Schema::create('phan_bo_trach_nhiem_bh', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('ho_so_id')->index();
            $t->string('ben_chiu', 40)->default('XUONG')->index();
            $t->decimal('ty_le', 5, 2)->default(0);
            $t->decimal('so_tien', 18, 2)->default(0);
            $t->string('can_cu', 500)->nullable();
            $t->string('trang_thai', 30)->default('CHO_XAC_NHAN')->index();
            $audit($t);
        });

        Schema::create('lenh_lam_lai', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->unsignedBigInteger('ho_so_id')->index();
            $t->unsignedBigInteger('lenh_goc_id')->nullable()->index();
            $t->unsignedBigInteger('nguoi_phu_trach_id')->nullable()->index();
            $t->decimal('so_luong', 14, 3)->default(0);
            $t->date('ngay_bat_dau')->nullable();
            $t->date('ngay_ket_thuc')->nullable();
            $t->decimal('gio_thuc_te', 10, 2)->default(0);
            $t->decimal('chi_phi_nvl', 18, 2)->default(0);
            $t->decimal('chi_phi_cong', 18, 2)->default(0);
            $t->decimal('chi_phi_khac', 18, 2)->default(0);
            $t->decimal('tong_chi_phi', 18, 2)->default(0);
            $t->string('trang_thai', 30)->default('CHUA_LAM')->index();
            $t->string('ket_qua', 30)->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lenh_lam_lai');
        Schema::dropIfExists('phan_bo_trach_nhiem_bh');
        Schema::dropIfExists('danh_gia_nguyen_nhan');
        Schema::dropIfExists('ho_so_phat_sinh');
        Schema::dropIfExists('bao_gia_phe_duyet');
        Schema::dropIfExists('bao_gia_de_xuat');
        Schema::dropIfExists('bao_gia_dong');
        Schema::dropIfExists('bao_gia');
    }
};
