<?php

namespace App\Services;

use App\Support\Lamoc;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Module 15 — Bù trừ lợi nhuận theo quý (Nhóm 04).
 *
 * Nguyên tắc:
 * - Quý là kỳ kiểm soát mục tiêu 12–15%, biên quý tính gia quyền on tổng lợi nhuận / tổng doanh thu.
 * - Không lấy trung bình cộng các % tháng.
 * - Dự báo tách khỏi thực hiện; tiền cọc là dòng tiền, không phải doanh thu.
 */
class QuarterService
{
    public const OPEN = 'MO';
    public const CLOSED = 'DA_CHOT';

    public function stats(?int $kyId = null, ?object $user = null): array
    {
        $period = $this->resolvePeriod($kyId);
        $analysis = $period ? $this->analysis((int) $period->id, $user) : $this->emptyAnalysis();

        return [
            'period' => $period ? (array) $period : null,
            'ky_id' => $period->id ?? null,
            'so_ky' => DB::table('quy_ky')->where('deleted', 0)->count(),
            'ky_mo' => DB::table('quy_ky')->where('deleted', 0)->where('trang_thai', self::OPEN)->count(),
            'ket_qua' => DB::table('quy_ket_qua')->where('deleted', 0)->count(),
            'du_bao' => DB::table('quy_du_bao')->where('deleted', 0)->whereIn('trang_thai', ['DU_KIEN', 'CHOT'])->count(),
            'kich_ban' => DB::table('quy_kich_ban')->where('deleted', 0)->count(),
            'doanh_thu_thuc' => $analysis['doanh_thu_thuc'],
            'chi_phi_thuc' => $analysis['chi_phi_thuc'],
            'loi_nhuan_thuc' => $analysis['loi_nhuan_thuc'],
            'bien_thuc' => $analysis['bien_thuc'],
            'muc_tieu' => $analysis['muc_tieu'],
            'dat_muc_tieu' => $analysis['dat_muc_tieu'],
            'thieu_hut' => $analysis['thieu_hut'],
            'du_bao_doanh_thu' => $analysis['du_bao_doanh_thu'],
            'tien_coc' => $analysis['tien_coc'],
            'canh_bao' => $analysis['canh_bao'],
        ];
    }

    public function lookups(): array
    {
        return [
            'periods' => DB::table('quy_ky')->where('deleted', 0)->orderByDesc('nam')->orderByDesc('quy')
                ->get(['id', 'ma', 'loai_ky', 'nam', 'quy', 'ngay_bat_dau', 'ngay_ket_thuc', 'trang_thai', 'phien_ban'])
                ->map(fn ($r) => (array) $r)->all(),
            'orders' => DB::table('don_hang as d')
                ->leftJoin('khach_hang as k', 'k.id', '=', 'd.khach_hang_id')
                ->where('d.deleted', 0)->orderByDesc('d.id')->limit(300)
                ->get(['d.id', 'd.ma', 'd.tong_tien', 'd.trang_thai', 'd.ngay_hen_giao', 'k.ten as khach_hang_ten'])
                ->map(fn ($r) => (array) $r)->all(),
            'work_orders' => DB::table('lenh as l')->where('deleted', 0)
                ->orderByDesc('l.id')->limit(300)
                ->get(['l.id', 'l.ma', 'l.muc_dich', 'l.trang_thai', 'l.don_hang_id'])
                ->map(fn ($r) => (array) $r)->all(),
            'period_types' => Lamoc::config('option_sets.period_type', []),
            'result_types' => Lamoc::config('option_sets.result_type', []),
            'quarter_states' => Lamoc::config('option_sets.quarter_state', []),
            'forecast_states' => Lamoc::config('option_sets.forecast_state', []),
            'confidence' => Lamoc::config('option_sets.forecast_confidence', []),
        ];
    }

    public function periods(array $filters): array
    {
        $rows = DB::table('quy_ky as k')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'k.nguoi_chot_id')
            ->where('k.deleted', 0)
            ->when($filters['q'] ?? null, function ($q, $v) {
                $v = trim((string) $v);
                $q->where(function ($w) use ($v) {
                    $w->where('k.ma', 'like', "%{$v}%")->orWhere('k.ghi_chu', 'like', "%{$v}%");
                });
            })
            ->when($filters['nam'] ?? null, fn ($q, $v) => $q->where('k.nam', (int) $v))
            ->when($filters['trang_thai'] ?? null, fn ($q, $v) => $q->where('k.trang_thai', $v))
            ->when($filters['loai_ky'] ?? null, fn ($q, $v) => $q->where('k.loai_ky', $v))
            ->orderByDesc('k.nam')->orderByDesc('k.quy')
            ->get(['k.*', 'u.ho_ten as nguoi_chot_ten'])->map(fn ($r) => (array) $r)->all();

