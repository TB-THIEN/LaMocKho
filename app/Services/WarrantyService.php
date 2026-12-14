<?php

namespace App\Services;

use App\Support\Lamoc;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Nghiệp vụ bảo hành, thay đổi yêu cầu, làm lại & phục chế (Module 11).
 * Luồng: Tiếp nhận → Đánh giá nguyên nhân → Phân bổ trách nhiệm (đủ 100%)
 *        → Duyệt → Lệnh làm lại → Nghiệm thu → Hoàn thành → Đóng hồ sơ.
 */
class WarrantyService
{
    public const EDITABLE = ['MOI', 'DANG_DANH_GIA'];

    public function stats(?string $month = null): array
    {
        $month = $month ?: now()->format('Y-m');
        $start = $month.'-01';
        $end = Carbon::parse($start)->endOfMonth()->toDateString();

        $base = DB::table('ho_so_phat_sinh')->where('deleted', 0);
        $byState = (clone $base)->selectRaw('trang_thai, count(*) as so_luong')
            ->groupBy('trang_thai')->pluck('so_luong', 'trang_thai')->all();
        $byType = (clone $base)->selectRaw('loai, count(*) as so_luong')
            ->groupBy('loai')->pluck('so_luong', 'loai')->all();

        $reworks = DB::table('lenh_lam_lai')->where('deleted', 0);
        $openStates = ['MOI', 'DANG_DANH_GIA', 'CHO_DUYET', 'DA_DUYET', 'DANG_THUC_HIEN', 'CHO_NGHIEM_THU'];

        return [
            'thang' => $month,
            'tong' => (clone $base)->count(),
            'moi' => (int) ($byState['MOI'] ?? 0),
            'dang_danh_gia' => (int) ($byState['DANG_DANH_GIA'] ?? 0),
            'cho_duyet' => (int) ($byState['CHO_DUYET'] ?? 0),
            'da_duyet' => (int) ($byState['DA_DUYET'] ?? 0),
            'dang_thuc_hien' => (int) ($byState['DANG_THUC_HIEN'] ?? 0),
            'cho_nghiem_thu' => (int) ($byState['CHO_NGHIEM_THU'] ?? 0),
            'hoan_thanh' => (int) ($byState['HOAN_THANH'] ?? 0),
            'dong' => (int) ($byState['DONG'] ?? 0),
            'tu_choi' => (int) ($byState['TU_CHOI'] ?? 0),
            'dang_mo' => (clone $base)->whereIn('trang_thai', $openStates)->count(),
            'qua_han' => (clone $base)->whereIn('trang_thai', $openStates)
                ->whereNotNull('han_xu_ly')->whereDate('han_xu_ly', '<', now()->toDateString())->count(),
            'bao_hanh' => (int) ($byType['BAO_HANH'] ?? 0),
            'lam_lai' => (int) ($byType['LAM_LAI'] ?? 0),
            'thay_doi' => (int) ($byType['THAY_DOI'] ?? 0),
            'phuc_che' => (int) ($byType['PHUC_CHE'] ?? 0),
            'chi_phi_uoc_tinh' => round((float) (clone $base)->sum('chi_phi_uoc_tinh'), 2),
            'chi_phi_thuc_te' => round((float) (clone $base)->sum('chi_phi_thuc_te'), 2),
            'tien_thu' => round((float) (clone $base)->where('is_thu_phi', 1)->sum('gia_thu'), 2),
            'lenh_lam_lai' => (clone $reworks)->count(),
            'lenh_dang_lam' => (clone $reworks)->whereIn('trang_thai', ['CHUA_LAM', 'DANG_LAM'])->count(),
            'chi_phi_lam_lai' => round((float) (clone $reworks)->sum('tong_chi_phi'), 2),
            'trong_thang' => (clone $base)->whereDate('created_date', '>=', $start)
                ->whereDate('created_date', '<=', $end)->count(),
        ];
    }

    public function lookups(): array
    {
        return [
            'customers' => DB::table('khach_hang')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
                ->orderBy('ten')->get(['id', 'ma', 'ten'])->map(fn ($r) => (array) $r)->all(),
            'work_orders' => DB::table('lenh as l')
                ->leftJoin('don_hang as d', 'd.id', '=', 'l.don_hang_id')
                ->where('l.deleted', 0)->whereNotIn('l.trang_thai', ['HUY'])
                ->orderByDesc('l.id')
                ->get(['l.id', 'l.ma', 'l.muc_dich', 'l.trang_thai', 'l.don_hang_id', 'd.ma as don_hang_ma'])
                ->map(fn ($r) => (array) $r)->all(),
            'products' => DB::table('san_pham')->where('deleted', 0)->orderBy('ten')
                ->get(['id', 'ma', 'ten'])->map(fn ($r) => (array) $r)->all(),
            'users' => DB::table('tai_khoan')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
                ->orderBy('ho_ten')->get(['id', 'ten_dang_nhap', 'ho_ten'])->map(fn ($r) => (array) $r)->all(),
            'cases' => DB::table('ho_so_phat_sinh')->where('deleted', 0)->orderByDesc('id')
                ->get(['id', 'ma', 'loai', 'tieu_de', 'trang_thai', 'chi_phi_uoc_tinh', 'chi_phi_thuc_te', 'lenh_id'])
                ->map(fn ($r) => (array) $r)->all(),
            'reworks' => DB::table('lenh_lam_lai')->where('deleted', 0)->orderByDesc('id')
                ->get(['id', 'ma', 'ho_so_id', 'trang_thai', 'ket_qua', 'tong_chi_phi'])
                ->map(fn ($r) => (array) $r)->all(),
        ];
    }

