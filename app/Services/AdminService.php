<?php

namespace App\Services;

use App\Models\User;
use App\Support\Lamoc;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Quản trị hệ thống (Module 9).
 * Tài khoản, vai trò, quyền, token API, nhật ký và cấu hình vận hành.
 */
class AdminService
{
    public function __construct(protected TokenService $tokens) {}

    public static function workerLink(array $data): ?int
    {
        if (($data['vai_tro_chinh'] ?? null) !== 'XUONG') {
            return null;
        }
        $id = filter_var($data['nhan_vien_id'] ?? null, FILTER_VALIDATE_INT);
        if (! $id || ! DB::table('nhan_vien')->where('id', $id)->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')->exists()) {
            throw ValidationException::withMessages(['nhan_vien_id' => 'Chọn nhân viên đang làm việc cho tài khoản xưởng.']);
        }
        return $id;
    }

    public function stats(): array
    {
        $today = now()->toDateString();

        return [
            'tai_khoan' => DB::table('tai_khoan')->where('deleted', 0)->count(),
            'tai_khoan_hoat_dong' => DB::table('tai_khoan')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')->count(),
            'tai_khoan_khoa' => DB::table('tai_khoan')->where('deleted', 0)->whereIn('trang_thai', ['TAM_DUNG', 'KHOA'])->count(),
            'vai_tro' => DB::table('vai_tro')->where('deleted', 0)->count(),
            'quyen' => DB::table('quyen')->where('deleted', 0)->count(),
            'gan_quyen' => DB::table('vai_tro_quyen')->where('deleted', 0)->count(),
            'token_hoat_dong' => DB::table('api_token')->where('deleted', 0)->where('thu_hoi', 0)
                ->where(function ($q) {
                    $q->whereNull('het_han')->orWhere('het_han', '>', now());
                })->count(),
            'token_thu_hoi' => DB::table('api_token')->where('deleted', 0)->where('thu_hoi', 1)->count(),
            'nhat_ky_hom_nay' => DB::table('nhat_ky')->where('deleted', 0)->whereDate('thoi_diem', $today)->count(),
            'nhat_ky_tong' => DB::table('nhat_ky')->where('deleted', 0)->count(),
            'cau_hinh' => DB::table('cau_hinh')->where('deleted', 0)->count(),
        ];
    }

    public function overview(): array
    {
        return [
            'stats' => $this->stats(),
            'roles' => $this->roles(),
            'recent_logs' => DB::table('nhat_ky')->where('deleted', 0)->orderByDesc('id')->limit(8)
                ->get(['id', 'thoi_diem', 'ten_dang_nhap', 'su_kien', 'doi_tuong', 'doi_tuong_id', 'ip'])
                ->map(fn ($r) => (array) $r)->all(),
            'role_distribution' => DB::table('tai_khoan')->where('deleted', 0)
                ->selectRaw('vai_tro_chinh, count(*) as so_luong')->groupBy('vai_tro_chinh')
                ->pluck('so_luong', 'vai_tro_chinh')->all(),
            'token_by_user' => DB::table('api_token as t')
                ->join('tai_khoan as u', 'u.id', '=', 't.tai_khoan_id')
                ->where('t.deleted', 0)->where('t.thu_hoi', 0)
                ->selectRaw('u.ho_ten, u.ten_dang_nhap, count(*) as so_token')
                ->groupBy('u.id', 'u.ho_ten', 'u.ten_dang_nhap')->orderByDesc('so_token')->limit(6)
                ->get()->map(fn ($r) => (array) $r)->all(),
        ];
    }

