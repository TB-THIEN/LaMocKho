<?php

namespace App\Services;

use App\Support\Lamoc;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Nghiệp vụ chất lượng & nghiệm thu (Module 7).
 * Luồng: kiểm tra → lỗi → bàn giao → phân bổ nghiệm thu → phát sinh → trách nhiệm chi phí.
 */
class QualityService
{
    public function stats(?string $month = null): array
    {
        $month = $month ?: now()->format('Y-m');
        $start = $month.'-01';
        $end = Carbon::parse($start)->endOfMonth()->toDateString();

        $base = DB::table('kiem_tra')->where('deleted', 0);
        $sumKiem = (float) (clone $base)->sum('so_luong_kiem');
        $sumDat = (float) (clone $base)->sum('so_luong_dat');
        $sumLoi = (float) (clone $base)->sum('so_luong_loi');
        $results = (clone $base)->selectRaw('ket_qua, count(*) as so_luong')
            ->groupBy('ket_qua')->pluck('so_luong', 'ket_qua')->all();

        $deliveredValue = (float) $this->scalar(
            DB::table('ban_giao')->where('deleted', 0)->where('trang_thai', 'DA_NHAN')
                ->selectRaw('coalesce(sum(so_luong * gia_noi_bo), 0) as v')
        );

        $defectOpen = DB::table('loi_chat_luong')->where('deleted', 0)->where('trang_thai', 'MO');
        $incidentOpen = DB::table('phat_sinh')->where('deleted', 0)->where('trang_thai', 'MO');

        return [
            'thang' => $month,
            'kiem_tra' => (clone $base)->count(),
            'cho_kiem' => (int) ($results['CHO_KIEM'] ?? 0),
            'dat' => (int) ($results['DAT'] ?? 0),
            'khong_dat' => (int) ($results['KHONG_DAT'] ?? 0),
            'tong_kiem' => round($sumKiem, 3),
            'tong_dat' => round($sumDat, 3),
            'tong_loi' => round($sumLoi, 3),
            'ty_le_dat' => $sumKiem > 0 ? round($sumDat / $sumKiem * 100, 1) : 0,
            'ty_le_loi' => $sumKiem > 0 ? round($sumLoi / $sumKiem * 100, 1) : 0,
            'loi_mo' => (clone $defectOpen)->count(),
            'chi_phi_loi' => round((float) (clone $defectOpen)->sum('chi_phi'), 2),
            'ban_giao' => DB::table('ban_giao')->where('deleted', 0)->count(),
            'cho_nghiem_thu' => DB::table('ban_giao')->where('deleted', 0)->where('trang_thai', 'CHO_NGHIEM_THU')->count(),
            'gia_tri_ban_giao' => round($deliveredValue, 2),
            'phat_sinh_mo' => (clone $incidentOpen)->count(),
            'chi_phi_phat_sinh' => round((float) (clone $incidentOpen)->sum('chi_phi'), 2),
            'trong_thang' => DB::table('kiem_tra')->where('deleted', 0)->whereBetween('ngay_kiem', [$start, $end])->count(),
        ];
    }

    public function lookups(): array
    {
        return [
            'work_orders' => DB::table('lenh as l')
                ->leftJoin('don_hang as d', 'd.id', '=', 'l.don_hang_id')
                ->where('l.deleted', 0)->whereNotIn('l.trang_thai', ['HUY'])
                ->orderByDesc('l.id')
                ->get(['l.id', 'l.ma', 'l.muc_dich', 'l.trang_thai', 'l.don_hang_id', 'd.ma as don_hang_ma'])
                ->map(fn ($r) => (array) $r)->all(),
            'users' => DB::table('tai_khoan')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
                ->orderBy('ho_ten')->get(['id', 'ten_dang_nhap', 'ho_ten'])->map(fn ($r) => (array) $r)->all(),
            'customers' => DB::table('khach_hang')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
                ->orderBy('ten')->get(['id', 'ma', 'ten'])->map(fn ($r) => (array) $r)->all(),
            'inspections' => DB::table('kiem_tra as k')
                ->leftJoin('lenh as l', 'l.id', '=', 'k.lenh_id')
                ->where('k.deleted', 0)->orderByDesc('k.id')
                ->get(['k.id', 'k.ma', 'k.lenh_id', 'k.ket_qua', 'k.so_luong_kiem', 'l.ma as lenh_ma'])
                ->map(fn ($r) => (array) $r)->all(),
            'incidents' => DB::table('phat_sinh')->where('deleted', 0)->orderByDesc('id')
                ->get(['id', 'ma', 'loai', 'trang_thai', 'chi_phi', 'lenh_id'])->map(fn ($r) => (array) $r)->all(),
        ];
    }

    public function inspections(array $filters = []): array
    {
        $query = DB::table('kiem_tra as k')
            ->leftJoin('lenh as l', 'l.id', '=', 'k.lenh_id')
            ->leftJoin('san_pham as sp', 'sp.id', '=', 'k.san_pham_id')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'k.nguoi_kiem_id')
            ->where('k.deleted', 0)
            ->select('k.*', 'l.ma as lenh_ma', 'l.muc_dich as lenh_muc_dich', 'sp.ma as san_pham_ma', 'sp.ten as san_pham_ten', 'u.ho_ten as nguoi_kiem_ten')
            ->selectSub(
                DB::table('loi_chat_luong')->selectRaw('count(*)')->whereColumn('loi_chat_luong.kiem_tra_id', 'k.id')->where('loi_chat_luong.deleted', 0),
                'so_loi_dong'
            )
            ->selectSub(
                DB::table('loi_chat_luong')->selectRaw('coalesce(sum(chi_phi), 0)')->whereColumn('loi_chat_luong.kiem_tra_id', 'k.id')->where('loi_chat_luong.deleted', 0),
                'chi_phi_loi'
            )
            ->orderByDesc('k.id');

