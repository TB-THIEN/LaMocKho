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

        Schema::create('khach_hang', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('ten', 180);
            $t->string('loai', 40)->default('CA_NHAN')->index();
            $t->string('dien_thoai', 30)->nullable();
            $t->string('email', 150)->nullable();
            $t->string('dia_chi', 255)->nullable();
            $t->string('nguoi_lien_he', 150)->nullable();
            $t->string('trang_thai', 30)->default('HOAT_DONG')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('yeu_cau', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->unsignedBigInteger('khach_hang_id')->nullable()->index();
            $t->unsignedBigInteger('nguoi_phu_trach_id')->nullable()->index();
            $t->string('loai_viec', 40)->default('SAN_XUAT_MOI')->index();
            $t->date('ngay_yeu_cau')->nullable();
            $t->date('han_phan_hoi')->nullable();
            $t->date('ngay_can')->nullable();
            $t->string('trang_thai', 30)->default('NHAP')->index();
            $t->string('uu_tien', 30)->default('BINH_THUONG');
            $t->string('ly_do', 255)->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('yeu_cau_dong', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('yeu_cau_id')->index();
            $t->unsignedBigInteger('san_pham_id')->nullable()->index();
            $t->unsignedBigInteger('bien_the_id')->nullable()->index();
            $t->unsignedBigInteger('phien_ban_id')->nullable()->index();
            $t->decimal('so_luong', 14, 3)->default(0);
            $t->string('mau_sac', 80)->nullable();
            $t->string('kich_thuoc', 120)->nullable();
            $t->decimal('don_gia_du_kien', 18, 2)->default(0);
            $t->string('trang_thai', 30)->default('CHO')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('don_hang', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->unsignedBigInteger('khach_hang_id')->index();
            $t->unsignedBigInteger('nguoi_phu_trach_id')->nullable()->index();
            $t->date('ngay_dat')->nullable();
            $t->date('ngay_hen_giao')->nullable();
            $t->string('trang_thai', 30)->default('NHAP')->index();
            $t->decimal('tong_tien', 18, 2)->default(0);
            $t->decimal('tien_coc', 18, 2)->default(0);
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('don_hang_san_pham', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('don_hang_id')->index();
            $t->unsignedBigInteger('yeu_cau_dong_id')->nullable()->index();
            $t->unsignedBigInteger('san_pham_id')->nullable()->index();
            $t->unsignedBigInteger('phien_ban_id')->nullable()->index();
            $t->decimal('so_luong', 14, 3)->default(0);
            $t->decimal('don_gia', 18, 2)->default(0);
            $t->decimal('thanh_tien', 18, 2)->default(0);
            $t->string('trang_thai', 30)->default('CHOT')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('lich_su_gia', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('doi_tuong', 40)->default('YEU_CAU');
            $t->unsignedBigInteger('doi_tuong_id')->nullable()->index();
            $t->string('phien_ban_gia', 30)->default('V1');
            $t->decimal('gia_de_xuat', 18, 2)->default(0);
            $t->decimal('gia_duyet', 18, 2)->default(0);
            $t->string('ben_de_xuat', 40)->nullable();
            $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
            $t->string('trang_thai', 30)->default('DE_XUAT')->index();
            $t->string('ly_do', 255)->nullable();
            $t->date('ngay_hieu_luc')->nullable();
            $audit($t);
        });

        Schema::create('lenh', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('muc_dich', 180);
            $t->unsignedBigInteger('nguoi_quan_ly_id')->nullable()->index();
            $t->date('ngay_bat_dau')->nullable();
            $t->date('ngay_cam_ket')->nullable();
            $t->string('trang_thai', 30)->default('NHAP')->index();
            $t->string('uu_tien', 30)->default('BINH_THUONG');
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('lenh_nhu_cau', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('lenh_id')->index();
            $t->unsignedBigInteger('yeu_cau_dong_id')->index();
            $t->decimal('so_luong_phan_bo', 14, 3)->default(0);
            $t->decimal('so_luong_da_nhan', 14, 3)->default(0);
            $t->decimal('so_luong_huy', 14, 3)->default(0);
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('lenh_nvl', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('lenh_id')->index();
            $t->unsignedBigInteger('vat_tu_id')->nullable()->index();
            $t->unsignedBigInteger('quy_cach_id')->nullable()->index();
            $t->decimal('so_luong_can', 14, 3)->default(0);
            $t->decimal('so_luong_da_cap', 14, 3)->default(0);
            $t->decimal('so_luong_hoan', 14, 3)->default(0);
            $t->decimal('don_gia', 18, 2)->default(0);
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('lenh_cong', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('lenh_id')->index();
            $t->string('nhom_tho', 30)->index();
            $t->string('cong_doan', 120);
            $t->decimal('gio_dinh_muc', 10, 3)->default(0);
            $t->decimal('gio_thuc_te', 10, 3)->default(0);
            $t->decimal('don_gia_gio', 18, 2)->default(0);
            $t->string('trang_thai', 30)->default('CHUA_LAM')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lenh_cong');
        Schema::dropIfExists('lenh_nvl');
        Schema::dropIfExists('lenh_nhu_cau');
        Schema::dropIfExists('lenh');
        Schema::dropIfExists('lich_su_gia');
        Schema::dropIfExists('don_hang_san_pham');
        Schema::dropIfExists('don_hang');
        Schema::dropIfExists('yeu_cau_dong');
        Schema::dropIfExists('yeu_cau');
        Schema::dropIfExists('khach_hang');
    }
};