    public function accounts(array $filters = []): array
    {
        $query = DB::table('tai_khoan as u')
            ->where('u.deleted', 0)
            ->select('u.id', 'u.ten_dang_nhap', 'u.ho_ten', 'u.email', 'u.so_dien_thoai',
                'u.vai_tro_chinh', 'u.nhan_vien_id', 'u.trang_thai', 'u.lan_dang_nhap_cuoi', 'u.created_date')
            ->selectSub(
                DB::table('tai_khoan_vai_tro')->selectRaw('count(*)')->whereColumn('tai_khoan_vai_tro.tai_khoan_id', 'u.id')->where('tai_khoan_vai_tro.deleted', 0),
                'so_vai_tro_them'
            )
            ->selectSub(
                DB::table('api_token')->selectRaw('count(*)')->whereColumn('api_token.tai_khoan_id', 'u.id')->where('api_token.deleted', 0)->where('api_token.thu_hoi', 0),
                'so_token'
            )
            ->orderBy('u.ho_ten');

        if (! empty($filters['q'])) {
            $q = '%'.trim($filters['q']).'%';
            $query->where(function ($sub) use ($q) {
                $sub->where('u.ten_dang_nhap', 'like', $q)->orWhere('u.ho_ten', 'like', $q)
                    ->orWhere('u.email', 'like', $q)->orWhere('u.so_dien_thoai', 'like', $q);
            });
        }
        foreach (['vai_tro_chinh', 'trang_thai'] as $field) {
            if (! empty($filters[$field])) {
                $query->where('u.'.$field, $filters[$field]);
            }
        }

        return ['rows' => $query->limit(300)->get()->map(function ($r) {
            $row = (array) $r;
            $row['vai_tro_ten'] = Lamoc::config('option_sets.role_assign.'.$row['vai_tro_chinh'], $row['vai_tro_chinh']);

            return $row;
        })->all(), 'workers' => DB::table('nhan_vien')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')->orderBy('ten')->get(['id', 'ma', 'ten'])];
    }

    public function accountDetail(int $id): array
    {
        $account = DB::table('tai_khoan')->where('id', $id)->where('deleted', 0)
            ->select('id', 'ten_dang_nhap', 'ho_ten', 'email', 'so_dien_thoai', 'vai_tro_chinh', 'nhan_vien_id', 'trang_thai', 'lan_dang_nhap_cuoi', 'created_date', 'updated_date')
            ->first();
        if (! $account) {
            throw ValidationException::withMessages(['id' => 'Tài khoản không tồn tại.']);
        }

        $roles = DB::table('tai_khoan_vai_tro as x')
            ->join('vai_tro as r', 'r.id', '=', 'x.vai_tro_id')
            ->where('x.tai_khoan_id', $id)->where('x.deleted', 0)
            ->select('x.id', 'r.id as vai_tro_id', 'r.ma', 'r.ten', 'r.la_he_thong')
            ->orderBy('r.ma')->get()->map(fn ($r) => (array) $r)->all();

        $tokens = DB::table('api_token')->where('tai_khoan_id', $id)->where('deleted', 0)
            ->orderByDesc('id')->limit(20)
            ->get(['id', 'ten_thiet_bi', 'het_han', 'thu_hoi', 'lan_su_dung_cuoi', 'created_date'])
            ->map(fn ($r) => (array) $r)->all();

        $logs = DB::table('nhat_ky')->where('deleted', 0)->where('tai_khoan_id', $id)
            ->orderByDesc('id')->limit(15)
            ->get(['id', 'thoi_diem', 'su_kien', 'doi_tuong', 'doi_tuong_id', 'ip'])
            ->map(fn ($r) => (array) $r)->all();

        return [
            'account' => (array) $account,
            'roles' => $roles,
            'tokens' => $tokens,
            'logs' => $logs,
        ];
    }

    public function saveAccount(array $data, object $actor, ?int $id = null): array
    {
        return DB::transaction(function () use ($data, $actor, $id) {
            $username = trim((string) ($data['ten_dang_nhap'] ?? ''));
            if ($username === '') {
                throw ValidationException::withMessages(['ten_dang_nhap' => 'Cần nhập tên đăng nhập.']);
            }
            if (! preg_match('/^[a-zA-Z0-9._-]{3,60}$/', $username)) {
                throw ValidationException::withMessages(['ten_dang_nhap' => 'Tên đăng nhập 3-60 ký tự, chỉ gồm chữ, số, . _ -']);
            }
            $hoTen = trim((string) ($data['ho_ten'] ?? ''));
            if ($hoTen === '') {
                throw ValidationException::withMessages(['ho_ten' => 'Cần nhập họ tên.']);
            }
            $role = $data['vai_tro_chinh'] ?? 'SALE';
            $employee = self::workerLink($data);
            if (! array_key_exists($role, Lamoc::config('option_sets.role_assign', []))) {
                throw ValidationException::withMessages(['vai_tro_chinh' => 'Vai trò chính không hợp lệ.']);
            }
            $status = $data['trang_thai'] ?? 'HOAT_DONG';
            if (! array_key_exists($status, Lamoc::config('option_sets.active', []))) {
                throw ValidationException::withMessages(['trang_thai' => 'Trạng thái không hợp lệ.']);
            }

            $dup = DB::table('tai_khoan')->where('ten_dang_nhap', $username)->where('deleted', 0);
            if ($id) {
                $dup->where('id', '!=', $id);
            }
            if ($dup->exists()) {
                throw ValidationException::withMessages(['ten_dang_nhap' => 'Tên đăng nhập đã tồn tại.']);
            }
            $email = trim((string) ($data['email'] ?? ''));
            if ($email !== '') {
                $dupMail = DB::table('tai_khoan')->where('email', $email)->where('deleted', 0);
                if ($id) {
                    $dupMail->where('id', '!=', $id);
                }
                if ($dupMail->exists()) {
                    throw ValidationException::withMessages(['email' => 'Email đã được dùng cho tài khoản khác.']);
                }
            }

            if ($id) {
                $existing = DB::table('tai_khoan')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
                if (! $existing) {
                    throw ValidationException::withMessages(['id' => 'Tài khoản không tồn tại.']);
                }
                if ($id === (int) $actor->id) {
                    if ($status !== 'HOAT_DONG') {
                        throw ValidationException::withMessages(['trang_thai' => 'Bạn không thể khóa chính tài khoản đang đăng nhập.']);
                    }
                    if ($role !== 'ADMIN') {
                        throw ValidationException::withMessages(['vai_tro_chinh' => 'Bạn không thể tự hạ quyền quản trị của chính mình.']);
                    }
                }
                if ($existing->trang_thai === 'HOAT_DONG' && $existing->vai_tro_chinh === 'ADMIN'
                    && ($status !== 'HOAT_DONG' || $role !== 'ADMIN')) {
                    $this->assertNotLastAdmin($id);
                }

                $payload = [
                    'ten_dang_nhap' => $username,
                    'ho_ten' => $hoTen,
                    'email' => $email !== '' ? $email : null,
                    'so_dien_thoai' => $data['so_dien_thoai'] ?? null,
                    'vai_tro_chinh' => $role,
                    'nhan_vien_id' => $employee,
                    'trang_thai' => $status,
                    'updated_date' => now(),
                    'updated_user' => $actor->id,
                ];
                $passwordChanged = false;
                if (! empty($data['mat_khau'])) {
                    $this->assertPassword((string) $data['mat_khau']);
                    $payload['mat_khau'] = Hash::make((string) $data['mat_khau']);
                    $payload['phai_doi_mat_khau'] = true;
                    $passwordChanged = true;
                }
                DB::table('tai_khoan')->where('id', $id)->update($payload);
                if ($passwordChanged || $status !== 'HOAT_DONG') {
                    $this->tokens->revokeAllForUser($id);
                }
                $accountId = $id;
                $message = 'Đã cập nhật tài khoản.';
            } else {
                $password = (string) ($data['mat_khau'] ?? '');
                if ($password === '') {
                    throw ValidationException::withMessages(['mat_khau' => 'Cần nhập mật khẩu cho tài khoản mới.']);
                }
                $this->assertPassword($password);
                $accountId = DB::table('tai_khoan')->insertGetId([
                    'ten_dang_nhap' => $username,
                    'mat_khau' => Hash::make($password),
                    'phai_doi_mat_khau' => true,
                    'ho_ten' => $hoTen,
                    'email' => $email !== '' ? $email : null,
                    'so_dien_thoai' => $data['so_dien_thoai'] ?? null,
                    'vai_tro_chinh' => $role,
                    'nhan_vien_id' => $employee,
                    'trang_thai' => $status,
                    'deleted' => 0,
                    'created_date' => now(),
                    'created_user' => $actor->id,
                    'updated_date' => now(),
                    'updated_user' => $actor->id,
                ]);
                $message = 'Đã tạo tài khoản.';
            }

            Lamoc::log($actor, $id ? 'SUA_TAI_KHOAN' : 'TAO_TAI_KHOAN', 'tai_khoan', $accountId, [
                'vai_tro_chinh' => $role, 'trang_thai' => $status,
            ]);

            return [
                'message' => $message,
                'account' => (array) DB::table('tai_khoan')->where('id', $accountId)
                    ->select('id', 'ten_dang_nhap', 'ho_ten', 'email', 'so_dien_thoai', 'vai_tro_chinh', 'trang_thai')
                    ->first(),
            ];
        });
    }

    public function resetPassword(int $id, array $data, object $actor): array
    {
        return DB::transaction(function () use ($id, $data, $actor) {
            $account = DB::table('tai_khoan')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $account) {
                throw ValidationException::withMessages(['id' => 'Tài khoản không tồn tại.']);
            }
            $plain = ! empty($data['mat_khau']) ? (string) $data['mat_khau'] : Str::password(12);
            $this->assertPassword($plain);
            DB::table('tai_khoan')->where('id', $id)->update([
                'mat_khau' => Hash::make($plain),
                'phai_doi_mat_khau' => true,
                'updated_date' => now(),
                'updated_user' => $actor->id,
            ]);
            $this->tokens->revokeAllForUser($id);
            Lamoc::log($actor, 'DAT_LAI_MAT_KHAU', 'tai_khoan', $id);

            return [
                'message' => 'Đã đặt lại mật khẩu. Mọi token của tài khoản đã bị thu hồi.',
                'mat_khau_tam' => $plain,
            ];
        });
    }

