<?php

namespace App\Services;

use App\Support\Lamoc;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Nghiệp vụ tài chính & chi phí (Module 8).
 * Chi phí → duyệt → phân bổ về lệnh; khóa kỳ kế toán và bộ chỉ số KPI.
 */
class FinanceService
{
    public function stats(?string $month = null): array
    {
        $month = $month ?: now()->format('Y-m');
        $start = $month.'-01';
        $end = Carbon::parse($start)->endOfMonth()->toDateString();

        $base = DB::table('chi_phi')->where('deleted', 0);
        $inMonth = (clone $base)->where('ky', $month);

        $kpis = $this->kpiRows();
        $alerts = array_filter($kpis, fn ($k) => ! empty($k['canh_bao']));

        return [
            'thang' => $month,
            'chi_phi_thang' => round((float) (clone $inMonth)->sum('so_tien'), 2),
            'chi_phi_da_duyet' => round((float) (clone $inMonth)->where('trang_thai', 'DA_DUYET')->sum('so_tien'), 2),
            'chi_phi_cho_duyet' => (clone $inMonth)->whereIn('trang_thai', ['NHAP', 'CHO_DUYET'])->count(),
            'chi_phi_nhap' => (clone $inMonth)->where('trang_thai', 'NHAP')->count(),
            'chi_phi_tu_choi' => (clone $inMonth)->where('trang_thai', 'TU_CHOI')->count(),
            'tong_chi_phi' => round((float) (clone $base)->sum('so_tien'), 2),
            'da_phan_bo' => round((float) DB::table('phan_bo_chi_phi')->where('deleted', 0)->sum('so_tien'), 2),
            'so_lenh_phan_bo' => DB::table('phan_bo_chi_phi')->where('deleted', 0)->distinct()->count('lenh_id'),
            'ky_mo' => DB::table('ky_ke_toan')->where('deleted', 0)->where('trang_thai', 'MO')->count(),
            'ky_chot' => DB::table('ky_ke_toan')->where('deleted', 0)->where('trang_thai', 'DA_CHOT')->count(),
            'kpi' => count($kpis),
            'kpi_canh_bao' => count($alerts),
            'kpi_alerts' => array_values($alerts),
            'chi_phi_thang_ghi_nhan' => round((float) (clone $base)->whereBetween('ngay_ghi_nhan', [$start, $end])->sum('so_tien'), 2),
        ];
    }

    public function lookups(): array
    {
        return [
            'work_orders' => DB::table('lenh as l')
                ->leftJoin('don_hang as d', 'd.id', '=', 'l.don_hang_id')
                ->where('l.deleted', 0)->whereNotIn('l.trang_thai', ['HUY'])
                ->orderByDesc('l.id')
                ->get(['l.id', 'l.ma', 'l.muc_dich', 'l.trang_thai', 'd.ma as don_hang_ma'])
                ->map(fn ($r) => (array) $r)->all(),
            'periods' => DB::table('ky_ke_toan')->where('deleted', 0)->orderByDesc('ma')
                ->get(['id', 'ma', 'loai_ky', 'trang_thai', 'ngay_bat_dau', 'ngay_ket_thuc'])
                ->map(fn ($r) => (array) $r)->all(),
            'users' => DB::table('tai_khoan')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
                ->orderBy('ho_ten')->get(['id', 'ten_dang_nhap', 'ho_ten'])->map(fn ($r) => (array) $r)->all(),
            'costs' => DB::table('chi_phi')->where('deleted', 0)->where('trang_thai', 'DA_DUYET')
                ->orderByDesc('id')->get(['id', 'ma', 'loai_chi_phi', 'so_tien', 'ky'])->map(fn ($r) => (array) $r)->all(),
        ];
    }

