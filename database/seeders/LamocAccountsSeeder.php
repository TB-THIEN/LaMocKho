<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Tạo 14 tài khoản nhân viên (2 tài khoản cho mỗi vai trò) cùng vai trò/quyền tương ứng.
 *
 * - Mật khẩu ban đầu: Lamoc@2026, bắt buộc đổi ở lần đăng nhập đầu tiên
 *   (sau khi đổi thành công, người dùng chuyển sang mật khẩu riêng).
 * - Idempotent: tài khoản đã tồn tại sẽ được giữ nguyên, không ghi đè mật khẩu/trạng thái.
 * - Không đụng tới tài khoản admin gốc (id = 1).
 *
 * Chạy: php artisan db:seed --class=LamocAccountsSeeder
 */
class LamocAccountsSeeder extends Seeder
{
    private const DEFAULT_PASSWORD = 'Lamoc@2026';

    public function run(): void
    {
        $now = now();
        $roleIds = $this->seedRoles($now);
        $permissionIds = $this->seedPermissions($now);
        $this->seedRolePermissions($roleIds, $permissionIds, $now);

        $accounts = [
            ['admin1', 'Quản trị viên 1', 'admin1@lamoc.local', 'ADMIN', 'Quản trị viên 1'],
            ['admin2', 'Quản trị viên 2', 'admin2@lamoc.local', 'ADMIN', 'Quản trị viên 2'],
            ['quanly1', 'Trần Văn Quản Lý', 'quanly1@lamoc.local', 'QUAN_LY', 'Quản lý xưởng'],
            ['quanly2', 'Lê Thị Điều Hành', 'quanly2@lamoc.local', 'QUAN_LY', 'Quản lý xưởng'],
            ['sale1', 'Nguyễn Thị Tâm', 'sale1@lamoc.local', 'SALE', 'Kinh doanh'],
            ['sale2', 'Nguyễn Thị Uyên', 'sale2@lamoc.local', 'SALE', 'Kinh doanh'],
            ['kho1', 'Mai Thị Trang', 'kho1@lamoc.local', 'KHO', 'Thủ kho'],
            ['kho2', 'Phạm Văn Kho', 'kho2@lamoc.local', 'KHO', 'Thủ kho'],
            ['thumua1', 'Võ Thị Thu', 'thumua1@lamoc.local', 'THU_MUA', 'Thu mua'],
            ['thumua2', 'Đinh Thị Mua', 'thumua2@lamoc.local', 'THU_MUA', 'Thu mua'],
            ['xuong1', 'Nguyễn Văn An', 'xuong1@lamoc.local', 'XUONG', 'Xưởng trưởng'],
            ['xuong2', 'Lý Văn Nam', 'xuong2@lamoc.local', 'XUONG', 'Tổ trưởng mộc'],
            ['ketoan1', 'Lê Thị Quỳnh', 'ketoan1@lamoc.local', 'KE_TOAN', 'Kế toán'],
            ['ketoan2', 'Lâm Thị Xuân', 'ketoan2@lamoc.local', 'KE_TOAN', 'Kế toán'],
        ];

        $created = 0;
        foreach ($accounts as $index => $account) {
            [$username, $fullName, $email, $role, $title] = $account;

            $existing = DB::table('tai_khoan')->where('ten_dang_nhap', $username)->first();
            if ($existing) {
                $accountId = (int) $existing->id;
            } else {
                $accountId = (int) DB::table('tai_khoan')->insertGetId([
                    'ten_dang_nhap' => $username,
                    'mat_khau' => Hash::make(self::DEFAULT_PASSWORD),
                    'phai_doi_mat_khau' => 1,
                    'ho_ten' => $fullName,
                    'email' => $email,
                    'so_dien_thoai' => '09'.str_pad((string) (20000000 + $index), 8, '0', STR_PAD_LEFT),
                    'vai_tro_chinh' => $role,
                    'trang_thai' => 'HOAT_DONG',
                    'deleted' => 0,
                    'created_date' => $now,
                    'created_user' => 1,
                    'updated_date' => $now,
                    'updated_user' => 1,
                ]);
                $created++;
            }

            $linked = DB::table('tai_khoan_vai_tro')
                ->where('tai_khoan_id', $accountId)
                ->where('vai_tro_id', $roleIds[$role])
                ->exists();

            if (! $linked) {
                DB::table('tai_khoan_vai_tro')->insert([
                    'tai_khoan_id' => $accountId,
                    'vai_tro_id' => $roleIds[$role],
                    'deleted' => 0,
                    'created_date' => $now,
                    'created_user' => 1,
                    'updated_date' => $now,
                    'updated_user' => 1,
                ]);
            }
        }

        $this->command?->info("Đã tạo {$created} tài khoản nhân viên (mật khẩu ban đầu: ".self::DEFAULT_PASSWORD.', bắt buộc đổi khi đăng nhập lần đầu).');
    }

