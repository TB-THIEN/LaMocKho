<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
        |--------------------------------------------------------------------------
        | PDM: phiên bản kỹ thuật, cấu tạo, BOM và routing
        |--------------------------------------------------------------------------
        */
        Schema::table('bien_the', function (Blueprint $t) {
            $t->string('vat_lieu', 120)->nullable()->after('mau_sac');
        });

        Schema::table('phien_ban', function (Blueprint $t) {
            $t->decimal('so_luong_lo', 14, 3)->default(1)->after('phien_ban_so');
            $t->text('tieu_chuan_chat_luong')->nullable()->after('nguoi_duyet_id');
            $t->string('dung_sai', 255)->nullable()->after('tieu_chuan_chat_luong');
            $t->string('ban_ve', 255)->nullable()->after('dung_sai');
            $t->string('ly_do_thay_doi', 500)->nullable()->after('ban_ve');
            $t->boolean('khoa_snapshot')->default(false)->index()->after('ly_do_thay_doi');
        });

        Schema::table('cau_tao', function (Blueprint $t) {
            $t->unsignedInteger('so_thu_tu')->default(0)->after('phien_ban_id');
            $t->string('dung_sai', 100)->nullable()->after('kich_thuoc');
        });

        Schema::table('dinh_muc_nvl', function (Blueprint $t) {
            $t->string('don_vi_tinh', 30)->nullable()->after('quy_cach_id');
        });

        Schema::table('dinh_muc_cong', function (Blueprint $t) {
            $t->unsignedInteger('so_thu_tu')->default(0)->after('phien_ban_id');
            $t->unsignedInteger('thoi_gian_cho_phut')->default(0)->after('gio_moi_lo');
        });

        /*
        |--------------------------------------------------------------------------
        | Kho: quy cách trên lô, dấu vết tồn và chốt kiểm kê
        |--------------------------------------------------------------------------
        */
        Schema::table('lo_vat_tu', function (Blueprint $t) {
            $t->decimal('dai_mm', 12, 2)->nullable()->after('quy_cach_id');
            $t->decimal('rong_mm', 12, 2)->nullable()->after('dai_mm');
            $t->decimal('day_mm', 12, 2)->nullable()->after('rong_mm');
            $t->decimal('the_tich_m3', 14, 4)->default(0)->after('so_tam');
        });

        Schema::table('giao_dich_kho', function (Blueprint $t) {
            $t->unsignedBigInteger('don_mua_dong_id')->nullable()->index()->after('don_mua_id');
            $t->decimal('so_luong_truoc', 14, 3)->default(0)->after('so_luong');
            $t->decimal('so_luong_sau', 14, 3)->default(0)->after('so_luong_truoc');
        });

        Schema::table('kiem_ke', function (Blueprint $t) {
            $t->dateTime('ngay_chot')->nullable()->after('nguoi_kiem_id');
            $t->unsignedBigInteger('nguoi_chot_id')->nullable()->index()->after('ngay_chot');
        });

        /*
        |--------------------------------------------------------------------------
        | Mua hàng: nguồn MRP, duyệt yêu cầu/đơn mua và nhận hàng
        |--------------------------------------------------------------------------
        */
        Schema::table('yeu_cau_mua', function (Blueprint $t) {
            $t->string('nguon', 40)->default('THU_CONG')->index()->after('ma');
            $t->string('muc_do_uu_tien', 30)->default('BINH_THUONG')->after('ngay_can');
            $t->dateTime('ngay_duyet')->nullable()->after('trang_thai');
            $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index()->after('ngay_duyet');
            $t->unsignedBigInteger('mrp_dot_id')->nullable()->index()->after('nguoi_duyet_id');
            $t->string('ly_do_tu_choi', 500)->nullable()->after('ghi_chu');
        });

        Schema::table('yeu_cau_mua_vat_tu', function (Blueprint $t) {
            $t->unsignedBigInteger('nha_cung_cap_id')->nullable()->index()->after('quy_cach_id');
            $t->decimal('don_gia_du_kien', 18, 2)->default(0)->after('so_luong_da_dat');
            $t->date('ngay_dat_de_xuat')->nullable()->after('ngay_can');
            $t->unsignedBigInteger('mrp_dong_id')->nullable()->index()->after('trang_thai');
        });

        Schema::table('don_mua', function (Blueprint $t) {
            $t->dateTime('ngay_duyet')->nullable()->after('trang_thai');
            $t->unsignedBigInteger('nguoi_duyet_id')->nullable()->index()->after('ngay_duyet');
            $t->string('ly_do_tu_choi', 500)->nullable()->after('ghi_chu');
        });

        Schema::table('don_mua_dong', function (Blueprint $t) {
            $t->unsignedBigInteger('yeu_cau_mua_vat_tu_id')->nullable()->index()->after('don_mua_id');
            $t->date('ngay_giao_thuc_te')->nullable()->after('ngay_giao_du_kien');
        });

        /*
        |--------------------------------------------------------------------------
        | MRP: lần chạy và dòng đề xuất mua
        |--------------------------------------------------------------------------
        */
        Schema::create('mrp_dot', function (Blueprint $t) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->dateTime('thoi_diem');
            $t->string('pham_vi', 120)->nullable();
            $t->string('trang_thai', 30)->default('DA_TINH')->index();
            $t->string('ghi_chu', 500)->nullable();
            $t->boolean('deleted')->default(false)->index();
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
            $t->string('loai', 30)->default('NHU_CAU')->index();
            $t->string('nguon_nhu_cau', 40)->nullable();
            $t->json('nhu_cau_chi_tiet')->nullable();
            $t->decimal('so_luong_can', 14, 3)->default(0);
            $t->decimal('so_luong_kha_dung', 14, 3)->default(0);
            $t->decimal('so_luong_dang_mua', 14, 3)->default(0);
            $t->decimal('so_luong_thieu', 14, 3)->default(0);
            $t->date('ngay_can')->nullable();
            $t->date('ngay_dat_de_xuat')->nullable();
            $t->unsignedBigInteger('nha_cung_cap_id')->nullable()->index();
            $t->integer('lead_time_ngay')->nullable();
            $t->string('trang_thai', 30)->default('DE_XUAT')->index();
            $t->unsignedBigInteger('yeu_cau_mua_id')->nullable()->index();
            $t->unsignedBigInteger('yeu_cau_mua_vat_tu_id')->nullable()->index();
            $t->string('ghi_chu', 500)->nullable();
            $t->boolean('deleted')->default(false)->index();
            $t->dateTime('created_date')->nullable();
            $t->unsignedBigInteger('created_user')->nullable();
            $t->dateTime('updated_date')->nullable();
            $t->unsignedBigInteger('updated_user')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mrp_dong');
        Schema::dropIfExists('mrp_dot');

        Schema::table('don_mua_dong', function (Blueprint $t) {
            $t->dropColumn(['yeu_cau_mua_vat_tu_id', 'ngay_giao_thuc_te']);
        });
        Schema::table('don_mua', function (Blueprint $t) {
            $t->dropColumn(['ngay_duyet', 'nguoi_duyet_id', 'ly_do_tu_choi']);
        });
        Schema::table('yeu_cau_mua_vat_tu', function (Blueprint $t) {
            $t->dropColumn(['nha_cung_cap_id', 'don_gia_du_kien', 'ngay_dat_de_xuat', 'mrp_dong_id']);
        });
        Schema::table('yeu_cau_mua', function (Blueprint $t) {
            $t->dropColumn(['nguon', 'muc_do_uu_tien', 'ngay_duyet', 'nguoi_duyet_id', 'mrp_dot_id', 'ly_do_tu_choi']);
        });
        Schema::table('kiem_ke', function (Blueprint $t) {
            $t->dropColumn(['ngay_chot', 'nguoi_chot_id']);
        });
        Schema::table('giao_dich_kho', function (Blueprint $t) {
            $t->dropColumn(['don_mua_dong_id', 'so_luong_truoc', 'so_luong_sau']);
        });
        Schema::table('lo_vat_tu', function (Blueprint $t) {
            $t->dropColumn(['dai_mm', 'rong_mm', 'day_mm', 'the_tich_m3']);
        });
        Schema::table('dinh_muc_cong', function (Blueprint $t) {
            $t->dropColumn(['so_thu_tu', 'thoi_gian_cho_phut']);
        });
        Schema::table('dinh_muc_nvl', function (Blueprint $t) {
            $t->dropColumn('don_vi_tinh');
        });
        Schema::table('cau_tao', function (Blueprint $t) {
            $t->dropColumn(['so_thu_tu', 'dung_sai']);
        });
        Schema::table('phien_ban', function (Blueprint $t) {
            $t->dropColumn(['so_luong_lo', 'tieu_chuan_chat_luong', 'dung_sai', 'ban_ve', 'ly_do_thay_doi', 'khoa_snapshot']);
        });
        Schema::table('bien_the', function (Blueprint $t) {
            $t->dropColumn('vat_lieu');
        });
    }
};