    public function costs(array $filters = []): array
    {
        $query = DB::table('chi_phi as c')
            ->leftJoin('lenh as l', 'l.id', '=', 'c.doi_tuong_id')
            ->where('c.deleted', 0)
            ->select('c.*')
            ->selectRaw("case when c.doi_tuong = 'LENH' then l.ma else null end as lenh_ma")
            ->selectSub(
                DB::table('phan_bo_chi_phi')->selectRaw('coalesce(sum(so_tien), 0)')->whereColumn('phan_bo_chi_phi.chi_phi_id', 'c.id')->where('phan_bo_chi_phi.deleted', 0),
                'da_phan_bo'
            )
            ->selectSub(
                DB::table('phan_bo_chi_phi')->selectRaw('count(*)')->whereColumn('phan_bo_chi_phi.chi_phi_id', 'c.id')->where('phan_bo_chi_phi.deleted', 0),
                'so_dong_phan_bo'
            )
            ->orderByDesc('c.id');

        if (! empty($filters['q'])) {
            $q = '%'.trim($filters['q']).'%';
            $query->where(function ($sub) use ($q) {
                $sub->where('c.ma', 'like', $q)->orWhere('c.loai_chi_phi', 'like', $q)
                    ->orWhere('c.nguon_chung_tu', 'like', $q)->orWhere('c.ghi_chu', 'like', $q)
                    ->orWhere('l.ma', 'like', $q);
            });
        }
        foreach (['trang_thai', 'ky', 'loai_chi_phi', 'doi_tuong'] as $field) {
            if (! empty($filters[$field])) {
                $query->where('c.'.$field, $filters[$field]);
            }
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('c.ngay_ghi_nhan', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('c.ngay_ghi_nhan', '<=', $filters['date_to']);
        }

        $rows = $query->limit(300)->get()->map(function ($r) {
            $row = (array) $r;
            $row['con_lai'] = round((float) $row['so_tien'] - (float) $row['da_phan_bo'], 2);

            return $row;
        })->all();

        return ['rows' => $rows];
    }

    public function costDetail(int $id): array
    {
        $cost = DB::table('chi_phi as c')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'c.nguoi_duyet_id')
            ->where('c.id', $id)->where('c.deleted', 0)
            ->select('c.*', 'u.ho_ten as nguoi_duyet_ten')
            ->first();
        if (! $cost) {
            throw ValidationException::withMessages(['id' => 'Khoản chi phí không tồn tại.']);
        }

        $allocations = DB::table('phan_bo_chi_phi as a')
            ->leftJoin('lenh as l', 'l.id', '=', 'a.lenh_id')
            ->where('a.chi_phi_id', $id)->where('a.deleted', 0)
            ->select('a.*', 'l.ma as lenh_ma', 'l.muc_dich as lenh_muc_dich')
            ->orderBy('a.id')->get()->map(fn ($r) => (array) $r)->all();

        return [
            'cost' => (array) $cost,
            'allocations' => $allocations,
            'da_phan_bo' => round(array_sum(array_column($allocations, 'so_tien')), 2),
            'ty_le_phan_bo' => round(array_sum(array_column($allocations, 'ty_le')), 2),
            'con_lai' => round((float) $cost->so_tien - array_sum(array_column($allocations, 'so_tien')), 2),
            'period_locked' => $this->periodLocked($cost->ky),
        ];
    }