    public function toggleAccount(int $id, object $actor): array
    {
        return DB::transaction(function () use ($id, $actor) {
            $account = DB::table('tai_khoan')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $account) {
                throw ValidationException::withMessages(['id' => 'Tài khoản không tồn tại.']);
            }
            if ($id === (int) $actor->id) {
                throw ValidationException::withMessages(['id' => 'Bạn không thể khóa chính tài khoản đang đăng nhập.']);
            }
            $next = $account->trang_thai === 'HOAT_DONG' ? 'KHOA' : 'HOAT_DONG';
            if ($next !== 'HOAT_DONG' && $account->vai_tro_chinh === 'ADMIN') {
                $this->assertNotLastAdmin($id);
            }
            DB::table('tai_khoan')->where('id', $id)->update([
                'trang_thai' => $next, 'updated_date' => now(), 'updated_user' => $actor->id,
            ]);
            if ($next !== 'HOAT_DONG') {
                $this->tokens->revokeAllForUser($id);
            }
            Lamoc::log($actor, 'DOI_TRANG_THAI_TAI_KHOAN', 'tai_khoan', $id, ['trang_thai' => $next]);

            return [
                'message' => $next === 'HOAT_DONG' ? 'Đã mở khóa tài khoản.' : 'Đã khóa tài khoản và thu hồi token.',
                'account' => (array) DB::table('tai_khoan')->where('id', $id)->first(),
            ];
        });
    }

    public function deleteAccount(int $id, object $actor): array
    {
        return DB::transaction(function () use ($id, $actor) {
            $account = DB::table('tai_khoan')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $account) {
                throw ValidationException::withMessages(['id' => 'Tài khoản không tồn tại.']);
            }
            if ($id === (int) $actor->id) {
                throw ValidationException::withMessages(['id' => 'Bạn không thể xóa tài khoản đang đăng nhập.']);
            }
            if ($account->trang_thai === 'HOAT_DONG' && $account->vai_tro_chinh === 'ADMIN') {
                $this->assertNotLastAdmin($id);
            }
            DB::table('tai_khoan')->where('id', $id)->update([
                'deleted' => 1, 'trang_thai' => 'KHOA', 'updated_date' => now(), 'updated_user' => $actor->id,
            ]);
            DB::table('tai_khoan_vai_tro')->where('tai_khoan_id', $id)->where('deleted', 0)->update([
                'deleted' => 1, 'updated_date' => now(), 'updated_user' => $actor->id,
            ]);
            $this->tokens->revokeAllForUser($id);
            Lamoc::log($actor, 'XOA_TAI_KHOAN', 'tai_khoan', $id);

            return ['message' => 'Đã xóa tài khoản và thu hồi token.'];
        });
    }

    public function assignRole(int $accountId, int $roleId, object $actor): array
    {
        return DB::transaction(function () use ($accountId, $roleId, $actor) {
            if (! DB::table('tai_khoan')->where('id', $accountId)->where('deleted', 0)->exists()) {
                throw ValidationException::withMessages(['tai_khoan_id' => 'Tài khoản không tồn tại.']);
            }
            $role = DB::table('vai_tro')->where('id', $roleId)->where('deleted', 0)->first();
            if (! $role) {
                throw ValidationException::withMessages(['vai_tro_id' => 'Vai trò không tồn tại.']);
            }
            $exists = DB::table('tai_khoan_vai_tro')->where('tai_khoan_id', $accountId)
                ->where('vai_tro_id', $roleId)->where('deleted', 0)->exists();
            if ($exists) {
                throw ValidationException::withMessages(['vai_tro_id' => 'Tài khoản đã có vai trò này.']);
            }
            $id = DB::table('tai_khoan_vai_tro')->insertGetId([
                'tai_khoan_id' => $accountId,
                'vai_tro_id' => $roleId,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $actor->id,
                'updated_date' => now(),
                'updated_user' => $actor->id,
            ]);
            Lamoc::log($actor, 'GAN_VAI_TRO', 'tai_khoan_vai_tro', $id, ['tai_khoan_id' => $accountId, 'vai_tro_id' => $roleId]);

            return ['message' => 'Đã gán vai trò bổ sung.', 'id' => $id];
        });
    }

    public function removeRole(int $assignmentId, object $actor): array
    {
        return DB::transaction(function () use ($assignmentId, $actor) {
            $row = DB::table('tai_khoan_vai_tro')->where('id', $assignmentId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $row) {
                throw ValidationException::withMessages(['id' => 'Phân quyền vai trò không tồn tại.']);
            }
            DB::table('tai_khoan_vai_tro')->where('id', $assignmentId)->update([
                'deleted' => 1, 'updated_date' => now(), 'updated_user' => $actor->id,
            ]);
            Lamoc::log($actor, 'GO_VAI_TRO', 'tai_khoan_vai_tro', $assignmentId, ['tai_khoan_id' => $row->tai_khoan_id]);

            return ['message' => 'Đã gỡ vai trò bổ sung.'];
        });
    }

    public function roles(array $filters = []): array
    {
        $query = DB::table('vai_tro as r')
            ->where('r.deleted', 0)
            ->select('r.*')
            ->selectSub(
                DB::table('vai_tro_quyen')->selectRaw('count(*)')->whereColumn('vai_tro_quyen.vai_tro_id', 'r.id')->where('vai_tro_quyen.deleted', 0),
                'so_quyen'
            )
            ->selectSub(
                DB::table('tai_khoan')->selectRaw('count(*)')->whereColumn('tai_khoan.vai_tro_chinh', 'r.ma')->where('tai_khoan.deleted', 0),
                'so_tai_khoan'
            )
            ->orderBy('r.ma');

        if (! empty($filters['q'])) {
            $q = '%'.trim($filters['q']).'%';
            $query->where(function ($sub) use ($q) {
                $sub->where('r.ma', 'like', $q)->orWhere('r.ten', 'like', $q)->orWhere('r.mo_ta', 'like', $q);
            });
        }
        if (! empty($filters['trang_thai'])) {
            $query->where('r.trang_thai', $filters['trang_thai']);
        }

        return ['rows' => $query->get()->map(fn ($r) => (array) $r)->all()];
    }

    public function roleDetail(int $id): array
    {
        $role = DB::table('vai_tro')->where('id', $id)->where('deleted', 0)->first();
        if (! $role) {
            throw ValidationException::withMessages(['id' => 'Vai trò không tồn tại.']);
        }
        $assigned = DB::table('vai_tro_quyen as x')
            ->join('quyen as q', 'q.id', '=', 'x.quyen_id')
            ->where('x.vai_tro_id', $id)->where('x.deleted', 0)
            ->select('x.id as gan_id', 'q.id', 'q.ma', 'q.ten', 'q.nhom', 'q.mo_ta')
            ->orderBy('q.nhom')->orderBy('q.ma')->get()->map(fn ($r) => (array) $r)->all();
        $assignedIds = array_column($assigned, 'id');
        $available = DB::table('quyen')->where('deleted', 0)
            ->whereNotIn('id', $assignedIds ?: [0])->orderBy('nhom')->orderBy('ma')
            ->get(['id', 'ma', 'ten', 'nhom', 'mo_ta'])->map(fn ($r) => (array) $r)->all();

        return [
            'role' => (array) $role,
            'permissions' => $assigned,
            'available' => $available,
            'so_quyen' => count($assigned),
            'la_he_thong' => (bool) $role->la_he_thong,
        ];
    }

    protected function nextCode(string $table, string $prefix): string
    {
        $base = $prefix . now()->format('ymd') . '_';
        $n = DB::table($table)->where('ma', 'like', $base . '%')->count() + 1;
        do {
            $code = $base . str_pad((string) $n, 3, '0', STR_PAD_LEFT);
            $n++;
        } while (DB::table($table)->where('ma', $code)->exists());

        return $code;
    }

    public function saveRole(array $data, object $actor, ?int $id = null): array
    {
        return DB::transaction(function () use ($data, $actor, $id) {
            $code = $id
                    ? (string) DB::table('vai_tro')->where('id', $id)->value('ma')
                    : $this->nextCode('vai_tro', 'VT_');
            if ($code === '' || ! preg_match('/^[A-Z0-9_]{2,40}$/', $code)) {
                throw ValidationException::withMessages(['ma' => 'Mã vai trò 2-40 ký tự, chỉ gồm chữ in hoa, số, gạch dưới.']);
            }
            $ten = trim((string) ($data['ten'] ?? ''));
            if ($ten === '') {
                throw ValidationException::withMessages(['ten' => 'Cần nhập tên vai trò.']);
            }
            $status = $data['trang_thai'] ?? 'HOAT_DONG';
            if (! in_array($status, ['HOAT_DONG', 'TAM_DUNG'], true)) {
                throw ValidationException::withMessages(['trang_thai' => 'Trạng thái vai trò không hợp lệ.']);
            }

            $dup = DB::table('vai_tro')->where('ma', $code)->where('deleted', 0);
            if ($id) {
                $dup->where('id', '!=', $id);
            }
            if ($dup->exists()) {
                throw ValidationException::withMessages(['ma' => 'Mã vai trò đã tồn tại.']);
            }

            if ($id) {
                $existing = DB::table('vai_tro')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
                if (! $existing) {
                    throw ValidationException::withMessages(['id' => 'Vai trò không tồn tại.']);
                }
                if ((int) $existing->la_he_thong === 1 && $existing->ma !== $code) {
                    throw ValidationException::withMessages(['ma' => 'Không thể đổi mã vai trò hệ thống.']);
                }
                DB::table('vai_tro')->where('id', $id)->update([
                    'ma' => $code,
                    'ten' => $ten,
                    'mo_ta' => $data['mo_ta'] ?? null,
                    'trang_thai' => $status,
                    'updated_date' => now(),
                    'updated_user' => $actor->id,
                ]);
                if ($existing->ma !== $code) {
                    DB::table('tai_khoan')->where('vai_tro_chinh', $existing->ma)->where('deleted', 0)->update([
                        'vai_tro_chinh' => $code, 'updated_date' => now(), 'updated_user' => $actor->id,
                    ]);
                }
                $roleId = $id;
                $message = 'Đã cập nhật vai trò.';
            } else {
                $roleId = DB::table('vai_tro')->insertGetId([
                    'ma' => $code,
                    'ten' => $ten,
                    'mo_ta' => $data['mo_ta'] ?? null,
                    'la_he_thong' => 0,
                    'trang_thai' => $status,
                    'deleted' => 0,
                    'created_date' => now(),
                    'created_user' => $actor->id,
                    'updated_date' => now(),
                    'updated_user' => $actor->id,
                ]);
                $message = 'Đã tạo vai trò.';
            }

            Lamoc::log($actor, $id ? 'SUA_VAI_TRO' : 'TAO_VAI_TRO', 'vai_tro', $roleId, ['ma' => $code]);

            return ['message' => $message, 'role' => (array) DB::table('vai_tro')->where('id', $roleId)->first()];
        });
    }

    public function deleteRole(int $id, object $actor): array
    {
        return DB::transaction(function () use ($id, $actor) {
            $role = DB::table('vai_tro')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $role) {
                throw ValidationException::withMessages(['id' => 'Vai trò không tồn tại.']);
            }
            if ((int) $role->la_he_thong === 1) {
                throw ValidationException::withMessages(['id' => 'Không thể xóa vai trò hệ thống.']);
            }
            $used = DB::table('tai_khoan')->where('vai_tro_chinh', $role->ma)->where('deleted', 0)->count();
            if ($used > 0) {
                throw ValidationException::withMessages(['id' => 'Vai trò đang được '.$used.' tài khoản sử dụng.']);
            }
            DB::table('vai_tro')->where('id', $id)->update([
                'deleted' => 1, 'updated_date' => now(), 'updated_user' => $actor->id,
            ]);
            DB::table('vai_tro_quyen')->where('vai_tro_id', $id)->where('deleted', 0)->update([
                'deleted' => 1, 'updated_date' => now(), 'updated_user' => $actor->id,
            ]);
            DB::table('tai_khoan_vai_tro')->where('vai_tro_id', $id)->where('deleted', 0)->update([
                'deleted' => 1, 'updated_date' => now(), 'updated_user' => $actor->id,
            ]);
            Lamoc::log($actor, 'XOA_VAI_TRO', 'vai_tro', $id);

            return ['message' => 'Đã xóa vai trò.'];
        });
    }

    public function syncPermissions(int $roleId, array $permissionIds, object $actor): array
    {
        return DB::transaction(function () use ($roleId, $permissionIds, $actor) {
            $role = DB::table('vai_tro')->where('id', $roleId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $role) {
                throw ValidationException::withMessages(['id' => 'Vai trò không tồn tại.']);
            }
            if ($role->ma === 'ADMIN') {
                throw ValidationException::withMessages(['id' => 'Vai trò ADMIN luôn có toàn quyền, không thể chỉnh sửa.']);
            }
            $ids = array_values(array_unique(array_map('intval', $permissionIds)));
            $valid = DB::table('quyen')->where('deleted', 0)->whereIn('id', $ids ?: [0])->pluck('id')->all();
            if (count($valid) !== count($ids)) {
                throw ValidationException::withMessages(['permission_ids' => 'Có quyền không hợp lệ.']);
            }

            DB::table('vai_tro_quyen')->where('vai_tro_id', $roleId)->where('deleted', 0)->update([
                'deleted' => 1, 'updated_date' => now(), 'updated_user' => $actor->id,
            ]);
            foreach ($valid as $permissionId) {
                DB::table('vai_tro_quyen')->insert([
                    'vai_tro_id' => $roleId,
                    'quyen_id' => $permissionId,
                    'deleted' => 0,
                    'created_date' => now(),
                    'created_user' => $actor->id,
                    'updated_date' => now(),
                    'updated_user' => $actor->id,
                ]);
            }
            Lamoc::log($actor, 'DONG_BO_QUYEN', 'vai_tro', $roleId, ['so_quyen' => count($valid)]);

            return [
                'message' => 'Đã cập nhật '.count($valid).' quyền cho vai trò '.$role->ma.'.',
                'so_quyen' => count($valid),
            ];
        });
    }

    public function permissions(): array
    {
        $rows = DB::table('quyen as q')
            ->where('q.deleted', 0)
            ->select('q.*')
            ->selectSub(
                DB::table('vai_tro_quyen')->selectRaw('count(*)')->whereColumn('vai_tro_quyen.quyen_id', 'q.id')->where('vai_tro_quyen.deleted', 0),
                'so_vai_tro'
            )
            ->orderBy('q.nhom')->orderBy('q.ma')->get()->map(fn ($r) => (array) $r)->all();

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[$row['nhom'] ?: 'Khác'][] = $row;
        }

        return ['rows' => $rows, 'groups' => $grouped];
    }

    public function savePermission(array $data, object $actor, ?int $id = null): array
    {
        return DB::transaction(function () use ($data, $actor, $id) {
            $code = $id
                    ? (string) DB::table('quyen')->where('id', $id)->value('ma')
                    : $this->nextCode('quyen', 'Q_');
            if ($code === '' || ! preg_match('/^[A-Z0-9_.]{2,60}$/', $code)) {
                throw ValidationException::withMessages(['ma' => 'Mã quyền 2-60 ký tự, chỉ gồm chữ in hoa, số, gạch dưới, dấu chấm.']);
            }
            $ten = trim((string) ($data['ten'] ?? ''));
            if ($ten === '') {
                throw ValidationException::withMessages(['ten' => 'Cần nhập tên quyền.']);
            }
            $dup = DB::table('quyen')->where('ma', $code)->where('deleted', 0);
            if ($id) {
                $dup->where('id', '!=', $id);
            }
            if ($dup->exists()) {
                throw ValidationException::withMessages(['ma' => 'Mã quyền đã tồn tại.']);
            }

            if ($id) {
                if (! DB::table('quyen')->where('id', $id)->where('deleted', 0)->exists()) {
                    throw ValidationException::withMessages(['id' => 'Quyền không tồn tại.']);
                }
                DB::table('quyen')->where('id', $id)->update([
                    'ma' => $code, 'ten' => $ten, 'nhom' => $data['nhom'] ?? null,
                    'mo_ta' => $data['mo_ta'] ?? null, 'updated_date' => now(), 'updated_user' => $actor->id,
                ]);
                $permissionId = $id;
                $message = 'Đã cập nhật quyền.';
            } else {
                $permissionId = DB::table('quyen')->insertGetId([
                    'ma' => $code, 'ten' => $ten, 'nhom' => $data['nhom'] ?? null,
                    'mo_ta' => $data['mo_ta'] ?? null, 'deleted' => 0,
                    'created_date' => now(), 'created_user' => $actor->id,
                    'updated_date' => now(), 'updated_user' => $actor->id,
                ]);
                $message = 'Đã tạo quyền.';
            }
            Lamoc::log($actor, $id ? 'SUA_QUYEN' : 'TAO_QUYEN', 'quyen', $permissionId, ['ma' => $code]);

            return ['message' => $message, 'permission' => (array) DB::table('quyen')->where('id', $permissionId)->first()];
        });
    }

    public function deletePermission(int $id, object $actor): array
    {
        return DB::transaction(function () use ($id, $actor) {
            $permission = DB::table('quyen')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $permission) {
                throw ValidationException::withMessages(['id' => 'Quyền không tồn tại.']);
            }
            DB::table('quyen')->where('id', $id)->update([
                'deleted' => 1, 'updated_date' => now(), 'updated_user' => $actor->id,
            ]);
            DB::table('vai_tro_quyen')->where('quyen_id', $id)->where('deleted', 0)->update([
                'deleted' => 1, 'updated_date' => now(), 'updated_user' => $actor->id,
            ]);
            Lamoc::log($actor, 'XOA_QUYEN', 'quyen', $id);

            return ['message' => 'Đã xóa quyền khỏi hệ thống.'];
        });
    }

    public function tokens(array $filters = []): array
    {
        $query = DB::table('api_token as t')
            ->join('tai_khoan as u', 'u.id', '=', 't.tai_khoan_id')
            ->where('t.deleted', 0)
            ->select('t.id', 't.tai_khoan_id', 't.ten_thiet_bi', 't.het_han', 't.thu_hoi',
                't.lan_su_dung_cuoi', 't.created_date', 'u.ho_ten', 'u.ten_dang_nhap')
            ->selectRaw('case when t.het_han is not null and t.het_han < ? then 1 else 0 end as het_han_roi', [now()])
            ->orderByDesc('t.id');

        if (! empty($filters['q'])) {
            $q = '%'.trim($filters['q']).'%';
            $query->where(function ($sub) use ($q) {
                $sub->where('u.ho_ten', 'like', $q)->orWhere('u.ten_dang_nhap', 'like', $q)
                    ->orWhere('t.ten_thiet_bi', 'like', $q);
            });
        }
        if (! empty($filters['tai_khoan_id'])) {
            $query->where('t.tai_khoan_id', (int) $filters['tai_khoan_id']);
        }
        $state = $filters['trang_thai'] ?? null;
        if ($state === 'HOAT_DONG') {
            $query->where('t.thu_hoi', 0)->where(function ($q) {
                $q->whereNull('t.het_han')->orWhere('t.het_han', '>', now());
            });
        } elseif ($state === 'THU_HOI') {
            $query->where('t.thu_hoi', 1);
        }

        return ['rows' => $query->limit(300)->get()->map(fn ($r) => (array) $r)->all()];
    }

    public function issueToken(array $data, object $actor): array
    {
        $accountId = (int) ($data['tai_khoan_id'] ?? 0);
        $account = User::where('id', $accountId)->where('deleted', 0)->first();
        if (! $account) {
            throw ValidationException::withMessages(['tai_khoan_id' => 'Tài khoản không tồn tại.']);
        }
        $hours = (int) ($data['gio_hieu_luc'] ?? 24);
        if ($hours < 1 || $hours > 24 * 90) {
            throw ValidationException::withMessages(['gio_hieu_luc' => 'Hiệu lực token từ 1 giờ đến 90 ngày.']);
        }
        $device = trim((string) ($data['ten_thiet_bi'] ?? '')) ?: 'Quản trị cấp';
        $issued = $this->tokens->issue($account, $device, $hours);
        Lamoc::log($actor, 'CAP_TOKEN', 'api_token', $issued['id'], ['tai_khoan_id' => $accountId]);

        return [
            'message' => 'Đã cấp token mới. Token chỉ hiển thị một lần.',
            'token' => $issued['token'],
            'expires_at' => $issued['expires_at'],
            'id' => $issued['id'],
        ];
    }

    public function revokeToken(int $id, object $actor): array
    {
        return DB::transaction(function () use ($id, $actor) {
            $token = DB::table('api_token')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $token) {
                throw ValidationException::withMessages(['id' => 'Token không tồn tại.']);
            }
            if ((int) $token->thu_hoi === 1) {
                throw ValidationException::withMessages(['thu_hoi' => 'Token đã được thu hồi.']);
            }
            $this->tokens->revoke($id);
            Lamoc::log($actor, 'THU_HOI_TOKEN', 'api_token', $id, ['tai_khoan_id' => $token->tai_khoan_id]);

            return ['message' => 'Đã thu hồi token.'];
        });
    }

    public function revokeAllForUser(int $accountId, object $actor): array
    {
        if (! DB::table('tai_khoan')->where('id', $accountId)->where('deleted', 0)->exists()) {
            throw ValidationException::withMessages(['tai_khoan_id' => 'Tài khoản không tồn tại.']);
        }
        $this->tokens->revokeAllForUser($accountId);
        Lamoc::log($actor, 'THU_HOI_TOKEN_TOAN_BO', 'tai_khoan', $accountId);

        return ['message' => 'Đã thu hồi toàn bộ token của tài khoản.'];
    }

    public function logs(array $filters = []): array
    {
        $query = DB::table('nhat_ky')->where('deleted', 0)
            ->select('id', 'thoi_diem', 'ten_dang_nhap', 'su_kien', 'doi_tuong', 'doi_tuong_id', 'du_lieu', 'ip')
            ->orderByDesc('id');

        if (! empty($filters['q'])) {
            $q = '%'.trim($filters['q']).'%';
            $query->where(function ($sub) use ($q) {
                $sub->where('ten_dang_nhap', 'like', $q)->orWhere('su_kien', 'like', $q)
                    ->orWhere('doi_tuong', 'like', $q)->orWhere('du_lieu', 'like', $q);
            });
        }
        foreach (['su_kien', 'doi_tuong', 'ten_dang_nhap'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('thoi_diem', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('thoi_diem', '<=', $filters['date_to']);
        }

        return ['rows' => $query->limit(500)->get()->map(fn ($r) => (array) $r)->all()];
    }

    public function logFilters(): array
    {
        return [
            'events' => DB::table('nhat_ky')->where('deleted', 0)->select('su_kien')->distinct()->orderBy('su_kien')->pluck('su_kien')->all(),
            'objects' => DB::table('nhat_ky')->where('deleted', 0)->whereNotNull('doi_tuong')->select('doi_tuong')->distinct()->orderBy('doi_tuong')->pluck('doi_tuong')->all(),
            'users' => DB::table('nhat_ky')->where('deleted', 0)->whereNotNull('ten_dang_nhap')->select('ten_dang_nhap')->distinct()->orderBy('ten_dang_nhap')->pluck('ten_dang_nhap')->all(),
        ];
    }

    public function configs(): array
    {
        $rows = DB::table('cau_hinh')->where('deleted', 0)->orderBy('khoa')
            ->get(['id', 'khoa', 'gia_tri', 'mo_ta', 'updated_date'])->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows];
    }

    public function saveConfig(array $data, object $actor, ?int $id = null): array
    {
        return DB::transaction(function () use ($data, $actor, $id) {
            $key = trim((string) ($data['khoa'] ?? ''));
            if ($key === '' || ! preg_match('/^[a-zA-Z0-9._-]{2,80}$/', $key)) {
                throw ValidationException::withMessages(['khoa' => 'Khóa cấu hình 2-80 ký tự, chỉ gồm chữ, số, . _ -']);
            }
            $dup = DB::table('cau_hinh')->where('khoa', $key)->where('deleted', 0);
            if ($id) {
                $dup->where('id', '!=', $id);
            }
            if ($dup->exists()) {
                throw ValidationException::withMessages(['khoa' => 'Khóa cấu hình đã tồn tại.']);
            }

            if ($id) {
                if (! DB::table('cau_hinh')->where('id', $id)->where('deleted', 0)->exists()) {
                    throw ValidationException::withMessages(['id' => 'Cấu hình không tồn tại.']);
                }
                DB::table('cau_hinh')->where('id', $id)->update([
                    'khoa' => $key, 'gia_tri' => $data['gia_tri'] ?? null, 'mo_ta' => $data['mo_ta'] ?? null,
                    'updated_date' => now(), 'updated_user' => $actor->id,
                ]);
                $configId = $id;
                $message = 'Đã cập nhật cấu hình.';
            } else {
                $configId = DB::table('cau_hinh')->insertGetId([
                    'khoa' => $key, 'gia_tri' => $data['gia_tri'] ?? null, 'mo_ta' => $data['mo_ta'] ?? null,
                    'deleted' => 0, 'created_date' => now(), 'created_user' => $actor->id,
                    'updated_date' => now(), 'updated_user' => $actor->id,
                ]);
                $message = 'Đã thêm cấu hình.';
            }
            Lamoc::log($actor, $id ? 'SUA_CAU_HINH' : 'TAO_CAU_HINH', 'cau_hinh', $configId, ['khoa' => $key]);

            return ['message' => $message, 'config' => (array) DB::table('cau_hinh')->where('id', $configId)->first()];
        });
    }

    public function deleteConfig(int $id, object $actor): array
    {
        return DB::transaction(function () use ($id, $actor) {
            if (! DB::table('cau_hinh')->where('id', $id)->where('deleted', 0)->exists()) {
                throw ValidationException::withMessages(['id' => 'Cấu hình không tồn tại.']);
            }
            DB::table('cau_hinh')->where('id', $id)->update([
                'deleted' => 1, 'updated_date' => now(), 'updated_user' => $actor->id,
            ]);
            Lamoc::log($actor, 'XOA_CAU_HINH', 'cau_hinh', $id);

            return ['message' => 'Đã xóa cấu hình.'];
        });
    }

    protected function assertPassword(string $password): void
    {
        if (strlen($password) < 8) {
            throw ValidationException::withMessages(['mat_khau' => 'Mật khẩu tối thiểu 8 ký tự.']);
        }
        if (! preg_match('/[A-Za-z]/', $password) || ! preg_match('/[0-9]/', $password)) {
            throw ValidationException::withMessages(['mat_khau' => 'Mật khẩu phải có cả chữ và số.']);
        }
    }

    protected function assertNotLastAdmin(int $excludeId): void
    {
        $remaining = DB::table('tai_khoan')->where('deleted', 0)
            ->where('vai_tro_chinh', 'ADMIN')->where('trang_thai', 'HOAT_DONG')
            ->where('id', '!=', $excludeId)->count();
        if ($remaining < 1) {
            throw ValidationException::withMessages(['vai_tro_chinh' => 'Hệ thống cần ít nhất một quản trị viên đang hoạt động.']);
        }
    }
}