        foreach ($rows as &$row) {
            $sums = DB::table('quy_ket_qua')->where('ky_id', $row['id'])->where('deleted', 0)
                ->selectRaw("coalesce(sum(case when loai = 'DOANH_THU' then doanh_thu else 0 end), 0) as doanh_thu")
                ->selectRaw("coalesce(sum(case when loai = 'CHI_PHI' then chi_phi else 0 end), 0) as chi_phi")
                ->selectRaw("coalesce(sum(case when loai = 'TIEN_COC' then tien_coc else 0 end), 0) as tien_coc")
                ->first();
            $row['doanh_thu'] = (float) ($sums->doanh_thu ?? 0);
            $row['chi_phi'] = (float) ($sums->chi_phi ?? 0);
            $row['loi_nhuan'] = round($row['doanh_thu'] - $row['chi_phi'], 2);
            $row['bien'] = $row['doanh_thu'] > 0 ? round($row['loi_nhuan'] / $row['doanh_thu'] * 100, 2) : null;
            $row['tien_coc'] = (float) ($sums->tien_coc ?? 0);
        }
        unset($row);

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function savePeriod(array $data, object $user, ?int $id = null): array
    {
        $this->assertManager($user);
        $loai = (string) ($data['loai_ky'] ?? 'QUY');
        if (! array_key_exists($loai, Lamoc::config('option_sets.period_type', []))) {
            throw ValidationException::withMessages(['loai_ky' => 'Loại kỳ không hợp lệ.']);
        }
        $nam = (int) ($data['nam'] ?? 0);
        if ($nam < 2000 || $nam > 2100) {
            throw ValidationException::withMessages(['nam' => 'Năm không hợp lệ.']);
        }
        $quy = max(1, min(4, (int) ($data['quy'] ?? 1)));
        $start = $data['ngay_bat_dau'] ?? null;
        $end = $data['ngay_ket_thuc'] ?? null;
        if ($start && $end && $end < $start) {
            throw ValidationException::withMessages(['ngay_ket_thuc' => 'Ngày kết thúc phải sau ngày bắt đầu.']);
        }
        if (! $start && ! $end) {
            $start = sprintf('%d-%02d-01', $nam, ($quy - 1) * 3 + 1);
            $end = date('Y-m-t', strtotime(sprintf('%d-%02d-01', $nam, ($quy - 1) * 3 + 3)));
        }

        $values = [
            'loai_ky' => $loai,
            'nam' => $nam,
            'quy' => $quy,
            'ngay_bat_dau' => $start,
            'ngay_ket_thuc' => $end,
            'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
            'updated_date' => now(),
            'updated_user' => $user->id,
        ];

        if ($id) {
            $period = $this->periodOrFail($id);
            if ($period->trang_thai === self::CLOSED && ! $user->isAdmin()) {
                throw ValidationException::withMessages(['trang_thai' => 'Kỳ đã chốt: chỉ quản trị viên được sửa.']);
            }
            DB::table('quy_ky')->where('id', $id)->update($values);
            Lamoc::log($user, 'SUA', 'quy_ky', $id, $values);

            return ['id' => $id, 'message' => 'Đã cập nhật kỳ quý.'];
        }

        $ma = trim((string) ($data['ma'] ?? '')) ?: sprintf('Q%d-%d', $quy, $nam);
        if (DB::table('quy_ky')->where('ma', $ma)->exists()) {
            throw ValidationException::withMessages(['ma' => 'Mã kỳ đã tồn tại.']);
        }
        $values += [
            'ma' => $ma, 'trang_thai' => self::OPEN, 'phien_ban' => 1,
            'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id,
        ];
        $newId = DB::table('quy_ky')->insertGetId($values);
        Lamoc::log($user, 'THEM', 'quy_ky', $newId, $values);

        return ['id' => $newId, 'message' => 'Đã tạo kỳ quý.'];
    }