    public function saveCost(array $data, object $user, ?int $id = null): array
    {
        return DB::transaction(function () use ($data, $user, $id) {
            $loai = trim((string) ($data['loai_chi_phi'] ?? ''));
            if ($loai === '') {
                throw ValidationException::withMessages(['loai_chi_phi' => 'Cần nhập loại chi phí.']);
            }
            $soTien = (float) ($data['so_tien'] ?? 0);
            if ($soTien <= 0) {
                throw ValidationException::withMessages(['so_tien' => 'Số tiền phải lớn hơn 0.']);
            }
            $doiTuong = $data['doi_tuong'] ?? null;
            if ($doiTuong && ! array_key_exists($doiTuong, Lamoc::config('option_sets.cost_object', []))) {
                throw ValidationException::withMessages(['doi_tuong' => 'Đối tượng chi phí không hợp lệ.']);
            }
            $doiTuongId = ! empty($data['doi_tuong_id']) ? (int) $data['doi_tuong_id'] : null;
            if (in_array($doiTuong, ['LENH', 'DON_HANG', 'SAN_PHAM'], true)) {
                if (! $doiTuongId) {
                    throw ValidationException::withMessages(['doi_tuong_id' => 'Cần chọn đối tượng cụ thể cho loại chi phí này.']);
                }
                $table = ['LENH' => 'lenh', 'DON_HANG' => 'don_hang', 'SAN_PHAM' => 'san_pham'][$doiTuong];
                if (! DB::table($table)->where('id', $doiTuongId)->where('deleted', 0)->exists()) {
                    throw ValidationException::withMessages(['doi_tuong_id' => 'Đối tượng chi phí không tồn tại.']);
                }
            } else {
                $doiTuongId = null;
            }

            $ky = trim((string) ($data['ky'] ?? now()->format('Y-m')));
            if (! preg_match('/^\d{4}-\d{2}$/', $ky)) {
                throw ValidationException::withMessages(['ky' => 'Kỳ phải có định dạng YYYY-MM.']);
            }
            $this->assertPeriodOpen($ky);
            $this->ensurePeriod($ky, $user);

            $payload = [
                'loai_chi_phi' => $loai,
                'doi_tuong' => $doiTuong,
                'doi_tuong_id' => $doiTuongId,
                'so_tien' => round($soTien, 2),
                'ky' => $ky,
                'ngay_ghi_nhan' => $data['ngay_ghi_nhan'] ?? now()->toDateString(),
                'nguon_chung_tu' => $data['nguon_chung_tu'] ?? null,
                'ghi_chu' => $data['ghi_chu'] ?? null,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ];

            if ($id) {
                $existing = DB::table('chi_phi')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
                if (! $existing) {
                    throw ValidationException::withMessages(['id' => 'Khoản chi phí không tồn tại.']);
                }
                $this->assertCostEditable($id);
                $allocated = (float) DB::table('phan_bo_chi_phi')->where('chi_phi_id', $id)->where('deleted', 0)->sum('so_tien');
                if ($allocated - 0.01 > $soTien) {
                    throw ValidationException::withMessages(['so_tien' => 'Số tiền nhỏ hơn tổng đã phân bổ ('.Lamoc::money($allocated).').']);
                }
                if ($existing->trang_thai === 'TU_CHOI') {
                    $payload['trang_thai'] = 'NHAP';
                }
                DB::table('chi_phi')->where('id', $id)->update($payload);
                $costId = $id;
                $message = 'Đã cập nhật khoản chi phí.';
            } else {
                $payload['ma'] = $this->nextCode('chi_phi', 'ma', 'CP');
                $payload['trang_thai'] = 'NHAP';
                $payload['deleted'] = 0;
                $payload['created_date'] = now();
                $payload['created_user'] = $user->id;
                $costId = DB::table('chi_phi')->insertGetId($payload);
                $message = 'Đã ghi nhận khoản chi phí.';
            }

            Lamoc::log($user, $id ? 'SUA_CHI_PHI' : 'TAO_CHI_PHI', 'chi_phi', $costId, [
                'loai' => $loai, 'so_tien' => $soTien, 'ky' => $ky,
            ]);

            return [
                'message' => $message,
                'cost' => (array) DB::table('chi_phi')->where('id', $costId)->first(),
            ];
        });
    }

