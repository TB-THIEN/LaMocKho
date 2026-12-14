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
        | Module 12 — Đánh giá hiệu quả & KPI (Nhóm 18).
        | Không có trường xếp hạng, tiền thưởng hoặc quỹ thưởng.
        */
        Schema::create('kpi_definition', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('ten', 180);
            $t->string('cong_thuc', 80)->index();
            $t->string('pham_vi', 40)->index();
            $t->string('don_vi', 30)->nullable();
            $t->string('nguon_du_lieu', 60)->index();
            $t->string('quy_tac_mau_so', 255)->nullable();
            $t->string('huong', 30)->default('CAO_TOT')->index();
            $t->decimal('nguong_canh_bao', 18, 2)->nullable();
            $t->boolean('bat_buoc')->default(false)->index();
            $t->string('nhom_chi_so', 60)->nullable()->index();
            $t->boolean('nhay_cam')->default(false)->index();
            $t->string('trang_thai', 30)->default('HOAT_DONG')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('kpi_snapshot', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('kpi_definition_id')->index();
            $t->string('ky', 20)->index();
            $t->string('doi_tuong', 40)->index();
            $t->unsignedBigInteger('doi_tuong_id')->nullable()->index();
            $t->string('doi_tuong_ten', 180)->nullable();
            $t->decimal('gia_tri', 18, 4)->nullable();
            $t->decimal('mau_so', 18, 4)->nullable();
            $t->string('trang_thai_du_lieu', 30)->default('THUC_TE')->index();
            $t->string('nguon', 60)->nullable();
            $t->date('ngay_du_lieu')->nullable()->index();
            $t->unsignedInteger('phien_ban')->default(1);
            $t->boolean('khoa')->default(false)->index();
            $t->unsignedBigInteger('nguoi_tinh_id')->nullable()->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
            $t->index(['kpi_definition_id', 'ky', 'doi_tuong', 'doi_tuong_ten'], 'kpi_snapshot_period_scope_index');
        });

        Schema::create('improvement_action', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->unsignedBigInteger('kpi_snapshot_id')->nullable()->index();
            $t->unsignedBigInteger('kpi_definition_id')->nullable()->index();
            $t->string('van_de', 500);
            $t->string('nguyen_nhan', 500)->nullable();
            $t->string('phuong_an', 500);
            $t->unsignedBigInteger('nguoi_phu_trach_id')->nullable()->index();
            $t->date('han_xu_ly')->nullable()->index();
            $t->string('trang_thai', 30)->default('DE_XUAT')->index();
            $t->string('ket_qua_truoc', 255)->nullable();
            $t->string('ket_qua_sau', 255)->nullable();
            $t->date('ngay_hoan_thanh')->nullable();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('evaluation_note', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('kpi_snapshot_id')->nullable()->index();
            $t->unsignedBigInteger('kpi_definition_id')->nullable()->index();
            $t->string('doi_tuong', 40)->nullable()->index();
            $t->unsignedBigInteger('doi_tuong_id')->nullable()->index();
            $t->string('nhan_xet', 800);
            $t->string('can_cu', 500)->nullable();
            $t->dateTime('thoi_diem')->nullable();
            $t->unsignedBigInteger('nguoi_danh_gia_id')->nullable()->index();
            $t->string('quyen_xem', 30)->default('NOI_BO')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        /*
        | Module 13 — Báo cáo & hỗ trợ quyết định (Nhóm 19).
        */
        Schema::create('dashboard_template', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('ten', 180);
            $t->string('vai_tro', 30)->default('ALL')->index();
            $t->string('mo_ta', 500)->nullable();
            $t->boolean('la_mac_dinh')->default(false)->index();
            $t->string('trang_thai', 30)->default('HOAT_DONG')->index();
            $audit($t);
        });

        Schema::create('widget_definition', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('dashboard_template_id')->nullable()->index();
            $t->string('ma', 60)->unique();
            $t->string('ten', 180);
            $t->string('loai', 30)->default('KPI')->index();
            $t->unsignedBigInteger('kpi_definition_id')->nullable()->index();
            $t->string('nguon', 60)->nullable();
            $t->string('kich_thuoc', 20)->default('NHO');
            $t->unsignedInteger('thu_tu')->default(0);
            $t->boolean('bat_buoc')->default(false)->index();
            $t->boolean('nhay_cam')->default(false)->index();
            $t->string('bo_loc', 255)->nullable();
            $t->string('bang_drilldown', 60)->nullable();
            $t->string('quyen_drilldown', 60)->nullable();
            $t->string('vai_tro_drilldown', 120)->nullable();
            $t->string('trang_thai', 30)->default('HOAT_DONG')->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('user_dashboard_config', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('tai_khoan_id')->index();
            $t->unsignedBigInteger('dashboard_template_id')->nullable()->index();
            $t->json('bo_cuc')->nullable();
            $t->json('an_widget')->nullable();
            $t->json('bo_loc')->nullable();
            $t->unsignedInteger('phien_ban')->default(1);
            $t->string('trang_thai', 30)->default('HOAT_DONG')->index();
            $audit($t);
            $t->unique(['tai_khoan_id', 'dashboard_template_id'], 'user_dashboard_config_user_template_unique');
        });

        Schema::create('alert', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->unsignedBigInteger('kpi_definition_id')->nullable()->index();
            $t->string('tieu_de', 180);
            $t->string('thong_diep', 500)->nullable();
            $t->decimal('nguong', 18, 2)->nullable();
            $t->decimal('gia_tri', 18, 4)->nullable();
            $t->string('ky', 20)->nullable()->index();
            $t->string('huong', 30)->default('CAO_XAU');
            $t->string('doi_tuong', 40)->nullable()->index();
            $t->unsignedBigInteger('doi_tuong_id')->nullable()->index();
            $t->string('muc_do', 30)->default('TRUNG_BINH')->index();
            $t->string('trang_thai', 30)->default('MO')->index();
            $t->string('du_lieu_nguon', 255)->nullable();
            $t->dateTime('ngay_tao')->nullable();
            $t->unsignedBigInteger('nguoi_xu_ly_id')->nullable()->index();
            $t->string('ghi_chu', 500)->nullable();
            $audit($t);
        });

        Schema::create('drilldown_reference', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('widget_definition_id')->nullable()->index();
            $t->unsignedBigInteger('kpi_snapshot_id')->nullable()->index();
            $t->string('nhan', 180);
            $t->string('bang_nguon', 60)->index();
            $t->unsignedBigInteger('nguon_id')->nullable()->index();
            $t->string('pham_vi', 40)->nullable();
            $t->string('quyen_module', 60)->nullable();
            $t->string('vai_tro', 120)->nullable();
            $t->string('duong_dan', 255)->nullable();
            $t->string('trang_thai', 30)->default('HOAT_DONG')->index();
            $audit($t);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drilldown_reference');
        Schema::dropIfExists('alert');
        Schema::dropIfExists('user_dashboard_config');
        Schema::dropIfExists('widget_definition');
        Schema::dropIfExists('dashboard_template');
        Schema::dropIfExists('evaluation_note');
        Schema::dropIfExists('improvement_action');
        Schema::dropIfExists('kpi_snapshot');
        Schema::dropIfExists('kpi_definition');
    }
};
