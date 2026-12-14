<?php

namespace App\Services;

use App\Support\Lamoc;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Module 14 — Mô hình kinh doanh nội bộ & cơ cấu chi phí (Nhóm 02 + 03).
 *
 * Nguyên tắc:
 * - Giá giao nội bộ chỉ phân chia lợi ích, không làm tăng doanh thu toàn Là Mộc.
 * - Doanh thu nội bộ ghi nhận một lần theo lượng nghiệm thu và giá đã duyệt.
 * - Tỷ trọng chi phí là tham chiếu, không phải ngưỡng cứng; thiếu giá bán thì không chia cho 0.
 */
class InternalBusinessService
{
    public const QUOTE_STATES = ['NHAP', 'CHO_DUYET', 'DA_DUYET', 'TRA_SUA', 'TU_CHOI'];

    public function stats(?string $ky = null, ?object $user = null): array
    {
        $ky = $ky ?: now()->format('Y-m');
        $analysis = $this->analysis($ky, $user);
        $quotes = DB::table('noi_bo_gia')->where('deleted', 0);

        return [
            'ky' => $ky,
            'gia_noi_bo' => (clone $quotes)->count(),
            'cho_duyet' => (clone $quotes)->where('trang_thai', 'CHO_DUYET')->count(),
            'da_duyet' => (clone $quotes)->where('trang_thai', 'DA_DUYET')->count(),
            'gia_tri_da_duyet' => (float) (clone $quotes)->where('trang_thai', 'DA_DUYET')->sum('gia_duyet'),
            'nghiem_thu' => DB::table('noi_bo_nghiem_thu')->where('deleted', 0)->where('trang_thai', 'DA_CHAP_NHAN')->count(),
            'doanh_thu_noi_bo' => $analysis['doanh_thu_noi_bo'],
            'chi_phi_xuong' => $analysis['chi_phi_xuong'],
            'loi_nhuan_xuong' => $analysis['loi_nhuan_xuong'],
            'chi_phi_vp' => $analysis['chi_phi_vp'],
            'loi_nhuan_vp' => $analysis['loi_nhuan_vp'],
            'loi_nhuan_toan_lm' => $analysis['loi_nhuan_toan_lm'],
            'co_du_lieu_vp' => $analysis['co_du_lieu_vp'],
            'du_toan_tam_tinh' => $analysis['du_toan_tam_tinh'],
            'chi_phi_cho_duyet' => DB::table('noi_bo_chi_phi')->where('deleted', 0)->where('trang_thai', 'CHO_DUYET')->count(),
        ];
    }

    public function lookups(?object $user = null): array
    {
        $periods = [];
        for ($i = 0; $i < 12; $i++) {
            $periods[] = now()->subMonths($i)->format('Y-m');
        }

        return [
            'orders' => DB::table('don_hang as d')
                ->leftJoin('khach_hang as k', 'k.id', '=', 'd.khach_hang_id')
                ->where('d.deleted', 0)->orderByDesc('d.id')->limit(300)
                ->get(['d.id', 'd.ma', 'd.ngay_dat', 'd.ngay_hen_giao', 'd.trang_thai', 'd.tong_tien', 'k.ten as khach_hang_ten'])
                ->map(fn ($r) => (array) $r)->all(),
            'work_orders' => DB::table('lenh as l')
                ->leftJoin('don_hang as d', 'd.id', '=', 'l.don_hang_id')
                ->leftJoin('khach_hang as k', 'k.id', '=', 'd.khach_hang_id')
                ->where('l.deleted', 0)->whereNotIn('l.trang_thai', ['HUY'])
                ->orderByDesc('l.id')->limit(300)
                ->get(['l.id', 'l.ma', 'l.muc_dich', 'l.trang_thai', 'l.ngay_bat_dau', 'l.ngay_cam_ket', 'd.ma as don_hang_ma', 'k.ten as khach_hang_ten'])
                ->map(fn ($r) => (array) $r)->all(),
            'customers' => DB::table('khach_hang')->where('deleted', 0)->orderBy('ten')
                ->get(['id', 'ma', 'ten'])->map(fn ($r) => (array) $r)->all(),
            'users' => DB::table('tai_khoan')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
                ->orderBy('ho_ten')->get(['id', 'ho_ten', 'ten_dang_nhap', 'vai_tro_chinh'])->map(fn ($r) => (array) $r)->all(),
            'policies' => DB::table('bien_loi_nhuan_chinh_sach')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
                ->orderByDesc('id')->get()->map(fn ($r) => (array) $r)->all(),
            'cost_categories' => DB::table('co_cau_danh_muc')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
                ->orderBy('ma')->get()->map(fn ($r) => (array) $r)->all(),
            'periods' => $periods,
            'scopes' => Lamoc::config('option_sets.cost_scope', []),
            'parties' => Lamoc::config('option_sets.internal_party', []),
            'cost_types' => Lamoc::config('option_sets.cost_line_type', []),
            'quote_states' => Lamoc::config('option_sets.internal_price_state', []),
            'record_states' => Lamoc::config('option_sets.record', []),
            'reliability' => Lamoc::config('option_sets.cost_reliability', []),
            'cost_objects' => Lamoc::config('option_sets.cost_object', []),
        ];
    }