    public function cases(array $filters = []): array
    {
        $query = DB::table('ho_so_phat_sinh as h')
            ->leftJoin('khach_hang as k', 'k.id', '=', 'h.khach_hang_id')
            ->leftJoin('lenh as l', 'l.id', '=', 'h.lenh_id')
            ->leftJoin('san_pham as s', 's.id', '=', 'h.san_pham_id')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'h.nguoi_phu_trach_id')
            ->where('h.deleted', 0)
            ->select('h.*', 'k.ma as khach_hang_ma', 'k.ten as khach_hang_ten',
                'l.ma as lenh_ma', 'l.muc_dich as lenh_muc_dich',
                's.ma as san_pham_ma', 's.ten as san_pham_ten', 'u.ho_ten as nguoi_phu_trach_ten')
            ->selectSub(
                DB::table('danh_gia_nguyen_nhan')->selectRaw('count(*)')->whereColumn('danh_gia_nguyen_nhan.ho_so_id', 'h.id')->where('danh_gia_nguyen_nhan.deleted', 0),
                'so_nguyen_nhan'
            )
            ->selectSub(
                DB::table('danh_gia_nguyen_nhan')->selectRaw('count(*)')->whereColumn('danh_gia_nguyen_nhan.ho_so_id', 'h.id')->where('danh_gia_nguyen_nhan.deleted', 0)->where('danh_gia_nguyen_nhan.trang_thai', 'DA_XAC_DINH'),
                'so_nguyen_nhan_xac_dinh'
            )
            ->selectSub(
                DB::table('phan_bo_trach_nhiem_bh')->selectRaw('count(*)')->whereColumn('phan_bo_trach_nhiem_bh.ho_so_id', 'h.id')->where('phan_bo_trach_nhiem_bh.deleted', 0),
                'so_trach_nhiem'
            )
            ->selectSub(
                DB::table('phan_bo_trach_nhiem_bh')->selectRaw('coalesce(sum(ty_le), 0)')->whereColumn('phan_bo_trach_nhiem_bh.ho_so_id', 'h.id')->where('phan_bo_trach_nhiem_bh.deleted', 0),
                'tong_ty_le'
            )
            ->selectSub(
                DB::table('phan_bo_trach_nhiem_bh')->selectRaw('coalesce(sum(so_tien), 0)')->whereColumn('phan_bo_trach_nhiem_bh.ho_so_id', 'h.id')->where('phan_bo_trach_nhiem_bh.deleted', 0),
                'tong_tien_trach_nhiem'
            )
            ->selectSub(
                DB::table('lenh_lam_lai')->selectRaw('count(*)')->whereColumn('lenh_lam_lai.ho_so_id', 'h.id')->where('lenh_lam_lai.deleted', 0),
                'so_lenh_lam_lai'
            )
            ->selectSub(
                DB::table('lenh_lam_lai')->selectRaw('coalesce(sum(tong_chi_phi), 0)')->whereColumn('lenh_lam_lai.ho_so_id', 'h.id')->where('lenh_lam_lai.deleted', 0),
                'chi_phi_lam_lai'
            )
            ->orderByDesc('h.id');

        if (! empty($filters['q'])) {
            $q = '%'.trim($filters['q']).'%';
            $query->where(function ($sub) use ($q) {
                $sub->where('h.ma', 'like', $q)->orWhere('h.tieu_de', 'like', $q)
                    ->orWhere('h.mo_ta', 'like', $q)->orWhere('h.hien_trang', 'like', $q)
                    ->orWhere('h.ben_yeu_cau', 'like', $q)->orWhere('k.ten', 'like', $q)
                    ->orWhere('l.ma', 'like', $q);
            });
        }
        foreach (['loai', 'trang_thai', 'khach_hang_id', 'lenh_id'] as $field) {
            if (! empty($filters[$field])) {
                $query->where('h.'.$field, in_array($field, ['khach_hang_id', 'lenh_id'], true) ? (int) $filters[$field] : $filters[$field]);
            }
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('h.ngay_tiep_nhan', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('h.ngay_tiep_nhan', '<=', $filters['date_to']);
        }

        return ['rows' => $query->limit(300)->get()->map(fn ($r) => (array) $r)->all()];
    }

    public function reworks(array $filters = []): array
    {
        $query = DB::table('lenh_lam_lai as r')
            ->leftJoin('ho_so_phat_sinh as h', 'h.id', '=', 'r.ho_so_id')
            ->leftJoin('lenh as l', 'l.id', '=', 'r.lenh_goc_id')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'r.nguoi_phu_trach_id')
            ->where('r.deleted', 0)
            ->select('r.*', 'h.ma as ho_so_ma', 'h.loai as ho_so_loai', 'h.tieu_de as ho_so_tieu_de',
                'h.trang_thai as ho_so_trang_thai', 'l.ma as lenh_goc_ma', 'u.ho_ten as nguoi_phu_trach_ten')
            ->orderByDesc('r.id');

        if (! empty($filters['q'])) {
            $q = '%'.trim($filters['q']).'%';
            $query->where(function ($sub) use ($q) {
                $sub->where('r.ma', 'like', $q)->orWhere('h.ma', 'like', $q)
                    ->orWhere('h.tieu_de', 'like', $q)->orWhere('l.ma', 'like', $q)
                    ->orWhere('r.ghi_chu', 'like', $q);
            });
        }
        foreach (['trang_thai', 'ket_qua', 'ho_so_id'] as $field) {
            if (! empty($filters[$field])) {
                $query->where('r.'.$field, $field === 'ho_so_id' ? (int) $filters[$field] : $filters[$field]);
            }
        }

