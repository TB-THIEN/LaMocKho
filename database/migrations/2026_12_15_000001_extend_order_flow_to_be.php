<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
        | Cơ hội bán hàng: giữ nguyên bảng yêu cầu hiện có, bổ sung dữ liệu pipeline.
        */
        Schema::table('yeu_cau', function (Blueprint $t) {
            if (! Schema::hasColumn('yeu_cau', 'kenh_tiep_nhan')) {
                $t->string('kenh_tiep_nhan', 40)->nullable()->after('loai_viec');
            }
            if (! Schema::hasColumn('yeu_cau', 'xac_suat_pct')) {
                $t->decimal('xac_suat_pct', 5, 2)->default(0)->after('uu_tien');
            }
            if (! Schema::hasColumn('yeu_cau', 'gia_tri_du_kien')) {
                $t->decimal('gia_tri_du_kien', 18, 2)->default(0)->after('xac_suat_pct');
            }
            if (! Schema::hasColumn('yeu_cau', 'ngay_chot_du_kien')) {
                $t->date('ngay_chot_du_kien')->nullable()->after('gia_tri_du_kien');
            }
            if (! Schema::hasColumn('yeu_cau', 'ly_do_mat')) {
                $t->string('ly_do_mat', 255)->nullable()->after('ngay_chot_du_kien');
            }
            if (! Schema::hasColumn('yeu_cau', 'muc_do_phuc_tap')) {
                $t->string('muc_do_phuc_tap', 20)->default('TIEU_CHUAN')->after('ly_do_mat');
            }
        });

        /*
        | Đơn hàng: giai đoạn 9 bước, 3 trạng thái hoàn thành và kịch bản vận hành.
        */
        Schema::table('don_hang', function (Blueprint $t) {
            if (! Schema::hasColumn('don_hang', 'giai_doan')) {
                $t->unsignedTinyInteger('giai_doan')->default(3)->index()->after('trang_thai');
            }
            if (! Schema::hasColumn('don_hang', 'muc_do_phuc_tap')) {
                $t->string('muc_do_phuc_tap', 20)->default('TIEU_CHUAN')->index()->after('giai_doan');
            }
            if (! Schema::hasColumn('don_hang', 'ty_le_coc_pct')) {
                $t->decimal('ty_le_coc_pct', 5, 2)->default(0)->after('tien_coc');
            }
            if (! Schema::hasColumn('don_hang', 'ngay_xac_nhan')) {
                $t->date('ngay_xac_nhan')->nullable()->after('ngay_dat');
            }
            if (! Schema::hasColumn('don_hang', 'trang_thai_giao')) {
                $t->string('trang_thai_giao', 30)->default('CHUA_GIAO')->index()->after('trang_thai');
            }
            if (! Schema::hasColumn('don_hang', 'trang_thai_thanh_toan')) {
                $t->string('trang_thai_thanh_toan', 30)->default('CHUA_THANH_TOAN')->index()->after('trang_thai_giao');
            }
            if (! Schema::hasColumn('don_hang', 'trang_thai_nghiem_thu')) {
                $t->string('trang_thai_nghiem_thu', 30)->default('CHUA_NGHIEM_THU')->index()->after('trang_thai_thanh_toan');
            }
            if (! Schema::hasColumn('don_hang', 'ngay_dong_don')) {
                $t->date('ngay_dong_don')->nullable()->after('ngay_hen_giao');
            }
            if (! Schema::hasColumn('don_hang', 'cong_no_den_ngay')) {
                $t->date('cong_no_den_ngay')->nullable()->after('ngay_dong_don');
            }
            if (! Schema::hasColumn('don_hang', 'ly_do_huy')) {
                $t->string('ly_do_huy', 255)->nullable()->after('ghi_chu');
            }
            if (! Schema::hasColumn('don_hang', 'phien_ban_quy_trinh')) {
                $t->string('phien_ban_quy_trinh', 20)->default('V3.3')->after('ly_do_huy');
            }
        });

        /*
        | Dòng đơn hàng: quản trị Make/Buy/Hybrid, chi phí và tiến độ từng dòng.
        */
        Schema::table('don_hang_san_pham', function (Blueprint $t) {
            if (! Schema::hasColumn('don_hang_san_pham', 'phuong_an_cung_ung')) {
                $t->string('phuong_an_cung_ung', 20)->nullable()->index()->after('thanh_tien');
            }
            if (! Schema::hasColumn('don_hang_san_pham', 'nha_cung_cap_id')) {
                $t->unsignedBigInteger('nha_cung_cap_id')->nullable()->index()->after('phuong_an_cung_ung');
            }
            if (! Schema::hasColumn('don_hang_san_pham', 'chi_phi_ke_hoach')) {
                $t->decimal('chi_phi_ke_hoach', 18, 2)->default(0)->after('nha_cung_cap_id');
            }
            if (! Schema::hasColumn('don_hang_san_pham', 'chi_phi_thuc_te')) {
                $t->decimal('chi_phi_thuc_te', 18, 2)->default(0)->after('chi_phi_ke_hoach');
            }
            if (! Schema::hasColumn('don_hang_san_pham', 'ngay_cam_ket')) {
                $t->date('ngay_cam_ket')->nullable()->after('chi_phi_thuc_te');
            }
            if (! Schema::hasColumn('don_hang_san_pham', 'ngay_hoan_thanh')) {
                $t->date('ngay_hoan_thanh')->nullable()->after('ngay_cam_ket');
            }
            if (! Schema::hasColumn('don_hang_san_pham', 'trang_thai_cung_ung')) {
                $t->string('trang_thai_cung_ung', 30)->default('CHO_CUNG_UNG')->index()->after('trang_thai');
            }
            if (! Schema::hasColumn('don_hang_san_pham', 'so_luong_da_giao')) {
                $t->decimal('so_luong_da_giao', 14, 3)->default(0)->after('so_luong');
            }
        });

        /*
        | Tồn kho thành phẩm và giữ hàng theo dòng đơn.
        */
        if (! Schema::hasTable('ton_thanh_pham')) {
            Schema::create('ton_thanh_pham', function (Blueprint $t) use ($audit) {
                $t->id();
                $t->unsignedBigInteger('san_pham_id')->index();
                $t->unsignedBigInteger('phien_ban_id')->nullable()->index();
                $t->string('ma_vi_tri', 80)->nullable();
                $t->decimal('so_luong_ton', 14, 3)->default(0);
                $t->decimal('so_luong_giu', 14, 3)->default(0);
                $t->decimal('don_gia_von', 18, 2)->default(0);
                $t->date('ngay_nhap')->nullable();
                $t->string('trang_thai', 20)->default('KHADUNG')->index();
                $t->string('ghi_chu', 500)->nullable();
                $audit($t);
                $t->index(['san_pham_id', 'phien_ban_id', 'ma_vi_tri'], 'ton_thanh_pham_sp_version_vi_tri_index');
            });
        }

        if (! Schema::hasTable('giu_hang')) {
            Schema::create('giu_hang', function (Blueprint $t) use ($audit) {
                $t->id();
                $t->string('ma', 60)->unique();
                $t->unsignedBigInteger('don_hang_id')->index();
                $t->unsignedBigInteger('don_hang_san_pham_id')->index();
                $t->unsignedBigInteger('ton_thanh_pham_id')->index();
                $t->unsignedBigInteger('san_pham_id')->index();
                $t->unsignedBigInteger('phien_ban_id')->nullable()->index();
                $t->decimal('so_luong_giu', 14, 3)->default(0);
                $t->decimal('so_luong_da_xuat', 14, 3)->default(0);
                $t->date('ngay_giu')->nullable();
                $t->date('ngay_het_han')->nullable();
                $t->string('trang_thai', 20)->default('DANG_GIU')->index();
                $t->unsignedBigInteger('nguoi_giu_id')->nullable()->index();
                $t->string('ghi_chu', 500)->nullable();
                $audit($t);
            });
        }

        /*
        | Cổng kiểm soát CG01–CG08.
        */
        if (! Schema::hasTable('don_hang_cong')) {
            Schema::create('don_hang_cong', function (Blueprint $t) use ($audit) {
                $t->id();
                $t->unsignedBigInteger('don_hang_id')->index();
                $t->string('ma_cg', 10)->index();
                $t->string('ten', 180);
                $t->unsignedTinyInteger('giai_doan')->nullable();
                $t->boolean('bat_buoc')->default(true);
                $t->string('trang_thai', 20)->default('CHUA_DAT')->index();
                $t->text('dieu_kien')->nullable();
                $t->unsignedBigInteger('nguoi_xac_nhan_id')->nullable()->index();
                $t->dateTime('xac_nhan_luc')->nullable();
                $t->json('du_lieu')->nullable();
                $t->string('ghi_chu', 500)->nullable();
                $audit($t);
                $t->unique(['don_hang_id', 'ma_cg'], 'don_hang_cong_order_cg_unique');
            });
        }

        /*
        | Bàn giao Sales – Supply TH1–TH5.
        */
        if (! Schema::hasTable('ban_giao_sales_supply')) {
            Schema::create('ban_giao_sales_supply', function (Blueprint $t) use ($audit) {
                $t->id();
                $t->string('ma', 60)->unique();
                $t->unsignedBigInteger('don_hang_id')->index();
                $t->string('nhom_th', 10)->index();
                $t->string('tieu_de', 180);
                $t->unsignedBigInteger('nguoi_ban_giao_id')->nullable()->index();
                $t->unsignedBigInteger('nguoi_tiep_nhan_id')->nullable()->index();
                $t->dateTime('thoi_diem_ban_giao')->nullable();
                $t->dateTime('thoi_han_phan_hoi')->nullable();
                $t->string('trang_thai', 30)->default('CHO_TIEP_NHAN')->index();
                $t->json('noi_dung')->nullable();
                $t->text('phan_hoi')->nullable();
                $t->dateTime('thoi_diem_tiep_nhan')->nullable();
                $t->string('ghi_chu', 500)->nullable();
                $audit($t);
            });
        }

        /*
        | Quyết định Make/Buy/Hybrid theo 6 tiêu chí.
        */
        if (! Schema::hasTable('quyet_dinh_cung_ung')) {
            Schema::create('quyet_dinh_cung_ung', function (Blueprint $t) use ($audit) {
                $t->id();
                $t->unsignedBigInteger('don_hang_san_pham_id')->index();
                $t->string('phuong_an', 20)->index();
                $t->unsignedTinyInteger('diem_gia_von_make')->default(0);
                $t->unsignedTinyInteger('diem_thoi_gian_make')->default(0);
                $t->unsignedTinyInteger('diem_nang_luc_make')->default(0);
                $t->unsignedTinyInteger('diem_chat_luong_make')->default(0);
                $t->unsignedTinyInteger('diem_von_luu_dong_make')->default(0);
                $t->unsignedTinyInteger('diem_rui_ro_make')->default(0);
                $t->unsignedTinyInteger('diem_gia_von_buy')->default(0);
                $t->unsignedTinyInteger('diem_thoi_gian_buy')->default(0);
                $t->unsignedTinyInteger('diem_nang_luc_buy')->default(0);
                $t->unsignedTinyInteger('diem_chat_luong_buy')->default(0);
                $t->unsignedTinyInteger('diem_von_luu_dong_buy')->default(0);
                $t->unsignedTinyInteger('diem_rui_ro_buy')->default(0);
                $t->decimal('tong_diem_make', 6, 2)->default(0);
                $t->decimal('tong_diem_buy', 6, 2)->default(0);
                $t->unsignedBigInteger('nha_cung_cap_id')->nullable()->index();
                $t->string('ly_do', 500)->nullable();
                $t->unsignedBigInteger('nguoi_de_xuat_id')->nullable()->index();
                $t->unsignedBigInteger('nguoi_phe_duyet_id')->nullable()->index();
                $t->string('trang_thai', 20)->default('DE_XUAT')->index();
                $t->dateTime('ngay_phe_duyet')->nullable();
                $audit($t);
            });
        }

        /*
        | Thanh toán: Sales ghi nhận, Kế toán xác nhận.
        */
        if (! Schema::hasTable('thanh_toan_don_hang')) {
            Schema::create('thanh_toan_don_hang', function (Blueprint $t) use ($audit) {
                $t->id();
                $t->string('ma', 60)->unique();
                $t->unsignedBigInteger('don_hang_id')->index();
                $t->string('loai', 30)->default('THANH_TOAN');
                $t->decimal('so_tien', 18, 2)->default(0);
                $t->string('phuong_thuc', 30)->default('CHUYEN_KHOAN');
                $t->dateTime('thoi_diem')->nullable();
                $t->string('minh_chung', 255)->nullable();
                $t->unsignedBigInteger('nguoi_ghi_nhan_id')->nullable()->index();
                $t->string('trang_thai', 20)->default('CHO_XAC_NHAN')->index();
                $t->unsignedBigInteger('nguoi_xac_nhan_id')->nullable()->index();
                $t->dateTime('xac_nhan_luc')->nullable();
                $t->string('ly_do_tu_choi', 255)->nullable();
                $t->string('ghi_chu', 500)->nullable();
                $audit($t);
            });
        }

        /*
        | Giao hàng nhiều đợt, nghiệm thu từng đợt.
        */
        if (! Schema::hasTable('giao_hang_don_hang')) {
            Schema::create('giao_hang_don_hang', function (Blueprint $t) use ($audit) {
                $t->id();
                $t->string('ma', 60)->unique();
                $t->unsignedBigInteger('don_hang_id')->index();
                $t->unsignedTinyInteger('dot')->default(1);
                $t->date('ngay_giao')->nullable();
                $t->string('hinh_thuc', 30)->default('KHACH_TU_NHAN');
                $t->unsignedBigInteger('nguoi_giao_id')->nullable()->index();
                $t->string('nguoi_nhan', 150)->nullable();
                $t->decimal('so_luong', 14, 3)->default(0);
                $t->string('trang_thai', 20)->default('CHUA_GIAO')->index();
                $t->string('ket_qua_nghiem_thu', 20)->default('CHUA_NGHIEM_THU')->index();
                $t->string('minh_chung', 255)->nullable();
                $t->string('ghi_chu', 500)->nullable();
                $audit($t);
            });
        }

        if (! Schema::hasTable('giao_hang_dong')) {
            Schema::create('giao_hang_dong', function (Blueprint $t) use ($audit) {
                $t->id();
                $t->unsignedBigInteger('giao_hang_id')->index();
                $t->unsignedBigInteger('don_hang_san_pham_id')->index();
                $t->decimal('so_luong', 14, 3)->default(0);
                $t->string('trang_thai', 20)->default('CHUA_GIAO')->index();
                $audit($t);
            });
        }

        /*
        | Khởi tạo 8 cổng cho các đơn đã có (nếu có), không tạo trùng.
        */
        if (Schema::hasTable('don_hang_cong')) {
            $gates = [
                'CG01' => 'Thông tin đơn hàng và căn cứ tính giá',
                'CG02' => 'Khả năng đáp ứng yêu cầu và hạn giao',
                'CG03' => 'Xác nhận đơn hàng và đặt cọc',
                'CG04' => 'Hồ sơ bàn giao Sales – Supply',
                'CG05' => 'Xác nhận kế hoạch cung ứng',
                'CG06' => 'Xác nhận phương án xử lý phát sinh',
                'CG07' => 'Kiểm tra hàng trước khi giao',
                'CG08' => 'Giao hàng, thanh toán và hồ sơ',
            ];
            DB::table('don_hang')->where('deleted', 0)->orderBy('id')->chunkById(100, function ($orders) use ($gates) {
                foreach ($orders as $order) {
                    $complexity = $order->muc_do_phuc_tap ?? 'TIEU_CHUAN';
                    $required = config("order_flow.complexity.$complexity.gates", array_keys($gates));
                    $rows = [];
                    foreach ($gates as $code => $name) {
                        $rows[] = [
                            'don_hang_id' => $order->id,
                            'ma_cg' => $code,
                            'ten' => $name,
                            'bat_buoc' => in_array($code, $required, true) ? 1 : 0,
                            'trang_thai' => 'CHUA_DAT',
                            'deleted' => 0,
                            'created_date' => now(),
                            'updated_date' => now(),
                        ];
                    }
                    DB::table('don_hang_cong')->insertOrIgnore($rows);
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('giao_hang_dong');
        Schema::dropIfExists('giao_hang_don_hang');
        Schema::dropIfExists('thanh_toan_don_hang');
        Schema::dropIfExists('quyet_dinh_cung_ung');
        Schema::dropIfExists('ban_giao_sales_supply');
        Schema::dropIfExists('don_hang_cong');
        Schema::dropIfExists('giu_hang');
        Schema::dropIfExists('ton_thanh_pham');

        Schema::table('don_hang_san_pham', function (Blueprint $t) {
            foreach (['phuong_an_cung_ung', 'nha_cung_cap_id', 'chi_phi_ke_hoach', 'chi_phi_thuc_te', 'ngay_cam_ket', 'ngay_hoan_thanh', 'trang_thai_cung_ung', 'so_luong_da_giao'] as $column) {
                if (Schema::hasColumn('don_hang_san_pham', $column)) {
                    $t->dropColumn($column);
                }
            }
        });

        Schema::table('don_hang', function (Blueprint $t) {
            foreach (['giai_doan', 'muc_do_phuc_tap', 'ty_le_coc_pct', 'ngay_xac_nhan', 'trang_thai_giao', 'trang_thai_thanh_toan', 'trang_thai_nghiem_thu', 'ngay_dong_don', 'cong_no_den_ngay', 'ly_do_huy', 'phien_ban_quy_trinh'] as $column) {
                if (Schema::hasColumn('don_hang', $column)) {
                    $t->dropColumn($column);
                }
            }
        });

        Schema::table('yeu_cau', function (Blueprint $t) {
            foreach (['kenh_tiep_nhan', 'xac_suat_pct', 'gia_tri_du_kien', 'ngay_chot_du_kien', 'ly_do_mat', 'muc_do_phuc_tap'] as $column) {
                if (Schema::hasColumn('yeu_cau', $column)) {
                    $t->dropColumn($column);
                }
            }
        });
    }
};