    public function deleteCost(int $id, object $user): array
    {
        return DB::transaction(function () use ($id, $user) {
            $cost = DB::table('chi_phi')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $cost) {
                throw ValidationException::withMessages(['id' => 'Khoản chi phí không tồn tại.']);
            }
            $this->assertCostEditable($id);
            $allocated = (float) DB::table('phan_bo_chi_phi')->where('chi_phi_id', $id)->where('deleted', 0)->sum('so_tien');
            if ($allocated > 0.0001) {
                throw ValidationException::withMessages(['id' => 'Khoản chi phí đã phân bổ, không thể xóa.']);
            }
            DB::table('chi_phi')->where('id', $id)->update([
                'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'XOA_CHI_PHI', 'chi_phi', $id, ['so_tien' => $cost->so_tien]);

            return ['message' => 'Đã xóa khoản chi phí.'];
        });
    }

    public function submitCost(int $id, object $user): array
    {
        return DB::transaction(function () use ($id, $user) {
            $cost = DB::table('chi_phi')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $cost) {
                throw ValidationException::withMessages(['id' => 'Khoản chi phí không tồn tại.']);
            }
            $this->assertPeriodOpen($cost->ky);
            if ($cost->trang_thai === 'DA_DUYET') {
                throw ValidationException::withMessages(['trang_thai' => 'Chi phí đã duyệt.']);
            }
            DB::table('chi_phi')->where('id', $id)->update([
                'trang_thai' => 'CHO_DUYET', 'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'TRINH_DUYET_CHI_PHI', 'chi_phi', $id);

            return ['message' => 'Đã trình duyệt khoản chi phí.', 'cost' => (array) DB::table('chi_phi')->where('id', $id)->first()];
        });
    }

    public function approveCost(int $id, object $user): array
    {
        return DB::transaction(function () use ($id, $user) {
            $cost = DB::table('chi_phi')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $cost) {
                throw ValidationException::withMessages(['id' => 'Khoản chi phí không tồn tại.']);
            }
            $this->assertPeriodOpen($cost->ky);
            if ($cost->trang_thai === 'DA_DUYET') {
                throw ValidationException::withMessages(['trang_thai' => 'Chi phí đã được duyệt.']);
            }
            if ($cost->trang_thai === 'TU_CHOI') {
                throw ValidationException::withMessages(['trang_thai' => 'Chi phí đã bị từ chối, cần sửa trước khi duyệt.']);
            }
            DB::table('chi_phi')->where('id', $id)->update([
                'trang_thai' => 'DA_DUYET',
                'ngay_duyet' => now()->toDateString(),
                'nguoi_duyet_id' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'DUYET_CHI_PHI', 'chi_phi', $id, ['so_tien' => $cost->so_tien]);

            return ['message' => 'Đã duyệt khoản chi phí.', 'cost' => (array) DB::table('chi_phi')->where('id', $id)->first()];
        });
    }

    public function rejectCost(int $id, array $data, object $user): array
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $cost = DB::table('chi_phi')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $cost) {
                throw ValidationException::withMessages(['id' => 'Khoản chi phí không tồn tại.']);
            }
            $this->assertPeriodOpen($cost->ky);
            if ($cost->trang_thai === 'DA_DUYET') {
                throw ValidationException::withMessages(['trang_thai' => 'Không thể từ chối chi phí đã duyệt.']);
            }
            DB::table('chi_phi')->where('id', $id)->update([
                'trang_thai' => 'TU_CHOI',
                'ghi_chu' => $data['ly_do'] ?? $cost->ghi_chu,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'TU_CHOI_CHI_PHI', 'chi_phi', $id, ['ly_do' => $data['ly_do'] ?? null]);

            return ['message' => 'Đã từ chối khoản chi phí.', 'cost' => (array) DB::table('chi_phi')->where('id', $id)->first()];
        });
    }

    public function allocateCost(int $id, array $rows, object $user): array
    {
        return DB::transaction(function () use ($id, $rows, $user) {
            $cost = DB::table('chi_phi')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $cost) {
                throw ValidationException::withMessages(['id' => 'Khoản chi phí không tồn tại.']);
            }
            $this->assertPeriodOpen($cost->ky);
            if ($cost->trang_thai !== 'DA_DUYET') {
                throw ValidationException::withMessages(['trang_thai' => 'Chỉ phân bổ khoản chi phí đã duyệt.']);
            }

            $prepared = [];
            $sumTien = 0.0;
            $sumTyLe = 0.0;
            foreach ($rows as $row) {
                $lenhId = (int) ($row['lenh_id'] ?? 0);
                $soTien = (float) ($row['so_tien'] ?? 0);
                if (! $lenhId && $soTien <= 0) {
                    continue;
                }
                if (! $lenhId) {
                    throw ValidationException::withMessages(['rows' => 'Thiếu lệnh sản xuất cho dòng phân bổ.']);
                }
                if (! DB::table('lenh')->where('id', $lenhId)->where('deleted', 0)->exists()) {
                    throw ValidationException::withMessages(['rows' => 'Lệnh sản xuất #'.$lenhId.' không tồn tại.']);
                }
                if ($soTien < 0) {
                    throw ValidationException::withMessages(['rows' => 'Số tiền phân bổ không được âm.']);
                }
                $tyLe = (float) ($row['ty_le'] ?? 0);
                if ($tyLe <= 0 && (float) $cost->so_tien > 0) {
                    $tyLe = round($soTien / (float) $cost->so_tien * 100, 2);
                }
                $sumTien += $soTien;
                $sumTyLe += $tyLe;
                $prepared[] = [
                    'chi_phi_id' => $id,
                    'lenh_id' => $lenhId,
                    'khoan_chi_phi' => $row['khoan_chi_phi'] ?? $cost->loai_chi_phi,
                    'so_tien' => round($soTien, 2),
                    'ty_le' => round($tyLe, 2),
                    'tieu_thuc' => $row['tieu_thuc'] ?? 'Theo lệnh',
                    'dien_giai' => $row['dien_giai'] ?? null,
                    'deleted' => 0,
                    'created_date' => now(),
                    'created_user' => $user->id,
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ];
            }

            if (! $prepared) {
                throw ValidationException::withMessages(['rows' => 'Cần ít nhất một dòng phân bổ có số tiền.']);
            }
            if ($sumTien > (float) $cost->so_tien + 0.01) {
                throw ValidationException::withMessages(['rows' => 'Tổng phân bổ vượt số tiền chi phí.']);
            }
            if ($sumTyLe > 100.01) {
                throw ValidationException::withMessages(['rows' => 'Tổng tỷ lệ phân bổ vượt 100%.']);
            }

            DB::table('phan_bo_chi_phi')->where('chi_phi_id', $id)->where('deleted', 0)->update([
                'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            foreach ($prepared as $line) {
                DB::table('phan_bo_chi_phi')->insert($line);
            }

            Lamoc::log($user, 'PHAN_BO_CHI_PHI', 'chi_phi', $id, ['so_dong' => count($prepared), 'so_tien' => $sumTien]);

            return [
                'message' => 'Đã phân bổ chi phí cho '.count($prepared).' dòng lệnh.',
                'allocations' => DB::table('phan_bo_chi_phi')->where('chi_phi_id', $id)->where('deleted', 0)
                    ->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
                'da_phan_bo' => round($sumTien, 2),
            ];
        });
    }

    public function closePeriod(int $id, object $user): array
    {
        return DB::transaction(function () use ($id, $user) {
            $period = DB::table('ky_ke_toan')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $period) {
                throw ValidationException::withMessages(['id' => 'Kỳ kế toán không tồn tại.']);
            }
            if ($period->trang_thai === 'DA_CHOT') {
                throw ValidationException::withMessages(['trang_thai' => 'Kỳ đã được chốt.']);
            }
            $pending = DB::table('chi_phi')->where('deleted', 0)->where('ky', $period->ma)
                ->whereIn('trang_thai', ['NHAP', 'CHO_DUYET'])->count();
            if ($pending > 0) {
                throw ValidationException::withMessages(['trang_thai' => 'Còn '.$pending.' chi phí chưa duyệt trong kỳ, không thể chốt.']);
            }
            DB::table('ky_ke_toan')->where('id', $id)->update([
                'trang_thai' => 'DA_CHOT',
                'ngay_chot' => now()->toDateString(),
                'nguoi_chot_id' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'CHOT_KY', 'ky_ke_toan', $id, ['ky' => $period->ma]);

            return ['message' => 'Đã chốt kỳ '.$period->ma.'.', 'period' => (array) DB::table('ky_ke_toan')->where('id', $id)->first()];
        });
    }

    public function reopenPeriod(int $id, object $user): array
    {
        return DB::transaction(function () use ($id, $user) {
            $period = DB::table('ky_ke_toan')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $period) {
                throw ValidationException::withMessages(['id' => 'Kỳ kế toán không tồn tại.']);
            }
            if ($period->trang_thai !== 'DA_CHOT') {
                throw ValidationException::withMessages(['trang_thai' => 'Kỳ đang mở.']);
            }
            $laterClosed = DB::table('ky_ke_toan')->where('deleted', 0)->where('trang_thai', 'DA_CHOT')
                ->where('ma', '>', $period->ma)->exists();
            if ($laterClosed) {
                throw ValidationException::withMessages(['trang_thai' => 'Còn kỳ sau đã chốt. Mở lại kỳ sau trước.']);
            }
            DB::table('ky_ke_toan')->where('id', $id)->update([
                'trang_thai' => 'MO',
                'ngay_chot' => null,
                'nguoi_chot_id' => null,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'MO_LAI_KY', 'ky_ke_toan', $id, ['ky' => $period->ma]);

            return ['message' => 'Đã mở lại kỳ '.$period->ma.'.', 'period' => (array) DB::table('ky_ke_toan')->where('id', $id)->first()];
        });
    }

    public function kpiRows(): array
    {
        $rows = DB::table('kpi')->where('deleted', 0)->orderBy('ma')->get();
        $result = [];
        foreach ($rows as $row) {
            $row = (array) $row;
            // Mã sinh mới chỉ định danh; các bản ghi cũ có thể dùng mã làm công thức.
            $formula = array_key_exists($row['cong_thuc'] ?? '', config('lamoc.option_sets.kpi_formula'))
                ? $row['cong_thuc'] : $row['ma'];
            $value = $this->computeKpi($formula);
            $direction = $this->kpiDirection($formula);
            $threshold = $row['nguong_canh_bao'] !== null ? (float) $row['nguong_canh_bao'] : null;
            $alert = false;
            if ($value !== null && $threshold !== null) {
                $alert = $direction === 'CAO_XAU' ? $value > $threshold : $value < $threshold;
            }
            $row['gia_tri'] = $value !== null ? round($value, 2) : null;
            $row['huong'] = $direction;
            $row['canh_bao'] = $alert;
            $result[] = $row;
        }

        return $result;
    }

    public function assertPeriodOpen(?string $ky): void
    {
        if (! $ky) {
            return;
        }
        if ($this->periodLocked($ky)) {
            throw ValidationException::withMessages(['ky' => 'Kỳ '.$ky.' đã chốt, không thể thay đổi chi phí.']);
        }
    }

    public function assertCostEditable(int $id): void
    {
        $cost = DB::table('chi_phi')->where('id', $id)->where('deleted', 0)->first();
        if (! $cost) {
            throw ValidationException::withMessages(['id' => 'Khoản chi phí không tồn tại.']);
        }
        if ($cost->trang_thai === 'DA_DUYET') {
            throw ValidationException::withMessages(['trang_thai' => 'Chi phí đã duyệt là bất biến, không thể sửa hoặc xóa.']);
        }
        $this->assertPeriodOpen($cost->ky);
    }

    public function periodLocked(?string $ky): bool
    {
        if (! $ky) {
            return false;
        }

        return DB::table('ky_ke_toan')->where('ma', $ky)->where('trang_thai', 'DA_CHOT')->where('deleted', 0)->exists();
    }

    public function ensurePeriod(string $ky, object $user): void
    {
        if (DB::table('ky_ke_toan')->where('ma', $ky)->exists()) {
            return;
        }
        $start = Carbon::parse($ky.'-01');
        DB::table('ky_ke_toan')->insert([
            'ma' => $ky,
            'loai_ky' => 'THANG',
            'ngay_bat_dau' => $start->copy()->startOfMonth()->toDateString(),
            'ngay_ket_thuc' => $start->copy()->endOfMonth()->toDateString(),
            'trang_thai' => 'MO',
            'deleted' => 0,
            'created_date' => now(),
            'created_user' => $user->id,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
    }

    protected function nextCode(string $table, string $column, string $prefix): string
    {
        $codes = DB::table($table)->where($column, 'like', $prefix.'%')->pluck($column)->all();
        $seq = 1;
        foreach ($codes as $code) {
            $seq = max($seq, (int) substr((string) $code, strlen($prefix)) + 1);
        }

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    protected function computeKpi(string $code): ?float
    {
        return match (strtoupper(trim($code))) {
            'TY_LE_DAT' => $this->ratio(
                DB::table('kiem_tra')->where('deleted', 0)->sum('so_luong_dat'),
                DB::table('kiem_tra')->where('deleted', 0)->sum('so_luong_kiem')
            ),
            'TY_LE_LOI' => $this->ratio(
                DB::table('kiem_tra')->where('deleted', 0)->sum('so_luong_loi'),
                DB::table('kiem_tra')->where('deleted', 0)->sum('so_luong_kiem')
            ),
            'CHI_PHI_THANG' => (float) DB::table('chi_phi')->where('deleted', 0)->where('ky', now()->format('Y-m'))->sum('so_tien'),
            'GIO_THUC_TE' => (float) DB::table('nhat_ky_cong')->where('deleted', 0)->sum('gio'),
            'GIO_DINH_MUC' => (float) DB::table('lenh_cong')->where('deleted', 0)->sum('gio_dinh_muc'),
            'CHI_PHI' => (float) DB::table('chi_phi')->where('deleted', 0)->where('trang_thai', 'DA_DUYET')->sum('so_tien'),
            'CHI_PHI_BAO_HANH' => (float) DB::table('ho_so_phat_sinh')->where('deleted', 0)->sum('chi_phi_thuc_te'),
            'DOANH_THU' => (float) DB::table('don_hang')->where('deleted', 0)->where('trang_thai', 'DA_GIAO')->sum('tong_tien'),
            'GIA_TRI_BAN_GIAO' => (float) (DB::table('ban_giao')->where('deleted', 0)->where('trang_thai', 'DA_NHAN')
                ->selectRaw('coalesce(sum(so_luong * gia_noi_bo), 0) as v')->first()->v ?? 0),
            'TIEN_DO_LENH' => $this->ratio(
                DB::table('lenh_nhu_cau')->where('deleted', 0)->sum('so_luong_da_nhan'),
                DB::table('lenh_nhu_cau')->where('deleted', 0)->sum('so_luong_phan_bo')
            ),
            'NANG_SUAT_GIO' => $this->ratio(
                DB::table('lenh_cong')->where('deleted', 0)->sum('gio_thuc_te'),
                DB::table('lenh_cong')->where('deleted', 0)->sum('gio_dinh_muc')
            ),
            'CHI_PHI_LENH' => $this->perWorkOrder(),
            default => null,
        };
    }

    protected function kpiDirection(string $code): string
    {
        return in_array(strtoupper(trim($code)), ['TY_LE_LOI', 'CHI_PHI_THANG', 'CHI_PHI_LENH', 'CHI_PHI', 'CHI_PHI_BAO_HANH'], true)
            ? 'CAO_XAU'
            : 'CAO_TOT';
    }

    protected function ratio($part, $total): ?float
    {
        $total = (float) $total;
        if ($total <= 0) {
            return null;
        }

        return (float) $part / $total * 100;
    }

    protected function perWorkOrder(): ?float
    {
        $count = DB::table('lenh')->where('deleted', 0)->count();
        if (! $count) {
            return null;
        }
        $total = (float) DB::table('phan_bo_chi_phi')->where('deleted', 0)->sum('so_tien');

        return $total / $count;
    }
}