    public function analysis(string $ky, ?object $user = null): array
    {
        [$from, $to] = $this->monthRange($ky);

        $internal = DB::table('noi_bo_nghiem_thu as n')
            ->join('noi_bo_gia as g', 'g.id', '=', 'n.noi_bo_gia_id')
            ->where('n.deleted', 0)->where('g.deleted', 0)
            ->where('n.trang_thai', 'DA_CHAP_NHAN')->where('g.trang_thai', 'DA_DUYET')
            ->whereDate('n.ngay_chap_nhan', '>=', $from)->whereDate('n.ngay_chap_nhan', '<=', $to)
            ->selectRaw("coalesce(sum(case when n.ben_giao = 'XUONG' then n.gia_tri else 0 end), 0) as xuong")
            ->selectRaw("coalesce(sum(case when n.ben_nhan = 'VP' then n.gia_tri else 0 end), 0) as vp")
            ->selectRaw('coalesce(sum(n.gia_tri), 0) as tong')
            ->first();

        $costs = DB::table('noi_bo_chi_phi')
            ->where('deleted', 0)->where('trang_thai', 'DA_DUYET')
            ->whereDate('ngay_ghi_nhan', '>=', $from)->whereDate('ngay_ghi_nhan', '<=', $to)
            ->selectRaw("coalesce(sum(case when pham_vi = 'XUONG' then so_tien else 0 end), 0) as xuong")
            ->selectRaw("coalesce(sum(case when pham_vi = 'VP' then so_tien else 0 end), 0) as vp")
            ->first();

        $byType = DB::table('noi_bo_chi_phi')
            ->where('deleted', 0)->where('trang_thai', 'DA_DUYET')
            ->whereDate('ngay_ghi_nhan', '>=', $from)->whereDate('ngay_ghi_nhan', '<=', $to)
            ->select('loai_chi_phi')->selectRaw('coalesce(sum(so_tien), 0) as so_tien')
            ->groupBy('loai_chi_phi')->pluck('so_tien', 'loai_chi_phi')->all();

        $commercial = DB::table('noi_bo_tham_chieu')
            ->where('deleted', 0)
            ->whereDate('ngay_ghi_nhan', '>=', $from)->whereDate('ngay_ghi_nhan', '<=', $to)
            ->selectRaw('count(*) as so_dong')
            ->selectRaw('coalesce(sum(doanh_thu_ghi_nhan), 0) as doanh_thu')
            ->selectRaw('coalesce(sum(chi_phi_vp), 0) as chi_phi_vp')
            ->first();

        $duToan = DB::table('co_cau_du_toan')->where('deleted', 0)->where('do_tin_cay', 'TAM_TINH')->count();

        $internalRevenue = (float) ($internal->tong ?? 0);
        $xuongRevenue = (float) ($internal->xuong ?? 0);
        $vpInternalCost = (float) ($internal->vp ?? 0);
        $xuongCost = (float) ($costs->xuong ?? 0);
        $vpCost = (float) ($costs->vp ?? 0);
        $hasCommercial = (int) ($commercial->so_dong ?? 0) > 0;
        $commercialRevenue = (float) ($commercial->doanh_thu ?? 0);
        $commercialVpCost = (float) ($commercial->chi_phi_vp ?? 0);

        $xuongProfit = $xuongRevenue - $xuongCost;
        $vpProfit = $hasCommercial ? ($commercialRevenue - $vpCost - $vpInternalCost) : null;
        $groupProfit = $hasCommercial ? ($commercialRevenue - $xuongCost - $vpCost) : null;

        $totalCost = $xuongCost + $vpCost;
        $structure = [];
        foreach (Lamoc::config('option_sets.cost_line_type', []) as $key => $label) {
            $amount = (float) ($byType[$key] ?? 0);
            $structure[] = [
                'loai' => $key,
                'ten' => $label,
                'so_tien' => $amount,
                'ty_trong' => $commercialRevenue > 0 ? round($amount / $commercialRevenue * 100, 2) : null,
            ];
        }

        $warnings = [];
        if (! $hasCommercial) {
            $warnings[] = 'Chưa có tham chiếu thương mại trong kỳ: chỉ hiển thị P&L Xưởng, không suy diễn lãi toàn Là Mộc.';
        }
        if ($internalRevenue > 0 && $commercialRevenue <= 0) {
            $warnings[] = 'Doanh thu nội bộ không thay thế doanh thu thương mại; không cộng trùng khi tổng hợp.';
        }

        return [
            'ky' => $ky,
            'doanh_thu_noi_bo' => round($internalRevenue, 2),
            'doanh_thu_xuong' => round($xuongRevenue, 2),
            'chi_phi_noi_bo_vp' => round($vpInternalCost, 2),
            'doanh_thu_thuong_mai' => round($commercialRevenue, 2),
            'chi_phi_xuong' => round($xuongCost, 2),
            'chi_phi_vp' => round($vpCost + $commercialVpCost, 2),
            'tong_chi_phi' => round($totalCost, 2),
            'loi_nhuan_xuong' => round($xuongProfit, 2),
            'loi_nhuan_vp' => $vpProfit === null ? null : round($vpProfit, 2),
            'loi_nhuan_toan_lm' => $groupProfit === null ? null : round($groupProfit, 2),
            'ty_suat_xuong' => $xuongRevenue > 0 ? round($xuongProfit / $xuongRevenue * 100, 2) : null,
            'ty_suat_vp' => ($hasCommercial && $commercialRevenue > 0) ? round($vpProfit / $commercialRevenue * 100, 2) : null,
            'ty_suat_toan_lm' => ($hasCommercial && $commercialRevenue > 0) ? round($groupProfit / $commercialRevenue * 100, 2) : null,
            'co_du_lieu_vp' => $hasCommercial,
            'co_cau' => $structure,
            'du_toan_tam_tinh' => $duToan,
            'canh_bao' => $warnings,
            'khong_cong_trung' => true,
        ];
    }

    public function quotes(array $filters): array
    {
        $query = DB::table('noi_bo_gia as g')
            ->leftJoin('don_hang as d', 'd.id', '=', 'g.don_hang_id')
            ->leftJoin('khach_hang as k', 'k.id', '=', 'd.khach_hang_id')
            ->leftJoin('lenh as l', 'l.id', '=', 'g.lenh_id')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'g.nguoi_de_xuat_id')
            ->where('g.deleted', 0)
            ->when($filters['q'] ?? null, function ($q, $v) {
                $v = trim((string) $v);
                $q->where(function ($w) use ($v) {
                    $w->where('g.ma', 'like', "%{$v}%")->orWhere('g.pham_vi', 'like', "%{$v}%")
                        ->orWhere('d.ma', 'like', "%{$v}%")->orWhere('l.ma', 'like', "%{$v}%");
                });
            })
            ->when($filters['trang_thai'] ?? null, fn ($q, $v) => $q->where('g.trang_thai', $v))
            ->when($filters['ben_giao'] ?? null, fn ($q, $v) => $q->where('g.ben_giao', $v))
            ->when($filters['ben_nhan'] ?? null, fn ($q, $v) => $q->where('g.ben_nhan', $v))
            ->when($filters['tu_ngay'] ?? null, fn ($q, $v) => $q->whereDate('g.created_date', '>=', $v))
            ->when($filters['den_ngay'] ?? null, fn ($q, $v) => $q->whereDate('g.created_date', '<=', $v));

        $rows = $query->orderByDesc('g.id')->limit(400)
            ->get(['g.*', 'd.ma as don_hang_ma', 'k.ten as khach_hang_ten', 'l.ma as lenh_ma', 'u.ho_ten as nguoi_de_xuat_ten'])
            ->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function quoteDetail(int $id): array
    {
        $quote = DB::table('noi_bo_gia as g')
            ->leftJoin('don_hang as d', 'd.id', '=', 'g.don_hang_id')
            ->leftJoin('lenh as l', 'l.id', '=', 'g.lenh_id')
            ->leftJoin('tai_khoan as u1', 'u1.id', '=', 'g.nguoi_de_xuat_id')
            ->leftJoin('tai_khoan as u2', 'u2.id', '=', 'g.nguoi_duyet_id')
            ->where('g.id', $id)->where('g.deleted', 0)
            ->first(['g.*', 'd.ma as don_hang_ma', 'l.ma as lenh_ma', 'u1.ho_ten as nguoi_de_xuat_ten', 'u2.ho_ten as nguoi_duyet_ten']);
        abort_if(! $quote, 404, 'Không tìm thấy giá nội bộ.');

        $approvals = DB::table('noi_bo_phe_duyet as p')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'p.nguoi_duyet_id')
            ->where('p.noi_bo_gia_id', $id)->where('p.deleted', 0)->orderBy('p.id')
            ->get(['p.*', 'u.ho_ten as nguoi_duyet_ten'])->map(fn ($r) => (array) $r)->all();

