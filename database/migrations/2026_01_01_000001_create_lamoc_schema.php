<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
|--------------------------------------------------------------------------
| Là Mộc — schema chuẩn (thay thế toàn bộ, hợp nhất từ các migration cũ)
|--------------------------------------------------------------------------
| Một lệnh/hồ sơ dùng chung xuyên suốt: danh mục + phiên bản kỹ thuật (BOM/routing),
| kho theo lô theo quy cách (giữ/xuất/trả), MRP, lệnh xưởng tách/gộp theo dòng nhu cầu,
| công suất Chính–Phụ–Sơn, APS/MES, chất lượng/nghiệm thu từng phần, tài chính nội bộ,
| đơn hàng rời TO-BE (9 giai đoạn, cổng CG01–CG08, Make/Buy/Hybrid), AI và giá vốn NCC.
| Không dùng khoá ngoại cứng giữa các bảng nghiệp vụ; toàn vẹn được kiểm tại tầng dịch vụ
| trong giao dịch (giữ nguyên mô hình dữ liệu đã vận hành).
*/

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('kpi_definition_id')->nullable()->index();
                $t->string('tieu_de', 255);
                $t->string('thong_diep', 255)->nullable();
                $t->decimal('nguong', 18, 2)->nullable();
                $t->decimal('gia_tri', 18, 2)->nullable();
                $t->string('ky', 255)->nullable()->index();
                $t->string('huong', 255)->default('CAO_XAU');
                $t->string('doi_tuong', 255)->nullable()->index();
                $t->unsignedBigInteger('doi_tuong_id')->nullable()->index();
                $t->string('muc_do', 255)->index()->default('TRUNG_BINH');
                $t->string('trang_thai', 255)->index()->default('MO');
                $t->string('du_lieu_nguon', 255)->nullable();
                $t->dateTime('ngay_tao')->nullable();
                $t->unsignedBigInteger('nguoi_xu_ly_id')->nullable()->index();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('api_token', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tai_khoan_id')->index();
                $t->string('token_hash', 255)->unique();
                $t->string('ten_thiet_bi', 255)->nullable();
                $t->dateTime('het_han')->nullable();
                $t->boolean('thu_hoi')->default(false);
                $t->dateTime('lan_su_dung_cuoi')->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('aps_cam_ket', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('lich_id')->nullable()->index();
                $t->unsignedBigInteger('lenh_id')->index();
                $t->unsignedBigInteger('don_hang_id')->nullable()->index();
                $t->date('moc_cam_ket_goc')->nullable();
                $t->date('moc_du_kien_moi')->nullable();
                $t->string('ly_do', 255)->nullable();
                $t->unsignedBigInteger('nguoi_xac_nhan_id')->nullable()->index();
                $t->dateTime('thoi_diem')->nullable();
                $t->string('trang_thai', 255)->index()->default('DU_KIEN');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('aps_lich', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('ten', 255);
                $t->date('tu_ngay');
                $t->date('den_ngay');
                $t->integer('phien_ban')->default('1');
                $t->string('trang_thai', 255)->index()->default('DU_KIEN');
                $t->unsignedBigInteger('uu_tien_id')->nullable()->index();
                $t->unsignedBigInteger('nguoi_tao_id')->nullable()->index();
                $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
                $t->dateTime('ngay_duyet')->nullable();
                $t->string('ly_do', 255)->nullable();
                $t->text('snapshot')->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('aps_lich_dong', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('lich_id')->index();
                $t->unsignedBigInteger('lenh_id')->index();
                $t->unsignedBigInteger('lenh_cong_id')->nullable()->index();
                $t->string('cong_doan', 255);
                $t->string('nhom_tho', 255)->index();
                $t->date('ngay_bat_dau');
                $t->date('ngay_ket_thuc');
                $t->decimal('so_luong', 18, 2)->default('0');
                $t->decimal('gio_du_kien', 18, 2)->default('0');
                $t->string('nguon_luc', 255)->nullable();
                $t->string('trang_thai', 255)->index()->default('DU_KIEN');
                $t->integer('thu_tu')->default('1');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('aps_routing', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('phien_ban_id')->nullable()->index();
                $t->string('cong_doan_truoc', 255);
                $t->string('cong_doan_sau', 255);
                $t->integer('thoi_gian_cho_phut')->default('0');
                $t->decimal('lo_chuyen_tiep_toi_thieu', 18, 2)->default('0');
                $t->string('trang_thai', 255)->index()->default('HOAT_DONG');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('aps_uu_tien', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('ten', 255);
                $t->decimal('trong_so_tien_do', 18, 2)->default('40');
                $t->decimal('trong_so_chi_phi', 18, 2)->default('20');
                $t->decimal('trong_so_loi_nhuan', 18, 2)->default('20');
                $t->decimal('trong_so_tai', 18, 2)->default('20');
                $t->string('pham_vi', 255)->index()->default('MAC_DINH');
                $t->date('hieu_luc_tu')->nullable();
                $t->date('hieu_luc_den')->nullable();
                $t->unsignedBigInteger('nguoi_thiet_lap_id')->nullable()->index();
                $t->string('trang_thai', 255)->index()->default('HOAT_DONG');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('ban_giao', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('lenh_id')->index();
                $t->integer('so_thu_tu')->nullable();
                $t->decimal('so_luong', 18, 2)->default('0');
                $t->date('ngay_ban_giao')->nullable();
                $t->unsignedBigInteger('nguoi_nhan_id')->nullable()->index();
                $t->decimal('gia_noi_bo', 18, 2)->default('0');
                $t->string('trang_thai', 255)->index()->default('CHO_NGHIEM_THU');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->unsignedBigInteger('kiem_tra_id')->nullable()->index();
        });

        Schema::create('ban_giao_sales_supply', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('don_hang_id')->index();
                $t->string('nhom_th', 255)->index();
                $t->string('tieu_de', 255);
                $t->unsignedBigInteger('nguoi_ban_giao_id')->nullable()->index();
                $t->unsignedBigInteger('nguoi_tiep_nhan_id')->nullable()->index();
                $t->dateTime('thoi_diem_ban_giao')->nullable();
                $t->dateTime('thoi_han_phan_hoi')->nullable();
                $t->string('trang_thai', 255)->index()->default('CHO_TIEP_NHAN');
                $t->text('noi_dung')->nullable();
                $t->text('phan_hoi')->nullable();
                $t->dateTime('thoi_diem_tiep_nhan')->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('bao_gia', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('bao_gia_goc_id')->nullable()->index();
                $t->unsignedBigInteger('khach_hang_id')->nullable()->index();
                $t->unsignedBigInteger('yeu_cau_id')->nullable()->index();
                $t->unsignedBigInteger('don_hang_id')->nullable()->index();
                $t->unsignedBigInteger('san_pham_id')->nullable()->index();
                $t->unsignedBigInteger('bien_the_id')->nullable()->index();
                $t->unsignedBigInteger('phien_ban_id')->nullable()->index();
                $t->string('pham_vi', 255)->nullable();
                $t->string('don_vi_tien', 255)->default('VND');
                $t->decimal('so_luong', 18, 2)->default('0');
                $t->date('ngay_can')->nullable();
                $t->string('trang_thai', 255)->index()->default('NHAP');
                $t->integer('phien_ban_so')->default('1');
                $t->decimal('gia_von_he_thong', 18, 2)->default('0');
                $t->decimal('gia_von_du_kien', 18, 2)->default('0');
                $t->decimal('gia_xuong', 18, 2)->default('0');
                $t->decimal('gia_vp', 18, 2)->default('0');
                $t->decimal('gia_thong_nhat', 18, 2)->default('0');
                $t->decimal('gia_chot', 18, 2)->default('0');
                $t->decimal('chi_phi_vp', 18, 2)->default('0');
                $t->decimal('bien_loi_nhuan_pct', 18, 2)->default('0');
                $t->string('ly_do_ngoai_le', 255)->nullable();
                $t->unsignedBigInteger('nguoi_phu_trach_id')->nullable()->index();
                $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
                $t->date('ngay_duyet')->nullable();
                $t->string('ly_do_tra_sua', 255)->nullable();
                $t->string('ly_do_tu_choi', 255)->nullable();
                $t->text('khoa_snapshot')->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('bao_gia_de_xuat', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('bao_gia_id')->index();
                $t->integer('vong')->default('1');
                $t->string('ben_de_xuat', 255)->index()->default('XUONG');
                $t->decimal('gia', 18, 2)->default('0');
                $t->string('dieu_kien', 255)->nullable();
                $t->string('ly_do', 255)->nullable();
                $t->boolean('la_thong_nhat')->default(false);
                $t->unsignedBigInteger('nguoi_de_xuat_id')->nullable()->index();
                $t->dateTime('thoi_diem')->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('bao_gia_dong', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('bao_gia_id')->index();
                $t->string('loai_chi_phi', 255)->index()->default('NVL');
                $t->string('mo_ta', 255)->nullable();
                $t->decimal('dinh_muc', 18, 2)->default('1');
                $t->decimal('so_luong', 18, 2)->default('1');
                $t->decimal('don_gia', 18, 2)->default('0');
                $t->decimal('thanh_tien', 18, 2)->default('0');
                $t->string('nguon_du_lieu', 255)->nullable();
                $t->boolean('la_tam_tinh')->default(false);
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('bao_gia_phe_duyet', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('bao_gia_id')->index();
                $t->string('quyet_dinh', 255)->index()->default('DUYET');
                $t->decimal('gia_duyet', 18, 2)->default('0');
                $t->string('y_kien', 255)->nullable();
                $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
                $t->dateTime('thoi_diem')->nullable();
                $t->text('snapshot')->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('bien_loi_nhuan_chinh_sach', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('ten', 255);
                $t->string('ky_muc_tieu', 255)->nullable()->index();
                $t->date('tu_ngay')->nullable();
                $t->date('den_ngay')->nullable();
                $t->decimal('ty_trong_nvl', 18, 2)->default('30');
                $t->decimal('ty_trong_cong', 18, 2)->default('30');
                $t->decimal('ty_trong_khac', 18, 2)->default('25');
                $t->decimal('ty_trong_lai', 18, 2)->default('15');
                $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
                $t->string('trang_thai', 255)->index()->default('HOAT_DONG');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('bien_the', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('san_pham_id')->index();
                $t->string('ma', 255)->unique();
                $t->string('ten', 255);
                $t->string('kich_thuoc', 255)->nullable();
                $t->string('mau_sac', 255)->nullable();
                $t->string('do_bong', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->string('vat_lieu', 255)->nullable();
        });

        Schema::create('cau_hinh', function (Blueprint $t) {
                $t->id();
                $t->string('khoa', 255)->unique();
                $t->text('gia_tri')->nullable();
                $t->string('mo_ta', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('cau_tao', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('phien_ban_id')->index();
                $t->string('ten_chi_tiet', 255);
                $t->decimal('so_luong', 18, 2)->default('1');
                $t->string('kich_thuoc', 255)->nullable();
                $t->unsignedBigInteger('quy_cach_id')->nullable()->index();
                $t->string('cach_lien_ket', 255)->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->integer('so_thu_tu')->default('0');
                $t->string('dung_sai', 255)->nullable();
        });

        Schema::create('cham_cong', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('nhan_vien_id')->index();
                $t->date('ngay')->index();
                $t->time('gio_vao')->nullable();
                $t->time('gio_ra')->nullable();
                $t->decimal('gio_thuc_te', 18, 2)->default('0');
                $t->string('trang_thai', 255)->default('DU_MAT');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->index(['nhan_vien_id', 'ngay']);
        });

        Schema::create('chi_phi', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('loai_chi_phi', 255)->index();
                $t->string('doi_tuong', 255)->nullable()->index();
                $t->unsignedBigInteger('doi_tuong_id')->nullable()->index();
                $t->decimal('so_tien', 18, 2)->default('0');
                $t->string('ky', 255)->nullable()->index();
                $t->date('ngay_ghi_nhan')->nullable();
                $t->string('nguon_chung_tu', 255)->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->string('trang_thai', 255)->index()->default('NHAP');
                $t->date('ngay_duyet')->nullable();
                $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
        });

        Schema::create('co_cau_danh_muc', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('ten', 255);
                $t->string('pham_vi', 255)->index()->default('XUONG');
                $t->string('loai', 255)->index()->default('TRUC_TIEP');
                $t->string('tai_khoan_quan_tri', 255)->nullable();
                $t->string('trang_thai', 255)->index()->default('HOAT_DONG');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('co_cau_du_toan', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('doi_tuong', 255)->index()->default('SAN_PHAM');
                $t->unsignedBigInteger('doi_tuong_id')->nullable()->index();
                $t->string('pham_vi', 255)->index()->default('XUONG');
                $t->string('loai_chi_phi', 255)->index()->default('NVL');
                $t->string('ten', 255);
                $t->decimal('so_luong', 18, 2)->default('1');
                $t->string('don_vi', 255)->nullable();
                $t->decimal('don_gia', 18, 2)->default('0');
                $t->decimal('thanh_tien', 18, 2)->default('0');
                $t->string('nguon', 255)->nullable();
                $t->integer('phien_ban')->default('1');
                $t->string('do_tin_cay', 255)->index()->default('CHAC_CHAN');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('co_cau_kich_ban', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('ten', 255);
                $t->string('phien_ban_du_lieu', 255)->nullable();
                $t->decimal('gia_ban', 18, 2)->default('0');
                $t->decimal('chi_phi_nvl', 18, 2)->default('0');
                $t->decimal('chi_phi_cong', 18, 2)->default('0');
                $t->decimal('chi_phi_khac', 18, 2)->default('0');
                $t->decimal('tong_chi_phi', 18, 2)->default('0');
                $t->decimal('loi_nhuan', 18, 2)->default('0');
                $t->decimal('ty_suat', 18, 2)->nullable();
                $t->decimal('ty_trong_nvl', 18, 2)->nullable();
                $t->decimal('ty_trong_cong', 18, 2)->nullable();
                $t->decimal('ty_trong_khac', 18, 2)->nullable();
                $t->decimal('ty_trong_lai', 18, 2)->nullable();
                $t->boolean('co_tam_tinh')->index()->default(false);
                $t->unsignedBigInteger('nguoi_tinh_id')->nullable()->index();
                $t->dateTime('thoi_diem_tinh')->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('danh_gia_nguyen_nhan', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ho_so_id')->index();
                $t->string('nhom_nguyen_nhan', 255)->index()->default('CHUA_XAC_DINH');
                $t->string('nguyen_nhan', 255);
                $t->string('muc_do', 255)->default('TRUNG_BINH');
                $t->string('bang_chung', 255)->nullable();
                $t->string('ket_luan', 255)->nullable();
                $t->unsignedBigInteger('nguoi_danh_gia_id')->nullable()->index();
                $t->date('ngay_danh_gia')->nullable();
                $t->string('trang_thai', 255)->index()->default('CHUA_XAC_DINH');
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('dashboard_template', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('ten', 255);
                $t->string('vai_tro', 255)->index()->default('ALL');
                $t->string('mo_ta', 255)->nullable();
                $t->boolean('la_mac_dinh')->index()->default(false);
                $t->string('trang_thai', 255)->index()->default('HOAT_DONG');
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('dat_lai_mat_khau', function (Blueprint $t) {
                $t->id();
                $t->string('email', 255)->index();
                $t->string('token_hash', 255)->index();
                $t->dateTime('het_han')->nullable();
                $t->boolean('da_dung')->default(false);
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('dinh_muc_cong', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('phien_ban_id')->index();
                $t->string('nhom_tho', 255)->index();
                $t->string('cong_doan', 255);
                $t->decimal('gio_moi_chiec', 18, 2)->default('0');
                $t->decimal('gio_moi_lo', 18, 2)->default('0');
                $t->decimal('don_gia_gio', 18, 2)->default('0');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->integer('so_thu_tu')->default('0');
                $t->integer('thoi_gian_cho_phut')->default('0');
        });

        Schema::create('dinh_muc_nvl', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('phien_ban_id')->index();
                $t->unsignedBigInteger('vat_tu_id')->nullable()->index();
                $t->unsignedBigInteger('quy_cach_id')->nullable()->index();
                $t->decimal('so_luong_moi_chiec', 18, 2)->default('0');
                $t->decimal('so_luong_moi_lo', 18, 2)->default('0');
                $t->decimal('hao_hut_pct', 18, 2)->default('0');
                $t->decimal('don_gia', 18, 2)->default('0');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->string('don_vi_tinh', 255)->nullable();
        });

        Schema::create('don_hang', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('khach_hang_id')->index();
                $t->unsignedBigInteger('nguoi_phu_trach_id')->nullable()->index();
                $t->date('ngay_dat')->nullable();
                $t->date('ngay_hen_giao')->nullable();
                $t->string('trang_thai', 255)->index()->default('NHAP');
                $t->decimal('tong_tien', 18, 2)->default('0');
                $t->decimal('tien_coc', 18, 2)->default('0');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->unsignedBigInteger('yeu_cau_id')->nullable()->index();
                $t->integer('giai_doan')->index()->default('3');
                $t->string('muc_do_phuc_tap', 255)->index()->default('TIEU_CHUAN');
                $t->decimal('ty_le_coc_pct', 18, 2)->default('0');
                $t->date('ngay_xac_nhan')->nullable();
                $t->string('trang_thai_giao', 255)->index()->default('CHUA_GIAO');
                $t->string('trang_thai_thanh_toan', 255)->index()->default('CHUA_THANH_TOAN');
                $t->string('trang_thai_nghiem_thu', 255)->index()->default('CHUA_NGHIEM_THU');
                $t->date('ngay_dong_don')->nullable();
                $t->date('cong_no_den_ngay')->nullable();
                $t->string('ly_do_huy', 255)->nullable();
                $t->string('phien_ban_quy_trinh', 255)->default('V3.3');
        });

        Schema::create('don_hang_cong', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('don_hang_id')->index();
                $t->string('ma_cg', 255)->index();
                $t->string('ten', 255);
                $t->integer('giai_doan')->nullable();
                $t->boolean('bat_buoc')->default(true);
                $t->string('trang_thai', 255)->index()->default('CHUA_DAT');
                $t->text('dieu_kien')->nullable();
                $t->unsignedBigInteger('nguoi_xac_nhan_id')->nullable()->index();
                $t->dateTime('xac_nhan_luc')->nullable();
                $t->text('du_lieu')->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->unique(['don_hang_id', 'ma_cg']);
        });

        Schema::create('don_hang_san_pham', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('don_hang_id')->index();
                $t->unsignedBigInteger('yeu_cau_dong_id')->nullable()->index();
                $t->unsignedBigInteger('san_pham_id')->nullable()->index();
                $t->unsignedBigInteger('phien_ban_id')->nullable()->index();
                $t->decimal('so_luong', 18, 2)->default('0');
                $t->decimal('don_gia', 18, 2)->default('0');
                $t->decimal('thanh_tien', 18, 2)->default('0');
                $t->string('trang_thai', 255)->index()->default('CHOT');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->string('phuong_an_cung_ung', 255)->nullable()->index();
                $t->unsignedBigInteger('nha_cung_cap_id')->nullable()->index();
                $t->decimal('chi_phi_ke_hoach', 18, 2)->default('0');
                $t->decimal('chi_phi_thuc_te', 18, 2)->default('0');
                $t->date('ngay_cam_ket')->nullable();
                $t->date('ngay_hoan_thanh')->nullable();
                $t->string('trang_thai_cung_ung', 255)->index()->default('CHO_CUNG_UNG');
                $t->decimal('so_luong_da_giao', 18, 2)->default('0');
        });

        Schema::create('don_mua', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('nha_cung_cap_id')->index();
                $t->unsignedBigInteger('yeu_cau_mua_id')->nullable()->index();
                $t->date('ngay_dat')->nullable();
                $t->date('ngay_giao_du_kien')->nullable();
                $t->string('trang_thai', 255)->index()->default('NHAP');
                $t->decimal('tong_tien', 18, 2)->default('0');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->dateTime('ngay_duyet')->nullable();
                $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
                $t->string('ly_do_tu_choi', 255)->nullable();
        });

        Schema::create('don_mua_dong', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('don_mua_id')->index();
                $t->unsignedBigInteger('vat_tu_id')->nullable()->index();
                $t->unsignedBigInteger('quy_cach_id')->nullable()->index();
                $t->decimal('so_luong_dat', 18, 2)->default('0');
                $t->decimal('so_luong_nhan', 18, 2)->default('0');
                $t->decimal('don_gia', 18, 2)->default('0');
                $t->decimal('thanh_tien', 18, 2)->default('0');
                $t->date('ngay_giao_du_kien')->nullable();
                $t->string('trang_thai', 255)->index()->default('DANG_MUA');
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->unsignedBigInteger('yeu_cau_mua_vat_tu_id')->nullable()->index();
                $t->date('ngay_giao_thuc_te')->nullable();
        });

        Schema::create('drilldown_reference', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('widget_definition_id')->nullable()->index();
                $t->unsignedBigInteger('kpi_snapshot_id')->nullable()->index();
                $t->string('nhan', 255);
                $t->string('bang_nguon', 255)->index();
                $t->unsignedBigInteger('nguon_id')->nullable()->index();
                $t->string('pham_vi', 255)->nullable();
                $t->string('quyen_module', 255)->nullable();
                $t->string('vai_tro', 255)->nullable();
                $t->string('duong_dan', 255)->nullable();
                $t->string('trang_thai', 255)->index()->default('HOAT_DONG');
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('evaluation_note', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('kpi_snapshot_id')->nullable()->index();
                $t->unsignedBigInteger('kpi_definition_id')->nullable()->index();
                $t->string('doi_tuong', 255)->nullable()->index();
                $t->unsignedBigInteger('doi_tuong_id')->nullable()->index();
                $t->string('nhan_xet', 255);
                $t->string('can_cu', 255)->nullable();
                $t->dateTime('thoi_diem')->nullable();
                $t->unsignedBigInteger('nguoi_danh_gia_id')->nullable()->index();
                $t->string('quyen_xem', 255)->index()->default('NOI_BO');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('giao_dich_kho', function (Blueprint $t) {
                $t->id();
                $t->string('ma_gd', 255)->unique();
                $t->unsignedBigInteger('lo_vat_tu_id')->index();
                $t->unsignedBigInteger('lenh_id')->nullable()->index();
                $t->unsignedBigInteger('don_mua_id')->nullable()->index();
                $t->string('loai', 255)->index()->default('NHAP');
                $t->decimal('so_luong', 18, 2)->default('0');
                $t->decimal('don_gia', 18, 2)->default('0');
                $t->date('ngay_gd')->nullable();
                $t->string('ly_do', 255)->nullable();
                $t->string('doi_tuong', 255)->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->unsignedBigInteger('don_mua_dong_id')->nullable()->index();
                $t->decimal('so_luong_truoc', 18, 2)->default('0');
                $t->decimal('so_luong_sau', 18, 2)->default('0');
        });

        Schema::create('giao_hang_don_hang', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('don_hang_id')->index();
                $t->integer('dot')->default('1');
                $t->date('ngay_giao')->nullable();
                $t->string('hinh_thuc', 255)->default('KHACH_TU_NHAN');
                $t->unsignedBigInteger('nguoi_giao_id')->nullable()->index();
                $t->string('nguoi_nhan', 255)->nullable();
                $t->decimal('so_luong', 18, 2)->default('0');
                $t->string('trang_thai', 255)->index()->default('CHUA_GIAO');
                $t->string('ket_qua_nghiem_thu', 255)->index()->default('CHUA_NGHIEM_THU');
                $t->string('minh_chung', 255)->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('giao_hang_dong', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('giao_hang_id')->index();
                $t->unsignedBigInteger('don_hang_san_pham_id')->index();
                $t->decimal('so_luong', 18, 2)->default('0');
                $t->string('trang_thai', 255)->index()->default('CHUA_GIAO');
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('giu_hang', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('don_hang_id')->index();
                $t->unsignedBigInteger('don_hang_san_pham_id')->index();
                $t->unsignedBigInteger('ton_thanh_pham_id')->index();
                $t->unsignedBigInteger('san_pham_id')->index();
                $t->unsignedBigInteger('phien_ban_id')->nullable()->index();
                $t->decimal('so_luong_giu', 18, 2)->default('0');
                $t->decimal('so_luong_da_xuat', 18, 2)->default('0');
                $t->date('ngay_giu')->nullable();
                $t->date('ngay_het_han')->nullable();
                $t->string('trang_thai', 255)->index()->default('DANG_GIU');
                $t->unsignedBigInteger('nguoi_giu_id')->nullable()->index();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('giu_vat_tu', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('lenh_id')->index();
                $t->unsignedBigInteger('lo_vat_tu_id')->index();
                $t->decimal('so_luong_giu', 18, 2)->default('0');
                $t->decimal('so_luong_da_xuat', 18, 2)->default('0');
                $t->date('ngay_can')->nullable();
                $t->string('trang_thai', 255)->index()->default('DANG_GIU');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('ho_so_phat_sinh', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('loai', 255)->index()->default('BAO_HANH');
                $t->unsignedBigInteger('lenh_id')->nullable()->index();
                $t->unsignedBigInteger('khach_hang_id')->nullable()->index();
                $t->unsignedBigInteger('san_pham_id')->nullable()->index();
                $t->string('tieu_de', 255);
                $t->string('mo_ta', 255)->nullable();
                $t->string('hien_trang', 255)->nullable();
                $t->string('bang_chung', 255)->nullable();
                $t->string('ben_yeu_cau', 255)->nullable();
                $t->date('ngay_tiep_nhan')->nullable();
                $t->date('han_xu_ly')->nullable();
                $t->string('trang_thai', 255)->index()->default('MOI');
                $t->decimal('chi_phi_uoc_tinh', 18, 2)->default('0');
                $t->decimal('chi_phi_thuc_te', 18, 2)->default('0');
                $t->boolean('is_thu_phi')->default(false);
                $t->decimal('gia_thu', 18, 2)->default('0');
                $t->unsignedBigInteger('nguoi_phu_trach_id')->nullable()->index();
                $t->date('ngay_dong')->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->unsignedBigInteger('don_hang_id')->nullable()->index();
        });

        Schema::create('improvement_action', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('kpi_snapshot_id')->nullable()->index();
                $t->unsignedBigInteger('kpi_definition_id')->nullable()->index();
                $t->string('van_de', 255);
                $t->string('nguyen_nhan', 255)->nullable();
                $t->string('phuong_an', 255);
                $t->unsignedBigInteger('nguoi_phu_trach_id')->nullable()->index();
                $t->date('han_xu_ly')->nullable()->index();
                $t->string('trang_thai', 255)->index()->default('DE_XUAT');
                $t->string('ket_qua_truoc', 255)->nullable();
                $t->string('ket_qua_sau', 255)->nullable();
                $t->date('ngay_hoan_thanh')->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('khach_hang', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('ten', 255);
                $t->string('loai', 255)->index()->default('CA_NHAN');
                $t->string('dien_thoai', 255)->nullable();
                $t->string('email', 255)->nullable();
                $t->string('dia_chi', 255)->nullable();
                $t->string('nguoi_lien_he', 255)->nullable();
                $t->string('trang_thai', 255)->index()->default('HOAT_DONG');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('kiem_ke', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('ky', 255)->nullable();
                $t->date('ngay_kiem')->nullable();
                $t->unsignedBigInteger('nguoi_kiem_id')->nullable()->index();
                $t->string('trang_thai', 255)->index()->default('NHAP');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->dateTime('ngay_chot')->nullable();
                $t->unsignedBigInteger('nguoi_chot_id')->nullable()->index();
        });

        Schema::create('kiem_ke_dong', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('kiem_ke_id')->index();
                $t->unsignedBigInteger('lo_vat_tu_id')->index();
                $t->decimal('so_luong_he_thong', 18, 2)->default('0');
                $t->decimal('so_luong_thuc_te', 18, 2)->default('0');
                $t->decimal('chenh_lech', 18, 2)->default('0');
                $t->string('ly_do', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('kiem_tra', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('lenh_id')->index();
                $t->unsignedBigInteger('san_pham_id')->nullable()->index();
                $t->integer('so_thu_tu')->nullable();
                $t->decimal('so_luong_kiem', 18, 2)->default('0');
                $t->decimal('so_luong_dat', 18, 2)->default('0');
                $t->decimal('so_luong_loi', 18, 2)->default('0');
                $t->string('ket_qua', 255)->index()->default('CHO_KIEM');
                $t->date('ngay_kiem')->nullable();
                $t->unsignedBigInteger('nguoi_kiem_id')->nullable()->index();
                $t->string('tieu_chi', 255)->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('kpi', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('ten', 255);
                $t->string('cong_thuc', 255)->nullable();
                $t->string('pham_vi', 255)->nullable();
                $t->string('don_vi', 255)->nullable();
                $t->decimal('nguong_canh_bao', 18, 2)->nullable();
                $t->string('trang_thai', 255)->index()->default('HOAT_DONG');
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('kpi_definition', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('ten', 255);
                $t->string('cong_thuc', 255)->index();
                $t->string('pham_vi', 255)->index();
                $t->string('don_vi', 255)->nullable();
                $t->string('nguon_du_lieu', 255)->index();
                $t->string('quy_tac_mau_so', 255)->nullable();
                $t->string('huong', 255)->index()->default('CAO_TOT');
                $t->decimal('nguong_canh_bao', 18, 2)->nullable();
                $t->boolean('bat_buoc')->index()->default(false);
                $t->string('nhom_chi_so', 255)->nullable()->index();
                $t->boolean('nhay_cam')->index()->default(false);
                $t->string('trang_thai', 255)->index()->default('HOAT_DONG');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('kpi_snapshot', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('kpi_definition_id')->index();
                $t->string('ky', 255)->index();
                $t->string('doi_tuong', 255)->index();
                $t->unsignedBigInteger('doi_tuong_id')->nullable()->index();
                $t->string('doi_tuong_ten', 255)->nullable();
                $t->decimal('gia_tri', 18, 2)->nullable();
                $t->decimal('mau_so', 18, 2)->nullable();
                $t->string('trang_thai_du_lieu', 255)->index()->default('THUC_TE');
                $t->string('nguon', 255)->nullable();
                $t->date('ngay_du_lieu')->nullable()->index();
                $t->integer('phien_ban')->default('1');
                $t->boolean('khoa')->index()->default(false);
                $t->unsignedBigInteger('nguoi_tinh_id')->nullable()->index();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->index(['kpi_definition_id', 'ky', 'doi_tuong', 'doi_tuong_ten']);
        });

        Schema::create('ky_ke_toan', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('loai_ky', 255)->index()->default('THANG');
                $t->date('ngay_bat_dau')->nullable();
                $t->date('ngay_ket_thuc')->nullable();
                $t->string('trang_thai', 255)->index()->default('MO');
                $t->unsignedBigInteger('nguoi_chot_id')->nullable()->index();
                $t->date('ngay_chot')->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('lenh', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('muc_dich', 255);
                $t->unsignedBigInteger('nguoi_quan_ly_id')->nullable()->index();
                $t->date('ngay_bat_dau')->nullable();
                $t->date('ngay_cam_ket')->nullable();
                $t->string('trang_thai', 255)->index()->default('NHAP');
                $t->string('uu_tien', 255)->default('BINH_THUONG');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->unsignedBigInteger('don_hang_id')->nullable()->index();
        });

        Schema::create('lenh_cong', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('lenh_id')->index();
                $t->string('nhom_tho', 255)->index();
                $t->string('cong_doan', 255);
                $t->decimal('gio_dinh_muc', 18, 2)->default('0');
                $t->decimal('gio_thuc_te', 18, 2)->default('0');
                $t->decimal('don_gia_gio', 18, 2)->default('0');
                $t->string('trang_thai', 255)->index()->default('CHUA_LAM');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('lenh_lam_lai', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('ho_so_id')->index();
                $t->unsignedBigInteger('lenh_goc_id')->nullable()->index();
                $t->unsignedBigInteger('nguoi_phu_trach_id')->nullable()->index();
                $t->decimal('so_luong', 18, 2)->default('0');
                $t->date('ngay_bat_dau')->nullable();
                $t->date('ngay_ket_thuc')->nullable();
                $t->decimal('gio_thuc_te', 18, 2)->default('0');
                $t->decimal('chi_phi_nvl', 18, 2)->default('0');
                $t->decimal('chi_phi_cong', 18, 2)->default('0');
                $t->decimal('chi_phi_khac', 18, 2)->default('0');
                $t->decimal('tong_chi_phi', 18, 2)->default('0');
                $t->string('trang_thai', 255)->index()->default('CHUA_LAM');
                $t->string('ket_qua', 255)->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('lenh_nhu_cau', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('lenh_id')->index();
                $t->unsignedBigInteger('yeu_cau_dong_id')->nullable()->index();
                $t->decimal('so_luong_phan_bo', 18, 2)->default('0');
                $t->decimal('so_luong_da_nhan', 18, 2)->default('0');
                $t->decimal('so_luong_huy', 18, 2)->default('0');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->unsignedBigInteger('don_hang_san_pham_id')->nullable()->index();
                $t->decimal('so_luong_da_giao', 18, 2)->default('0');
        });

        Schema::create('lenh_nvl', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('lenh_id')->index();
                $t->unsignedBigInteger('vat_tu_id')->nullable()->index();
                $t->unsignedBigInteger('quy_cach_id')->nullable()->index();
                $t->decimal('so_luong_can', 18, 2)->default('0');
                $t->decimal('so_luong_da_cap', 18, 2)->default('0');
                $t->decimal('so_luong_hoan', 18, 2)->default('0');
                $t->decimal('don_gia', 18, 2)->default('0');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('lich_lam', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('nhan_vien_id')->index();
                $t->date('ngay')->index();
                $t->string('nhom_tho', 255)->index();
                $t->decimal('gio_kha_dung', 18, 2)->default('8');
                $t->string('loai_ngay', 255)->default('LAM_VIEC');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('lich_san_xuat', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('lenh_id')->index();
                $t->unsignedBigInteger('nhan_vien_id')->nullable()->index();
                $t->date('ngay')->index();
                $t->string('nhom_tho', 255)->index();
                $t->decimal('gio_bo_tri', 18, 2)->default('0');
                $t->string('trang_thai', 255)->index()->default('DU_KIEN');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('lich_su_gia', function (Blueprint $t) {
                $t->id();
                $t->string('doi_tuong', 255)->default('YEU_CAU');
                $t->unsignedBigInteger('doi_tuong_id')->nullable()->index();
                $t->string('phien_ban_gia', 255)->default('V1');
                $t->decimal('gia_de_xuat', 18, 2)->default('0');
                $t->decimal('gia_duyet', 18, 2)->default('0');
                $t->string('ben_de_xuat', 255)->nullable();
                $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
                $t->string('trang_thai', 255)->index()->default('DE_XUAT');
                $t->string('ly_do', 255)->nullable();
                $t->date('ngay_hieu_luc')->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('lo_vat_tu', function (Blueprint $t) {
                $t->id();
                $t->string('ma_lo', 255)->unique();
                $t->unsignedBigInteger('vat_tu_id')->index();
                $t->unsignedBigInteger('quy_cach_id')->nullable()->index();
                $t->unsignedBigInteger('nha_cung_cap_id')->nullable()->index();
                $t->string('vi_tri', 255)->nullable();
                $t->decimal('so_luong_nhap', 18, 2)->default('0');
                $t->decimal('so_luong_con', 18, 2)->default('0');
                $t->integer('so_tam')->nullable();
                $t->decimal('don_gia', 18, 2)->default('0');
                $t->date('ngay_nhap')->nullable();
                $t->string('trang_thai', 255)->index()->default('KHADUNG');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->decimal('dai_mm', 18, 2)->nullable();
                $t->decimal('rong_mm', 18, 2)->nullable();
                $t->decimal('day_mm', 18, 2)->nullable();
                $t->decimal('the_tich_m3', 18, 2)->default('0');
        });

        Schema::create('loi_chat_luong', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('kiem_tra_id')->index();
                $t->string('ma_loi', 255)->nullable();
                $t->string('mo_ta', 255);
                $t->string('nguyen_nhan', 255)->nullable();
                $t->decimal('so_luong', 18, 2)->default('0');
                $t->string('phuong_an', 255)->nullable();
                $t->decimal('chi_phi', 18, 2)->default('0');
                $t->string('trang_thai', 255)->index()->default('MO');
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('mes_nhat_ky', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('nhiem_vu_id')->index();
                $t->dateTime('thoi_diem')->nullable();
                $t->decimal('so_luong_hoan_thanh', 18, 2)->default('0');
                $t->decimal('so_luong_dat', 18, 2)->default('0');
                $t->decimal('so_luong_loi', 18, 2)->default('0');
                $t->decimal('gio_thuc_te', 18, 2)->default('0');
                $t->unsignedBigInteger('nguoi_thuc_hien_id')->nullable()->index();
                $t->string('nguoi_thuc_hien_ten', 255)->nullable();
                $t->unsignedBigInteger('nguoi_nhap_id')->nullable()->index();
                $t->unsignedBigInteger('nguoi_xac_nhan_id')->nullable()->index();
                $t->string('trang_thai', 255)->index()->default('NHAP');
                $t->string('ly_do_sua', 255)->nullable();
                $t->text('lich_su')->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('mes_nhiem_vu', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('lich_dong_id')->nullable()->index();
                $t->unsignedBigInteger('lenh_id')->index();
                $t->unsignedBigInteger('lenh_cong_id')->nullable()->index();
                $t->string('cong_doan', 255);
                $t->string('nhom_tho', 255)->index();
                $t->unsignedBigInteger('nguoi_thuc_hien_id')->nullable()->index();
                $t->string('nguoi_thuc_hien_ten', 255)->nullable();
                $t->unsignedBigInteger('nguoi_nhap_id')->nullable()->index();
                $t->decimal('so_luong_giao', 18, 2)->default('0');
                $t->decimal('so_luong_dat', 18, 2)->default('0');
                $t->decimal('so_luong_loi', 18, 2)->default('0');
                $t->date('ngay_bat_dau')->nullable();
                $t->date('han_hoan_thanh')->nullable();
                $t->string('trang_thai', 255)->index()->default('CHUA_LAM');
                $t->string('phien_ban_ky_thuat', 255)->nullable();
                $t->string('anh_ban_ve', 255)->nullable();
                $t->string('tieu_chuan', 255)->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('mes_su_co', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('nhiem_vu_id')->index();
                $t->string('loai', 255)->index()->default('KHAC');
                $t->string('mo_ta', 255);
                $t->string('anh', 255)->nullable();
                $t->string('anh_huong', 255)->nullable();
                $t->unsignedBigInteger('nguoi_xu_ly_id')->nullable()->index();
                $t->string('trang_thai', 255)->index()->default('MO');
                $t->dateTime('thoi_diem')->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('mrp_dong', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('mrp_dot_id')->index();
                $t->unsignedBigInteger('vat_tu_id')->nullable()->index();
                $t->unsignedBigInteger('quy_cach_id')->nullable()->index();
                $t->string('loai', 255)->index()->default('NHU_CAU');
                $t->string('nguon_nhu_cau', 255)->nullable();
                $t->text('nhu_cau_chi_tiet')->nullable();
                $t->decimal('so_luong_can', 18, 2)->default('0');
                $t->decimal('so_luong_kha_dung', 18, 2)->default('0');
                $t->decimal('so_luong_dang_mua', 18, 2)->default('0');
                $t->decimal('so_luong_thieu', 18, 2)->default('0');
                $t->date('ngay_can')->nullable();
                $t->date('ngay_dat_de_xuat')->nullable();
                $t->unsignedBigInteger('nha_cung_cap_id')->nullable()->index();
                $t->integer('lead_time_ngay')->nullable();
                $t->string('trang_thai', 255)->index()->default('DE_XUAT');
                $t->unsignedBigInteger('yeu_cau_mua_id')->nullable()->index();
                $t->unsignedBigInteger('yeu_cau_mua_vat_tu_id')->nullable()->index();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('mrp_dot', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->dateTime('thoi_diem');
                $t->string('pham_vi', 255)->nullable();
                $t->string('trang_thai', 255)->index()->default('DA_TINH');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('nha_cung_cap', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('ten', 255);
                $t->string('dien_thoai', 255)->nullable();
                $t->string('email', 255)->nullable();
                $t->string('dia_chi', 255)->nullable();
                $t->string('ma_so_thue', 255)->nullable();
                $t->string('trang_thai', 255)->index()->default('HOAT_DONG');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('nha_cung_cap_vat_tu', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('nha_cung_cap_id')->index();
                $t->unsignedBigInteger('vat_tu_id')->nullable()->index();
                $t->unsignedBigInteger('quy_cach_id')->nullable()->index();
                $t->decimal('don_gia', 18, 2)->default('0');
                $t->integer('thoi_gian_giao_ngay')->nullable();
                $t->decimal('moq', 18, 2)->nullable();
                $t->boolean('uu_tien')->default(false);
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('nhan_vien', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('ten', 255);
                $t->string('nhom_tho', 255)->index()->default('CHINH');
                $t->string('chuc_vu', 255)->nullable();
                $t->string('dien_thoai', 255)->nullable();
                $t->string('email', 255)->nullable();
                $t->date('ngay_vao_lam')->nullable();
                $t->decimal('don_gia_gio', 18, 2)->default('0');
                $t->string('trang_thai', 255)->index()->default('HOAT_DONG');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->decimal('gio_chuan_ngay', 18, 2)->default('8');
        });

        Schema::create('nhan_vien_ky_nang', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('nhan_vien_id')->index();
                $t->string('nhom_tho', 255)->index();
                $t->string('muc_thanh_thao', 255)->default('TRUNG_BINH');
                $t->date('ngay_danh_gia')->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('nhat_ky', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tai_khoan_id')->nullable()->index();
                $t->string('ten_dang_nhap', 255)->nullable();
                $t->string('su_kien', 255)->index();
                $t->string('doi_tuong', 255)->nullable();
                $t->unsignedBigInteger('doi_tuong_id')->nullable();
                $t->text('du_lieu')->nullable();
                $t->string('ip', 255)->nullable();
                $t->dateTime('thoi_diem')->nullable()->index();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('nhat_ky_cong', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('lenh_id')->nullable()->index();
                $t->unsignedBigInteger('nhan_vien_id')->nullable()->index();
                $t->string('nhom_tho', 255)->index();
                $t->date('ngay')->index();
                $t->string('loai_cong', 255)->index()->default('TRUC_TIEP');
                $t->string('cong_doan', 255)->nullable();
                $t->decimal('gio', 18, 2)->default('0');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->index(['lenh_id', 'nhom_tho']);
        });

        Schema::create('nhom_tho', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('ten', 255);
                $t->string('mo_ta', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('noi_bo_chi_phi', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('loai_chi_phi', 255)->index()->default('NVL');
                $t->string('pham_vi', 255)->index()->default('XUONG');
                $t->string('doi_tuong', 255)->index()->default('LENH');
                $t->unsignedBigInteger('doi_tuong_id')->nullable()->index();
                $t->decimal('so_tien', 18, 2)->default('0');
                $t->string('ky', 255)->index();
                $t->string('nguon_chung_tu', 255)->nullable();
                $t->string('trang_thai', 255)->index()->default('NHAP');
                $t->date('ngay_ghi_nhan')->nullable();
                $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('noi_bo_gia', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('don_hang_id')->nullable()->index();
                $t->unsignedBigInteger('lenh_id')->nullable()->index();
                $t->string('ben_giao', 255)->index()->default('XUONG');
                $t->string('ben_nhan', 255)->index()->default('VP');
                $t->integer('phien_ban')->default('1');
                $t->string('pham_vi', 255)->nullable();
                $t->string('don_vi_tien', 255)->default('VND');
                $t->decimal('so_luong', 18, 2)->default('0');
                $t->date('ngay_ap_dung')->nullable();
                $t->decimal('gia_de_xuat', 18, 2)->default('0');
                $t->decimal('gia_duyet', 18, 2)->default('0');
                $t->string('trang_thai', 255)->index()->default('NHAP');
                $t->unsignedBigInteger('nguoi_de_xuat_id')->nullable()->index();
                $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
                $t->date('ngay_duyet')->nullable();
                $t->string('ly_do_tra_sua', 255)->nullable();
                $t->string('ly_do_tu_choi', 255)->nullable();
                $t->text('khoa_snapshot')->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('noi_bo_nghiem_thu', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('noi_bo_gia_id')->index();
                $t->unsignedBigInteger('don_hang_id')->nullable()->index();
                $t->unsignedBigInteger('lenh_id')->nullable()->index();
                $t->string('ben_giao', 255)->index()->default('XUONG');
                $t->string('ben_nhan', 255)->index()->default('VP');
                $t->decimal('so_luong', 18, 2)->default('0');
                $t->decimal('gia_ap_dung', 18, 2)->default('0');
                $t->decimal('gia_tri', 18, 2)->default('0');
                $t->date('ngay_chap_nhan')->nullable();
                $t->string('trang_thai', 255)->index()->default('DA_CHAP_NHAN');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('noi_bo_phe_duyet', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('noi_bo_gia_id')->index();
                $t->string('quyet_dinh', 255)->index()->default('DUYET');
                $t->decimal('gia_duyet', 18, 2)->default('0');
                $t->string('y_kien', 255)->nullable();
                $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
                $t->dateTime('thoi_diem')->nullable();
                $t->text('snapshot')->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('noi_bo_tham_chieu', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('don_hang_id')->nullable()->index();
                $t->decimal('gia_ban', 18, 2)->default('0');
                $t->decimal('doanh_thu_ghi_nhan', 18, 2)->default('0');
                $t->decimal('chi_phi_vp', 18, 2)->default('0');
                $t->date('ngay_ghi_nhan')->nullable();
                $t->string('ky', 255)->index();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('phan_bo_chi_phi', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('chi_phi_id')->index();
                $t->unsignedBigInteger('lenh_id')->nullable()->index();
                $t->string('khoan_chi_phi', 255)->nullable();
                $t->decimal('so_tien', 18, 2)->default('0');
                $t->decimal('ty_le', 18, 2)->default('0');
                $t->string('tieu_thuc', 255)->nullable();
                $t->string('dien_giai', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('phan_bo_nghiem_thu', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ban_giao_id')->index();
                $t->unsignedBigInteger('lenh_nhu_cau_id')->index();
                $t->decimal('so_luong', 18, 2)->default('0');
                $t->decimal('gia_ap_dung', 18, 2)->default('0');
                $t->decimal('thanh_tien', 18, 2)->default('0');
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('phan_bo_trach_nhiem', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('phat_sinh_id')->index();
                $t->string('ben_chiu', 255)->default('XUONG');
                $t->decimal('ty_le', 18, 2)->default('0');
                $t->decimal('so_tien', 18, 2)->default('0');
                $t->string('can_cu', 255)->nullable();
                $t->string('trang_thai', 255)->index()->default('DE_XUAT');
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('phan_bo_trach_nhiem_bh', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ho_so_id')->index();
                $t->string('ben_chiu', 255)->index()->default('XUONG');
                $t->decimal('ty_le', 18, 2)->default('0');
                $t->decimal('so_tien', 18, 2)->default('0');
                $t->string('can_cu', 255)->nullable();
                $t->string('trang_thai', 255)->index()->default('CHO_XAC_NHAN');
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('phat_sinh', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('loai', 255)->index()->default('LAM_LAI');
                $t->unsignedBigInteger('lenh_id')->nullable()->index();
                $t->unsignedBigInteger('khach_hang_id')->nullable()->index();
                $t->string('mo_ta', 255);
                $t->string('nguyen_nhan', 255)->nullable();
                $t->string('trang_thai', 255)->index()->default('MO');
                $t->decimal('chi_phi', 18, 2)->default('0');
                $t->date('ngay_mo')->nullable();
                $t->date('ngay_dong')->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('phien_ban', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('bien_the_id')->index();
                $t->string('ma', 255)->unique();
                $t->string('ten', 255);
                $t->string('phien_ban_so', 255)->default('V1');
                $t->string('trang_thai', 255)->index()->default('NHAP');
                $t->dateTime('ngay_duyet')->nullable();
                $t->unsignedBigInteger('nguoi_duyet_id')->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->decimal('so_luong_lo', 18, 2)->default('1');
                $t->text('tieu_chuan_chat_luong')->nullable();
                $t->string('dung_sai', 255)->nullable();
                $t->string('ban_ve', 255)->nullable();
                $t->string('ly_do_thay_doi', 255)->nullable();
                $t->boolean('khoa_snapshot')->index()->default(false);
        });

        Schema::create('quy_cach', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('ten', 255);
                $t->string('loai_vat_tu', 255)->nullable();
                $t->decimal('dai_mm', 18, 2)->nullable();
                $t->decimal('rong_mm', 18, 2)->nullable();
                $t->decimal('day_mm', 18, 2)->nullable();
                $t->string('don_vi', 255)->nullable();
                $t->string('mo_ta', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('quy_du_bao', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('ky_id')->index();
                $t->unsignedBigInteger('don_hang_id')->nullable()->index();
                $t->string('ten', 255);
                $t->date('ngay_du_kien')->nullable();
                $t->decimal('doanh_thu', 18, 2)->default('0');
                $t->decimal('chi_phi', 18, 2)->default('0');
                $t->string('kha_nang', 255)->index()->default('TRUNG_BINH');
                $t->string('trang_thai', 255)->index()->default('DU_KIEN');
                $t->string('ly_do_chuyen', 255)->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('quy_ket_qua', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('ky_id')->index();
                $t->unsignedBigInteger('don_hang_id')->nullable()->index();
                $t->unsignedBigInteger('lenh_id')->nullable()->index();
                $t->string('loai', 255)->index()->default('DOANH_THU');
                $t->decimal('doanh_thu', 18, 2)->default('0');
                $t->decimal('chi_phi', 18, 2)->default('0');
                $t->decimal('tien_coc', 18, 2)->default('0');
                $t->date('ngay_ghi_nhan')->nullable();
                $t->string('nguon_chung_tu', 255)->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('quy_kich_ban', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('ky_id')->index();
                $t->string('ten', 255);
                $t->decimal('muc_tieu_pct', 18, 2)->default('13');
                $t->string('gia_dinh', 255)->nullable();
                $t->decimal('doanh_thu_du_kien', 18, 2)->default('0');
                $t->decimal('chi_phi_du_kien', 18, 2)->default('0');
                $t->decimal('loi_nhuan_du_kien', 18, 2)->default('0');
                $t->decimal('ty_suat_du_kien', 18, 2)->nullable();
                $t->decimal('thieu_hut', 18, 2)->default('0');
                $t->decimal('ty_suat_can_thiet', 18, 2)->nullable();
                $t->text('ket_qua')->nullable();
                $t->unsignedBigInteger('nguoi_tinh_id')->nullable()->index();
                $t->dateTime('thoi_diem_tinh')->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('quy_ky', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('loai_ky', 255)->index()->default('QUY');
                $t->integer('nam');
                $t->integer('quy')->default('1');
                $t->date('ngay_bat_dau');
                $t->date('ngay_ket_thuc');
                $t->string('trang_thai', 255)->index()->default('MO');
                $t->integer('phien_ban')->default('1');
                $t->unsignedBigInteger('nguoi_chot_id')->nullable()->index();
                $t->dateTime('ngay_chot')->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('quyen', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('ten', 255);
                $t->string('nhom', 255)->nullable();
                $t->string('mo_ta', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('quyet_dinh_cung_ung', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('don_hang_san_pham_id')->index();
                $t->string('phuong_an', 255)->index();
                $t->integer('diem_gia_von_make')->default('0');
                $t->integer('diem_thoi_gian_make')->default('0');
                $t->integer('diem_nang_luc_make')->default('0');
                $t->integer('diem_chat_luong_make')->default('0');
                $t->integer('diem_von_luu_dong_make')->default('0');
                $t->integer('diem_rui_ro_make')->default('0');
                $t->integer('diem_gia_von_buy')->default('0');
                $t->integer('diem_thoi_gian_buy')->default('0');
                $t->integer('diem_nang_luc_buy')->default('0');
                $t->integer('diem_chat_luong_buy')->default('0');
                $t->integer('diem_von_luu_dong_buy')->default('0');
                $t->integer('diem_rui_ro_buy')->default('0');
                $t->decimal('tong_diem_make', 18, 2)->default('0');
                $t->decimal('tong_diem_buy', 18, 2)->default('0');
                $t->unsignedBigInteger('nha_cung_cap_id')->nullable()->index();
                $t->string('ly_do', 255)->nullable();
                $t->unsignedBigInteger('nguoi_de_xuat_id')->nullable()->index();
                $t->unsignedBigInteger('nguoi_phe_duyet_id')->nullable()->index();
                $t->string('trang_thai', 255)->index()->default('DE_XUAT');
                $t->dateTime('ngay_phe_duyet')->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('san_pham', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('ten', 255);
                $t->string('nhom', 255)->nullable()->index();
                $t->string('loai', 255)->index()->default('SAN_XUAT_MOI');
                $t->string('don_vi_tinh', 255)->default('cai');
                $t->string('mo_ta', 255)->nullable();
                $t->string('anh', 255)->nullable();
                $t->string('trang_thai', 255)->index()->default('HOAT_DONG');
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('tai_khoan', function (Blueprint $t) {
                $t->id();
                $t->string('ten_dang_nhap', 255)->unique();
                $t->string('mat_khau', 255);
                $t->string('ho_ten', 255);
                $t->string('email', 255)->nullable()->unique();
                $t->string('so_dien_thoai', 255)->nullable();
                $t->string('vai_tro_chinh', 255)->index()->default('SALE');
                $t->string('trang_thai', 255)->index()->default('HOAT_DONG');
                $t->dateTime('lan_dang_nhap_cuoi')->nullable();
                $t->string('remember_token', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->boolean('phai_doi_mat_khau')->index()->default(false);
        });

        Schema::create('tai_khoan_vai_tro', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tai_khoan_id')->index();
                $t->unsignedBigInteger('vai_tro_id')->index();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->unique(['tai_khoan_id', 'vai_tro_id']);
        });

        Schema::create('thanh_toan_don_hang', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('don_hang_id')->index();
                $t->string('loai', 255)->default('THANH_TOAN');
                $t->decimal('so_tien', 18, 2)->default('0');
                $t->string('phuong_thuc', 255)->default('CHUYEN_KHOAN');
                $t->dateTime('thoi_diem')->nullable();
                $t->string('minh_chung', 255)->nullable();
                $t->unsignedBigInteger('nguoi_ghi_nhan_id')->nullable()->index();
                $t->string('trang_thai', 255)->index()->default('CHO_XAC_NHAN');
                $t->unsignedBigInteger('nguoi_xac_nhan_id')->nullable()->index();
                $t->dateTime('xac_nhan_luc')->nullable();
                $t->string('ly_do_tu_choi', 255)->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('tiep_nhan_cam_ket', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('tiep_nhan_ho_so_id')->index();
                $t->date('ngay_yeu_cau')->nullable();
                $t->date('ngay_cam_ket')->nullable();
                $t->string('trang_thai', 255)->index()->default('DU_KIEN');
                $t->string('dieu_kien_coc', 255)->nullable();
                $t->text('lich_su_thay_doi')->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('tiep_nhan_chinh_sach', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('ten', 255);
                $t->decimal('muc_tieu_min', 18, 2)->default('12');
                $t->decimal('muc_tieu_max', 18, 2)->default('15');
                $t->decimal('nguong_canh_bao', 18, 2)->default('12');
                $t->decimal('lo_toi_da', 18, 2)->default('0');
                $t->boolean('bat_buoc_phe_duyet')->default(true);
                $t->date('hieu_luc_tu')->nullable();
                $t->date('hieu_luc_den')->nullable();
                $t->string('trang_thai', 255)->index()->default('HOAT_DONG');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('tiep_nhan_ho_so', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('yeu_cau_id')->nullable()->index();
                $t->unsignedBigInteger('khach_hang_id')->nullable()->index();
                $t->string('ten', 255);
                $t->decimal('gia_ban_du_kien', 18, 2)->default('0');
                $t->decimal('chi_phi_du_kien', 18, 2)->default('0');
                $t->decimal('loi_nhuan', 18, 2)->default('0');
                $t->decimal('bien_loi_nhuan_pct', 18, 2)->default('0');
                $t->string('tac_dong_quy', 255)->nullable();
                $t->string('tai_cong_suat', 255)->nullable();
                $t->string('rui_ro', 255)->nullable();
                $t->string('ly_do_chien_luoc', 255)->nullable();
                $t->boolean('kha_thi_ky_thuat')->default(false);
                $t->boolean('kha_thi_cong_suat')->default(false);
                $t->string('nguon_luc_canh_bao', 255)->nullable();
                $t->date('ngay_can')->nullable();
                $t->unsignedBigInteger('nguoi_de_xuat_id')->nullable()->index();
                $t->date('ngay_de_xuat')->nullable();
                $t->string('trang_thai', 255)->index()->default('NHAP');
                $t->integer('phien_ban')->default('1');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('tiep_nhan_phe_duyet', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tiep_nhan_ho_so_id')->index();
                $t->integer('phien_ban')->default('1');
                $t->string('quyet_dinh', 255)->index()->default('DUYET');
                $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
                $t->dateTime('thoi_diem')->nullable();
                $t->string('ly_do', 255)->nullable();
                $t->string('dieu_kien', 255)->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('ton_thanh_pham', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('san_pham_id')->index();
                $t->unsignedBigInteger('phien_ban_id')->nullable()->index();
                $t->string('ma_vi_tri', 255)->nullable();
                $t->decimal('so_luong_ton', 18, 2)->default('0');
                $t->decimal('so_luong_giu', 18, 2)->default('0');
                $t->decimal('don_gia_von', 18, 2)->default('0');
                $t->date('ngay_nhap')->nullable();
                $t->string('trang_thai', 255)->index()->default('KHADUNG');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->index(['san_pham_id', 'phien_ban_id', 'ma_vi_tri']);
        });

        Schema::create('user_dashboard_config', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tai_khoan_id')->index();
                $t->unsignedBigInteger('dashboard_template_id')->nullable()->index();
                $t->text('bo_cuc')->nullable();
                $t->text('an_widget')->nullable();
                $t->text('bo_loc')->nullable();
                $t->integer('phien_ban')->default('1');
                $t->string('trang_thai', 255)->index()->default('HOAT_DONG');
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->unique(['tai_khoan_id', 'dashboard_template_id']);
        });

        Schema::create('vai_tro', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('ten', 255);
                $t->string('mo_ta', 255)->nullable();
                $t->string('trang_thai', 255)->default('HOAT_DONG');
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->boolean('la_he_thong')->default(false);
        });

        Schema::create('vai_tro_quyen', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('vai_tro_id')->index();
                $t->unsignedBigInteger('quyen_id')->index();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->unique(['vai_tro_id', 'quyen_id']);
        });

        Schema::create('vat_tu', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->string('ten', 255);
                $t->string('loai', 255)->index()->default('GO');
                $t->string('don_vi_tinh', 255)->default('tam');
                $t->unsignedBigInteger('quy_cach_id')->nullable()->index();
                $t->decimal('ton_toi_thieu', 18, 2)->default('0');
                $t->string('trang_thai', 255)->index()->default('HOAT_DONG');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('widget_definition', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('dashboard_template_id')->nullable()->index();
                $t->string('ma', 255)->unique();
                $t->string('ten', 255);
                $t->string('loai', 255)->index()->default('KPI');
                $t->unsignedBigInteger('kpi_definition_id')->nullable()->index();
                $t->string('nguon', 255)->nullable();
                $t->string('kich_thuoc', 255)->default('NHO');
                $t->integer('thu_tu')->default('0');
                $t->boolean('bat_buoc')->index()->default(false);
                $t->boolean('nhay_cam')->index()->default(false);
                $t->string('bo_loc', 255)->nullable();
                $t->string('bang_drilldown', 255)->nullable();
                $t->string('quyen_drilldown', 255)->nullable();
                $t->string('vai_tro_drilldown', 255)->nullable();
                $t->string('trang_thai', 255)->index()->default('HOAT_DONG');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('yeu_cau', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('khach_hang_id')->nullable()->index();
                $t->unsignedBigInteger('nguoi_phu_trach_id')->nullable()->index();
                $t->string('loai_viec', 255)->index()->default('SAN_XUAT_MOI');
                $t->date('ngay_yeu_cau')->nullable();
                $t->date('han_phan_hoi')->nullable();
                $t->date('ngay_can')->nullable();
                $t->string('trang_thai', 255)->index()->default('NHAP');
                $t->string('uu_tien', 255)->default('BINH_THUONG');
                $t->string('ly_do', 255)->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->string('kenh_tiep_nhan', 255)->nullable();
                $t->decimal('xac_suat_pct', 18, 2)->default('0');
                $t->decimal('gia_tri_du_kien', 18, 2)->default('0');
                $t->date('ngay_chot_du_kien')->nullable();
                $t->string('ly_do_mat', 255)->nullable();
                $t->string('muc_do_phuc_tap', 255)->default('TIEU_CHUAN');
        });

        Schema::create('yeu_cau_dong', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('yeu_cau_id')->index();
                $t->unsignedBigInteger('san_pham_id')->nullable()->index();
                $t->unsignedBigInteger('bien_the_id')->nullable()->index();
                $t->unsignedBigInteger('phien_ban_id')->nullable()->index();
                $t->decimal('so_luong', 18, 2)->default('0');
                $t->string('mau_sac', 255)->nullable();
                $t->string('kich_thuoc', 255)->nullable();
                $t->decimal('don_gia_du_kien', 18, 2)->default('0');
                $t->string('trang_thai', 255)->index()->default('CHO');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('yeu_cau_mua', function (Blueprint $t) {
                $t->id();
                $t->string('ma', 255)->unique();
                $t->unsignedBigInteger('nguoi_yeu_cau_id')->nullable()->index();
                $t->date('ngay_yeu_cau')->nullable();
                $t->date('ngay_can')->nullable();
                $t->string('trang_thai', 255)->index()->default('NHAP');
                $t->string('ly_do', 255)->nullable();
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->string('nguon', 255)->index()->default('THU_CONG');
                $t->string('muc_do_uu_tien', 255)->default('BINH_THUONG');
                $t->dateTime('ngay_duyet')->nullable();
                $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index();
                $t->unsignedBigInteger('mrp_dot_id')->nullable()->index();
                $t->string('ly_do_tu_choi', 255)->nullable();
        });

        Schema::create('yeu_cau_mua_vat_tu', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('yeu_cau_mua_id')->index();
                $t->unsignedBigInteger('vat_tu_id')->nullable()->index();
                $t->unsignedBigInteger('quy_cach_id')->nullable()->index();
                $t->decimal('so_luong_can', 18, 2)->default('0');
                $t->decimal('so_luong_da_dat', 18, 2)->default('0');
                $t->date('ngay_can')->nullable();
                $t->string('trang_thai', 255)->index()->default('CHO_DUYET');
                $t->string('ghi_chu', 255)->nullable();
                $t->boolean('deleted')->index()->default(false);
                $t->dateTime('created_date')->nullable();
                $t->unsignedBigInteger('created_user')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unsignedBigInteger('updated_user')->nullable();
                $t->unsignedBigInteger('nha_cung_cap_id')->nullable()->index();
                $t->decimal('don_gia_du_kien', 18, 2)->default('0');
                $t->date('ngay_dat_de_xuat')->nullable();
                $t->unsignedBigInteger('mrp_dong_id')->nullable()->index();
        });

        // --- Bảng mới đợt chuẩn hoá xưởng + AI + giá vốn NCC ---
        Schema::create('ai_phan_hoi', function (Blueprint $t) {
            $t->id();
            $t->string('ma', 40)->nullable()->unique();
            $t->unsignedBigInteger('tai_khoan_id')->nullable()->index();
            $t->string('kenh', 30)->default('CHAT')->index();
            $t->text('cau_hoi')->nullable();
            $t->text('tra_loi')->nullable();
            $t->text('nguon_du_lieu')->nullable();
            $t->string('trang_thai', 30)->default('HOAN_THANH')->index();
            $t->integer('thoi_gian_ms')->nullable();
            $t->string('ghi_chu', 255)->nullable();
            $t->boolean('deleted')->default(false)->index();
            $t->dateTime('created_date')->nullable();
            $t->unsignedBigInteger('created_user')->nullable();
            $t->dateTime('updated_date')->nullable();
            $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('ai_de_xuat', function (Blueprint $t) {
            $t->id();
            $t->string('ma', 40)->nullable()->unique();
            $t->unsignedBigInteger('phan_hoi_id')->nullable()->index();
            $t->string('loai', 30)->default('BOM')->index();
            $t->string('tieu_de', 255)->nullable();
            $t->text('noi_dung')->nullable();
            $t->text('du_lieu')->nullable();
            $t->string('trang_thai', 30)->default('CHO_DUYET')->index();
            $t->unsignedBigInteger('nguoi_duyet_id')->nullable();
            $t->dateTime('ngay_duyet')->nullable();
            $t->text('ly_do')->nullable();
            $t->boolean('deleted')->default(false)->index();
            $t->dateTime('created_date')->nullable();
            $t->unsignedBigInteger('created_user')->nullable();
            $t->dateTime('updated_date')->nullable();
            $t->unsignedBigInteger('updated_user')->nullable();
        });

        Schema::create('gia_von_ncc', function (Blueprint $t) {
            $t->id();
            $t->string('ma_ncc', 50)->nullable()->index();
            $t->string('ten_ncc', 255)->nullable();
            $t->unsignedBigInteger('nha_cung_cap_id')->nullable()->index();
            $t->string('ma_hang', 80)->nullable()->index();
            $t->string('ten_hang', 255)->nullable();
            $t->string('quy_cach', 255)->nullable();
            $t->string('chat_lieu', 255)->nullable();
            $t->decimal('gia_von', 18, 2)->default(0);
            $t->string('don_vi', 30)->nullable();
            $t->decimal('ton_kho', 18, 2)->nullable();
            $t->string('nguon_file', 255)->nullable()->index();
            $t->date('ngay_cap_nhat_gia')->nullable();
            $t->string('trang_thai', 30)->default('HOAT_DONG')->index();
            $t->text('ghi_chu')->nullable();
            $t->boolean('deleted')->default(false)->index();
            $t->dateTime('created_date')->nullable();
            $t->unsignedBigInteger('created_user')->nullable();
            $t->dateTime('updated_date')->nullable();
            $t->unsignedBigInteger('updated_user')->nullable();
            $t->unique(['ma_ncc', 'ma_hang', 'nguon_file']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gia_von_ncc');
        Schema::dropIfExists('ai_de_xuat');
        Schema::dropIfExists('ai_phan_hoi');
        Schema::dropIfExists('yeu_cau_mua_vat_tu');
        Schema::dropIfExists('yeu_cau_mua');
        Schema::dropIfExists('yeu_cau_dong');
        Schema::dropIfExists('yeu_cau');
        Schema::dropIfExists('widget_definition');
        Schema::dropIfExists('vat_tu');
        Schema::dropIfExists('vai_tro_quyen');
        Schema::dropIfExists('vai_tro');
        Schema::dropIfExists('user_dashboard_config');
        Schema::dropIfExists('ton_thanh_pham');
        Schema::dropIfExists('tiep_nhan_phe_duyet');
        Schema::dropIfExists('tiep_nhan_ho_so');
        Schema::dropIfExists('tiep_nhan_chinh_sach');
        Schema::dropIfExists('tiep_nhan_cam_ket');
        Schema::dropIfExists('thanh_toan_don_hang');
        Schema::dropIfExists('tai_khoan_vai_tro');
        Schema::dropIfExists('tai_khoan');
        Schema::dropIfExists('san_pham');
        Schema::dropIfExists('quyet_dinh_cung_ung');
        Schema::dropIfExists('quyen');
        Schema::dropIfExists('quy_ky');
        Schema::dropIfExists('quy_kich_ban');
        Schema::dropIfExists('quy_ket_qua');
        Schema::dropIfExists('quy_du_bao');
        Schema::dropIfExists('quy_cach');
        Schema::dropIfExists('phien_ban');
        Schema::dropIfExists('phat_sinh');
        Schema::dropIfExists('phan_bo_trach_nhiem_bh');
        Schema::dropIfExists('phan_bo_trach_nhiem');
        Schema::dropIfExists('phan_bo_nghiem_thu');
        Schema::dropIfExists('phan_bo_chi_phi');
        Schema::dropIfExists('noi_bo_tham_chieu');
        Schema::dropIfExists('noi_bo_phe_duyet');
        Schema::dropIfExists('noi_bo_nghiem_thu');
        Schema::dropIfExists('noi_bo_gia');
        Schema::dropIfExists('noi_bo_chi_phi');
        Schema::dropIfExists('nhom_tho');
        Schema::dropIfExists('nhat_ky_cong');
        Schema::dropIfExists('nhat_ky');
        Schema::dropIfExists('nhan_vien_ky_nang');
        Schema::dropIfExists('nhan_vien');
        Schema::dropIfExists('nha_cung_cap_vat_tu');
        Schema::dropIfExists('nha_cung_cap');
        Schema::dropIfExists('mrp_dot');
        Schema::dropIfExists('mrp_dong');
        Schema::dropIfExists('mes_su_co');
        Schema::dropIfExists('mes_nhiem_vu');
        Schema::dropIfExists('mes_nhat_ky');
        Schema::dropIfExists('loi_chat_luong');
        Schema::dropIfExists('lo_vat_tu');
        Schema::dropIfExists('lich_su_gia');
        Schema::dropIfExists('lich_san_xuat');
        Schema::dropIfExists('lich_lam');
        Schema::dropIfExists('lenh_nvl');
        Schema::dropIfExists('lenh_nhu_cau');
        Schema::dropIfExists('lenh_lam_lai');
        Schema::dropIfExists('lenh_cong');
        Schema::dropIfExists('lenh');
        Schema::dropIfExists('ky_ke_toan');
        Schema::dropIfExists('kpi_snapshot');
        Schema::dropIfExists('kpi_definition');
        Schema::dropIfExists('kpi');
        Schema::dropIfExists('kiem_tra');
        Schema::dropIfExists('kiem_ke_dong');
        Schema::dropIfExists('kiem_ke');
        Schema::dropIfExists('khach_hang');
        Schema::dropIfExists('improvement_action');
        Schema::dropIfExists('ho_so_phat_sinh');
        Schema::dropIfExists('giu_vat_tu');
        Schema::dropIfExists('giu_hang');
        Schema::dropIfExists('giao_hang_dong');
        Schema::dropIfExists('giao_hang_don_hang');
        Schema::dropIfExists('giao_dich_kho');
        Schema::dropIfExists('evaluation_note');
        Schema::dropIfExists('drilldown_reference');
        Schema::dropIfExists('don_mua_dong');
        Schema::dropIfExists('don_mua');
        Schema::dropIfExists('don_hang_san_pham');
        Schema::dropIfExists('don_hang_cong');
        Schema::dropIfExists('don_hang');
        Schema::dropIfExists('dinh_muc_nvl');
        Schema::dropIfExists('dinh_muc_cong');
        Schema::dropIfExists('dat_lai_mat_khau');
        Schema::dropIfExists('dashboard_template');
        Schema::dropIfExists('danh_gia_nguyen_nhan');
        Schema::dropIfExists('co_cau_kich_ban');
        Schema::dropIfExists('co_cau_du_toan');
        Schema::dropIfExists('co_cau_danh_muc');
        Schema::dropIfExists('chi_phi');
        Schema::dropIfExists('cham_cong');
        Schema::dropIfExists('cau_tao');
        Schema::dropIfExists('cau_hinh');
        Schema::dropIfExists('bien_the');
        Schema::dropIfExists('bien_loi_nhuan_chinh_sach');
        Schema::dropIfExists('bao_gia_phe_duyet');
        Schema::dropIfExists('bao_gia_dong');
        Schema::dropIfExists('bao_gia_de_xuat');
        Schema::dropIfExists('bao_gia');
        Schema::dropIfExists('ban_giao_sales_supply');
        Schema::dropIfExists('ban_giao');
        Schema::dropIfExists('aps_uu_tien');
        Schema::dropIfExists('aps_routing');
        Schema::dropIfExists('aps_lich_dong');
        Schema::dropIfExists('aps_lich');
        Schema::dropIfExists('aps_cam_ket');
        Schema::dropIfExists('api_token');
        Schema::dropIfExists('alert');
    }
};
