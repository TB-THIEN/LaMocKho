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
        | Module 14 â€” MÃ´ hÃ¬nh kinh doanh ná»™i bá»™ & cÆ¡ cáº¥u chi phÃ­ (NhÃ³m 02 + 03).
        | GiÃ¡ giao ná»™i bá»™ khÃ´ng pháº£i doanh thu tÄƒng thÃªm cá»§a toÃ n LÃ  Má»™c.
        */
        Schema::create('noi_bo_gia', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->unsignedBigInteger('don_hang_id')->nullable()->index();
            $t->unsignedBigInteger('lenh_id')->nullable()->index();
            $t->string('ben_giao', 20)->default('XUONG')->index();
            $t->string('ben_nhan', 20)->default('VP')->index();
            $t->integer('phien_ban')->default(1);
            $t->string('pham_vi', 500)->nullable();
            $t->string('don_vi_tien', 10)->default('VND');
            $t->decimal('so_luong', 14, 3)->default(0);
            $t->date('ngay_ap_dung')->nullable();
            $t->decimal('gia_de_xuat', 18, 2)->default(0);
            $t->decimal('gia_duyet', 18, 2)->default(0);
            $t->string('trang_thai', 30)->default('NHAP')->index();
            $t->unsignedBigInteger('nguoi_de_xuat_id')->nullable()->index();
            $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
            $t->date('ngay_duyet')->nullable();
            $t->string('ly_do_tra_sua', 500)->nullable();
            $t->string('ly_do_tu_choi', 500)->nullable();
            $t->longText('khoa_snapshot')->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('noi_bo_phe_duyet', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('noi_bo_gia_id')->index();
            $t->string('quyet_dinh', 30)->default('DUYET')->index();
            $t->decimal('gia_duyet', 18, 2)->default(0);
            $t->string('y_kien', 500)->nullable();
            $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
            $t->dateTime('thoi_diem')->nullable();
            $t->longText('snapshot')->nullable();
            $audit($t);
        });

        Schema::create('noi_bo_nghiem_thu', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->unsignedBigInteger('noi_bo_gia_id')->index();
            $t->unsignedBigInteger('don_hang_id')->nullable()->index();
            $t->unsignedBigInteger('lenh_id')->nullable()->index();
            $t->string('ben_giao', 20)->default('XUONG')->index();
            $t->string('ben_nhan', 20)->default('VP')->index();
            $t->decimal('so_luong', 14, 3)->default(0);
            $t->decimal('gia_ap_dung', 18, 2)->default(0);
            $t->decimal('gia_tri', 18, 2)->default(0);
            $t->date('ngay_chap_nhan')->nullable();
            $t->string('trang_thai', 30)->default('DA_CHAP_NHAN')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('noi_bo_chi_phi', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('loai_chi_phi', 30)->default('NVL')->index();
            $t->string('pham_vi', 20)->default('XUONG')->index();
            $t->string('doi_tuong', 30)->default('LENH')->index();
            $t->unsignedBigInteger('doi_tuong_id')->nullable()->index();
            $t->decimal('so_tien', 18, 2)->default(0);
            $t->string('ky', 7)->index();
            $t->string('nguon_chung_tu', 255)->nullable();
            $t->string('trang_thai', 30)->default('NHAP')->index();
            $t->date('ngay_ghi_nhan')->nullable();
            $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('noi_bo_tham_chieu', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->unsignedBigInteger('don_hang_id')->nullable()->index();
            $t->decimal('gia_ban', 18, 2)->default(0);
            $t->decimal('doanh_thu_ghi_nhan', 18, 2)->default(0);
            $t->decimal('chi_phi_vp', 18, 2)->default(0);
            $t->date('ngay_ghi_nhan')->nullable();
            $t->string('ky', 7)->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('co_cau_danh_muc', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('ten', 180);
            $t->string('pham_vi', 20)->default('XUONG')->index();
            $t->string('loai', 20)->default('TRUC_TIEP')->index();
            $t->string('tai_khoan_quan_tri', 60)->nullable();
            $t->string('trang_thai', 30)->default('HOAT_DONG')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('co_cau_du_toan', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('doi_tuong', 30)->default('SAN_PHAM')->index();
            $t->unsignedBigInteger('doi_tuong_id')->nullable()->index();
            $t->string('pham_vi', 20)->default('XUONG')->index();
            $t->string('loai_chi_phi', 30)->default('NVL')->index();
            $t->string('ten', 180);
            $t->decimal('so_luong', 14, 3)->default(1);
            $t->string('don_vi', 30)->nullable();
            $t->decimal('don_gia', 18, 2)->default(0);
            $t->decimal('thanh_tien', 18, 2)->default(0);
            $t->string('nguon', 180)->nullable();
            $t->integer('phien_ban')->default(1);
            $t->string('do_tin_cay', 20)->default('CHAC_CHAN')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('bien_loi_nhuan_chinh_sach', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('ten', 180);
            $t->string('ky_muc_tieu', 7)->nullable()->index();
            $t->date('tu_ngay')->nullable();
            $t->date('den_ngay')->nullable();
            $t->decimal('ty_trong_nvl', 8, 2)->default(30);
            $t->decimal('ty_trong_cong', 8, 2)->default(30);
            $t->decimal('ty_trong_khac', 8, 2)->default(25);
            $t->decimal('ty_trong_lai', 8, 2)->default(15);
            $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
            $t->string('trang_thai', 30)->default('HOAT_DONG')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('co_cau_kich_ban', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('ten', 180);
            $t->string('phien_ban_du_lieu', 60)->nullable();
            $t->decimal('gia_ban', 18, 2)->default(0);
            $t->decimal('chi_phi_nvl', 18, 2)->default(0);
            $t->decimal('chi_phi_cong', 18, 2)->default(0);
            $t->decimal('chi_phi_khac', 18, 2)->default(0);
            $t->decimal('tong_chi_phi', 18, 2)->default(0);
            $t->decimal('loi_nhuan', 18, 2)->default(0);
            $t->decimal('ty_suat', 8, 2)->nullable();
            $t->decimal('ty_trong_nvl', 8, 2)->nullable();
            $t->decimal('ty_trong_cong', 8, 2)->nullable();
            $t->decimal('ty_trong_khac', 8, 2)->nullable();
            $t->decimal('ty_trong_lai', 8, 2)->nullable();
            $t->boolean('co_tam_tinh')->default(false)->index();
            $t->unsignedBigInteger('nguoi_tinh_id')->nullable()->index();
            $t->dateTime('thoi_diem_tinh')->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        /*
        | Module 15 â€” BÃ¹ trá»« lá»£i nhuáº­n theo quÃ½ (NhÃ³m 04).
        | QuÃ½ lÃ  ká»³ kiá»ƒm soÃ¡t má»¥c tiÃªu 12â€“15%; biÃªn quÃ½ tÃ­nh gia quyá»n.
        */
        Schema::create('quy_ky', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('loai_ky', 20)->default('QUY')->index();
            $t->integer('nam');
            $t->integer('quy')->default(1);
            $t->date('ngay_bat_dau');
            $t->date('ngay_ket_thuc');
            $t->string('trang_thai', 20)->default('MO')->index();
            $t->integer('phien_ban')->default(1);
            $t->unsignedBigInteger('nguoi_chot_id')->nullable()->index();
            $t->dateTime('ngay_chot')->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('quy_ket_qua', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->unsignedBigInteger('ky_id')->index();
            $t->unsignedBigInteger('don_hang_id')->nullable()->index();
            $t->unsignedBigInteger('lenh_id')->nullable()->index();
            $t->string('loai', 30)->default('DOANH_THU')->index();
            $t->decimal('doanh_thu', 18, 2)->default(0);
            $t->decimal('chi_phi', 18, 2)->default(0);
            $t->decimal('tien_coc', 18, 2)->default(0);
            $t->date('ngay_ghi_nhan')->nullable();
            $t->string('nguon_chung_tu', 255)->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('quy_du_bao', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->unsignedBigInteger('ky_id')->index();
            $t->unsignedBigInteger('don_hang_id')->nullable()->index();
            $t->string('ten', 180);
            $t->date('ngay_du_kien')->nullable();
            $t->decimal('doanh_thu', 18, 2)->default(0);
            $t->decimal('chi_phi', 18, 2)->default(0);
            $t->string('kha_nang', 20)->default('TRUNG_BINH')->index();
            $t->string('trang_thai', 30)->default('DU_KIEN')->index();
            $t->string('ly_do_chuyen', 500)->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('quy_kich_ban', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->unsignedBigInteger('ky_id')->index();
            $t->string('ten', 180);
            $t->decimal('muc_tieu_pct', 8, 2)->default(13);
            $t->string('gia_dinh', 500)->nullable();
            $t->decimal('doanh_thu_du_kien', 18, 2)->default(0);
            $t->decimal('chi_phi_du_kien', 18, 2)->default(0);
            $t->decimal('loi_nhuan_du_kien', 18, 2)->default(0);
            $t->decimal('ty_suat_du_kien', 8, 2)->nullable();
            $t->decimal('thieu_hut', 18, 2)->default(0);
            $t->decimal('ty_suat_can_thiet', 8, 2)->nullable();
            $t->longText('ket_qua')->nullable();
            $t->unsignedBigInteger('nguoi_tinh_id')->nullable()->index();
            $t->dateTime('thoi_diem_tinh')->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        /*
        | Module 16 â€” ChÃ­nh sÃ¡ch tiáº¿p nháº­n Ä‘Æ¡n hÃ ng (NhÃ³m 05).
        | ÄÆ¡n dÆ°á»›i má»¥c tiÃªu khÃ´ng tá»± Ä‘á»™ng bá»‹ tá»« chá»‘i; Ä‘Æ¡n lá»— pháº£i Ä‘Æ°á»£c duyá»‡t.
        */
        Schema::create('tiep_nhan_chinh_sach', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('ten', 180);
            $t->decimal('muc_tieu_min', 8, 2)->default(12);
            $t->decimal('muc_tieu_max', 8, 2)->default(15);
            $t->decimal('nguong_canh_bao', 8, 2)->default(12);
            $t->decimal('lo_toi_da', 8, 2)->default(0);
            $t->boolean('bat_buoc_phe_duyet')->default(true);
            $t->date('hieu_luc_tu')->nullable();
            $t->date('hieu_luc_den')->nullable();
            $t->string('trang_thai', 30)->default('HOAT_DONG')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('tiep_nhan_ho_so', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->unsignedBigInteger('yeu_cau_id')->nullable()->index();
            $t->unsignedBigInteger('khach_hang_id')->nullable()->index();
            $t->string('ten', 180);
            $t->decimal('gia_ban_du_kien', 18, 2)->default(0);
            $t->decimal('chi_phi_du_kien', 18, 2)->default(0);
            $t->decimal('loi_nhuan', 18, 2)->default(0);
            $t->decimal('bien_loi_nhuan_pct', 8, 2)->default(0);
            $t->string('tac_dong_quy', 500)->nullable();
            $t->string('tai_cong_suat', 500)->nullable();
            $t->string('rui_ro', 500)->nullable();
            $t->string('ly_do_chien_luoc', 500)->nullable();
            $t->boolean('kha_thi_ky_thuat')->default(false);
            $t->boolean('kha_thi_cong_suat')->default(false);
            $t->string('nguon_luc_canh_bao', 30)->nullable();
            $t->date('ngay_can')->nullable();
            $t->unsignedBigInteger('nguoi_de_xuat_id')->nullable()->index();
            $t->date('ngay_de_xuat')->nullable();
            $t->string('trang_thai', 30)->default('NHAP')->index();
            $t->integer('phien_ban')->default(1);
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('tiep_nhan_phe_duyet', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('tiep_nhan_ho_so_id')->index();
            $t->integer('phien_ban')->default(1);
            $t->string('quyet_dinh', 30)->default('DUYET')->index();
            $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
            $t->dateTime('thoi_diem')->nullable();
            $t->string('ly_do', 500)->nullable();
            $t->string('dieu_kien', 500)->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('tiep_nhan_cam_ket', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->unsignedBigInteger('tiep_nhan_ho_so_id')->index();
            $t->date('ngay_yeu_cau')->nullable();
            $t->date('ngay_cam_ket')->nullable();
            $t->string('trang_thai', 30)->default('DU_KIEN')->index();
            $t->string('dieu_kien_coc', 255)->nullable();
            $t->longText('lich_su_thay_doi')->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tiep_nhan_cam_ket');
        Schema::dropIfExists('tiep_nhan_phe_duyet');
        Schema::dropIfExists('tiep_nhan_ho_so');
        Schema::dropIfExists('tiep_nhan_chinh_sach');
        Schema::dropIfExists('quy_kich_ban');
        Schema::dropIfExists('quy_du_bao');
        Schema::dropIfExists('quy_ket_qua');
        Schema::dropIfExists('quy_ky');
        Schema::dropIfExists('co_cau_kich_ban');
        Schema::dropIfExists('bien_loi_nhuan_chinh_sach');
        Schema::dropIfExists('co_cau_du_toan');
        Schema::dropIfExists('co_cau_danh_muc');
        Schema::dropIfExists('noi_bo_tham_chieu');
        Schema::dropIfExists('noi_bo_chi_phi');
        Schema::dropIfExists('noi_bo_nghiem_thu');
        Schema::dropIfExists('noi_bo_phe_duyet');
        Schema::dropIfExists('noi_bo_gia');
    }
};