        $acceptances = DB::table('noi_bo_nghiem_thu')->where('noi_bo_gia_id', $id)->where('deleted', 0)
            ->orderByDesc('id')->get()->map(fn ($r) => (array) $r)->all();

        $accepted = array_sum(array_map(fn ($r) => (float) $r['so_luong'], $acceptances));

        return [
            'quote' => (array) $quote,
            'approvals' => $approvals,
            'acceptances' => $acceptances,
            'so_luong_da_nghiem_thu' => round($accepted, 3),
            'so_luong_con_lai' => (float) $quote->so_luong > 0 ? max(0, round((float) $quote->so_luong - $accepted, 3)) : null,
        ];
    }

    public function saveQuote(array $data, object $user, ?int $id = null): array
    {
        $this->assertFinance($user);

        return DB::transaction(function () use ($data, $user, $id) {
            if ($id) {
                $quote = $this->quoteOrFail($id);
                if (in_array($quote->trang_thai, ['CHO_DUYET', 'DA_DUYET'], true)) {
                    throw ValidationException::withMessages(['trang_thai' => 'Giá đang chờ duyệt/đã duyệt phải trả sửa hoặc tạo phiên bản mới trước khi sửa.']);
                }
            }

            $benGiao = (string) ($data['ben_giao'] ?? 'XUONG');
            $benNhan = (string) ($data['ben_nhan'] ?? 'VP');
            $parties = array_keys(Lamoc::config('option_sets.internal_party', []));
            if (! in_array($benGiao, $parties, true) || ! in_array($benNhan, $parties, true)) {
                throw ValidationException::withMessages(['ben_giao' => 'Bên giao/nhận phải là Xưởng hoặc Văn phòng.']);
            }
            if ($benGiao === $benNhan) {
                throw ValidationException::withMessages(['ben_nhan' => 'Bên giao và bên nhận phải khác nhau.']);
            }

            $gia = round((float) ($data['gia_de_xuat'] ?? 0), 2);
            if ($gia < 0) {
                throw ValidationException::withMessages(['gia_de_xuat' => 'Giá đề xuất không được âm.']);
            }
            $soLuong = round((float) ($data['so_luong'] ?? 0), 3);
            if ($soLuong < 0) {
                throw ValidationException::withMessages(['so_luong' => 'Số lượng không được âm.']);
            }

            $values = [
                'don_hang_id' => $this->nullableId($data['don_hang_id'] ?? null),
                'lenh_id' => $this->nullableId($data['lenh_id'] ?? null),
                'ben_giao' => $benGiao,
                'ben_nhan' => $benNhan,
                'pham_vi' => $this->clean($data['pham_vi'] ?? null, 500),
                'don_vi_tien' => $this->clean($data['don_vi_tien'] ?? 'VND', 10) ?: 'VND',
                'so_luong' => $soLuong,
                'ngay_ap_dung' => $data['ngay_ap_dung'] ?? null,
                'gia_de_xuat' => $gia,
                'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
                'updated_date' => now(),
                'updated_user' => $user->id,
            ];

            if ($id) {
                DB::table('noi_bo_gia')->where('id', $id)->update($values);
                Lamoc::log($user, 'SUA', 'noi_bo_gia', $id, $values);

                return ['id' => $id, 'message' => 'Đã cập nhật giá nội bộ.'];
            }

            $ma = trim((string) ($data['ma'] ?? ''));
            if ($ma === '') {
                $ma = $this->nextCode('NB-GIA-', 'noi_bo_gia');
            }
            if (DB::table('noi_bo_gia')->where('ma', $ma)->exists()) {
                throw ValidationException::withMessages(['ma' => 'Mã giá nội bộ đã tồn tại.']);
            }

            $values += [
                'ma' => $ma,
                'phien_ban' => 1,
                'trang_thai' => 'NHAP',
                'nguoi_de_xuat_id' => $user->id,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
            ];
            $newId = DB::table('noi_bo_gia')->insertGetId($values);
            Lamoc::log($user, 'THEM', 'noi_bo_gia', $newId, $values);

            return ['id' => $newId, 'message' => 'Đã tạo giá nội bộ nháp.'];
        });
    }

    public function submitQuote(int $id, object $user): array
    {
        $this->assertFinance($user);

        return DB::transaction(function () use ($id, $user) {
            $quote = $this->quoteOrFail($id);
            if (! in_array($quote->trang_thai, ['NHAP', 'TRA_SUA', 'TU_CHOI'], true)) {
                throw ValidationException::withMessages(['trang_thai' => 'Chỉ giá nháp/trả sửa mới được trình duyệt.']);
            }
            if ((float) $quote->gia_de_xuat <= 0) {
                throw ValidationException::withMessages(['gia_de_xuat' => 'Phải nhập giá đề xuất lớn hơn 0 trước khi trình duyệt.']);
            }
            DB::table('noi_bo_gia')->where('id', $id)->update([
                'trang_thai' => 'CHO_DUYET', 'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'TRINH_DUYET', 'noi_bo_gia', $id);

            return ['message' => 'Đã trình duyệt giá nội bộ.'];
        });
    }

    public function approveQuote(int $id, array $data, object $user): array
    {
        $this->assertManager($user);

        return DB::transaction(function () use ($id, $data, $user) {
            $quote = $this->quoteOrFail($id);
            if ($quote->trang_thai !== 'CHO_DUYET') {
                throw ValidationException::withMessages(['trang_thai' => 'Chỉ giá đang chờ duyệt mới được phê duyệt.']);
            }
            $giaDuyet = round((float) ($data['gia_duyet'] ?? 0), 2);
            if ($giaDuyet <= 0) {
                throw ValidationException::withMessages(['gia_duyet' => 'Giá duyệt phải lớn hơn 0.']);
            }
            $snapshot = json_encode($this->quoteDetail($id), JSON_UNESCAPED_UNICODE);
            DB::table('noi_bo_gia')->where('id', $id)->update([
                'gia_duyet' => $giaDuyet,
                'trang_thai' => 'DA_DUYET',
                'nguoi_duyet_id' => $user->id,
                'ngay_duyet' => now()->toDateString(),
                'khoa_snapshot' => $snapshot,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            DB::table('noi_bo_phe_duyet')->insert([
                'noi_bo_gia_id' => $id,
                'quyet_dinh' => 'DUYET',
                'gia_duyet' => $giaDuyet,
                'y_kien' => $this->clean($data['y_kien'] ?? null, 500),
                'nguoi_duyet_id' => $user->id,
                'thoi_diem' => now(),
                'snapshot' => $snapshot,
                'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id,
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'PHE_DUYET', 'noi_bo_gia', $id, ['gia_duyet' => $giaDuyet]);

            return ['message' => 'Đã duyệt giá nội bộ và khóa snapshot.'];
        });
    }

    public function returnQuote(int $id, array $data, object $user): array
    {
        return $this->decideQuote($id, 'TRA_SUA', 'TRA_SUA', $data, $user);
    }

    public function rejectQuote(int $id, array $data, object $user): array
    {
        return $this->decideQuote($id, 'TU_CHOI', 'TU_CHOI', $data, $user);
    }

    protected function decideQuote(int $id, string $status, string $decision, array $data, object $user): array
    {
        $this->assertManager($user);
        $lyDo = trim((string) ($data['ly_do'] ?? $data['y_kien'] ?? ''));
        if ($lyDo === '') {
            throw ValidationException::withMessages(['ly_do' => 'Bắt buộc nhập lý do.']);
        }

        return DB::transaction(function () use ($id, $status, $decision, $lyDo, $user) {
            $quote = $this->quoteOrFail($id);
            if ($quote->trang_thai !== 'CHO_DUYET') {
                throw ValidationException::withMessages(['trang_thai' => 'Chỉ giá đang chờ duyệt mới được trả sửa/từ chối.']);
            }
            $field = $status === 'TU_CHOI' ? 'ly_do_tu_choi' : 'ly_do_tra_sua';
            DB::table('noi_bo_gia')->where('id', $id)->update([
                'trang_thai' => $status, $field => $lyDo,
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            DB::table('noi_bo_phe_duyet')->insert([
                'noi_bo_gia_id' => $id, 'quyet_dinh' => $decision, 'gia_duyet' => 0,
                'y_kien' => $lyDo, 'nguoi_duyet_id' => $user->id, 'thoi_diem' => now(),
                'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id,
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, $decision, 'noi_bo_gia', $id, ['ly_do' => $lyDo]);

            return ['message' => $status === 'TU_CHOI' ? 'Đã từ chối giá nội bộ.' : 'Đã trả sửa giá nội bộ.'];
        });
    }

    public function reviseQuote(int $id, object $user): array
    {
        $this->assertFinance($user);

        return DB::transaction(function () use ($id, $user) {
            $quote = $this->quoteOrFail($id);
            if (! in_array($quote->trang_thai, ['DA_DUYET', 'TRA_SUA', 'TU_CHOI'], true)) {
                throw ValidationException::withMessages(['trang_thai' => 'Chỉ giá đã duyệt/trả sửa/từ chối mới được tạo phiên bản mới.']);
            }
            $version = (int) $quote->phien_ban + 1;
            $ma = $quote->ma.'-V'.$version;
            $suffix = 1;
            while (DB::table('noi_bo_gia')->where('ma', $ma)->exists()) {
                $ma = $quote->ma.'-V'.$version.'-'.(++$suffix);
            }
            $values = (array) $quote;
            unset($values['id'], $values['created_date'], $values['updated_date'], $values['deleted']);
            $values['ma'] = $ma;
            $values['phien_ban'] = $version;
            $values['trang_thai'] = 'NHAP';
            $values['gia_duyet'] = 0;
            $values['nguoi_duyet_id'] = null;
            $values['ngay_duyet'] = null;
            $values['khoa_snapshot'] = null;
            $values['ly_do_tra_sua'] = null;
            $values['ly_do_tu_choi'] = null;
            $values['created_date'] = now();
            $values['created_user'] = $user->id;
            $values['updated_date'] = now();
            $values['updated_user'] = $user->id;
            $newId = DB::table('noi_bo_gia')->insertGetId($values);
            Lamoc::log($user, 'TAO_PHIEN_BAN', 'noi_bo_gia', $newId, ['tu' => $id, 'phien_ban' => $version]);

            return ['id' => $newId, 'message' => 'Đã tạo phiên bản giá mới.'];
        });
    }

    public function deleteQuote(int $id, object $user): array
    {
        $this->assertFinance($user);
        $quote = $this->quoteOrFail($id);
        if (! in_array($quote->trang_thai, ['NHAP', 'TRA_SUA', 'TU_CHOI'], true)) {
            throw ValidationException::withMessages(['trang_thai' => 'Không xóa giá đã duyệt/đang chờ duyệt.']);
        }
        if (DB::table('noi_bo_nghiem_thu')->where('noi_bo_gia_id', $id)->where('deleted', 0)->exists()) {
            throw ValidationException::withMessages(['id' => 'Giá đã có nghiệm thu, không thể xóa.']);
        }
        DB::table('noi_bo_gia')->where('id', $id)->update([
            'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XOA', 'noi_bo_gia', $id);

        return ['message' => 'Đã chuyển giá nội bộ vào trạng thái đã xóa.'];
    }

    public function acceptances(array $filters): array
    {
        $rows = DB::table('noi_bo_nghiem_thu as n')
            ->leftJoin('noi_bo_gia as g', 'g.id', '=', 'n.noi_bo_gia_id')
            ->leftJoin('don_hang as d', 'd.id', '=', 'n.don_hang_id')
            ->leftJoin('lenh as l', 'l.id', '=', 'n.lenh_id')
            ->where('n.deleted', 0)
            ->when($filters['q'] ?? null, function ($q, $v) {
                $v = trim((string) $v);
                $q->where(function ($w) use ($v) {
                    $w->where('n.ma', 'like', "%{$v}%")->orWhere('g.ma', 'like', "%{$v}%")
                        ->orWhere('d.ma', 'like', "%{$v}%")->orWhere('l.ma', 'like', "%{$v}%");
                });
            })
            ->when($filters['noi_bo_gia_id'] ?? null, fn ($q, $v) => $q->where('n.noi_bo_gia_id', $v))
            ->when($filters['trang_thai'] ?? null, fn ($q, $v) => $q->where('n.trang_thai', $v))
            ->orderByDesc('n.id')->limit(400)
            ->get(['n.*', 'g.ma as gia_ma', 'g.so_luong as gia_so_luong', 'd.ma as don_hang_ma', 'l.ma as lenh_ma'])
            ->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function addAcceptance(array $data, object $user): array
    {
        $this->assertFinance($user);

        return DB::transaction(function () use ($data, $user) {
            $quoteId = (int) ($data['noi_bo_gia_id'] ?? 0);
            $quote = $this->quoteOrFail($quoteId);
            if ($quote->trang_thai !== 'DA_DUYET') {
                throw ValidationException::withMessages(['noi_bo_gia_id' => 'Chỉ nghiệm thu theo giá đã duyệt.']);
            }
            $qty = round((float) ($data['so_luong'] ?? 0), 3);
            if ($qty <= 0) {
                throw ValidationException::withMessages(['so_luong' => 'Số lượng nghiệm thu phải lớn hơn 0.']);
            }
            $accepted = (float) DB::table('noi_bo_nghiem_thu')->where('noi_bo_gia_id', $quoteId)
                ->where('trang_thai', 'DA_CHAP_NHAN')->where('deleted', 0)->sum('so_luong');
            if ((float) $quote->so_luong > 0 && $accepted + $qty > (float) $quote->so_luong + 0.0001) {
                throw ValidationException::withMessages([
                    'so_luong' => 'Vượt quá số lượng của giá đã duyệt (còn '.round((float) $quote->so_luong - $accepted, 3).').',
                ]);
            }

            $price = round((float) ($data['gia_ap_dung'] ?? $quote->gia_duyet), 2);
            if (abs($price - (float) $quote->gia_duyet) > 0.01) {
                throw ValidationException::withMessages(['gia_ap_dung' => 'Giá áp dụng phải bằng giá đã duyệt.']);
            }

            $ma = trim((string) ($data['ma'] ?? '')) ?: $this->nextCode('NB-NT-', 'noi_bo_nghiem_thu');
            if (DB::table('noi_bo_nghiem_thu')->where('ma', $ma)->exists()) {
                throw ValidationException::withMessages(['ma' => 'Mã nghiệm thu đã tồn tại.']);
            }

            $values = [
                'ma' => $ma,
                'noi_bo_gia_id' => $quoteId,
                'don_hang_id' => $quote->don_hang_id,
                'lenh_id' => $quote->lenh_id,
                'ben_giao' => $quote->ben_giao,
                'ben_nhan' => $quote->ben_nhan,
                'so_luong' => $qty,
                'gia_ap_dung' => $price,
                'gia_tri' => round($qty * $price, 2),
                'ngay_chap_nhan' => $data['ngay_chap_nhan'] ?? now()->toDateString(),
                'trang_thai' => 'DA_CHAP_NHAN',
                'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
                'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id,
                'updated_date' => now(), 'updated_user' => $user->id,
            ];
            $id = DB::table('noi_bo_nghiem_thu')->insertGetId($values);
            Lamoc::log($user, 'NGHIEM_THU', 'noi_bo_nghiem_thu', $id, $values);

            return ['id' => $id, 'message' => 'Đã ghi nhận doanh thu nội bộ một lần theo lượng nghiệm thu.'];
        });
    }

    public function deleteAcceptance(int $id, object $user): array
    {
        $this->assertManager($user);
        $row = DB::table('noi_bo_nghiem_thu')->where('id', $id)->where('deleted', 0)->first();
        abort_if(! $row, 404, 'Không tìm thấy nghiệm thu nội bộ.');
        DB::table('noi_bo_nghiem_thu')->where('id', $id)->update([
            'trang_thai' => 'HUY', 'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'HUY_NGHIEM_THU', 'noi_bo_nghiem_thu', $id);

        return ['message' => 'Đã hủy nghiệm thu; doanh thu nội bộ được loại khỏi tổng hợp.'];
    }

    public function costs(array $filters): array
    {
        $rows = DB::table('noi_bo_chi_phi as c')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'c.nguoi_duyet_id')
            ->where('c.deleted', 0)
            ->when($filters['q'] ?? null, function ($q, $v) {
                $v = trim((string) $v);
                $q->where(function ($w) use ($v) {
                    $w->where('c.ma', 'like', "%{$v}%")->orWhere('c.nguon_chung_tu', 'like', "%{$v}%")
                        ->orWhere('c.ghi_chu', 'like', "%{$v}%");
                });
            })
            ->when($filters['ky'] ?? null, fn ($q, $v) => $q->where('c.ky', $v))
            ->when($filters['pham_vi'] ?? null, fn ($q, $v) => $q->where('c.pham_vi', $v))
            ->when($filters['loai_chi_phi'] ?? null, fn ($q, $v) => $q->where('c.loai_chi_phi', $v))
            ->when($filters['trang_thai'] ?? null, fn ($q, $v) => $q->where('c.trang_thai', $v))
            ->orderByDesc('c.id')->limit(400)
            ->get(['c.*', 'u.ho_ten as nguoi_duyet_ten'])->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function saveCost(array $data, object $user, ?int $id = null): array
    {
        $this->assertFinance($user);

        $type = (string) ($data['loai_chi_phi'] ?? 'NVL');
        if (! array_key_exists($type, Lamoc::config('option_sets.cost_line_type', []))) {
            throw ValidationException::withMessages(['loai_chi_phi' => 'Loại chi phí không hợp lệ.']);
        }
        $scope = (string) ($data['pham_vi'] ?? 'XUONG');
        if (! array_key_exists($scope, Lamoc::config('option_sets.cost_scope', []))) {
            throw ValidationException::withMessages(['pham_vi' => 'Phạm vi chi phí không hợp lệ.']);
        }
        $amount = round((float) ($data['so_tien'] ?? 0), 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['so_tien' => 'Số tiền phải lớn hơn 0.']);
        }
        $ky = (string) ($data['ky'] ?? now()->format('Y-m'));
        if (! preg_match('/^\d{4}-\d{2}$/', $ky)) {
            throw ValidationException::withMessages(['ky' => 'Kỳ phải có dạng YYYY-MM.']);
        }

        $values = [
            'loai_chi_phi' => $type,
            'pham_vi' => $scope,
            'doi_tuong' => $this->clean($data['doi_tuong'] ?? 'LENH', 30) ?: 'LENH',
            'doi_tuong_id' => $this->nullableId($data['doi_tuong_id'] ?? null),
            'so_tien' => $amount,
            'ky' => $ky,
            'nguon_chung_tu' => $this->clean($data['nguon_chung_tu'] ?? null, 255),
            'ngay_ghi_nhan' => $data['ngay_ghi_nhan'] ?? now()->toDateString(),
            'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
            'updated_date' => now(),
            'updated_user' => $user->id,
        ];

        if ($id) {
            $row = DB::table('noi_bo_chi_phi')->where('id', $id)->where('deleted', 0)->first();
            abort_if(! $row, 404, 'Không tìm thấy chi phí.');
            if ($row->trang_thai === 'DA_DUYET') {
                throw ValidationException::withMessages(['trang_thai' => 'Chi phí đã duyệt không được sửa.']);
            }
            DB::table('noi_bo_chi_phi')->where('id', $id)->update($values);
            Lamoc::log($user, 'SUA', 'noi_bo_chi_phi', $id, $values);

            return ['id' => $id, 'message' => 'Đã cập nhật chi phí.'];
        }

        $ma = trim((string) ($data['ma'] ?? '')) ?: $this->nextCode('NB-CP-', 'noi_bo_chi_phi');
        if (DB::table('noi_bo_chi_phi')->where('ma', $ma)->exists()) {
            throw ValidationException::withMessages(['ma' => 'Mã chi phí đã tồn tại.']);
        }
        $values += [
            'ma' => $ma, 'trang_thai' => 'NHAP', 'deleted' => 0,
            'created_date' => now(), 'created_user' => $user->id,
        ];
        $newId = DB::table('noi_bo_chi_phi')->insertGetId($values);
        Lamoc::log($user, 'THEM', 'noi_bo_chi_phi', $newId, $values);

        return ['id' => $newId, 'message' => 'Đã ghi nhận chi phí nháp.'];
    }

    public function approveCost(int $id, object $user): array
    {
        $this->assertManager($user);
        $row = DB::table('noi_bo_chi_phi')->where('id', $id)->where('deleted', 0)->first();
        abort_if(! $row, 404, 'Không tìm thấy chi phí.');
        if ($row->trang_thai === 'DA_DUYET') {
            return ['message' => 'Chi phí đã duyệt.'];
        }
        DB::table('noi_bo_chi_phi')->where('id', $id)->update([
            'trang_thai' => 'DA_DUYET', 'nguoi_duyet_id' => $user->id,
            'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'PHE_DUYET', 'noi_bo_chi_phi', $id);

        return ['message' => 'Đã duyệt chi phí; chi phí được đưa vào P&L.'];
    }

    public function rejectCost(int $id, array $data, object $user): array
    {
        $this->assertManager($user);
        $lyDo = trim((string) ($data['ly_do'] ?? ''));
        if ($lyDo === '') {
            throw ValidationException::withMessages(['ly_do' => 'Bắt buộc nhập lý do từ chối.']);
        }
        DB::table('noi_bo_chi_phi')->where('id', $id)->update([
            'trang_thai' => 'TU_CHOI', 'ghi_chu' => $lyDo,
            'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'TU_CHOI', 'noi_bo_chi_phi', $id, ['ly_do' => $lyDo]);

        return ['message' => 'Đã từ chối chi phí.'];
    }

    public function deleteCost(int $id, object $user): array
    {
        $row = DB::table('noi_bo_chi_phi')->where('id', $id)->where('deleted', 0)->first();
        abort_if(! $row, 404, 'Không tìm thấy chi phí.');
        if ($row->trang_thai === 'DA_DUYET' && ! $user->isAdmin()) {
            throw ValidationException::withMessages(['trang_thai' => 'Chỉ quản trị viên được xóa chi phí đã duyệt.']);
        }
        DB::table('noi_bo_chi_phi')->where('id', $id)->update([
            'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XOA', 'noi_bo_chi_phi', $id);

        return ['message' => 'Đã chuyển chi phí vào trạng thái đã xóa.'];
    }

    public function references(array $filters): array
    {
        $rows = DB::table('noi_bo_tham_chieu as r')
            ->leftJoin('don_hang as d', 'd.id', '=', 'r.don_hang_id')
            ->where('r.deleted', 0)
            ->when($filters['ky'] ?? null, fn ($q, $v) => $q->where('r.ky', $v))
            ->when($filters['q'] ?? null, function ($q, $v) {
                $v = trim((string) $v);
                $q->where(function ($w) use ($v) {
                    $w->where('r.ma', 'like', "%{$v}%")->orWhere('d.ma', 'like', "%{$v}%")->orWhere('r.ghi_chu', 'like', "%{$v}%");
                });
            })
            ->orderByDesc('r.id')->limit(400)
            ->get(['r.*', 'd.ma as don_hang_ma'])->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function saveReference(array $data, object $user, ?int $id = null): array
    {
        $this->assertFinance($user);
        $price = round((float) ($data['gia_ban'] ?? 0), 2);
        $revenue = round((float) ($data['doanh_thu_ghi_nhan'] ?? 0), 2);
        $vpCost = round((float) ($data['chi_phi_vp'] ?? 0), 2);
        if ($price < 0 || $revenue < 0 || $vpCost < 0) {
            throw ValidationException::withMessages(['gia_ban' => 'Giá bán/doanh thu/chi phí không được âm.']);
        }
        if ($revenue > 0 && $price > 0 && $revenue > $price + 0.01) {
            throw ValidationException::withMessages(['doanh_thu_ghi_nhan' => 'Doanh thu ghi nhận không được lớn hơn giá bán của đơn.']);
        }
        $ky = (string) ($data['ky'] ?? now()->format('Y-m'));
        if (! preg_match('/^\d{4}-\d{2}$/', $ky)) {
            throw ValidationException::withMessages(['ky' => 'Kỳ phải có dạng YYYY-MM.']);
        }

        $values = [
            'don_hang_id' => $this->nullableId($data['don_hang_id'] ?? null),
            'gia_ban' => $price, 'doanh_thu_ghi_nhan' => $revenue, 'chi_phi_vp' => $vpCost,
            'ngay_ghi_nhan' => $data['ngay_ghi_nhan'] ?? now()->toDateString(),
            'ky' => $ky, 'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
            'updated_date' => now(), 'updated_user' => $user->id,
        ];

        if ($id) {
            DB::table('noi_bo_tham_chieu')->where('id', $id)->update($values);
            Lamoc::log($user, 'SUA', 'noi_bo_tham_chieu', $id, $values);

            return ['id' => $id, 'message' => 'Đã cập nhật tham chiếu thương mại.'];
        }
        $ma = trim((string) ($data['ma'] ?? '')) ?: $this->nextCode('NB-TM-', 'noi_bo_tham_chieu');
        if (DB::table('noi_bo_tham_chieu')->where('ma', $ma)->exists()) {
            throw ValidationException::withMessages(['ma' => 'Mã tham chiếu đã tồn tại.']);
        }
        $values += ['ma' => $ma, 'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id];
        $newId = DB::table('noi_bo_tham_chieu')->insertGetId($values);
        Lamoc::log($user, 'THEM', 'noi_bo_tham_chieu', $newId, $values);

        return ['id' => $newId, 'message' => 'Đã ghi nhận tham chiếu thương mại.'];
    }

    public function deleteReference(int $id, object $user): array
    {
        $this->assertFinance($user);
        DB::table('noi_bo_tham_chieu')->where('id', $id)->update([
            'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XOA', 'noi_bo_tham_chieu', $id);

        return ['message' => 'Đã xóa tham chiếu thương mại.'];
    }

    public function categories(): array
    {
        return DB::table('co_cau_danh_muc')->where('deleted', 0)->orderBy('ma')
            ->get()->map(fn ($r) => (array) $r)->all();
    }

    public function saveCategory(array $data, object $user, ?int $id = null): array
    {
        $this->assertFinance($user);
        $ma = trim((string) ($data['ma'] ?? '')) ?: $this->nextCode('NB-NHOM-', 'co_cau_danh_muc');
        $ten = trim((string) ($data['ten'] ?? ''));
        if ($ten === '') {
            throw ValidationException::withMessages(['ten' => 'Bắt buộc nhập tên nhóm chi phí.']);
        }
        $values = [
            'ma' => $ma, 'ten' => $ten,
            'pham_vi' => (string) ($data['pham_vi'] ?? 'XUONG'),
            'loai' => (string) ($data['loai'] ?? 'TRUC_TIEP'),
            'tai_khoan_quan_tri' => $this->clean($data['tai_khoan_quan_tri'] ?? null, 60),
            'trang_thai' => (string) ($data['trang_thai'] ?? 'HOAT_DONG'),
            'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
            'updated_date' => now(), 'updated_user' => $user->id,
        ];
        if ($id) {
            DB::table('co_cau_danh_muc')->where('id', $id)->update($values);
            Lamoc::log($user, 'SUA', 'co_cau_danh_muc', $id, $values);

            return ['id' => $id, 'message' => 'Đã cập nhật nhóm chi phí.'];
        }
        if (DB::table('co_cau_danh_muc')->where('ma', $ma)->exists()) {
            throw ValidationException::withMessages(['ma' => 'Mã nhóm chi phí đã tồn tại.']);
        }
        $values += ['deleted' => 0, 'created_date' => now(), 'created_user' => $user->id];
        $newId = DB::table('co_cau_danh_muc')->insertGetId($values);
        Lamoc::log($user, 'THEM', 'co_cau_danh_muc', $newId, $values);

        return ['id' => $newId, 'message' => 'Đã thêm nhóm chi phí.'];
    }

    public function deleteCategory(int $id, object $user): array
    {
        $this->assertFinance($user);
        DB::table('co_cau_danh_muc')->where('id', $id)->update([
            'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XOA', 'co_cau_danh_muc', $id);

        return ['message' => 'Đã xóa nhóm chi phí.'];
    }

    public function estimateLines(array $filters): array
    {
        $rows = DB::table('co_cau_du_toan')->where('deleted', 0)
            ->when($filters['loai_chi_phi'] ?? null, fn ($q, $v) => $q->where('loai_chi_phi', $v))
            ->when($filters['pham_vi'] ?? null, fn ($q, $v) => $q->where('pham_vi', $v))
            ->when($filters['q'] ?? null, function ($q, $v) {
                $v = trim((string) $v);
                $q->where(function ($w) use ($v) {
                    $w->where('ma', 'like', "%{$v}%")->orWhere('ten', 'like', "%{$v}%")->orWhere('nguon', 'like', "%{$v}%");
                });
            })
            ->orderByDesc('id')->limit(400)->get()->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function saveEstimateLine(array $data, object $user, ?int $id = null): array
    {
        $this->assertFinance($user);
        $qty = round((float) ($data['so_luong'] ?? 1), 3);
        $price = round((float) ($data['don_gia'] ?? 0), 2);
        if ($qty <= 0 || $price < 0) {
            throw ValidationException::withMessages(['so_luong' => 'Số lượng phải lớn hơn 0 và đơn giá không được âm.']);
        }
        $doTinCay = (string) ($data['do_tin_cay'] ?? 'CHAC_CHAN');
        if (! array_key_exists($doTinCay, Lamoc::config('option_sets.cost_reliability', []))) {
            throw ValidationException::withMessages(['do_tin_cay' => 'Độ tin cậy không hợp lệ.']);
        }
        $values = [
            'doi_tuong' => (string) ($data['doi_tuong'] ?? 'SAN_PHAM'),
            'doi_tuong_id' => $this->nullableId($data['doi_tuong_id'] ?? null),
            'pham_vi' => (string) ($data['pham_vi'] ?? 'XUONG'),
            'loai_chi_phi' => (string) ($data['loai_chi_phi'] ?? 'NVL'),
            'ten' => trim((string) ($data['ten'] ?? '')),
            'so_luong' => $qty, 'don_vi' => $this->clean($data['don_vi'] ?? null, 30),
            'don_gia' => $price, 'thanh_tien' => round($qty * $price, 2),
            'nguon' => $this->clean($data['nguon'] ?? null, 180),
            'phien_ban' => (int) ($data['phien_ban'] ?? 1),
            'do_tin_cay' => $doTinCay,
            'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
            'updated_date' => now(), 'updated_user' => $user->id,
        ];
        if ($values['ten'] === '') {
            throw ValidationException::withMessages(['ten' => 'Bắt buộc nhập tên khoản dự toán.']);
        }
        if ($id) {
            DB::table('co_cau_du_toan')->where('id', $id)->update($values);
            Lamoc::log($user, 'SUA', 'co_cau_du_toan', $id, $values);

            return ['id' => $id, 'message' => 'Đã cập nhật dòng dự toán.'];
        }
        $ma = trim((string) ($data['ma'] ?? '')) ?: $this->nextCode('NB-DT-', 'co_cau_du_toan');
        if (DB::table('co_cau_du_toan')->where('ma', $ma)->exists()) {
            throw ValidationException::withMessages(['ma' => 'Mã dự toán đã tồn tại.']);
        }
        $values += ['ma' => $ma, 'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id];
        $newId = DB::table('co_cau_du_toan')->insertGetId($values);
        Lamoc::log($user, 'THEM', 'co_cau_du_toan', $newId, $values);

        return ['id' => $newId, 'message' => 'Đã thêm dòng dự toán.'];
    }

    public function deleteEstimateLine(int $id, object $user): array
    {
        $this->assertFinance($user);
        DB::table('co_cau_du_toan')->where('id', $id)->update([
            'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XOA', 'co_cau_du_toan', $id);

        return ['message' => 'Đã xóa dòng dự toán.'];
    }

    public function policies(): array
    {
        $rows = DB::table('bien_loi_nhuan_chinh_sach')->where('deleted', 0)->orderByDesc('id')
            ->get()->map(function ($row) {
                $row = (array) $row;
                $row['tong_ty_trong'] = round((float) $row['ty_trong_nvl'] + (float) $row['ty_trong_cong'] + (float) $row['ty_trong_khac'] + (float) $row['ty_trong_lai'], 2);
                $row['canh_bao_tong'] = abs($row['tong_ty_trong'] - 100) > 0.01;

                return $row;
            })->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function savePolicy(array $data, object $user, ?int $id = null): array
    {
        $this->assertManager($user);
        $values = [
            'ten' => trim((string) ($data['ten'] ?? '')),
            'ky_muc_tieu' => $this->clean($data['ky_muc_tieu'] ?? null, 7),
            'tu_ngay' => $data['tu_ngay'] ?? null,
            'den_ngay' => $data['den_ngay'] ?? null,
            'ty_trong_nvl' => round((float) ($data['ty_trong_nvl'] ?? 30), 2),
            'ty_trong_cong' => round((float) ($data['ty_trong_cong'] ?? 30), 2),
            'ty_trong_khac' => round((float) ($data['ty_trong_khac'] ?? 25), 2),
            'ty_trong_lai' => round((float) ($data['ty_trong_lai'] ?? 15), 2),
            'nguoi_duyet_id' => $user->id,
            'trang_thai' => (string) ($data['trang_thai'] ?? 'HOAT_DONG'),
            'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
            'updated_date' => now(), 'updated_user' => $user->id,
        ];
        if ($values['ten'] === '') {
            throw ValidationException::withMessages(['ten' => 'Bắt buộc nhập tên chính sách.']);
        }
        foreach (['ty_trong_nvl', 'ty_trong_cong', 'ty_trong_khac', 'ty_trong_lai'] as $field) {
            if ($values[$field] < 0 || $values[$field] > 100) {
                throw ValidationException::withMessages([$field => 'Tỷ trọng phải nằm trong khoảng 0–100%.']);
            }
        }
        if ($id) {
            DB::table('bien_loi_nhuan_chinh_sach')->where('id', $id)->update($values);
            Lamoc::log($user, 'SUA', 'bien_loi_nhuan_chinh_sach', $id, $values);

            return ['id' => $id, 'message' => 'Đã cập nhật chính sách biên lợi nhuận.'];
        }
        $ma = trim((string) ($data['ma'] ?? '')) ?: $this->nextCode('NB-CS-', 'bien_loi_nhuan_chinh_sach');
        if (DB::table('bien_loi_nhuan_chinh_sach')->where('ma', $ma)->exists()) {
            throw ValidationException::withMessages(['ma' => 'Mã chính sách đã tồn tại.']);
        }
        $values += ['ma' => $ma, 'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id];
        $newId = DB::table('bien_loi_nhuan_chinh_sach')->insertGetId($values);
        Lamoc::log($user, 'THEM', 'bien_loi_nhuan_chinh_sach', $newId, $values);

        return ['id' => $newId, 'message' => 'Đã thêm chính sách biên lợi nhuận.'];
    }

    public function deletePolicy(int $id, object $user): array
    {
        $this->assertManager($user);
        DB::table('bien_loi_nhuan_chinh_sach')->where('id', $id)->update([
            'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XOA', 'bien_loi_nhuan_chinh_sach', $id);

        return ['message' => 'Đã xóa chính sách biên lợi nhuận.'];
    }

    public function scenarios(array $filters): array
    {
        $rows = DB::table('co_cau_kich_ban as k')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'k.nguoi_tinh_id')
            ->where('k.deleted', 0)
            ->when($filters['q'] ?? null, function ($q, $v) {
                $v = trim((string) $v);
                $q->where(function ($w) use ($v) {
                    $w->where('k.ma', 'like', "%{$v}%")->orWhere('k.ten', 'like', "%{$v}%")
                        ->orWhere('k.phien_ban_du_lieu', 'like', "%{$v}%");
                });
            })
            ->orderByDesc('k.id')->limit(300)
            ->get(['k.*', 'u.ho_ten as nguoi_tinh_ten'])->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function computeScenario(array $data, object $user): array
    {
        $this->assertFinance($user);
        $sale = round((float) ($data['gia_ban'] ?? 0), 2);
        if ($sale < 0) {
            throw ValidationException::withMessages(['gia_ban' => 'Giá bán không được âm.']);
        }
        $nvl = round((float) ($data['chi_phi_nvl'] ?? 0), 2);
        $labor = round((float) ($data['chi_phi_cong'] ?? 0), 2);
        $other = round((float) ($data['chi_phi_khac'] ?? 0), 2);
        $tamTinh = (bool) ($data['co_tam_tinh'] ?? false);
        $lineIds = array_filter(array_map('intval', (array) ($data['du_toan_ids'] ?? [])));
        if ($lineIds) {
            $lines = DB::table('co_cau_du_toan')->whereIn('id', $lineIds)->where('deleted', 0)->get();
            $nvl = $labor = $other = 0;
            foreach ($lines as $line) {
                $amount = (float) $line->thanh_tien;
                if ($line->loai_chi_phi === 'NVL') {
                    $nvl += $amount;
                } elseif ($line->loai_chi_phi === 'NHAN_CONG') {
                    $labor += $amount;
                } else {
                    $other += $amount;
                }
                if ($line->do_tin_cay === 'TAM_TINH') {
                    $tamTinh = true;
                }
            }
        }
        if ($nvl < 0 || $labor < 0 || $other < 0) {
            throw ValidationException::withMessages(['chi_phi_nvl' => 'Chi phí không được âm.']);
        }
        $total = round($nvl + $labor + $other, 2);
        $profit = round($sale - $total, 2);
        $ratio = $sale > 0 ? round($profit / $sale * 100, 2) : null;
        $shares = [
            'ty_trong_nvl' => $sale > 0 ? round($nvl / $sale * 100, 2) : null,
            'ty_trong_cong' => $sale > 0 ? round($labor / $sale * 100, 2) : null,
            'ty_trong_khac' => $sale > 0 ? round($other / $sale * 100, 2) : null,
            'ty_trong_lai' => $ratio,
        ];
        $ma = $this->nextCode('NB-KB-', 'co_cau_kich_ban');
        $values = [
            'ma' => $ma,
            'ten' => trim((string) ($data['ten'] ?? '')) ?: 'Kịch bản '.now()->format('d/m H:i'),
            'phien_ban_du_lieu' => $this->clean($data['phien_ban_du_lieu'] ?? null, 60),
            'gia_ban' => $sale,
            'chi_phi_nvl' => $nvl, 'chi_phi_cong' => $labor, 'chi_phi_khac' => $other,
            'tong_chi_phi' => $total, 'loi_nhuan' => $profit, 'ty_suat' => $ratio,
            'ty_trong_nvl' => $shares['ty_trong_nvl'], 'ty_trong_cong' => $shares['ty_trong_cong'],
            'ty_trong_khac' => $shares['ty_trong_khac'], 'ty_trong_lai' => $shares['ty_trong_lai'],
            'co_tam_tinh' => $tamTinh, 'nguoi_tinh_id' => $user->id, 'thoi_diem_tinh' => now(),
            'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
            'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id,
            'updated_date' => now(), 'updated_user' => $user->id,
        ];
        $id = DB::table('co_cau_kich_ban')->insertGetId($values);
        Lamoc::log($user, 'TINH_KICH_BAN', 'co_cau_kich_ban', $id, $values);

        $policy = DB::table('bien_loi_nhuan_chinh_sach')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
            ->orderByDesc('id')->first();
        $warnings = [];
        if ($sale <= 0) {
            $warnings[] = 'Giá bán bằng 0: không áp dụng tỷ suất, không chia cho 0.';
        }
        if ($tamTinh) {
            $warnings[] = 'Có dòng tạm tính: kết quả chỉ là dự kiến, không trình bày như số liệu chắc chắn.';
        }
        if ($policy) {
            if ($shares['ty_trong_nvl'] !== null && abs($shares['ty_trong_nvl'] - (float) $policy->ty_trong_nvl) > 0.01) {
                $warnings[] = 'Tỷ trọng NVL lệch so với chính sách tham chiếu; không tự động từ chối.';
            }
            if ($ratio !== null && abs($ratio - (float) $policy->ty_trong_lai) > 0.01) {
                $warnings[] = 'Biên lợi nhuận lệch so với tỷ trọng lãi tham chiếu; cần người có thẩm quyền xem xét.';
            }
        }

        return [
            'id' => $id,
            'message' => 'Đã lưu kịch bản cơ cấu chi phí.',
            'data' => array_merge($values, $shares),
            'canh_bao' => $warnings,
            'ap_dung_ty_suat' => $sale > 0,
        ];
    }

    public function deleteScenario(int $id, object $user): array
    {
        $this->assertFinance($user);
        DB::table('co_cau_kich_ban')->where('id', $id)->update([
            'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XOA', 'co_cau_kich_ban', $id);

        return ['message' => 'Đã xóa kịch bản cơ cấu.'];
    }

    protected function quoteOrFail(int $id): object
    {
        $row = DB::table('noi_bo_gia')->where('id', $id)->where('deleted', 0)->first();
        abort_if(! $row, 404, 'Không tìm thấy giá nội bộ.');

        return $row;
    }

    protected function monthRange(string $ky): array
    {
        try {
            $start = Carbon::createFromFormat('Y-m', $ky)->startOfMonth();
        } catch (\Throwable $e) {
            $start = now()->startOfMonth();
        }

        return [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()];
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
        abort_unless(in_array($user->vai_tro_chinh, ['ADMIN', 'QUAN_LY', 'KE_TOAN'], true), 403, 'Bạn không có quyền truy cập dữ liệu tài chính nội bộ.');
    }
}