    public function closePeriod(int $id, array $data, object $user): array
    {
        $this->assertManager($user);

        return DB::transaction(function () use ($id, $data, $user) {
            $period = $this->periodOrFail($id);
            if ($period->trang_thai === self::CLOSED) {
                return ['message' => 'Kỳ đã chốt trước đó.'];
            }
            $open = DB::table('quy_du_bao')->where('ky_id', $id)->where('deleted', 0)
                ->where('trang_thai', 'DU_KIEN')->count();
            if ($open > 0 && ! (bool) ($data['force'] ?? false)) {
                throw ValidationException::withMessages([
                    'ky_id' => "Còn {$open} dự báo chưa xử lý. Chuyển kỳ, hủy hoặc xác nhận chốt có chủ đích (force) trước khi chốt quý.",
                ]);
            }
            $analysis = $this->analysis($id, $user);
            $snapshot = json_encode($analysis, JSON_UNESCAPED_UNICODE);
            DB::table('quy_ky')->where('id', $id)->update([
                'trang_thai' => self::CLOSED,
                'phien_ban' => (int) $period->phien_ban + 1,
                'nguoi_chot_id' => $user->id,
                'ngay_chot' => now(),
                'ghi_chu' => $this->clean($data['ghi_chu'] ?? $period->ghi_chu, 500),
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'CHOT_KY', 'quy_ky', $id, ['snapshot' => $snapshot]);

            return ['message' => 'Đã chốt kỳ quý và khóa snapshot kết quả.', 'snapshot' => $analysis];
        });
    }

    public function reopenPeriod(int $id, array $data, object $user): array
    {
        abort_unless($user->isAdmin(), 403, 'Chỉ quản trị viên được mở lại kỳ đã chốt.');
        $reason = trim((string) ($data['ly_do'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['ly_do' => 'Bắt buộc nhập lý do mở lại kỳ.']);
        }
        $period = $this->periodOrFail($id);
        DB::table('quy_ky')->where('id', $id)->update([
            'trang_thai' => self::OPEN,
            'ghi_chu' => $this->clean(trim(($period->ghi_chu ?? '').' | Mở lại: '.$reason), 500),
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'MO_LAI_KY', 'quy_ky', $id, ['ly_do' => $reason]);

        return ['message' => 'Đã mở lại kỳ quý; lịch sử lý do được ghi nhận.'];
    }

    public function results(array $filters): array
    {
        $rows = DB::table('quy_ket_qua as r')
            ->leftJoin('quy_ky as k', 'k.id', '=', 'r.ky_id')
            ->leftJoin('don_hang as d', 'd.id', '=', 'r.don_hang_id')
            ->leftJoin('lenh as l', 'l.id', '=', 'r.lenh_id')
            ->where('r.deleted', 0)
            ->when($filters['ky_id'] ?? null, fn ($q, $v) => $q->where('r.ky_id', $v))
            ->when($filters['loai'] ?? null, fn ($q, $v) => $q->where('r.loai', $v))
            ->when($filters['q'] ?? null, function ($q, $v) {
                $v = trim((string) $v);
                $q->where(function ($w) use ($v) {
                    $w->where('r.ma', 'like', "%{$v}%")->orWhere('r.nguon_chung_tu', 'like', "%{$v}%")
                        ->orWhere('d.ma', 'like', "%{$v}%")->orWhere('l.ma', 'like', "%{$v}%");
                });
            })
            ->orderByDesc('r.id')->limit(400)
            ->get(['r.*', 'k.ma as ky_ma', 'd.ma as don_hang_ma', 'l.ma as lenh_ma'])
            ->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function saveResult(array $data, object $user, ?int $id = null): array
    {
        $this->assertFinance($user);
        $kyId = (int) ($data['ky_id'] ?? 0);
        $period = $this->periodOrFail($kyId);
        if ($period->trang_thai === self::CLOSED) {
            throw ValidationException::withMessages(['ky_id' => 'Kỳ đã chốt, không ghi nhận thực hiện. Mở lại kỳ trước.']);
        }
        $loai = (string) ($data['loai'] ?? 'DOANH_THU');
        if (! array_key_exists($loai, Lamoc::config('option_sets.result_type', []))) {
            throw ValidationException::withMessages(['loai' => 'Loại kết quả không hợp lệ.']);
        }
        $doanhThu = $loai === 'DOANH_THU' ? round((float) ($data['doanh_thu'] ?? 0), 2) : 0;
        $chiPhi = $loai === 'CHI_PHI' ? round((float) ($data['chi_phi'] ?? 0), 2) : 0;
        $tienCoc = $loai === 'TIEN_COC' ? round((float) ($data['tien_coc'] ?? $data['doanh_thu'] ?? 0), 2) : 0;
        if ($doanhThu < 0 || $chiPhi < 0 || $tienCoc < 0) {
            throw ValidationException::withMessages(['loai' => 'Số tiền không được âm.']);
        }
        if ($loai === 'DOANH_THU' && $doanhThu <= 0) {
            throw ValidationException::withMessages(['doanh_thu' => 'Doanh thu phải lớn hơn 0.']);
        }
        if ($loai === 'CHI_PHI' && $chiPhi <= 0) {
            throw ValidationException::withMessages(['chi_phi' => 'Chi phí phải lớn hơn 0.']);
        }
        if ($loai === 'TIEN_COC' && $tienCoc <= 0) {
            throw ValidationException::withMessages(['tien_coc' => 'Tiền cọc phải lớn hơn 0.']);
        }

        $values = [
            'ky_id' => $kyId,
            'don_hang_id' => $this->nullableId($data['don_hang_id'] ?? null),
            'lenh_id' => $this->nullableId($data['lenh_id'] ?? null),
            'loai' => $loai,
            'doanh_thu' => $doanhThu,
            'chi_phi' => $chiPhi,
            'tien_coc' => $tienCoc,
            'ngay_ghi_nhan' => $data['ngay_ghi_nhan'] ?? now()->toDateString(),
            'nguon_chung_tu' => $this->clean($data['nguon_chung_tu'] ?? null, 255),
            'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
            'updated_date' => now(),
            'updated_user' => $user->id,
        ];

        if ($id) {
            DB::table('quy_ket_qua')->where('id', $id)->update($values);
            Lamoc::log($user, 'SUA', 'quy_ket_qua', $id, $values);

            return ['id' => $id, 'message' => 'Đã cập nhật kết quả ghi nhận.'];
        }
        $ma = trim((string) ($data['ma'] ?? '')) ?: $this->nextCode('QK-', 'quy_ket_qua');
        if (DB::table('quy_ket_qua')->where('ma', $ma)->exists()) {
            throw ValidationException::withMessages(['ma' => 'Mã kết quả đã tồn tại.']);
        }
        $values += ['ma' => $ma, 'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id];
        $newId = DB::table('quy_ket_qua')->insertGetId($values);
        Lamoc::log($user, 'THEM', 'quy_ket_qua', $newId, $values);

        return ['id' => $newId, 'message' => 'Đã ghi nhận kết quả thực hiện.'];
    }

    public function deleteResult(int $id, object $user): array
    {
        $this->assertFinance($user);
        $row = DB::table('quy_ket_qua')->where('id', $id)->where('deleted', 0)->first();
        abort_if(! $row, 404, 'Không tìm thấy kết quả.');
        $period = $this->periodOrFail((int) $row->ky_id);
        if ($period->trang_thai === self::CLOSED) {
            throw ValidationException::withMessages(['ky_id' => 'Kỳ đã chốt, không xóa kết quả.']);
        }
        DB::table('quy_ket_qua')->where('id', $id)->update([
            'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XOA', 'quy_ket_qua', $id);

        return ['message' => 'Đã xóa kết quả ghi nhận.'];
    }

    public function forecasts(array $filters): array
    {
        $rows = DB::table('quy_du_bao as f')
            ->leftJoin('quy_ky as k', 'k.id', '=', 'f.ky_id')
            ->leftJoin('don_hang as d', 'd.id', '=', 'f.don_hang_id')
            ->where('f.deleted', 0)
            ->when($filters['ky_id'] ?? null, fn ($q, $v) => $q->where('f.ky_id', $v))
            ->when($filters['trang_thai'] ?? null, fn ($q, $v) => $q->where('f.trang_thai', $v))
            ->when($filters['kha_nang'] ?? null, fn ($q, $v) => $q->where('f.kha_nang', $v))
            ->when($filters['q'] ?? null, function ($q, $v) {
                $v = trim((string) $v);
                $q->where(function ($w) use ($v) {
                    $w->where('f.ma', 'like', "%{$v}%")->orWhere('f.ten', 'like', "%{$v}%")
                        ->orWhere('d.ma', 'like', "%{$v}%");
                });
            })
            ->orderByDesc('f.id')->limit(400)
            ->get(['f.*', 'k.ma as ky_ma', 'd.ma as don_hang_ma'])
            ->map(function ($r) {
                $r = (array) $r;
                $r['loi_nhuan_du_kien'] = round((float) $r['doanh_thu'] - (float) $r['chi_phi'], 2);
                $r['bien_du_kien'] = (float) $r['doanh_thu'] > 0 ? round($r['loi_nhuan_du_kien'] / (float) $r['doanh_thu'] * 100, 2) : null;

                return $r;
            })->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function saveForecast(array $data, object $user, ?int $id = null): array
    {
        $this->assertFinance($user);
        $kyId = (int) ($data['ky_id'] ?? 0);
        $period = $this->periodOrFail($kyId);
        if ($period->trang_thai === self::CLOSED) {
            throw ValidationException::withMessages(['ky_id' => 'Kỳ đã chốt, không thêm dự báo.']);
        }
        $revenue = round((float) ($data['doanh_thu'] ?? 0), 2);
        $cost = round((float) ($data['chi_phi'] ?? 0), 2);
        if ($revenue < 0 || $cost < 0) {
            throw ValidationException::withMessages(['doanh_thu' => 'Doanh thu/chi phí dự báo không được âm.']);
        }
        $confidence = (string) ($data['kha_nang'] ?? 'TRUNG_BINH');
        if (! array_key_exists($confidence, Lamoc::config('option_sets.forecast_confidence', []))) {
            throw ValidationException::withMessages(['kha_nang' => 'Khả năng không hợp lệ.']);
        }
        $values = [
            'ky_id' => $kyId,
            'don_hang_id' => $this->nullableId($data['don_hang_id'] ?? null),
            'ten' => trim((string) ($data['ten'] ?? '')),
            'ngay_du_kien' => $data['ngay_du_kien'] ?? null,
            'doanh_thu' => $revenue,
            'chi_phi' => $cost,
            'kha_nang' => $confidence,
            'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
            'updated_date' => now(),
            'updated_user' => $user->id,
        ];
        if ($values['ten'] === '') {
            throw ValidationException::withMessages(['ten' => 'Bắt buộc nhập tên dự báo.']);
        }
        if ($id) {
            DB::table('quy_du_bao')->where('id', $id)->update($values);
            Lamoc::log($user, 'SUA', 'quy_du_bao', $id, $values);

            return ['id' => $id, 'message' => 'Đã cập nhật dự báo quý.'];
        }
        $ma = trim((string) ($data['ma'] ?? '')) ?: $this->nextCode('QDB-', 'quy_du_bao');
        if (DB::table('quy_du_bao')->where('ma', $ma)->exists()) {
            throw ValidationException::withMessages(['ma' => 'Mã dự báo đã tồn tại.']);
        }
        $values += [
            'ma' => $ma, 'trang_thai' => 'DU_KIEN', 'deleted' => 0,
            'created_date' => now(), 'created_user' => $user->id,
        ];
        $newId = DB::table('quy_du_bao')->insertGetId($values);
        Lamoc::log($user, 'THEM', 'quy_du_bao', $newId, $values);

        return ['id' => $newId, 'message' => 'Đã thêm dự báo quý (tách khỏi số thực hiện).'];
    }

    public function carryForward(int $id, array $data, object $user): array
    {
        $this->assertFinance($user);
        $targetId = (int) ($data['ky_id'] ?? 0);
        $reason = trim((string) ($data['ly_do'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['ly_do' => 'Bắt buộc nhập lý do chuyển kỳ.']);
        }

        return DB::transaction(function () use ($id, $targetId, $reason, $user) {
            $row = DB::table('quy_du_bao')->where('id', $id)->where('deleted', 0)->first();
            abort_if(! $row, 404, 'Không tìm thấy dự báo.');
            if ($row->trang_thai !== 'DU_KIEN') {
                throw ValidationException::withMessages(['trang_thai' => 'Chỉ dự báo đang dự kiến mới được chuyển kỳ.']);
            }
            $target = $this->periodOrFail($targetId);
            if ($target->trang_thai === self::CLOSED || (int) $target->id === (int) $row->ky_id) {
                throw ValidationException::withMessages(['ky_id' => 'Kỳ đích phải đang mở và khác kỳ hiện tại.']);
            }
            DB::table('quy_du_bao')->where('id', $id)->update([
                'trang_thai' => 'CHUYEN_KY', 'ly_do_chuyen' => $reason,
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            $values = (array) $row;
            unset($values['id'], $values['created_date'], $values['updated_date']);
            $values['ma'] = $this->nextCode('QDB-', 'quy_du_bao');
            $values['ky_id'] = $targetId;
            $values['trang_thai'] = 'DU_KIEN';
            $values['ly_do_chuyen'] = 'Chuyển từ '.$row->ma.': '.$reason;
            $values['created_date'] = now();
            $values['created_user'] = $user->id;
            $values['updated_date'] = now();
            $values['updated_user'] = $user->id;
            $newId = DB::table('quy_du_bao')->insertGetId($values);
            Lamoc::log($user, 'CHUYEN_KY', 'quy_du_bao', $newId, ['tu' => $id, 'ly_do' => $reason]);

            return ['id' => $newId, 'message' => 'Đã chuyển dự báo sang kỳ mới, giữ lịch sử ở kỳ cũ.'];
        });
    }

    public function convertForecast(int $id, array $data, object $user): array
    {
        $this->assertFinance($user);

        return DB::transaction(function () use ($id, $data, $user) {
            $row = DB::table('quy_du_bao')->where('id', $id)->where('deleted', 0)->first();
            abort_if(! $row, 404, 'Không tìm thấy dự báo.');
            if ($row->trang_thai !== 'DU_KIEN') {
                throw ValidationException::withMessages(['trang_thai' => 'Chỉ dự báo đang dự kiến mới được xác nhận thành thực hiện.']);
            }
            $period = $this->periodOrFail((int) $row->ky_id);
            if ($period->trang_thai === self::CLOSED) {
                throw ValidationException::withMessages(['ky_id' => 'Kỳ đã chốt.']);
            }
            $revenue = round((float) ($data['doanh_thu'] ?? $row->doanh_thu), 2);
            $cost = round((float) ($data['chi_phi'] ?? $row->chi_phi), 2);
            $base = ['ky_id' => $row->ky_id, 'don_hang_id' => $row->don_hang_id];
            $common = [
                'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id,
                'updated_date' => now(), 'updated_user' => $user->id,
                'ngay_ghi_nhan' => $data['ngay_ghi_nhan'] ?? now()->toDateString(),
                'nguon_chung_tu' => 'Từ dự báo '.$row->ma,
            ];
            $ids = [];
            if ($revenue > 0) {
                $ids[] = DB::table('quy_ket_qua')->insertGetId(array_merge($base, $common, [
                    'ma' => $this->nextCode('QK-', 'quy_ket_qua'), 'loai' => 'DOANH_THU',
                    'doanh_thu' => $revenue, 'chi_phi' => 0, 'tien_coc' => 0,
                ]));
            }
            if ($cost > 0) {
                $ids[] = DB::table('quy_ket_qua')->insertGetId(array_merge($base, $common, [
                    'ma' => $this->nextCode('QK-', 'quy_ket_qua'), 'loai' => 'CHI_PHI',
                    'doanh_thu' => 0, 'chi_phi' => $cost, 'tien_coc' => 0,
                ]));
            }
            DB::table('quy_du_bao')->where('id', $id)->update([
                'trang_thai' => 'CHOT', 'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'XAC_NHAN_THUC_HIEN', 'quy_du_bao', $id, ['ket_qua_ids' => $ids]);

            return ['message' => 'Đã chuyển dự báo thành kết quả thực hiện có chứng từ; dự báo gốc được đánh dấu đã chốt.'];
        });
    }

    public function deleteForecast(int $id, object $user): array
    {
        $this->assertFinance($user);
        DB::table('quy_du_bao')->where('id', $id)->update([
            'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XOA', 'quy_du_bao', $id);

        return ['message' => 'Đã xóa dự báo quý.'];
    }

    public function scenarios(array $filters): array
    {
        $rows = DB::table('quy_kich_ban as s')
            ->leftJoin('quy_ky as k', 'k.id', '=', 's.ky_id')
            ->where('s.deleted', 0)
            ->when($filters['ky_id'] ?? null, fn ($q, $v) => $q->where('s.ky_id', $v))
            ->when($filters['q'] ?? null, fn ($q, $v) => $q->where('s.ten', 'like', '%'.trim((string) $v).'%'))
            ->orderByDesc('s.id')->limit(300)
            ->get(['s.*', 'k.ma as ky_ma'])->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function computeScenario(array $data, object $user): array
    {
        $this->assertManager($user);
        $kyId = (int) ($data['ky_id'] ?? 0);
        $this->periodOrFail($kyId);
        $target = round((float) ($data['muc_tieu_pct'] ?? 13), 2);
        if ($target <= 0 || $target >= 100) {
            throw ValidationException::withMessages(['muc_tieu_pct' => 'Mục tiêu biên phải trong khoảng 0–100%.']);
        }
        $revenue = round((float) ($data['doanh_thu_du_kien'] ?? 0), 2);
        $cost = round((float) ($data['chi_phi_du_kien'] ?? 0), 2);
        if ($revenue < 0 || $cost < 0) {
            throw ValidationException::withMessages(['doanh_thu_du_kien' => 'Doanh thu/chi phí dự kiến không được âm.']);
        }
        $profit = round($revenue - $cost, 2);
        $margin = $revenue > 0 ? round($profit / $revenue * 100, 2) : null;
        $requiredProfit = round($revenue * $target / 100, 2);
        $gap = round($requiredProfit - $profit, 2);
        $requiredMargin = null;
        if ($revenue > 0 && $cost > 0) {
            $requiredMargin = round(($revenue - $cost) / $revenue * 100, 2);
        }
        $warnings = [];
        if ($revenue <= 0) {
            $warnings[] = 'Doanh thu dự kiến bằng 0: không áp dụng tỷ suất, không chia cho 0.';
        }
        if ($margin !== null && $margin < $target) {
            $warnings[] = 'Biên dự kiến dưới mục tiêu '.$target.'%: cần cắt chi phí, tăng giá hoặc huy động doanh thu bù đắp.';
        }
        if ($gap > 0 && $revenue > 0) {
            $warnings[] = 'Thiếu '.number_format($gap, 0, ',', '.').' đ lợi nhuận so với mục tiêu.';
        }

        $values = [
            'ma' => $this->nextCode('QKB-', 'quy_kich_ban'),
            'ky_id' => $kyId,
            'ten' => trim((string) ($data['ten'] ?? '')) ?: 'Kịch bản '.now()->format('d/m H:i'),
            'muc_tieu_pct' => $target,
            'gia_dinh' => $this->clean($data['gia_dinh'] ?? null, 500),
            'doanh_thu_du_kien' => $revenue,
            'chi_phi_du_kien' => $cost,
            'loi_nhuan_du_kien' => $profit,
            'ty_suat_du_kien' => $margin,
            'thieu_hut' => max(0, $gap),
            'ty_suat_can_thiet' => $requiredMargin,
            'ket_qua' => json_encode(['canh_bao' => $warnings], JSON_UNESCAPED_UNICODE),
            'nguoi_tinh_id' => $user->id,
            'thoi_diem_tinh' => now(),
            'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
            'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id,
            'updated_date' => now(), 'updated_user' => $user->id,
        ];
        $id = DB::table('quy_kich_ban')->insertGetId($values);
        Lamoc::log($user, 'TINH_KICH_BAN', 'quy_kich_ban', $id, $values);

        return [
            'id' => $id,
            'message' => 'Đã lưu kịch bản quý.',
            'data' => array_merge($values, ['canh_bao' => $warnings]),
        ];
    }

    public function deleteScenario(int $id, object $user): array
    {
        $this->assertManager($user);
        DB::table('quy_kich_ban')->where('id', $id)->update([
            'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XOA', 'quy_kich_ban', $id);

        return ['message' => 'Đã xóa kịch bản quý.'];
    }

    public function analysis(int $kyId, ?object $user = null): array
    {
        $period = $this->periodOrFail($kyId);
        $actual = DB::table('quy_ket_qua')->where('ky_id', $kyId)->where('deleted', 0)
            ->selectRaw("coalesce(sum(case when loai = 'DOANH_THU' then doanh_thu else 0 end), 0) as doanh_thu")
            ->selectRaw("coalesce(sum(case when loai = 'CHI_PHI' then chi_phi else 0 end), 0) as chi_phi")
            ->selectRaw("coalesce(sum(case when loai = 'TIEN_COC' then tien_coc else 0 end), 0) as tien_coc")
            ->first();
        $forecast = DB::table('quy_du_bao')->where('ky_id', $kyId)->where('deleted', 0)->where('trang_thai', 'DU_KIEN')
            ->selectRaw('coalesce(sum(doanh_thu), 0) as doanh_thu')
            ->selectRaw('coalesce(sum(chi_phi), 0) as chi_phi')
            ->first();
        $scenario = DB::table('quy_kich_ban')->where('ky_id', $kyId)->where('deleted', 0)
            ->orderByDesc('id')->first();

        $revenue = (float) ($actual->doanh_thu ?? 0);
        $cost = (float) ($actual->chi_phi ?? 0);
        $profit = round($revenue - $cost, 2);
        $margin = $revenue > 0 ? round($profit / $revenue * 100, 2) : null;
        $target = $scenario ? (float) $scenario->muc_tieu_pct : 13.0;
        $deposit = (float) ($actual->tien_coc ?? 0);

        $required = round($revenue * $target / 100, 2);
        $gap = round($required - $profit, 2);
        $monthly = DB::table('quy_ket_qua')->where('ky_id', $kyId)->where('deleted', 0)
            ->whereIn('loai', ['DOANH_THU', 'CHI_PHI'])
            ->selectRaw("DATE_FORMAT(ngay_ghi_nhan, '%Y-%m') as thang")
            ->selectRaw("coalesce(sum(case when loai = 'DOANH_THU' then doanh_thu else 0 end), 0) as doanh_thu")
            ->selectRaw("coalesce(sum(case when loai = 'CHI_PHI' then chi_phi else 0 end), 0) as chi_phi")
            ->groupBy('thang')->orderBy('thang')->get()->map(function ($r) {
                $r = (array) $r;
                $r['loi_nhuan'] = round((float) $r['doanh_thu'] - (float) $r['chi_phi'], 2);
                $r['bien'] = (float) $r['doanh_thu'] > 0 ? round($r['loi_nhuan'] / (float) $r['doanh_thu'] * 100, 2) : null;

                return $r;
            })->all();

        $warnings = [];
        if ($revenue <= 0) {
            $warnings[] = 'Chưa có doanh thu thực hiện: biên lợi nhuận không áp dụng (không chia cho 0).';
        }
        if ((float) ($forecast->doanh_thu ?? 0) > 0 || (float) ($forecast->chi_phi ?? 0) > 0) {
            $warnings[] = 'Có dự báo trong kỳ: số dự báo được hiển thị riêng, không cộng vào thực hiện.';
        }
        if ($deposit > 0) {
            $warnings[] = 'Tiền cọc là dòng tiền, không tính vào doanh thu.';
        }
        if ($gap > 0 && $revenue > 0) {
            $warnings[] = 'Lợi nhuận thực hiện còn thiếu '.number_format($gap, 0, ',', '.').' đ để đạt mục tiêu '.$target.'%.';
        }
        if ($period->trang_thai === self::CLOSED) {
            $warnings[] = 'Kỳ đã chốt: số liệu là bản ghi lịch sử, mọi thay đổi cần mở lại kỳ.';
        }

        return [
            'ky' => (array) $period,
            'ky_id' => $kyId,
            'doanh_thu_thuc' => round($revenue, 2),
            'chi_phi_thuc' => round($cost, 2),
            'loi_nhuan_thuc' => $profit,
            'bien_thuc' => $margin,
            'muc_tieu' => $target,
            'dat_muc_tieu' => $margin === null ? null : ($margin >= $target),
            'thieu_hut' => max(0, $gap),
            'du_bao_doanh_thu' => round((float) ($forecast->doanh_thu ?? 0), 2),
            'du_bao_chi_phi' => round((float) ($forecast->chi_phi ?? 0), 2),
            'du_bao_loi_nhuan' => round((float) ($forecast->doanh_thu ?? 0) - (float) ($forecast->chi_phi ?? 0), 2),
            'tien_coc' => round($deposit, 2),
            'bien_theo_thang' => $monthly,
            'gia_quyen' => true,
            'canh_bao' => $warnings,
        ];
    }

    protected function emptyAnalysis(): array
    {
        return [
            'doanh_thu_thuc' => 0.0,
            'chi_phi_thuc' => 0.0,
            'loi_nhuan_thuc' => 0.0,
            'bien_thuc' => null,
            'muc_tieu' => 13.0,
            'dat_muc_tieu' => null,
            'thieu_hut' => 0.0,
            'du_bao_doanh_thu' => 0.0,
            'tien_coc' => 0.0,
            'gia_quyen' => true,
            'canh_bao' => ['Chưa có kỳ quý nào. Tạo kỳ quý trước khi ghi nhận doanh thu/chi phí.'],
        ];
    }

    protected function resolvePeriod(?int $kyId = null): ?object
    {
        if ($kyId) {
            return DB::table('quy_ky')->where('id', $kyId)->where('deleted', 0)->first();
        }

        return DB::table('quy_ky')->where('deleted', 0)
            ->orderByRaw("case when trang_thai = 'MO' then 0 else 1 end")
            ->orderByDesc('nam')->orderByDesc('quy')->first();
    }

    protected function periodOrFail(int $id): object
    {
        $row = DB::table('quy_ky')->where('id', $id)->where('deleted', 0)->first();
        abort_if(! $row, 404, 'Không tìm thấy kỳ quý.');

        return $row;
    }

    protected function nextCode(string $prefix, string $table): string
    {
        $base = $prefix.now()->format('Ymd').'-';
        $n = DB::table($table)->where('ma', 'like', $base.'%')->count() + 1;
        do {
            $code = $base.str_pad((string) $n, 3, '0', STR_PAD_LEFT);
            $n++;
        } while (DB::table($table)->where('ma', $code)->exists());

        return $code;
    }

    protected function nullableId($value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    protected function clean($value, int $max): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    protected function isManager(object $user): bool
    {
        return in_array($user->vai_tro_chinh, ['ADMIN', 'QUAN_LY'], true);
    }

    protected function assertManager(object $user): void
    {
        abort_unless($this->isManager($user), 403, 'Chỉ quản lý/quản trị được thực hiện thao tác này.');
    }

    protected function assertFinance(object $user): void
    {
        abort_unless(in_array($user->vai_tro_chinh, ['ADMIN', 'QUAN_LY', 'KE_TOAN'], true), 403, 'Bạn không có quyền truy cập dữ liệu tài chính.');
    }
}