    /** @return array<string, int> */
    private function seedRoles($now): array
    {
        $roleIds = [];
        foreach (config('lamoc.roles') as $code => $name) {
            $id = DB::table('vai_tro')->where('ma', $code)->value('id');
            if (! $id) {
                $id = DB::table('vai_tro')->insertGetId([
                    'ma' => $code,
                    'ten' => $name,
                    'mo_ta' => 'Vai trò hệ thống: '.$name,
                    'la_he_thong' => 1,
                    'trang_thai' => 'HOAT_DONG',
                    'deleted' => 0,
                    'created_date' => $now,
                    'created_user' => 1,
                    'updated_date' => $now,
                    'updated_user' => 1,
                ]);
            }
            $roleIds[$code] = (int) $id;
        }

        return $roleIds;
    }

    /** @return array<string, int> */
    private function seedPermissions($now): array
    {
        $groups = [
            'san-pham' => 'Sản phẩm', 'vat-tu' => 'Kho vật tư', 'mua-hang' => 'Mua hàng',
            'don-hang' => 'Đơn hàng', 'dinh-gia' => 'Định giá', 'chat-luong' => 'Chất lượng',
            'bao-hanh' => 'Bảo hành', 'tai-chinh' => 'Tài chính', 'nhan-su' => 'Nhân sự',
            'ke-hoach' => 'Kế hoạch', 'dieu-do' => 'Điều độ', 'bao-cao' => 'Báo cáo',
            'quan-tri' => 'Quản trị', 'noi-bo' => 'Nội bộ', 'loi-nhuan-quy' => 'Lợi nhuận quý',
            'tiep-nhan' => 'Tiếp nhận', 'danh-gia' => 'Đánh giá', 'phan-tich' => 'Phân tích',
        ];

        $permissionIds = [];
        foreach ($groups as $module => $label) {
            foreach (['xem' => 'Xem', 'them' => 'Thêm', 'sua' => 'Sửa'] as $action => $actionLabel) {
                $code = $module.'.'.$action;
                $id = DB::table('quyen')->where('ma', $code)->value('id');
                if (! $id) {
                    $id = DB::table('quyen')->insertGetId([
                        'ma' => $code,
                        'ten' => $actionLabel.' '.$label,
                        'nhom' => $label,
                        'mo_ta' => 'Quyền '.$actionLabel.' dữ liệu '.$label.'.',
                        'deleted' => 0,
                        'created_date' => $now,
                        'created_user' => 1,
                        'updated_date' => $now,
                        'updated_user' => 1,
                    ]);
                }
                $permissionIds[$code] = (int) $id;
            }
        }

        return $permissionIds;
    }

    /**
     * @param  array<string, int>  $roleIds
     * @param  array<string, int>  $permissionIds
     */
    private function seedRolePermissions(array $roleIds, array $permissionIds, $now): void
    {
        $all = array_keys($permissionIds);
        $matrix = [
            'ADMIN' => $all,
            'QUAN_LY' => array_values(array_filter($all, fn ($p) => ! str_starts_with($p, 'quan-tri.'))),
            'SALE' => ['san-pham.xem', 'don-hang.xem', 'don-hang.them', 'don-hang.sua', 'dinh-gia.xem', 'dinh-gia.them', 'dinh-gia.sua', 'chat-luong.xem', 'bao-hanh.xem', 'bao-hanh.them', 'bao-cao.xem', 'tiep-nhan.xem', 'tiep-nhan.them', 'tiep-nhan.sua'],
            'KHO' => ['vat-tu.xem', 'vat-tu.them', 'vat-tu.sua', 'mua-hang.xem', 'mua-hang.sua', 'san-pham.xem', 'bao-cao.xem', 'dieu-do.xem'],
            'THU_MUA' => ['vat-tu.xem', 'mua-hang.xem', 'mua-hang.them', 'mua-hang.sua', 'san-pham.xem', 'bao-cao.xem'],
            'XUONG' => ['san-pham.xem', 'san-pham.sua', 'don-hang.xem', 'don-hang.sua', 'chat-luong.xem', 'chat-luong.them', 'chat-luong.sua', 'ke-hoach.xem', 'ke-hoach.sua', 'dieu-do.xem', 'dieu-do.sua', 'bao-cao.xem'],
            'KE_TOAN' => ['don-hang.xem', 'dinh-gia.xem', 'tai-chinh.xem', 'tai-chinh.them', 'tai-chinh.sua', 'noi-bo.xem', 'noi-bo.them', 'loi-nhuan-quy.xem', 'loi-nhuan-quy.them', 'bao-cao.xem', 'tiep-nhan.xem'],
        ];

        foreach ($matrix as $role => $permissions) {
            foreach ($permissions as $permission) {
                $linked = DB::table('vai_tro_quyen')
                    ->where('vai_tro_id', $roleIds[$role])
                    ->where('quyen_id', $permissionIds[$permission])
                    ->exists();

                if (! $linked) {
                    DB::table('vai_tro_quyen')->insert([
                        'vai_tro_id' => $roleIds[$role],
                        'quyen_id' => $permissionIds[$permission],
                        'deleted' => 0,
                        'created_date' => $now,
                        'created_user' => 1,
                        'updated_date' => $now,
                        'updated_user' => 1,
                    ]);
                }
            }
        }
    }
}
