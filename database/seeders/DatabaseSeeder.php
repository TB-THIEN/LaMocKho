<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Chỉ tạo tài khoản quản trị đầu tiên để có thể đăng nhập.
     * Không tạo dữ liệu nghiệp vụ mẫu.
     */
    public function run(): void
    {
        $exists = DB::table('tai_khoan')->where('ten_dang_nhap', 'admin')->exists();

        if ($exists) {
            $this->command?->info('Tài khoản admin đã tồn tại, bỏ qua.');

            return;
        }

        DB::table('tai_khoan')->insert([
            'ten_dang_nhap' => 'admin',
            'mat_khau' => Hash::make('Admin@123'),
            'phai_doi_mat_khau' => true,
            'ho_ten' => 'Quản trị viên',
            'email' => 'admin@lamoc.local',
            'so_dien_thoai' => null,
            'vai_tro_chinh' => 'ADMIN',
            'trang_thai' => 'HOAT_DONG',
            'lan_dang_nhap_cuoi' => null,
            'deleted' => 0,
            'created_date' => now(),
            'created_user' => null,
            'updated_date' => now(),
            'updated_user' => null,
        ]);

        $this->command?->info('Đã tạo tài khoản quản trị: admin / Admin@123');
    }
}