        return ['rows' => $query->limit(300)->get()->map(fn ($r) => (array) $r)->all()];
    }

    public function caseDetail(int $id): array
    {
        $case = DB::table('ho_so_phat_sinh as h')
            ->leftJoin('khach_hang as k', 'k.id', '=', 'h.khach_hang_id')
            ->leftJoin('lenh as l', 'l.id', '=', 'h.lenh_id')
            ->leftJoin('san_pham as s', 's.id', '=', 'h.san_pham_id')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'h.nguoi_phu_trach_id')
            ->where('h.id', $id)->where('h.deleted', 0)
            ->select('h.*', 'k.ma as khach_hang_ma', 'k.ten as khach_hang_ten',
                'l.ma as lenh_ma', 'l.muc_dich as lenh_muc_dich',
                's.ma as san_pham_ma', 's.ten as san_pham_ten', 'u.ho_ten as nguoi_phu_trach_ten')
            ->first();
        if (! $case) {
            throw ValidationException::withMessages(['id' => 'Hồ sơ phát sinh không tồn tại.']);
        }

        $causes = DB::table('danh_gia_nguyen_nhan as c')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'c.nguoi_danh_gia_id')
            ->where('c.ho_so_id', $id)->where('c.deleted', 0)
            ->orderBy('c.id')->select('c.*', 'u.ho_ten as nguoi_danh_gia_ten')
            ->get()->map(fn ($r) => (array) $r)->all();

        $allocations = DB::table('phan_bo_trach_nhiem_bh')
            ->where('ho_so_id', $id)->where('deleted', 0)
            ->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

        $reworks = DB::table('lenh_lam_lai as r')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'r.nguoi_phu_trach_id')
            ->leftJoin('lenh as l', 'l.id', '=', 'r.lenh_goc_id')
            ->where('r.ho_so_id', $id)->where('r.deleted', 0)
            ->orderBy('r.id')
            ->select('r.*', 'u.ho_ten as nguoi_phu_trach_ten', 'l.ma as lenh_goc_ma')
            ->get()->map(fn ($r) => (array) $r)->all();

        $tongTyLe = round(array_sum(array_map(fn ($a) => (float) $a['ty_le'], $allocations)), 2);
        $tongTien = round(array_sum(array_map(fn ($a) => (float) $a['so_tien'], $allocations)), 2);
        $chiPhiLamLai = round(array_sum(array_map(fn ($r) => (float) $r['tong_chi_phi'], $reworks)), 2);
        $xacDinh = count(array_filter($causes, fn ($c) => $c['trang_thai'] === 'DA_XAC_DINH'));
        $allDone = count($reworks) > 0 && count(array_filter($reworks, fn ($r) => $r['trang_thai'] === 'HOAN_THANH')) === count($reworks);
        $allPass = $allDone && count(array_filter($reworks, fn ($r) => $r['ket_qua'] === 'DAT')) === count($reworks);
        $coTuChoi = count(array_filter($allocations, fn ($a) => $a['trang_thai'] === 'TU_CHOI')) > 0;

        $state = $case->trang_thai;

        return [
            'case' => (array) $case,
            'causes' => $causes,
            'allocations' => $allocations,
            'reworks' => $reworks,
            'tong_ty_le' => $tongTyLe,
            'tong_tien_trach_nhiem' => $tongTien,
            'chi_phi_lam_lai' => $chiPhiLamLai,
            'chi_phi_thuc_te' => round((float) $case->chi_phi_thuc_te, 2),
            'so_nguyen_nhan' => count($causes),
            'so_nguyen_nhan_xac_dinh' => $xacDinh,
            'du_100' => abs($tongTyLe - 100) < 0.01,
            'co_tu_choi' => $coTuChoi,
            'editable' => in_array($state, self::EDITABLE, true),
            'can_submit' => in_array($state, ['MOI', 'DANG_DANH_GIA'], true),
            'can_approve' => $state === 'CHO_DUYET',
            'can_rework' => in_array($state, ['DA_DUYET', 'DANG_THUC_HIEN'], true),
            'can_finish' => $state === 'CHO_NGHIEM_THU',
            'can_close' => $state === 'HOAN_THANH',
            'all_rework_done' => $allDone,
            'all_rework_pass' => $allPass,
        ];
    }

    public function saveCase(array $data, object $user, ?int $id = null): array
    {
        return DB::transaction(function () use ($data, $user, $id) {
            $tieuDe = trim((string) ($data['tieu_de'] ?? ''));
            if ($tieuDe === '') {
                throw ValidationException::withMessages(['tieu_de' => 'Cần nhập tiêu đề hồ sơ.']);
            }
            $loai = $data['loai'] ?? 'BAO_HANH';
            if (! array_key_exists($loai, Lamoc::config('option_sets.case_type', []))) {
                throw ValidationException::withMessages(['loai' => 'Loại phát sinh không hợp lệ.']);
            }

            $isThuPhi = ! empty($data['is_thu_phi']) ? 1 : 0;
            $giaThu = (float) ($data['gia_thu'] ?? 0);
            if ($loai === 'PHUC_CHE') {
                $isThuPhi = 1;
                if ($giaThu <= 0) {
                    throw ValidationException::withMessages(['gia_thu' => 'Phục chế có thu phí phải có giá thu lớn hơn 0.']);
                }
            }
            if ($isThuPhi && $giaThu < 0) {
                throw ValidationException::withMessages(['gia_thu' => 'Giá thu không được âm.']);
            }

            $chiPhiUocTinh = (float) ($data['chi_phi_uoc_tinh'] ?? 0);
            if ($chiPhiUocTinh < 0) {
                throw ValidationException::withMessages(['chi_phi_uoc_tinh' => 'Chi phí ước tính không được âm.']);
            }
            $lenhId = ! empty($data['lenh_id']) ? (int) $data['lenh_id'] : null;
            if ($lenhId && ! DB::table('lenh')->where('id', $lenhId)->where('deleted', 0)->exists()) {
                throw ValidationException::withMessages(['lenh_id' => 'Lệnh gốc không tồn tại.']);
            }

            $payload = [
                'loai' => $loai,
                'lenh_id' => $lenhId,
                'khach_hang_id' => ! empty($data['khach_hang_id']) ? (int) $data['khach_hang_id'] : null,
                'san_pham_id' => ! empty($data['san_pham_id']) ? (int) $data['san_pham_id'] : null,
                'tieu_de' => $tieuDe,
                'mo_ta' => $data['mo_ta'] ?? null,
                'hien_trang' => $data['hien_trang'] ?? null,
                'bang_chung' => $data['bang_chung'] ?? null,
                'ben_yeu_cau' => $data['ben_yeu_cau'] ?? null,
                'ngay_tiep_nhan' => $data['ngay_tiep_nhan'] ?? now()->toDateString(),
                'han_xu_ly' => $data['han_xu_ly'] ?? null,
                'chi_phi_uoc_tinh' => round($chiPhiUocTinh, 2),
                'is_thu_phi' => $isThuPhi,
                'gia_thu' => round($giaThu, 2),
                'nguoi_phu_trach_id' => ! empty($data['nguoi_phu_trach_id']) ? (int) $data['nguoi_phu_trach_id'] : $user->id,
                'ghi_chu' => $data['ghi_chu'] ?? null,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ];

            if ($id) {
                $existing = DB::table('ho_so_phat_sinh')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
                if (! $existing) {
                    throw ValidationException::withMessages(['id' => 'Hồ sơ phát sinh không tồn tại.']);
                }
                if (! in_array($existing->trang_thai, self::EDITABLE, true)) {
                    throw ValidationException::withMessages(['trang_thai' => 'Chỉ sửa hồ sơ đang tiếp nhận hoặc đánh giá.']);
                }
                DB::table('ho_so_phat_sinh')->where('id', $id)->update($payload);
                $caseId = $id;
                $message = 'Đã cập nhật hồ sơ phát sinh.';
            } else {
                $payload['ma'] = $data['ma'] ?? $this->nextCode('ho_so_phat_sinh', 'ma', 'HS');
                $payload['trang_thai'] = 'MOI';
                $payload['deleted'] = 0;
                $payload['created_date'] = now();
                $payload['created_user'] = $user->id;
                $caseId = DB::table('ho_so_phat_sinh')->insertGetId($payload);
                $message = 'Đã tiếp nhận hồ sơ phát sinh.';
            }

            Lamoc::log($user, $id ? 'SUA_HO_SO_PHAT_SINH' : 'TAO_HO_SO_PHAT_SINH', 'ho_so_phat_sinh', $caseId, [
                'loai' => $loai, 'is_thu_phi' => $isThuPhi, 'gia_thu' => $giaThu,
            ]);

            return [
                'message' => $message,
                'case' => $this->caseDetail($caseId)['case'],
            ];
        });
    }

    public function addCause(int $caseId, array $data, object $user): array
    {
        return DB::transaction(function () use ($caseId, $data, $user) {
            $case = DB::table('ho_so_phat_sinh')->where('id', $caseId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $case) {
                throw ValidationException::withMessages(['id' => 'Hồ sơ phát sinh không tồn tại.']);
            }
            if (! in_array($case->trang_thai, self::EDITABLE, true)) {
                throw ValidationException::withMessages(['trang_thai' => 'Chỉ đánh giá nguyên nhân khi hồ sơ chưa duyệt.']);
            }
            $nguyenNhan = trim((string) ($data['nguyen_nhan'] ?? ''));
            if ($nguyenNhan === '') {
                throw ValidationException::withMessages(['nguyen_nhan' => 'Cần mô tả nguyên nhân.']);
            }
            $nhom = $data['nhom_nguyen_nhan'] ?? 'CHUA_XAC_DINH';
            if (! array_key_exists($nhom, Lamoc::config('option_sets.cause_group', []))) {
                throw ValidationException::withMessages(['nhom_nguyen_nhan' => 'Nhóm nguyên nhân không hợp lệ.']);
            }
            $mucDo = $data['muc_do'] ?? 'TRUNG_BINH';
            if (! array_key_exists($mucDo, Lamoc::config('option_sets.severity', []))) {
                throw ValidationException::withMessages(['muc_do' => 'Mức độ không hợp lệ.']);
            }
            $trangThai = $data['trang_thai'] ?? 'CHUA_XAC_DINH';
            if (! array_key_exists($trangThai, Lamoc::config('option_sets.cause_state', []))) {
                throw ValidationException::withMessages(['trang_thai' => 'Trạng thái đánh giá không hợp lệ.']);
            }

            $causeId = DB::table('danh_gia_nguyen_nhan')->insertGetId([
                'ho_so_id' => $caseId,
                'nhom_nguyen_nhan' => $nhom,
                'nguyen_nhan' => $nguyenNhan,
                'muc_do' => $mucDo,
                'bang_chung' => $data['bang_chung'] ?? null,
                'ket_luan' => $data['ket_luan'] ?? null,
                'nguoi_danh_gia_id' => ! empty($data['nguoi_danh_gia_id']) ? (int) $data['nguoi_danh_gia_id'] : $user->id,
                'ngay_danh_gia' => $data['ngay_danh_gia'] ?? now()->toDateString(),
                'trang_thai' => $trangThai,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            if ($case->trang_thai === 'MOI') {
                DB::table('ho_so_phat_sinh')->where('id', $caseId)->update([
                    'trang_thai' => 'DANG_DANH_GIA', 'updated_date' => now(), 'updated_user' => $user->id,
                ]);
            }

            Lamoc::log($user, 'THEM_NGUYEN_NHAN', 'danh_gia_nguyen_nhan', $causeId, [
                'ho_so_id' => $caseId, 'nhom' => $nhom, 'trang_thai' => $trangThai,
            ]);

            return [
                'message' => 'Đã ghi nhận đánh giá nguyên nhân.',
                'cause' => (array) DB::table('danh_gia_nguyen_nhan')->where('id', $causeId)->first(),
            ];
        });
    }

    public function deleteCause(int $causeId, object $user): array
    {
        return DB::transaction(function () use ($causeId, $user) {
            $cause = DB::table('danh_gia_nguyen_nhan')->where('id', $causeId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $cause) {
                throw ValidationException::withMessages(['id' => 'Dòng đánh giá không tồn tại.']);
            }
            $case = DB::table('ho_so_phat_sinh')->where('id', $cause->ho_so_id)->where('deleted', 0)->first();
            if (! $case || ! in_array($case->trang_thai, self::EDITABLE, true)) {
                throw ValidationException::withMessages(['trang_thai' => 'Hồ sơ đã duyệt, không thể xóa đánh giá nguyên nhân.']);
            }
            DB::table('danh_gia_nguyen_nhan')->where('id', $causeId)->update([
                'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'XOA_NGUYEN_NHAN', 'danh_gia_nguyen_nhan', $causeId, ['ho_so_id' => $cause->ho_so_id]);

            return ['message' => 'Đã xóa dòng đánh giá nguyên nhân.'];
        });
    }

    public function addAllocation(int $caseId, array $data, object $user): array
    {
        return DB::transaction(function () use ($caseId, $data, $user) {
            $case = DB::table('ho_so_phat_sinh')->where('id', $caseId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $case) {
                throw ValidationException::withMessages(['id' => 'Hồ sơ phát sinh không tồn tại.']);
            }
            if (! in_array($case->trang_thai, array_merge(self::EDITABLE, ['CHO_DUYET']), true)) {
                throw ValidationException::withMessages(['trang_thai' => 'Hồ sơ đã duyệt, không thể phân bổ lại trách nhiệm.']);
            }

            $xacDinh = DB::table('danh_gia_nguyen_nhan')->where('ho_so_id', $caseId)
                ->where('deleted', 0)->where('trang_thai', 'DA_XAC_DINH')->count();
            if ($xacDinh === 0) {
                throw ValidationException::withMessages([
                    'nguyen_nhan' => 'Chưa xác định nguyên nhân. Chỉ ghi nhận việc và chi phí thực tế, chưa phân bổ bên chịu.',
                ]);
            }

            $ben = $data['ben_chiu'] ?? 'XUONG';
            if (! array_key_exists($ben, Lamoc::config('option_sets.case_party', []))) {
                throw ValidationException::withMessages(['ben_chiu' => 'Bên chịu trách nhiệm không hợp lệ.']);
            }
            $tyLe = (float) ($data['ty_le'] ?? 0);
            if ($tyLe <= 0) {
                throw ValidationException::withMessages(['ty_le' => 'Tỷ lệ trách nhiệm phải lớn hơn 0.']);
            }
            $current = (float) DB::table('phan_bo_trach_nhiem_bh')->where('ho_so_id', $caseId)->where('deleted', 0)->sum('ty_le');
            if ($current + $tyLe > 100.0001) {
                throw ValidationException::withMessages(['ty_le' => 'Tổng tỷ lệ trách nhiệm vượt 100%.']);
            }

            $base = (float) $case->chi_phi_thuc_te > 0 ? (float) $case->chi_phi_thuc_te : (float) $case->chi_phi_uoc_tinh;
            $soTien = array_key_exists('so_tien', $data) && $data['so_tien'] !== null && $data['so_tien'] !== ''
                ? (float) $data['so_tien']
                : round($base * $tyLe / 100, 2);
            if ($soTien < 0) {
                throw ValidationException::withMessages(['so_tien' => 'Số tiền trách nhiệm không được âm.']);
            }
            if ($base > 0) {
                $currentTien = (float) DB::table('phan_bo_trach_nhiem_bh')->where('ho_so_id', $caseId)->where('deleted', 0)->sum('so_tien');
                if ($currentTien + $soTien > $base + 0.01) {
                    throw ValidationException::withMessages(['so_tien' => 'Tổng tiền trách nhiệm vượt chi phí xử lý.']);
                }
            }

            $id = DB::table('phan_bo_trach_nhiem_bh')->insertGetId([
                'ho_so_id' => $caseId,
                'ben_chiu' => $ben,
                'ty_le' => round($tyLe, 2),
                'so_tien' => round($soTien, 2),
                'can_cu' => $data['can_cu'] ?? null,
                'trang_thai' => 'CHO_XAC_NHAN',
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            if ($case->trang_thai === 'MOI') {
                DB::table('ho_so_phat_sinh')->where('id', $caseId)->update([
                    'trang_thai' => 'DANG_DANH_GIA', 'updated_date' => now(), 'updated_user' => $user->id,
                ]);
            }

            Lamoc::log($user, 'THEM_TRACH_NHIEM_BH', 'phan_bo_trach_nhiem_bh', $id, [
                'ho_so_id' => $caseId, 'ben' => $ben, 'ty_le' => $tyLe, 'so_tien' => $soTien,
            ]);

            return [
                'message' => 'Đã ghi nhận phân bổ trách nhiệm.',
                'allocation' => (array) DB::table('phan_bo_trach_nhiem_bh')->where('id', $id)->first(),
            ];
        });
    }

    public function deleteAllocation(int $id, object $user): array
    {
        return DB::transaction(function () use ($id, $user) {
            $row = DB::table('phan_bo_trach_nhiem_bh')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $row) {
                throw ValidationException::withMessages(['id' => 'Dòng trách nhiệm không tồn tại.']);
            }
            $case = DB::table('ho_so_phat_sinh')->where('id', $row->ho_so_id)->where('deleted', 0)->first();
            if (! $case || ! in_array($case->trang_thai, array_merge(self::EDITABLE, ['CHO_DUYET']), true)) {
                throw ValidationException::withMessages(['trang_thai' => 'Hồ sơ đã duyệt, không thể xóa phân bổ.']);
            }
            DB::table('phan_bo_trach_nhiem_bh')->where('id', $id)->update([
                'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'XOA_TRACH_NHIEM_BH', 'phan_bo_trach_nhiem_bh', $id, ['ho_so_id' => $row->ho_so_id]);

            return ['message' => 'Đã xóa dòng trách nhiệm.'];
        });
    }

    public function submit(int $caseId, object $user): array
    {
        return DB::transaction(function () use ($caseId, $user) {
            $case = DB::table('ho_so_phat_sinh')->where('id', $caseId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $case) {
                throw ValidationException::withMessages(['id' => 'Hồ sơ phát sinh không tồn tại.']);
            }
            if (! in_array($case->trang_thai, ['MOI', 'DANG_DANH_GIA'], true)) {
                throw ValidationException::withMessages(['trang_thai' => 'Hồ sơ không ở giai đoạn đánh giá để trình duyệt.']);
            }
            $this->assertResponsibilityReady($caseId);

            DB::table('ho_so_phat_sinh')->where('id', $caseId)->update([
                'trang_thai' => 'CHO_DUYET',
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'TRINH_DUYET_HO_SO_BH', 'ho_so_phat_sinh', $caseId);

            return [
                'message' => 'Đã trình duyệt hồ sơ phát sinh.',
                'case' => $this->caseDetail($caseId)['case'],
            ];
        });
    }

    public function approve(int $caseId, array $data, object $user): array
    {
        return DB::transaction(function () use ($caseId, $data, $user) {
            if (! $user->isAdmin() && $user->vai_tro_chinh !== 'QUAN_LY') {
                throw ValidationException::withMessages(['quyen' => 'Chỉ quản lý xưởng hoặc quản trị viên được duyệt hồ sơ bảo hành.']);
            }
            $case = DB::table('ho_so_phat_sinh')->where('id', $caseId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $case) {
                throw ValidationException::withMessages(['id' => 'Hồ sơ phát sinh không tồn tại.']);
            }
            if ($case->trang_thai !== 'CHO_DUYET') {
                throw ValidationException::withMessages(['trang_thai' => 'Hồ sơ không ở trạng thái chờ duyệt.']);
            }
            $this->assertResponsibilityReady($caseId);

            DB::table('ho_so_phat_sinh')->where('id', $caseId)->update([
                'trang_thai' => 'DA_DUYET',
                'ghi_chu' => ! empty($data['y_kien']) ? trim((string) $case->ghi_chu."\n".$data['y_kien']) : $case->ghi_chu,
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            DB::table('phan_bo_trach_nhiem_bh')->where('ho_so_id', $caseId)->where('deleted', 0)->update([
                'trang_thai' => 'DA_XAC_NHAN', 'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'DUYET_HO_SO_BH', 'ho_so_phat_sinh', $caseId, ['y_kien' => $data['y_kien'] ?? null]);

            return [
                'message' => 'Đã duyệt hồ sơ và chốt phân bổ trách nhiệm.',
                'case' => $this->caseDetail($caseId)['case'],
            ];
        });
    }

    public function returnForAssessment(int $caseId, array $data, object $user): array
    {
        return DB::transaction(function () use ($caseId, $data, $user) {
            $case = DB::table('ho_so_phat_sinh')->where('id', $caseId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $case) {
                throw ValidationException::withMessages(['id' => 'Hồ sơ phát sinh không tồn tại.']);
            }
            if ($case->trang_thai !== 'CHO_DUYET') {
                throw ValidationException::withMessages(['trang_thai' => 'Chỉ trả lại hồ sơ đang chờ duyệt.']);
            }
            $lyDo = trim((string) ($data['ly_do'] ?? ''));
            if ($lyDo === '') {
                throw ValidationException::withMessages(['ly_do' => 'Cần ghi lý do trả lại.']);
            }
            DB::table('ho_so_phat_sinh')->where('id', $caseId)->update([
                'trang_thai' => 'DANG_DANH_GIA',
                'ghi_chu' => trim((string) $case->ghi_chu."\nTrả lại: ".$lyDo),
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'TRA_LAI_HO_SO_BH', 'ho_so_phat_sinh', $caseId, ['ly_do' => $lyDo]);

            return [
                'message' => 'Đã trả hồ sơ về bước đánh giá.',
                'case' => $this->caseDetail($caseId)['case'],
            ];
        });
    }

    public function reject(int $caseId, array $data, object $user): array
    {
        return DB::transaction(function () use ($caseId, $data, $user) {
            $case = DB::table('ho_so_phat_sinh')->where('id', $caseId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $case) {
                throw ValidationException::withMessages(['id' => 'Hồ sơ phát sinh không tồn tại.']);
            }
            if (in_array($case->trang_thai, ['DONG', 'TU_CHOI'], true)) {
                throw ValidationException::withMessages(['trang_thai' => 'Hồ sơ đã kết thúc.']);
            }
            $lyDo = trim((string) ($data['ly_do'] ?? ''));
            if ($lyDo === '') {
                throw ValidationException::withMessages(['ly_do' => 'Cần ghi lý do từ chối.']);
            }
            DB::table('ho_so_phat_sinh')->where('id', $caseId)->update([
                'trang_thai' => 'TU_CHOI',
                'ghi_chu' => trim((string) $case->ghi_chu."\nTừ chối: ".$lyDo),
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'TU_CHOI_HO_SO_BH', 'ho_so_phat_sinh', $caseId, ['ly_do' => $lyDo]);

            return [
                'message' => 'Đã từ chối hồ sơ phát sinh.',
                'case' => $this->caseDetail($caseId)['case'],
            ];
        });
    }

    public function addRework(int $caseId, array $data, object $user): array
    {
        return DB::transaction(function () use ($caseId, $data, $user) {
            $case = DB::table('ho_so_phat_sinh')->where('id', $caseId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $case) {
                throw ValidationException::withMessages(['id' => 'Hồ sơ phát sinh không tồn tại.']);
            }
            if (! in_array($case->trang_thai, ['DA_DUYET', 'DANG_THUC_HIEN'], true)) {
                throw ValidationException::withMessages(['trang_thai' => 'Hồ sơ chưa được duyệt, không thể tạo lệnh làm lại.']);
            }
            $soLuong = (float) ($data['so_luong'] ?? 0);
            if ($soLuong <= 0) {
                throw ValidationException::withMessages(['so_luong' => 'Số lượng làm lại phải lớn hơn 0.']);
            }
            $nvl = (float) ($data['chi_phi_nvl'] ?? 0);
            $cong = (float) ($data['chi_phi_cong'] ?? 0);
            $khac = (float) ($data['chi_phi_khac'] ?? 0);
            if ($nvl < 0 || $cong < 0 || $khac < 0) {
                throw ValidationException::withMessages(['chi_phi_nvl' => 'Chi phí làm lại không được âm.']);
            }

            $id = DB::table('lenh_lam_lai')->insertGetId([
                'ma' => $data['ma'] ?? $this->nextCode('lenh_lam_lai', 'ma', 'LL'),
                'ho_so_id' => $caseId,
                'lenh_goc_id' => ! empty($data['lenh_goc_id']) ? (int) $data['lenh_goc_id'] : $case->lenh_id,
                'nguoi_phu_trach_id' => ! empty($data['nguoi_phu_trach_id']) ? (int) $data['nguoi_phu_trach_id'] : $user->id,
                'so_luong' => round($soLuong, 3),
                'ngay_bat_dau' => $data['ngay_bat_dau'] ?? now()->toDateString(),
                'ngay_ket_thuc' => $data['ngay_ket_thuc'] ?? null,
                'gio_thuc_te' => round((float) ($data['gio_thuc_te'] ?? 0), 2),
                'chi_phi_nvl' => round($nvl, 2),
                'chi_phi_cong' => round($cong, 2),
                'chi_phi_khac' => round($khac, 2),
                'tong_chi_phi' => round($nvl + $cong + $khac, 2),
                'trang_thai' => 'CHUA_LAM',
                'ghi_chu' => $data['ghi_chu'] ?? null,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            DB::table('ho_so_phat_sinh')->where('id', $caseId)->update([
                'trang_thai' => 'DANG_THUC_HIEN', 'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            $this->recalcCaseCost($caseId, $user);
            Lamoc::log($user, 'TAO_LENH_LAM_LAI', 'lenh_lam_lai', $id, ['ho_so_id' => $caseId, 'so_luong' => $soLuong]);

            return [
                'message' => 'Đã tạo lệnh làm lại.',
                'rework' => (array) DB::table('lenh_lam_lai')->where('id', $id)->first(),
            ];
        });
    }

    public function updateRework(int $id, array $data, object $user): array
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $rework = DB::table('lenh_lam_lai')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $rework) {
                throw ValidationException::withMessages(['id' => 'Lệnh làm lại không tồn tại.']);
            }
            if ($rework->trang_thai === 'HUY') {
                throw ValidationException::withMessages(['trang_thai' => 'Lệnh làm lại đã hủy.']);
            }
            $case = DB::table('ho_so_phat_sinh')->where('id', $rework->ho_so_id)->where('deleted', 0)->first();
            if (! $case || in_array($case->trang_thai, ['DONG', 'TU_CHOI'], true)) {
                throw ValidationException::withMessages(['trang_thai' => 'Hồ sơ đã đóng, không thể cập nhật lệnh làm lại.']);
            }

            $trangThai = $data['trang_thai'] ?? $rework->trang_thai;
            if (! array_key_exists($trangThai, Lamoc::config('option_sets.rework_state', []))) {
                throw ValidationException::withMessages(['trang_thai' => 'Trạng thái lệnh làm lại không hợp lệ.']);
            }
            $ketQua = $data['ket_qua'] ?? $rework->ket_qua;
            if ($ketQua !== null && $ketQua !== '' && ! array_key_exists($ketQua, Lamoc::config('option_sets.rework_result', []))) {
                throw ValidationException::withMessages(['ket_qua' => 'Kết quả nghiệm thu không hợp lệ.']);
            }
            if ($trangThai === 'HOAN_THANH' && ! $ketQua) {
                throw ValidationException::withMessages(['ket_qua' => 'Khi hoàn thành phải ghi kết quả đạt/không đạt.']);
            }
            if ($trangThai === 'HOAN_THANH' && $ketQua === 'KHONG_DAT') {
                throw ValidationException::withMessages(['ket_qua' => 'Lệnh không đạt không thể chuyển hoàn thành.']);
            }

            $nvl = array_key_exists('chi_phi_nvl', $data) && $data['chi_phi_nvl'] !== null ? (float) $data['chi_phi_nvl'] : (float) $rework->chi_phi_nvl;
            $cong = array_key_exists('chi_phi_cong', $data) && $data['chi_phi_cong'] !== null ? (float) $data['chi_phi_cong'] : (float) $rework->chi_phi_cong;
            $khac = array_key_exists('chi_phi_khac', $data) && $data['chi_phi_khac'] !== null ? (float) $data['chi_phi_khac'] : (float) $rework->chi_phi_khac;
            if ($nvl < 0 || $cong < 0 || $khac < 0) {
                throw ValidationException::withMessages(['chi_phi_nvl' => 'Chi phí làm lại không được âm.']);
            }

            DB::table('lenh_lam_lai')->where('id', $id)->update([
                'nguoi_phu_trach_id' => ! empty($data['nguoi_phu_trach_id']) ? (int) $data['nguoi_phu_trach_id'] : $rework->nguoi_phu_trach_id,
                'ngay_bat_dau' => $data['ngay_bat_dau'] ?? $rework->ngay_bat_dau,
                'ngay_ket_thuc' => $data['ngay_ket_thuc'] ?? $rework->ngay_ket_thuc,
                'gio_thuc_te' => array_key_exists('gio_thuc_te', $data) && $data['gio_thuc_te'] !== null ? round((float) $data['gio_thuc_te'], 2) : $rework->gio_thuc_te,
                'chi_phi_nvl' => round($nvl, 2),
                'chi_phi_cong' => round($cong, 2),
                'chi_phi_khac' => round($khac, 2),
                'tong_chi_phi' => round($nvl + $cong + $khac, 2),
                'trang_thai' => $trangThai,
                'ket_qua' => $ketQua ?: null,
                'ghi_chu' => $data['ghi_chu'] ?? $rework->ghi_chu,
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);

            $this->recalcCaseCost((int) $rework->ho_so_id, $user);
            $this->syncCaseProgress((int) $rework->ho_so_id, $user);
            Lamoc::log($user, 'CAP_NHAT_LENH_LAM_LAI', 'lenh_lam_lai', $id, ['trang_thai' => $trangThai, 'ket_qua' => $ketQua]);

            return [
                'message' => 'Đã cập nhật lệnh làm lại.',
                'rework' => (array) DB::table('lenh_lam_lai')->where('id', $id)->first(),
            ];
        });
    }

    public function finish(int $caseId, array $data, object $user): array
    {
        return DB::transaction(function () use ($caseId, $data, $user) {
            $case = DB::table('ho_so_phat_sinh')->where('id', $caseId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $case) {
                throw ValidationException::withMessages(['id' => 'Hồ sơ phát sinh không tồn tại.']);
            }
            if ($case->trang_thai !== 'CHO_NGHIEM_THU') {
                throw ValidationException::withMessages(['trang_thai' => 'Hồ sơ chưa sẵn sàng nghiệm thu.']);
            }
            $reworks = DB::table('lenh_lam_lai')->where('ho_so_id', $caseId)->where('deleted', 0)
                ->where('trang_thai', '!=', 'HUY')->get();
            if ($reworks->isEmpty()) {
                throw ValidationException::withMessages(['reworks' => 'Hồ sơ chưa có lệnh làm lại.']);
            }
            if ($reworks->where('trang_thai', '!=', 'HOAN_THANH')->count() > 0) {
                throw ValidationException::withMessages(['reworks' => 'Còn lệnh làm lại chưa hoàn thành.']);
            }
            if ($reworks->where('ket_qua', '!=', 'DAT')->count() > 0) {
                throw ValidationException::withMessages(['ket_qua' => 'Còn lệnh làm lại không đạt, cần xử lý lại trước khi hoàn thành.']);
            }

            $actual = round((float) $reworks->sum('tong_chi_phi'), 2);
            DB::table('ho_so_phat_sinh')->where('id', $caseId)->update([
                'trang_thai' => 'HOAN_THANH',
                'chi_phi_thuc_te' => $actual,
                'ghi_chu' => ! empty($data['ghi_chu']) ? trim((string) $case->ghi_chu."\n".$data['ghi_chu']) : $case->ghi_chu,
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'NGHIEM_THU_HO_SO_BH', 'ho_so_phat_sinh', $caseId, ['chi_phi_thuc_te' => $actual]);

            return [
                'message' => 'Đã nghiệm thu và hoàn thành hồ sơ. Chi phí thực tế '.Lamoc::money($actual).'.',
                'case' => $this->caseDetail($caseId)['case'],
            ];
        });
    }

    public function close(int $caseId, object $user): array
    {
        return DB::transaction(function () use ($caseId, $user) {
            $case = DB::table('ho_so_phat_sinh')->where('id', $caseId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $case) {
                throw ValidationException::withMessages(['id' => 'Hồ sơ phát sinh không tồn tại.']);
            }
            if ($case->trang_thai !== 'HOAN_THANH') {
                throw ValidationException::withMessages(['trang_thai' => 'Chỉ đóng hồ sơ đã hoàn thành.']);
            }
            DB::table('ho_so_phat_sinh')->where('id', $caseId)->update([
                'trang_thai' => 'DONG',
                'ngay_dong' => now()->toDateString(),
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'DONG_HO_SO_BH', 'ho_so_phat_sinh', $caseId, [
                'chi_phi_thuc_te' => (float) $case->chi_phi_thuc_te,
                'is_thu_phi' => (int) $case->is_thu_phi,
            ]);

            return [
                'message' => 'Đã đóng hồ sơ. Chi phí làm lại không tự tạo doanh thu nội bộ.',
                'case' => $this->caseDetail($caseId)['case'],
            ];
        });
    }

    protected function assertResponsibilityReady(int $caseId): void
    {
        $causes = DB::table('danh_gia_nguyen_nhan')->where('ho_so_id', $caseId)->where('deleted', 0);
        if ((clone $causes)->count() === 0) {
            throw ValidationException::withMessages([
                'nguyen_nhan' => 'Cần ít nhất một dòng đánh giá nguyên nhân trước khi trình duyệt.',
            ]);
        }
        $xacDinh = (clone $causes)->where('trang_thai', 'DA_XAC_DINH')->count();
        $rows = DB::table('phan_bo_trach_nhiem_bh')->where('ho_so_id', $caseId)->where('deleted', 0)->get();

        if ($xacDinh === 0) {
            // Chưa xác định nguyên nhân: được ghi việc và chi phí thực tế,
            // nhưng chưa kết luận bên chịu nên không được phân bổ trách nhiệm.
            if ($rows->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'allocations' => 'Chưa xác định nguyên nhân nên không được phân bổ trách nhiệm.',
                ]);
            }

            return;
        }

        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['allocations' => 'Cần phân bổ trách nhiệm trước khi trình duyệt.']);
        }
        if ($rows->where('trang_thai', 'TU_CHOI')->count() > 0) {
            throw ValidationException::withMessages(['allocations' => 'Còn dòng trách nhiệm bị từ chối, cần thay thế.']);
        }
        $tong = round((float) $rows->sum('ty_le'), 2);
        if (abs($tong - 100) > 0.01) {
            throw ValidationException::withMessages([
                'ty_le' => 'Tổng tỷ lệ trách nhiệm phải đúng 100% (hiện '.$tong.'%).',
            ]);
        }
    }

    protected function recalcCaseCost(int $caseId, object $user): void
    {
        $total = round((float) DB::table('lenh_lam_lai')->where('ho_so_id', $caseId)
            ->where('deleted', 0)->where('trang_thai', '!=', 'HUY')->sum('tong_chi_phi'), 2);
        DB::table('ho_so_phat_sinh')->where('id', $caseId)->update([
            'chi_phi_thuc_te' => $total,
            'updated_date' => now(), 'updated_user' => $user->id,
        ]);
    }

    protected function syncCaseProgress(int $caseId, object $user): void
    {
        $case = DB::table('ho_so_phat_sinh')->where('id', $caseId)->where('deleted', 0)->first();
        if (! $case || ! in_array($case->trang_thai, ['DANG_THUC_HIEN', 'CHO_NGHIEM_THU'], true)) {
            return;
        }
        $rows = DB::table('lenh_lam_lai')->where('ho_so_id', $caseId)->where('deleted', 0)
            ->where('trang_thai', '!=', 'HUY')->get();
        if ($rows->isEmpty()) {
            return;
        }
        $allDone = $rows->where('trang_thai', '!=', 'HOAN_THANH')->count() === 0;
        $next = $allDone ? 'CHO_NGHIEM_THU' : 'DANG_THUC_HIEN';
        if ($case->trang_thai !== $next) {
            DB::table('ho_so_phat_sinh')->where('id', $caseId)->update([
                'trang_thai' => $next, 'updated_date' => now(), 'updated_user' => $user->id,
            ]);
        }
    }

    protected function nextCode(string $table, string $column, string $prefix): string
    {
        $codes = DB::table($table)->where($column, 'like', $prefix.'%')->pluck($column)->all();
        $seq = 1;
        foreach ($codes as $code) {
            $tail = (int) substr((string) $code, strlen($prefix));
            $seq = max($seq, $tail + 1);
        }

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