        if (! empty($filters['q'])) {
            $q = '%'.trim($filters['q']).'%';
            $query->where(function ($sub) use ($q) {
                $sub->where('k.ma', 'like', $q)->orWhere('k.tieu_chi', 'like', $q)
                    ->orWhere('k.ghi_chu', 'like', $q)->orWhere('l.ma', 'like', $q);
            });
        }
        foreach (['ket_qua', 'lenh_id'] as $field) {
            if (! empty($filters[$field])) {
                $query->where('k.'.$field, $field === 'lenh_id' ? (int) $filters[$field] : $filters[$field]);
            }
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('k.ngay_kiem', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('k.ngay_kiem', '<=', $filters['date_to']);
        }

        return ['rows' => $query->limit(300)->get()->map(fn ($r) => (array) $r)->all()];
    }

    public function inspectionDetail(int $id): array
    {
        $inspection = DB::table('kiem_tra as k')
            ->leftJoin('lenh as l', 'l.id', '=', 'k.lenh_id')
            ->leftJoin('san_pham as sp', 'sp.id', '=', 'k.san_pham_id')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'k.nguoi_kiem_id')
            ->where('k.id', $id)->where('k.deleted', 0)
            ->select('k.*', 'l.ma as lenh_ma', 'l.muc_dich as lenh_muc_dich', 'l.trang_thai as lenh_trang_thai',
                'sp.ma as san_pham_ma', 'sp.ten as san_pham_ten', 'u.ho_ten as nguoi_kiem_ten')
            ->first();
        if (! $inspection) {
            throw ValidationException::withMessages(['id' => 'Phiếu kiểm tra không tồn tại.']);
        }

        $defects = DB::table('loi_chat_luong')->where('kiem_tra_id', $id)->where('deleted', 0)
            ->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

        return [
            'inspection' => (array) $inspection,
            'defects' => $defects,
            'tong_loi_dong' => count($defects),
            'chi_phi_loi' => round(array_sum(array_column($defects, 'chi_phi')), 2),
        ];
    }

    public function saveInspection(array $data, object $user, ?int $id = null): array
    {
        return DB::transaction(function () use ($data, $user, $id) {
            $lenhId = (int) ($data['lenh_id'] ?? 0);
            $previous = $id ? DB::table('kiem_tra')->where('id', $id)->value('lenh_id') : null;
            if (DB::table('xuong_dong')->whereIn('lenh_id', [$lenhId, $previous])->exists()) {
                throw ValidationException::withMessages(['lenh_id' => 'Ghi QC tại chi tiết đơn xưởng để cập nhật sản lượng và trả sửa.']);
            }
            $work = DB::table('lenh')->where('id', $lenhId)->where('deleted', 0)->first();
            if (! $work) {
                throw ValidationException::withMessages(['lenh_id' => 'Lệnh sản xuất không tồn tại.']);
            }
            if ($work->trang_thai === 'HUY') {
                throw ValidationException::withMessages(['lenh_id' => 'Không thể kiểm tra lệnh đã hủy.']);
            }

            $qty = (float) ($data['so_luong_kiem'] ?? 0);
            if ($qty <= 0) {
                throw ValidationException::withMessages(['so_luong_kiem' => 'Số lượng kiểm phải lớn hơn 0.']);
            }

            $loi = (float) ($data['so_luong_loi'] ?? 0);
            if ($id) {
                $sumDefect = (float) DB::table('loi_chat_luong')->where('kiem_tra_id', $id)->where('deleted', 0)->sum('so_luong');
                if ($sumDefect > 0) {
                    $loi = $sumDefect;
                }
            }
            if ($loi < 0) {
                throw ValidationException::withMessages(['so_luong_loi' => 'Số lượng lỗi không được âm.']);
            }
            if ($loi > $qty + 0.0001) {
                throw ValidationException::withMessages(['so_luong_loi' => 'Số lượng lỗi không được vượt số lượng kiểm.']);
            }

            $dat = array_key_exists('so_luong_dat', $data) && $data['so_luong_dat'] !== null && $data['so_luong_dat'] !== ''
                ? (float) $data['so_luong_dat']
                : max(0, $qty - $loi);
            if ($dat < 0) {
                throw ValidationException::withMessages(['so_luong_dat' => 'Số lượng đạt không được âm.']);
            }
            if ($dat + $loi > $qty + 0.0001) {
                throw ValidationException::withMessages(['so_luong_dat' => 'Tổng đạt và lỗi vượt số lượng kiểm.']);
            }

            $ketQua = $loi > 0.0001 ? 'KHONG_DAT' : ($data['ket_qua'] ?? 'DAT');
            if (! in_array($ketQua, ['CHO_KIEM', 'DAT', 'KHONG_DAT'], true)) {
                $ketQua = $loi > 0.0001 ? 'KHONG_DAT' : 'DAT';
            }
            if ($loi > 0.0001) {
                $ketQua = 'KHONG_DAT';
            }

            $payload = [
                'lenh_id' => $lenhId,
                'san_pham_id' => ! empty($data['san_pham_id']) ? (int) $data['san_pham_id'] : null,
                'so_thu_tu' => ! empty($data['so_thu_tu']) ? (int) $data['so_thu_tu'] : null,
                'so_luong_kiem' => round($qty, 3),
                'so_luong_dat' => round($dat, 3),
                'so_luong_loi' => round($loi, 3),
                'ket_qua' => $ketQua,
                'ngay_kiem' => $data['ngay_kiem'] ?? now()->toDateString(),
                'nguoi_kiem_id' => ! empty($data['nguoi_kiem_id']) ? (int) $data['nguoi_kiem_id'] : $user->id,
                'tieu_chi' => $data['tieu_chi'] ?? null,
                'ghi_chu' => $data['ghi_chu'] ?? null,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ];

            if ($id) {
                $existing = DB::table('kiem_tra')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
                if (! $existing) {
                    throw ValidationException::withMessages(['id' => 'Phiếu kiểm tra không tồn tại.']);
                }
                DB::table('kiem_tra')->where('id', $id)->update($payload);
                $inspectionId = $id;
                $message = 'Đã cập nhật phiếu kiểm tra.';
            } else {
                $payload['ma'] = $this->nextCode('kiem_tra', 'ma', 'KT');
                $payload['deleted'] = 0;
                $payload['created_date'] = now();
                $payload['created_user'] = $user->id;
                $inspectionId = DB::table('kiem_tra')->insertGetId($payload);
                $message = 'Đã tạo phiếu kiểm tra.';
            }

            Lamoc::log($user, $id ? 'SUA_KIEM_TRA' : 'TAO_KIEM_TRA', 'kiem_tra', $inspectionId, [
                'ket_qua' => $ketQua, 'dat' => $payload['so_luong_dat'], 'loi' => $payload['so_luong_loi'],
            ]);

            return [
                'message' => $message,
                'inspection' => $this->inspectionDetail($inspectionId)['inspection'],
            ];
        });
    }

    public function addDefect(int $inspectionId, array $data, object $user): array
    {
        return DB::transaction(function () use ($inspectionId, $data, $user) {
            $inspection = DB::table('kiem_tra')->where('id', $inspectionId)->where('deleted', 0)->lockForUpdate()->first();
            if ($inspection && DB::table('xuong_dong')->where('lenh_id', $inspection->lenh_id)->exists()) {
                throw ValidationException::withMessages(['id' => 'Ghi lỗi tại phần trả sửa của đơn xưởng.']);
            }
            if (! $inspection) {
                throw ValidationException::withMessages(['id' => 'Phiếu kiểm tra không tồn tại.']);
            }
            $qty = (float) ($data['so_luong'] ?? 0);
            if ($qty <= 0) {
                throw ValidationException::withMessages(['so_luong' => 'Số lượng lỗi phải lớn hơn 0.']);
            }
            $current = (float) DB::table('loi_chat_luong')->where('kiem_tra_id', $inspectionId)->where('deleted', 0)->sum('so_luong');
            if ($current + $qty > (float) $inspection->so_luong_kiem + 0.0001) {
                throw ValidationException::withMessages(['so_luong' => 'Tổng số lượng lỗi vượt số lượng kiểm.']);
            }

            $id = DB::table('loi_chat_luong')->insertGetId([
                'kiem_tra_id' => $inspectionId,
                'ma_loi' => $this->nextCode('loi_chat_luong', 'ma_loi', 'L'),
                'mo_ta' => $data['mo_ta'] ?? 'Lỗi chất lượng',
                'nguyen_nhan' => $data['nguyen_nhan'] ?? null,
                'so_luong' => round($qty, 3),
                'phuong_an' => $data['phuong_an'] ?? null,
                'chi_phi' => round((float) ($data['chi_phi'] ?? 0), 2),
                'trang_thai' => $data['trang_thai'] ?? 'MO',
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            $this->recalcInspection($inspectionId);
            Lamoc::log($user, 'THEM_LOI', 'loi_chat_luong', $id, ['kiem_tra_id' => $inspectionId, 'so_luong' => $qty]);

            return [
                'message' => 'Đã ghi nhận lỗi chất lượng.',
                'defect' => (array) DB::table('loi_chat_luong')->where('id', $id)->first(),
                'inspection' => $this->inspectionDetail($inspectionId)['inspection'],
            ];
        });
    }

    public function deleteDefect(int $id, object $user): array
    {
        return DB::transaction(function () use ($id, $user) {
            $defect = DB::table('loi_chat_luong')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $defect) {
                throw ValidationException::withMessages(['id' => 'Dòng lỗi không tồn tại.']);
            }
            DB::table('loi_chat_luong')->where('id', $id)->update([
                'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            $this->recalcInspection((int) $defect->kiem_tra_id);
            Lamoc::log($user, 'XOA_LOI', 'loi_chat_luong', $id, ['kiem_tra_id' => $defect->kiem_tra_id]);

            return ['message' => 'Đã xóa dòng lỗi.'];
        });
    }

    public function recalcInspection(int $inspectionId): void
    {
        $inspection = DB::table('kiem_tra')->where('id', $inspectionId)->where('deleted', 0)->first();
        if (! $inspection) {
            return;
        }
        $kiem = (float) $inspection->so_luong_kiem;
        $loi = (float) DB::table('loi_chat_luong')->where('kiem_tra_id', $inspectionId)->where('deleted', 0)->sum('so_luong');
        $loi = min($kiem, max(0, $loi));
        $dat = max(0, $kiem - $loi);

        DB::table('kiem_tra')->where('id', $inspectionId)->update([
            'so_luong_loi' => round($loi, 3),
            'so_luong_dat' => round($dat, 3),
            'ket_qua' => $loi > 0.0001 ? 'KHONG_DAT' : 'DAT',
            'updated_date' => now(),
        ]);
    }

    public function deliveries(array $filters = []): array
    {
        $query = DB::table('ban_giao as b')
            ->leftJoin('lenh as l', 'l.id', '=', 'b.lenh_id')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'b.nguoi_nhan_id')
            ->leftJoin('kiem_tra as k', 'k.id', '=', 'b.kiem_tra_id')
            ->where('b.deleted', 0)
            ->select('b.*', 'l.ma as lenh_ma', 'l.muc_dich as lenh_muc_dich', 'u.ho_ten as nguoi_nhan_ten', 'k.ma as kiem_tra_ma')
            ->selectSub(
                DB::table('phan_bo_nghiem_thu')->selectRaw('coalesce(sum(so_luong), 0)')->whereColumn('phan_bo_nghiem_thu.ban_giao_id', 'b.id')->where('phan_bo_nghiem_thu.deleted', 0),
                'da_nghiem_thu'
            )
            ->selectSub(
                DB::table('phan_bo_nghiem_thu')->selectRaw('count(*)')->whereColumn('phan_bo_nghiem_thu.ban_giao_id', 'b.id')->where('phan_bo_nghiem_thu.deleted', 0),
                'so_dong'
            )
            ->selectSub(
                DB::table('phan_bo_nghiem_thu')->selectRaw('coalesce(sum(thanh_tien), 0)')->whereColumn('phan_bo_nghiem_thu.ban_giao_id', 'b.id')->where('phan_bo_nghiem_thu.deleted', 0),
                'gia_tri_nghiem_thu'
            )
            ->orderByDesc('b.id');

        if (! empty($filters['q'])) {
            $q = '%'.trim($filters['q']).'%';
            $query->where(function ($sub) use ($q) {
                $sub->where('b.ma', 'like', $q)->orWhere('b.ghi_chu', 'like', $q)->orWhere('l.ma', 'like', $q);
            });
        }
        foreach (['trang_thai', 'lenh_id'] as $field) {
            if (! empty($filters[$field])) {
                $query->where('b.'.$field, $field === 'lenh_id' ? (int) $filters[$field] : $filters[$field]);
            }
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('b.ngay_ban_giao', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('b.ngay_ban_giao', '<=', $filters['date_to']);
        }

        return ['rows' => $query->limit(300)->get()->map(fn ($r) => (array) $r)->all()];
    }

    public function createDelivery(array $data, object $user): array
    {
        return DB::transaction(function () use ($data, $user) {
            $lenhId = (int) ($data['lenh_id'] ?? 0);
            if (DB::table('xuong_dong')->where('lenh_id', $lenhId)->exists()) {
                throw ValidationException::withMessages(['lenh_id' => 'Bàn giao tại chi tiết đơn xưởng.']);
            }
            $work = DB::table('lenh')->where('id', $lenhId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $work) {
                throw ValidationException::withMessages(['lenh_id' => 'Lệnh sản xuất không tồn tại.']);
            }
            if ($work->trang_thai === 'HUY') {
                throw ValidationException::withMessages(['lenh_id' => 'Không thể bàn giao lệnh đã hủy.']);
            }
            $qty = (float) ($data['so_luong'] ?? 0);
            if ($qty <= 0) {
                throw ValidationException::withMessages(['so_luong' => 'Số lượng bàn giao phải lớn hơn 0.']);
            }

            $inspectionId = ! empty($data['kiem_tra_id']) ? (int) $data['kiem_tra_id'] : null;
            if ($inspectionId) {
                $inspection = DB::table('kiem_tra')->where('id', $inspectionId)->where('deleted', 0)->first();
                if (! $inspection || (int) $inspection->lenh_id !== $lenhId) {
                    throw ValidationException::withMessages(['kiem_tra_id' => 'Phiếu kiểm tra không thuộc lệnh này.']);
                }
                if ($inspection->ket_qua === 'CHO_KIEM') {
                    throw ValidationException::withMessages(['kiem_tra_id' => 'Phiếu kiểm tra chưa có kết quả.']);
                }
            }

            $allocated = (float) DB::table('lenh_nhu_cau')->where('lenh_id', $lenhId)->where('deleted', 0)->sum('so_luong_phan_bo');
            if ($allocated <= 0) {
                throw ValidationException::withMessages(['lenh_id' => 'Lệnh chưa phân bổ sản lượng để bàn giao.']);
            }
            $delivered = (float) DB::table('ban_giao')->where('lenh_id', $lenhId)->where('deleted', 0)->sum('so_luong');
            if ($qty > $allocated - $delivered + 0.0001) {
                throw ValidationException::withMessages(['so_luong' => 'Số lượng bàn giao vượt sản lượng còn lại của lệnh ('.round(max(0, $allocated - $delivered), 3).').']);
            }

            $id = DB::table('ban_giao')->insertGetId([
                'ma' => $this->nextCode('ban_giao', 'ma', 'BG'),
                'lenh_id' => $lenhId,
                'kiem_tra_id' => $inspectionId,
                'so_thu_tu' => ! empty($data['so_thu_tu']) ? (int) $data['so_thu_tu'] : null,
                'so_luong' => round($qty, 3),
                'ngay_ban_giao' => $data['ngay_ban_giao'] ?? now()->toDateString(),
                'nguoi_nhan_id' => ! empty($data['nguoi_nhan_id']) ? (int) $data['nguoi_nhan_id'] : $user->id,
                'gia_noi_bo' => round((float) ($data['gia_noi_bo'] ?? 0), 2),
                'trang_thai' => 'CHO_NGHIEM_THU',
                'ghi_chu' => $data['ghi_chu'] ?? null,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            if (! in_array($work->trang_thai, ['DONG', 'HUY'], true)) {
                DB::table('lenh')->where('id', $lenhId)->update([
                    'trang_thai' => 'CHO_NGHIEM_THU', 'updated_date' => now(), 'updated_user' => $user->id,
                ]);
            }

            Lamoc::log($user, 'TAO_BAN_GIAO', 'ban_giao', $id, ['lenh_id' => $lenhId, 'so_luong' => $qty]);

            return [
                'message' => 'Đã tạo phiếu bàn giao.',
                'delivery' => (array) DB::table('ban_giao')->where('id', $id)->first(),
            ];
        });
    }

    public function deliveryDetail(int $id): array
    {
        $delivery = DB::table('ban_giao as b')
            ->leftJoin('lenh as l', 'l.id', '=', 'b.lenh_id')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'b.nguoi_nhan_id')
            ->leftJoin('kiem_tra as k', 'k.id', '=', 'b.kiem_tra_id')
            ->where('b.id', $id)->where('b.deleted', 0)
            ->select('b.*', 'l.ma as lenh_ma', 'l.muc_dich as lenh_muc_dich', 'l.trang_thai as lenh_trang_thai',
                'u.ho_ten as nguoi_nhan_ten', 'k.ma as kiem_tra_ma', 'k.ket_qua as kiem_tra_ket_qua')
            ->first();
        if (! $delivery) {
            throw ValidationException::withMessages(['id' => 'Phiếu bàn giao không tồn tại.']);
        }

        $allocations = DB::table('phan_bo_nghiem_thu as a')
            ->leftJoin('lenh_nhu_cau as n', 'n.id', '=', 'a.lenh_nhu_cau_id')
            ->leftJoin('don_hang_san_pham as sp', 'sp.id', '=', 'n.don_hang_san_pham_id')
            ->leftJoin('san_pham as s', 's.id', '=', 'sp.san_pham_id')
            ->where('a.ban_giao_id', $id)->where('a.deleted', 0)
            ->select('a.*', 's.ma as san_pham_ma', 's.ten as san_pham_ten', 'n.so_luong_phan_bo', 'n.so_luong_da_nhan')
            ->orderBy('a.id')->get()->map(fn ($r) => (array) $r)->all();

        $openLines = DB::table('lenh_nhu_cau as n')
            ->leftJoin('don_hang_san_pham as sp', 'sp.id', '=', 'n.don_hang_san_pham_id')
            ->leftJoin('san_pham as s', 's.id', '=', 'sp.san_pham_id')
            ->where('n.lenh_id', $delivery->lenh_id)->where('n.deleted', 0)
            ->select('n.*', 's.ma as san_pham_ma', 's.ten as san_pham_ten',
                DB::raw('(n.so_luong_phan_bo - n.so_luong_da_nhan - n.so_luong_huy) as con_lai'))
            ->orderBy('n.id')->get()->map(fn ($r) => (array) $r)->all();

        $allocated = array_sum(array_column($allocations, 'so_luong'));

        return [
            'delivery' => (array) $delivery,
            'allocations' => $allocations,
            'open_lines' => $openLines,
            'da_nghiem_thu' => round($allocated, 3),
            'con_lai' => round((float) $delivery->so_luong - $allocated, 3),
            'gia_tri' => round(array_sum(array_column($allocations, 'thanh_tien')), 2),
        ];
    }

    public function acceptDelivery(int $id, array $data, object $user): array
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $delivery = DB::table('ban_giao')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $delivery) {
                throw ValidationException::withMessages(['id' => 'Phiếu bàn giao không tồn tại.']);
            }
            if ($delivery->trang_thai !== 'CHO_NGHIEM_THU') {
                throw ValidationException::withMessages(['trang_thai' => 'Phiếu bàn giao đã được xử lý.']);
            }

            if (($data['ket_qua'] ?? 'DA_NHAN') === 'TU_CHOI') {
                DB::table('ban_giao')->where('id', $id)->update([
                    'trang_thai' => 'TU_CHOI', 'ghi_chu' => $data['ghi_chu'] ?? $delivery->ghi_chu,
                    'updated_date' => now(), 'updated_user' => $user->id,
                ]);
                Lamoc::log($user, 'TU_CHOI_BAN_GIAO', 'ban_giao', $id);

                return ['message' => 'Đã từ chối nghiệm thu phiếu bàn giao.'];
            }

            $qty = (float) $delivery->so_luong;
            $price = (float) ($data['gia_ap_dung'] ?? $delivery->gia_noi_bo);
            $lines = DB::table('lenh_nhu_cau')->where('lenh_id', $delivery->lenh_id)->where('deleted', 0)
                ->orderBy('id')->lockForUpdate()->get();

            $remaining = $qty;
            $created = [];
            foreach ($lines as $line) {
                if ($remaining <= 0.0001) {
                    break;
                }
                $open = (float) $line->so_luong_phan_bo - (float) $line->so_luong_da_nhan - (float) $line->so_luong_huy;
                if ($open <= 0.0001) {
                    continue;
                }
                $take = min($open, $remaining);
                $amount = round($take * $price, 2);
                $allocationId = DB::table('phan_bo_nghiem_thu')->insertGetId([
                    'ban_giao_id' => $id,
                    'lenh_nhu_cau_id' => $line->id,
                    'so_luong' => round($take, 3),
                    'gia_ap_dung' => round($price, 2),
                    'thanh_tien' => $amount,
                    'deleted' => 0,
                    'created_date' => now(),
                    'created_user' => $user->id,
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);
                $created[] = $allocationId;

                DB::table('lenh_nhu_cau')->where('id', $line->id)->update([
                    'so_luong_da_nhan' => round((float) $line->so_luong_da_nhan + $take, 3),
                    'so_luong_da_giao' => round((float) ($line->so_luong_da_giao ?? 0) + $take, 3),
                    'updated_date' => now(), 'updated_user' => $user->id,
                ]);

                if ($line->don_hang_san_pham_id) {
                    $lineRow = DB::table('don_hang_san_pham')->where('id', $line->don_hang_san_pham_id)->first();
                    if ($lineRow) {
                        $totalReceived = (float) DB::table('lenh_nhu_cau')->where('don_hang_san_pham_id', $lineRow->id)->where('deleted', 0)->sum('so_luong_da_nhan');
                        if ($totalReceived + 0.0001 >= (float) $lineRow->so_luong) {
                            DB::table('don_hang_san_pham')->where('id', $lineRow->id)->update([
                                'trang_thai' => 'DA_GIAO', 'updated_date' => now(), 'updated_user' => $user->id,
                            ]);
                        }
                    }
                }

                $remaining = round($remaining - $take, 3);
            }

            if ($remaining > 0.0001) {
                throw ValidationException::withMessages([
                    'so_luong' => 'Sản lượng còn lại của lệnh không đủ nghiệm thu (thiếu '.$remaining.').',
                ]);
            }

            DB::table('ban_giao')->where('id', $id)->update([
                'trang_thai' => 'DA_NHAN',
                'ghi_chu' => $data['ghi_chu'] ?? $delivery->ghi_chu,
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'NGHIEM_THU_BAN_GIAO', 'ban_giao', $id, ['so_dong' => count($created), 'so_luong' => $qty]);

            return [
                'message' => 'Đã nghiệm thu '.$qty.' sản phẩm vào '.count($created).' dòng nhu cầu.',
                'delivery' => (array) DB::table('ban_giao')->where('id', $id)->first(),
                'allocations' => count($created),
            ];
        });
    }

    public function incidents(array $filters = []): array
    {
        $query = DB::table('phat_sinh as p')
            ->leftJoin('lenh as l', 'l.id', '=', 'p.lenh_id')
            ->leftJoin('khach_hang as k', 'k.id', '=', 'p.khach_hang_id')
            ->where('p.deleted', 0)
            ->select('p.*', 'l.ma as lenh_ma', 'l.muc_dich as lenh_muc_dich', 'k.ma as khach_hang_ma', 'k.ten as khach_hang_ten')
            ->selectSub(
                DB::table('phan_bo_trach_nhiem')->selectRaw('count(*)')->whereColumn('phan_bo_trach_nhiem.phat_sinh_id', 'p.id')->where('phan_bo_trach_nhiem.deleted', 0),
                'so_trach_nhiem'
            )
            ->selectSub(
                DB::table('phan_bo_trach_nhiem')->selectRaw('coalesce(sum(so_tien), 0)')->whereColumn('phan_bo_trach_nhiem.phat_sinh_id', 'p.id')->where('phan_bo_trach_nhiem.deleted', 0),
                'tien_trach_nhiem'
            )
            ->selectSub(
                DB::table('phan_bo_trach_nhiem')->selectRaw('coalesce(sum(ty_le), 0)')->whereColumn('phan_bo_trach_nhiem.phat_sinh_id', 'p.id')->where('phan_bo_trach_nhiem.deleted', 0),
                'ty_le_trach_nhiem'
            )
            ->orderByDesc('p.id');

        if (! empty($filters['q'])) {
            $q = '%'.trim($filters['q']).'%';
            $query->where(function ($sub) use ($q) {
                $sub->where('p.ma', 'like', $q)->orWhere('p.mo_ta', 'like', $q)
                    ->orWhere('p.nguyen_nhan', 'like', $q)->orWhere('l.ma', 'like', $q);
            });
        }
        foreach (['loai', 'trang_thai', 'lenh_id'] as $field) {
            if (! empty($filters[$field])) {
                $query->where('p.'.$field, $field === 'lenh_id' ? (int) $filters[$field] : $filters[$field]);
            }
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('p.ngay_mo', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('p.ngay_mo', '<=', $filters['date_to']);
        }

        return ['rows' => $query->limit(300)->get()->map(fn ($r) => (array) $r)->all()];
    }

    public function incidentDetail(int $id): array
    {
        $incident = DB::table('phat_sinh as p')
            ->leftJoin('lenh as l', 'l.id', '=', 'p.lenh_id')
            ->leftJoin('khach_hang as k', 'k.id', '=', 'p.khach_hang_id')
            ->where('p.id', $id)->where('p.deleted', 0)
            ->select('p.*', 'l.ma as lenh_ma', 'l.muc_dich as lenh_muc_dich', 'k.ma as khach_hang_ma', 'k.ten as khach_hang_ten')
            ->first();
        if (! $incident) {
            throw ValidationException::withMessages(['id' => 'Phát sinh không tồn tại.']);
        }

        $responsibilities = DB::table('phan_bo_trach_nhiem')->where('phat_sinh_id', $id)->where('deleted', 0)
            ->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

        $cost = DB::table('chi_phi')->where('deleted', 0)->where('nguon_chung_tu', 'Phat sinh '.$incident->ma)->first();

        return [
            'incident' => (array) $incident,
            'responsibilities' => $responsibilities,
            'tong_ty_le' => round(array_sum(array_column($responsibilities, 'ty_le')), 2),
            'tong_tien' => round(array_sum(array_column($responsibilities, 'so_tien')), 2),
            'chi_phi' => $cost ? (array) $cost : null,
        ];
    }

    public function saveIncident(array $data, object $user, ?int $id = null): array
    {
        return DB::transaction(function () use ($data, $user, $id) {
            $lenhId = ! empty($data['lenh_id']) ? (int) $data['lenh_id'] : null;
            if ($lenhId && ! DB::table('lenh')->where('id', $lenhId)->where('deleted', 0)->exists()) {
                throw ValidationException::withMessages(['lenh_id' => 'Lệnh sản xuất không tồn tại.']);
            }
            $moTa = trim((string) ($data['mo_ta'] ?? ''));
            if ($moTa === '') {
                throw ValidationException::withMessages(['mo_ta' => 'Cần mô tả phát sinh.']);
            }
            $loai = $data['loai'] ?? 'LAM_LAI';
            if (! array_key_exists($loai, Lamoc::config('option_sets.incident', []))) {
                throw ValidationException::withMessages(['loai' => 'Loại phát sinh không hợp lệ.']);
            }
            $chiPhi = (float) ($data['chi_phi'] ?? 0);
            if ($chiPhi < 0) {
                throw ValidationException::withMessages(['chi_phi' => 'Chi phí không được âm.']);
            }

            $payload = [
                'loai' => $loai,
                'lenh_id' => $lenhId,
                'khach_hang_id' => ! empty($data['khach_hang_id']) ? (int) $data['khach_hang_id'] : null,
                'mo_ta' => $moTa,
                'nguyen_nhan' => $data['nguyen_nhan'] ?? null,
                'chi_phi' => round($chiPhi, 2),
                'ngay_mo' => $data['ngay_mo'] ?? now()->toDateString(),
                'updated_date' => now(),
                'updated_user' => $user->id,
            ];

            if ($id) {
                $existing = DB::table('phat_sinh')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
                if (! $existing) {
                    throw ValidationException::withMessages(['id' => 'Phát sinh không tồn tại.']);
                }
                if ($existing->trang_thai === 'DONG') {
                    throw ValidationException::withMessages(['trang_thai' => 'Phát sinh đã đóng, không thể sửa.']);
                }
                DB::table('phat_sinh')->where('id', $id)->update($payload);
                $incidentId = $id;
                $message = 'Đã cập nhật phát sinh.';
            } else {
                $payload['ma'] = $this->nextCode('phat_sinh', 'ma', 'PS');
                $payload['trang_thai'] = 'MO';
                $payload['deleted'] = 0;
                $payload['created_date'] = now();
                $payload['created_user'] = $user->id;
                $incidentId = DB::table('phat_sinh')->insertGetId($payload);
                $message = 'Đã ghi nhận phát sinh.';
            }

            Lamoc::log($user, $id ? 'SUA_PHAT_SINH' : 'TAO_PHAT_SINH', 'phat_sinh', $incidentId, [
                'loai' => $loai, 'chi_phi' => $chiPhi,
            ]);

            return [
                'message' => $message,
                'incident' => $this->incidentDetail($incidentId)['incident'],
            ];
        });
    }

    public function addResponsibility(int $incidentId, array $data, object $user): array
    {
        return DB::transaction(function () use ($incidentId, $data, $user) {
            $incident = DB::table('phat_sinh')->where('id', $incidentId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $incident) {
                throw ValidationException::withMessages(['id' => 'Phát sinh không tồn tại.']);
            }
            if ($incident->trang_thai === 'DONG') {
                throw ValidationException::withMessages(['trang_thai' => 'Phát sinh đã đóng, không thể phân bổ trách nhiệm.']);
            }

            $tyLe = (float) ($data['ty_le'] ?? 0);
            $soTien = (float) ($data['so_tien'] ?? 0);
            if ($tyLe <= 0) {
                throw ValidationException::withMessages(['ty_le' => 'Tỷ lệ phải lớn hơn 0.']);
            }
            if ($soTien < 0) {
                throw ValidationException::withMessages(['so_tien' => 'Số tiền không được âm.']);
            }

            $currentTyLe = (float) DB::table('phan_bo_trach_nhiem')->where('phat_sinh_id', $incidentId)->where('deleted', 0)->sum('ty_le');
            if ($currentTyLe + $tyLe > 100.0001) {
                throw ValidationException::withMessages(['ty_le' => 'Tổng tỷ lệ trách nhiệm vượt 100%.']);
            }
            if ((float) $incident->chi_phi > 0) {
                $currentTien = (float) DB::table('phan_bo_trach_nhiem')->where('phat_sinh_id', $incidentId)->where('deleted', 0)->sum('so_tien');
                if ($currentTien + $soTien > (float) $incident->chi_phi + 0.0001) {
                    throw ValidationException::withMessages(['so_tien' => 'Tổng số tiền trách nhiệm vượt chi phí phát sinh.']);
                }
            }

            $benChiu = $data['ben_chiu'] ?? 'XUONG';
            if (! array_key_exists($benChiu, Lamoc::config('option_sets.responsibility', []))) {
                throw ValidationException::withMessages(['ben_chiu' => 'Bên chịu trách nhiệm không hợp lệ.']);
            }

            $id = DB::table('phan_bo_trach_nhiem')->insertGetId([
                'phat_sinh_id' => $incidentId,
                'ben_chiu' => $benChiu,
                'ty_le' => round($tyLe, 2),
                'so_tien' => round($soTien, 2),
                'can_cu' => $data['can_cu'] ?? null,
                'trang_thai' => $data['trang_thai'] ?? 'DE_XUAT',
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            Lamoc::log($user, 'THEM_TRACH_NHIEM', 'phan_bo_trach_nhiem', $id, [
                'phat_sinh_id' => $incidentId, 'ty_le' => $tyLe, 'so_tien' => $soTien,
            ]);

            return [
                'message' => 'Đã ghi nhận trách nhiệm chi phí.',
                'responsibility' => (array) DB::table('phan_bo_trach_nhiem')->where('id', $id)->first(),
            ];
        });
    }

    public function deleteResponsibility(int $id, object $user): array
    {
        return DB::transaction(function () use ($id, $user) {
            $row = DB::table('phan_bo_trach_nhiem')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $row) {
                throw ValidationException::withMessages(['id' => 'Dòng trách nhiệm không tồn tại.']);
            }
            $incident = DB::table('phat_sinh')->where('id', $row->phat_sinh_id)->first();
            if ($incident && $incident->trang_thai === 'DONG') {
                throw ValidationException::withMessages(['trang_thai' => 'Phát sinh đã đóng, không thể xóa trách nhiệm.']);
            }
            DB::table('phan_bo_trach_nhiem')->where('id', $id)->update([
                'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'XOA_TRACH_NHIEM', 'phan_bo_trach_nhiem', $id);

            return ['message' => 'Đã xóa dòng trách nhiệm.'];
        });
    }

    public function closeIncident(int $id, object $user): array
    {
        return DB::transaction(function () use ($id, $user) {
            $incident = DB::table('phat_sinh')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $incident) {
                throw ValidationException::withMessages(['id' => 'Phát sinh không tồn tại.']);
            }
            if ($incident->trang_thai === 'DONG') {
                throw ValidationException::withMessages(['trang_thai' => 'Phát sinh đã đóng.']);
            }

            $rows = DB::table('phan_bo_trach_nhiem')->where('phat_sinh_id', $id)->where('deleted', 0)->get();
            if ($rows->isEmpty()) {
                throw ValidationException::withMessages(['responsibilities' => 'Cần phân bổ trách nhiệm trước khi đóng phát sinh.']);
            }
            $tongTyLe = (float) $rows->sum('ty_le');
            $tongTien = (float) $rows->sum('so_tien');
            if (abs($tongTyLe - 100) > 0.01) {
                throw ValidationException::withMessages(['ty_le' => 'Tổng tỷ lệ trách nhiệm phải bằng 100% (hiện '.$tongTyLe.'%).']);
            }
            if ((float) $incident->chi_phi > 0 && abs($tongTien - (float) $incident->chi_phi) > 0.01) {
                throw ValidationException::withMessages(['so_tien' => 'Tổng số tiền trách nhiệm phải bằng chi phí phát sinh ('.Lamoc::money($incident->chi_phi).').']);
            }

            DB::table('phat_sinh')->where('id', $id)->update([
                'trang_thai' => 'DONG',
                'ngay_dong' => now()->toDateString(),
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);

            $cost = null;
            if ((float) $incident->chi_phi > 0) {
                $cost = DB::table('chi_phi')->where('deleted', 0)->where('nguon_chung_tu', 'Phat sinh '.$incident->ma)->first();
                if (! $cost) {
                    $ky = now()->format('Y-m');
                    $closed = DB::table('ky_ke_toan')->where('ma', $ky)->where('trang_thai', 'DA_CHOT')->exists();
                    if (! $closed) {
                        $costId = DB::table('chi_phi')->insertGetId([
                            'ma' => $this->nextCode('chi_phi', 'ma', 'CP'),
                            'loai_chi_phi' => 'PHAT_SINH',
                            'doi_tuong' => $incident->lenh_id ? 'LENH' : 'KHAC',
                            'doi_tuong_id' => $incident->lenh_id,
                            'so_tien' => round((float) $incident->chi_phi, 2),
                            'ky' => $ky,
                            'ngay_ghi_nhan' => now()->toDateString(),
                            'nguon_chung_tu' => 'Phat sinh '.$incident->ma,
                            'ghi_chu' => 'Tự động từ phát sinh '.$incident->ma,
                            'trang_thai' => 'DA_DUYET',
                            'ngay_duyet' => now()->toDateString(),
                            'nguoi_duyet_id' => $user->id,
                            'deleted' => 0,
                            'created_date' => now(),
                            'created_user' => $user->id,
                            'updated_date' => now(),
                            'updated_user' => $user->id,
                        ]);
                        $cost = DB::table('chi_phi')->where('id', $costId)->first();
                    }
                }
            }

            Lamoc::log($user, 'DONG_PHAT_SINH', 'phat_sinh', $id, [
                'ty_le' => $tongTyLe, 'so_tien' => $tongTien, 'chi_phi_id' => $cost->id ?? null,
            ]);

            return [
                'message' => 'Đã đóng phát sinh và ghi nhận chi phí.',
                'incident' => $this->incidentDetail($id)['incident'],
                'chi_phi' => $cost ? (array) $cost : null,
            ];
        });
    }

    protected function scalar($query): float
    {
        $row = $query->first();

        return (float) ($row->v ?? 0);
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
