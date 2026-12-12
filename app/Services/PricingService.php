<?php

namespace App\Services;

use App\Support\Lamoc;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Nghiệp vụ định giá & báo giá nội bộ (Module 10).
 * Luồng: Nháp → Tính dự toán → Xưởng đề xuất → Thương lượng → Thống nhất
 *        → Chờ duyệt → Duyệt / Trả sửa / Từ chối. Giá đã duyệt là bất biến.
 */
class PricingService
{
    public const EDITABLE = ['NHAP', 'TINH_DU_TOAN', 'TRA_SUA'];

    public function stats(?string $month = null): array
    {
        $month = $month ?: now()->format('Y-m');
        $start = $month.'-01';
        $end = Carbon::parse($start)->endOfMonth()->toDateString();

        $base = DB::table('bao_gia')->where('deleted', 0);
        $byState = (clone $base)->selectRaw('trang_thai, count(*) as so_luong')
            ->groupBy('trang_thai')->pluck('so_luong', 'trang_thai')->all();

        $approved = (clone $base)->where('trang_thai', 'DA_DUYET');
        $approvedValue = (float) $this->scalar(
            (clone $approved)->selectRaw('coalesce(sum(gia_chot * so_luong), 0) as v')
        );
        $approvedCost = (float) $this->scalar(
            (clone $approved)->selectRaw('coalesce(sum(gia_von_du_kien * so_luong), 0) as v')
        );
        $avgMargin = (float) (clone $approved)->avg('bien_loi_nhuan_pct');

        $pending = (clone $base)->where('trang_thai', 'CHO_DUYET');
        $pendingValue = (float) $this->scalar(
            (clone $pending)->selectRaw('coalesce(sum(gia_thong_nhat * so_luong), 0) as v')
        );

        $dueSoon = (clone $base)->whereNotIn('trang_thai', ['DA_DUYET', 'TU_CHOI'])
            ->whereNotNull('ngay_can')
            ->whereBetween('ngay_can', [now()->toDateString(), now()->addDays(7)->toDateString()])
            ->count();

        return [
            'thang' => $month,
            'tong' => (clone $base)->count(),
            'nhap' => (int) ($byState['NHAP'] ?? 0),
            'tinh_du_toan' => (int) ($byState['TINH_DU_TOAN'] ?? 0),
            'de_xuat' => (int) (($byState['XUONG_DE_XUAT'] ?? 0) + ($byState['THUONG_LUONG'] ?? 0)),
            'thong_nhat' => (int) ($byState['THONG_NHAT'] ?? 0),
            'cho_duyet' => (int) ($byState['CHO_DUYET'] ?? 0),
            'da_duyet' => (int) ($byState['DA_DUYET'] ?? 0),
            'tra_sua' => (int) ($byState['TRA_SUA'] ?? 0),
            'tu_choi' => (int) ($byState['TU_CHOI'] ?? 0),
            'gia_tri_da_duyet' => round($approvedValue, 2),
            'gia_von_da_duyet' => round($approvedCost, 2),
            'bien_loi_nhuan_tb' => round($avgMargin, 2),
            'gia_tri_cho_duyet' => round($pendingValue, 2),
            'sap_den_han' => $dueSoon,
            'trong_thang' => (clone $base)->whereDate('created_date', '>=', $start)
                ->whereDate('created_date', '<=', $end)->count(),
        ];
    }

    public function lookups(): array
    {
        return [
            'customers' => DB::table('khach_hang')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
                ->orderBy('ten')->get(['id', 'ma', 'ten'])->map(fn ($r) => (array) $r)->all(),
            'products' => DB::table('san_pham')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
                ->orderBy('ten')->get(['id', 'ma', 'ten', 'nhom'])->map(fn ($r) => (array) $r)->all(),
            'versions' => DB::table('phien_ban as p')
                ->leftJoin('bien_the as b', 'b.id', '=', 'p.bien_the_id')
                ->leftJoin('san_pham as s', 's.id', '=', 'b.san_pham_id')
                ->where('p.deleted', 0)
                ->orderByDesc('p.id')
                ->get(['p.id', 'p.ma', 'p.ten', 'p.trang_thai', 'p.bien_the_id', 'b.san_pham_id',
                    's.ma as san_pham_ma', 's.ten as san_pham_ten'])
                ->map(fn ($r) => (array) $r)->all(),
            'users' => DB::table('tai_khoan')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
                ->orderBy('ho_ten')->get(['id', 'ten_dang_nhap', 'ho_ten'])->map(fn ($r) => (array) $r)->all(),
            'quotes' => DB::table('bao_gia')->where('deleted', 0)->orderByDesc('id')
                ->get(['id', 'ma', 'trang_thai', 'khach_hang_id', 'san_pham_id', 'phien_ban_so'])
                ->map(fn ($r) => (array) $r)->all(),
        ];
    }

    public function quotes(array $filters = []): array
    {
        $query = DB::table('bao_gia as b')
            ->leftJoin('khach_hang as k', 'k.id', '=', 'b.khach_hang_id')
            ->leftJoin('san_pham as s', 's.id', '=', 'b.san_pham_id')
            ->leftJoin('phien_ban as p', 'p.id', '=', 'b.phien_ban_id')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'b.nguoi_phu_trach_id')
            ->where('b.deleted', 0)
            ->select('b.*', 'k.ma as khach_hang_ma', 'k.ten as khach_hang_ten',
                's.ma as san_pham_ma', 's.ten as san_pham_ten',
                'p.ma as phien_ban_ma', 'p.ten as phien_ban_ten', 'u.ho_ten as nguoi_phu_trach_ten')
            ->selectSub(
                DB::table('bao_gia_dong')->selectRaw('count(*)')->whereColumn('bao_gia_dong.bao_gia_id', 'b.id')->where('bao_gia_dong.deleted', 0),
                'so_dong'
            )
            ->selectSub(
                DB::table('bao_gia_dong')->selectRaw('coalesce(sum(thanh_tien), 0)')->whereColumn('bao_gia_dong.bao_gia_id', 'b.id')->where('bao_gia_dong.deleted', 0),
                'tong_dong'
            )
            ->selectSub(
                DB::table('bao_gia_de_xuat')->selectRaw('count(*)')->whereColumn('bao_gia_de_xuat.bao_gia_id', 'b.id')->where('bao_gia_de_xuat.deleted', 0),
                'so_de_xuat'
            )
            ->selectSub(
                DB::table('bao_gia_phe_duyet')->selectRaw('count(*)')->whereColumn('bao_gia_phe_duyet.bao_gia_id', 'b.id')->where('bao_gia_phe_duyet.deleted', 0),
                'so_phe_duyet'
            )
            ->orderByDesc('b.id');

        if (! empty($filters['q'])) {
            $q = '%'.trim($filters['q']).'%';
            $query->where(function ($sub) use ($q) {
                $sub->where('b.ma', 'like', $q)->orWhere('b.pham_vi', 'like', $q)
                    ->orWhere('b.ghi_chu', 'like', $q)->orWhere('k.ten', 'like', $q)
                    ->orWhere('s.ten', 'like', $q);
            });
        }
        foreach (['trang_thai', 'khach_hang_id', 'san_pham_id'] as $field) {
            if (! empty($filters[$field])) {
                $query->where('b.'.$field, in_array($field, ['khach_hang_id', 'san_pham_id'], true) ? (int) $filters[$field] : $filters[$field]);
            }
        }
        if (! empty($filters['pending'])) {
            $query->whereIn('b.trang_thai', ['CHO_DUYET', 'TRA_SUA']);
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('b.created_date', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('b.created_date', '<=', $filters['date_to']);
        }

        return ['rows' => $query->limit(300)->get()->map(fn ($r) => (array) $r)->all()];
    }

    public function quoteDetail(int $id): array
    {
        $quote = DB::table('bao_gia as b')
            ->leftJoin('khach_hang as k', 'k.id', '=', 'b.khach_hang_id')
            ->leftJoin('san_pham as s', 's.id', '=', 'b.san_pham_id')
            ->leftJoin('bien_the as bt', 'bt.id', '=', 'b.bien_the_id')
            ->leftJoin('phien_ban as p', 'p.id', '=', 'b.phien_ban_id')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'b.nguoi_phu_trach_id')
            ->leftJoin('tai_khoan as d', 'd.id', '=', 'b.nguoi_duyet_id')
            ->leftJoin('bao_gia as g', 'g.id', '=', 'b.bao_gia_goc_id')
            ->where('b.id', $id)->where('b.deleted', 0)
            ->select('b.*', 'k.ma as khach_hang_ma', 'k.ten as khach_hang_ten',
                's.ma as san_pham_ma', 's.ten as san_pham_ten',
                'bt.ma as bien_the_ma', 'bt.ten as bien_the_ten',
                'p.ma as phien_ban_ma', 'p.ten as phien_ban_ten', 'p.trang_thai as phien_ban_trang_thai',
                'u.ho_ten as nguoi_phu_trach_ten', 'd.ho_ten as nguoi_duyet_ten', 'g.ma as bao_gia_goc_ma')
            ->first();
        if (! $quote) {
            throw ValidationException::withMessages(['id' => 'Báo giá không tồn tại.']);
        }

        $lines = DB::table('bao_gia_dong')->where('bao_gia_id', $id)->where('deleted', 0)
            ->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

        $offers = DB::table('bao_gia_de_xuat as o')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'o.nguoi_de_xuat_id')
            ->where('o.bao_gia_id', $id)->where('o.deleted', 0)
            ->orderBy('o.vong')->orderBy('o.id')
            ->select('o.*', 'u.ho_ten as nguoi_de_xuat_ten')
            ->get()->map(fn ($r) => (array) $r)->all();

        $approvals = DB::table('bao_gia_phe_duyet as a')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'a.nguoi_duyet_id')
            ->where('a.bao_gia_id', $id)->where('a.deleted', 0)
            ->orderBy('a.id')
            ->select('a.*', 'u.ho_ten as nguoi_duyet_ten')
            ->get()->map(fn ($r) => (array) $r)->all();

        $cost = round(array_sum(array_column($lines, 'thanh_tien')), 2);
        $systemCost = round(array_sum(array_map(
            fn ($l) => (int) ($l['la_tam_tinh'] ?? 0) === 1 ? 0 : (float) $l['thanh_tien'],
            $lines
        )), 2);
        $xuong = $this->latestOffer($offers, 'XUONG');
        $vp = $this->latestOffer($offers, 'VP');

        $state = $quote->trang_thai;
        $editable = in_array($state, self::EDITABLE, true);
        $snapshotValid = true;
        if ($state === 'DA_DUYET' && $quote->khoa_snapshot) {
            $snapshot = json_decode((string) $quote->khoa_snapshot, true);
            $snapshotValid = is_array($snapshot) && ($snapshot['hash'] ?? null) === $this->snapshotHash($snapshot['payload'] ?? []);
        }

        return [
            'quote' => (array) $quote,
            'lines' => $lines,
            'offers' => $offers,
            'approvals' => $approvals,
            'tong_chi_phi' => $cost,
            'gia_von_he_thong' => $systemCost,
            'gia_xuong' => $xuong['gia'] ?? 0,
            'gia_vp' => $vp['gia'] ?? 0,
            'chenh_lech' => round((float) $quote->gia_thong_nhat - $cost, 2),
            'bien_loi_nhuan' => (float) $quote->gia_thong_nhat > 0
                ? round(((float) $quote->gia_thong_nhat - $cost) / (float) $quote->gia_thong_nhat * 100, 2)
                : 0,
            'editable' => $editable,
            'can_submit' => $state === 'THONG_NHAT',
            'can_approve' => $state === 'CHO_DUYET',
            'co_xuong' => $xuong !== null,
            'co_vp' => $vp !== null,
            'snapshot_valid' => $snapshotValid,
        ];
    }

    public function saveQuote(array $data, object $user, ?int $id = null): array
    {
        return DB::transaction(function () use ($data, $user, $id) {
            $phamVi = trim((string) ($data['pham_vi'] ?? ''));
            $sanPhamId = ! empty($data['san_pham_id']) ? (int) $data['san_pham_id'] : null;
            if ($phamVi === '' && ! $sanPhamId) {
                throw ValidationException::withMessages(['pham_vi' => 'Cần chọn sản phẩm hoặc mô tả phạm vi công việc.']);
            }

            $soLuong = (float) ($data['so_luong'] ?? 0);
            if ($soLuong <= 0) {
                throw ValidationException::withMessages(['so_luong' => 'Số lượng báo giá phải lớn hơn 0.']);
            }

            $donViTien = strtoupper((string) ($data['don_vi_tien'] ?? 'VND'));
            if (! in_array($donViTien, ['VND', 'USD'], true)) {
                throw ValidationException::withMessages(['don_vi_tien' => 'Đơn vị tiền chỉ hỗ trợ VND hoặc USD.']);
            }

            $phienBanId = ! empty($data['phien_ban_id']) ? (int) $data['phien_ban_id'] : null;
            if ($phienBanId) {
                $version = DB::table('phien_ban')->where('id', $phienBanId)->where('deleted', 0)->first();
                if (! $version) {
                    throw ValidationException::withMessages(['phien_ban_id' => 'Phiên bản kỹ thuật không tồn tại.']);
                }
                if (! empty($data['bien_the_id']) && (int) $version->bien_the_id !== (int) $data['bien_the_id']) {
                    throw ValidationException::withMessages(['phien_ban_id' => 'Phiên bản kỹ thuật không thuộc biến thể đã chọn.']);
                }
                if (empty($data['bien_the_id'])) {
                    $data['bien_the_id'] = $version->bien_the_id;
                }
            }

            $payload = [
                'khach_hang_id' => ! empty($data['khach_hang_id']) ? (int) $data['khach_hang_id'] : null,
                'yeu_cau_id' => ! empty($data['yeu_cau_id']) ? (int) $data['yeu_cau_id'] : null,
                'don_hang_id' => ! empty($data['don_hang_id']) ? (int) $data['don_hang_id'] : null,
                'san_pham_id' => $sanPhamId,
                'bien_the_id' => ! empty($data['bien_the_id']) ? (int) $data['bien_the_id'] : null,
                'phien_ban_id' => $phienBanId,
                'pham_vi' => $phamVi !== '' ? $phamVi : null,
                'don_vi_tien' => $donViTien,
                'so_luong' => round($soLuong, 3),
                'ngay_can' => $data['ngay_can'] ?? null,
                'nguoi_phu_trach_id' => ! empty($data['nguoi_phu_trach_id']) ? (int) $data['nguoi_phu_trach_id'] : $user->id,
                'ghi_chu' => $data['ghi_chu'] ?? null,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ];

            if ($id) {
                $existing = DB::table('bao_gia')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
                if (! $existing) {
                    throw ValidationException::withMessages(['id' => 'Báo giá không tồn tại.']);
                }
                $this->assertEditable($existing, 'Chỉ sửa được báo giá ở trạng thái nháp, tính dự toán hoặc trả sửa.');
                DB::table('bao_gia')->where('id', $id)->update($payload);
                $quoteId = $id;
                $message = 'Đã cập nhật báo giá.';
            } else {
                $payload['ma'] = $data['ma'] ?? $this->nextCode('bao_gia', 'ma', 'BG');
                $payload['trang_thai'] = 'NHAP';
                $payload['phien_ban_so'] = 1;
                $payload['deleted'] = 0;
                $payload['created_date'] = now();
                $payload['created_user'] = $user->id;
                $quoteId = DB::table('bao_gia')->insertGetId($payload);
                $message = 'Đã tạo báo giá nội bộ.';
            }

            Lamoc::log($user, $id ? 'SUA_BAO_GIA' : 'TAO_BAO_GIA', 'bao_gia', $quoteId, [
                'so_luong' => $soLuong, 'don_vi_tien' => $donViTien,
            ]);

            return [
                'message' => $message,
                'quote' => $this->quoteDetail($quoteId)['quote'],
            ];
        });
    }

    public function deleteQuote(int $id, object $user): array
    {
        return DB::transaction(function () use ($id, $user) {
            $quote = DB::table('bao_gia')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $quote) {
                throw ValidationException::withMessages(['id' => 'Báo giá không tồn tại.']);
            }
            if (! in_array($quote->trang_thai, ['NHAP', 'TU_CHOI'], true)) {
                throw ValidationException::withMessages(['trang_thai' => 'Chỉ xóa được báo giá nháp hoặc đã bị từ chối.']);
            }
            DB::table('bao_gia')->where('id', $id)->update([
                'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            DB::table('bao_gia_dong')->where('bao_gia_id', $id)->update([
                'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'XOA_BAO_GIA', 'bao_gia', $id);

            return ['message' => 'Đã xóa báo giá nháp.'];
        });
    }

    public function addLine(int $quoteId, array $data, object $user): array
    {
        return DB::transaction(function () use ($quoteId, $data, $user) {
            $quote = DB::table('bao_gia')->where('id', $quoteId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $quote) {
                throw ValidationException::withMessages(['id' => 'Báo giá không tồn tại.']);
            }
            $this->assertEditable($quote, 'Không thể thêm dòng dự toán khi báo giá đã khóa.');

            $loai = $data['loai_chi_phi'] ?? 'NVL';
            if (! array_key_exists($loai, Lamoc::config('option_sets.cost_line_type', []))) {
                throw ValidationException::withMessages(['loai_chi_phi' => 'Loại chi phí không hợp lệ.']);
            }

            $dinhMuc = array_key_exists('dinh_muc', $data) && $data['dinh_muc'] !== null && $data['dinh_muc'] !== ''
                ? (float) $data['dinh_muc'] : 1;
            $soLuong = array_key_exists('so_luong', $data) && $data['so_luong'] !== null && $data['so_luong'] !== ''
                ? (float) $data['so_luong'] : (float) $quote->so_luong;
            $donGia = (float) ($data['don_gia'] ?? 0);
            if ($dinhMuc < 0 || $soLuong < 0 || $donGia < 0) {
                throw ValidationException::withMessages(['don_gia' => 'Định mức, số lượng và đơn giá không được âm.']);
            }
            if ($soLuong <= 0) {
                throw ValidationException::withMessages(['so_luong' => 'Số lượng dòng dự toán phải lớn hơn 0.']);
            }
            if ($donGia <= 0) {
                throw ValidationException::withMessages(['don_gia' => 'Đơn giá phải lớn hơn 0.']);
            }

            $lineId = DB::table('bao_gia_dong')->insertGetId([
                'bao_gia_id' => $quoteId,
                'loai_chi_phi' => $loai,
                'mo_ta' => $data['mo_ta'] ?? null,
                'dinh_muc' => round($dinhMuc, 3),
                'so_luong' => round($soLuong, 3),
                'don_gia' => round($donGia, 2),
                'thanh_tien' => round($dinhMuc * $soLuong * $donGia, 2),
                'nguon_du_lieu' => $data['nguon_du_lieu'] ?? null,
                'la_tam_tinh' => ! empty($data['la_tam_tinh']) ? 1 : 0,
                'ghi_chu' => $data['ghi_chu'] ?? null,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            Lamoc::log($user, 'THEM_DONG_BAO_GIA', 'bao_gia_dong', $lineId, [
                'bao_gia_id' => $quoteId, 'loai' => $loai,
            ]);

            return [
                'message' => 'Đã thêm dòng dự toán.',
                'line' => (array) DB::table('bao_gia_dong')->where('id', $lineId)->first(),
            ];
        });
    }

    public function deleteLine(int $lineId, object $user): array
    {
        return DB::transaction(function () use ($lineId, $user) {
            $line = DB::table('bao_gia_dong')->where('id', $lineId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $line) {
                throw ValidationException::withMessages(['id' => 'Dòng dự toán không tồn tại.']);
            }
            $quote = DB::table('bao_gia')->where('id', $line->bao_gia_id)->where('deleted', 0)->first();
            if (! $quote) {
                throw ValidationException::withMessages(['id' => 'Báo giá không tồn tại.']);
            }
            $this->assertEditable($quote, 'Không thể xóa dòng dự toán khi báo giá đã khóa.');
            DB::table('bao_gia_dong')->where('id', $lineId)->update([
                'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'XOA_DONG_BAO_GIA', 'bao_gia_dong', $lineId, ['bao_gia_id' => $line->bao_gia_id]);

            return ['message' => 'Đã xóa dòng dự toán.'];
        });
    }

    public function calculate(int $quoteId, object $user): array
    {
        return DB::transaction(function () use ($quoteId, $user) {
            $quote = DB::table('bao_gia')->where('id', $quoteId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $quote) {
                throw ValidationException::withMessages(['id' => 'Báo giá không tồn tại.']);
            }
            $this->assertEditable($quote, 'Báo giá đã khóa, không thể tính lại dự toán.');

            $lines = DB::table('bao_gia_dong')->where('bao_gia_id', $quoteId)->where('deleted', 0)->get();
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['lines' => 'Cần ít nhất một dòng dự toán trước khi tính giá.']);
            }
            $total = round((float) $lines->sum('thanh_tien'), 2);
            $system = round((float) $lines->filter(fn ($l) => ! (int) $l->la_tam_tinh)->sum('thanh_tien'), 2);

            DB::table('bao_gia')->where('id', $quoteId)->update([
                'gia_von_he_thong' => $system,
                'gia_von_du_kien' => $total,
                'trang_thai' => 'TINH_DU_TOAN',
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'TINH_DU_TOAN_BAO_GIA', 'bao_gia', $quoteId, [
                'gia_von_he_thong' => $system, 'gia_von_du_kien' => $total,
            ]);

            return [
                'message' => 'Đã tính dự toán '.Lamoc::money($total).'.',
                'quote' => $this->quoteDetail($quoteId)['quote'],
            ];
        });
    }

    public function addOffer(int $quoteId, array $data, object $user): array
    {
        return DB::transaction(function () use ($quoteId, $data, $user) {
            $quote = DB::table('bao_gia')->where('id', $quoteId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $quote) {
                throw ValidationException::withMessages(['id' => 'Báo giá không tồn tại.']);
            }
            if (! in_array($quote->trang_thai, ['TINH_DU_TOAN', 'XUONG_DE_XUAT', 'THUONG_LUONG', 'TRA_SUA'], true)) {
                throw ValidationException::withMessages(['trang_thai' => 'Chưa tính dự toán hoặc báo giá đã khóa, không thể đề xuất giá.']);
            }

            $ben = $data['ben_de_xuat'] ?? 'XUONG';
            if (! array_key_exists($ben, Lamoc::config('option_sets.offer_side', []))) {
                throw ValidationException::withMessages(['ben_de_xuat' => 'Bên đề xuất không hợp lệ.']);
            }
            if ($ben === 'HE_THONG') {
                throw ValidationException::withMessages(['ben_de_xuat' => 'Giá hệ thống tham chiếu được tính tự động, không nhập tay.']);
            }
            $gia = (float) ($data['gia'] ?? 0);
            if ($gia <= 0) {
                throw ValidationException::withMessages(['gia' => 'Giá đề xuất phải lớn hơn 0.']);
            }

            $round = (int) DB::table('bao_gia_de_xuat')->where('bao_gia_id', $quoteId)->where('deleted', 0)->max('vong') + 1;
            $offerId = DB::table('bao_gia_de_xuat')->insertGetId([
                'bao_gia_id' => $quoteId,
                'vong' => $round,
                'ben_de_xuat' => $ben,
                'gia' => round($gia, 2),
                'dieu_kien' => $data['dieu_kien'] ?? null,
                'ly_do' => $data['ly_do'] ?? null,
                'la_thong_nhat' => 0,
                'nguoi_de_xuat_id' => $user->id,
                'thoi_diem' => now(),
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            $update = ['updated_date' => now(), 'updated_user' => $user->id];
            if ($ben === 'XUONG') {
                $update['gia_xuong'] = round($gia, 2);
                $update['trang_thai'] = 'XUONG_DE_XUAT';
            } else {
                $update['gia_vp'] = round($gia, 2);
                $update['chi_phi_vp'] = round((float) ($data['chi_phi_vp'] ?? $quote->chi_phi_vp), 2);
                $update['trang_thai'] = 'THUONG_LUONG';
            }
            DB::table('bao_gia')->where('id', $quoteId)->update($update);

            Lamoc::log($user, 'DE_XUAT_GIA', 'bao_gia_de_xuat', $offerId, [
                'bao_gia_id' => $quoteId, 'ben' => $ben, 'gia' => $gia,
            ]);

            return [
                'message' => 'Đã ghi nhận đề xuất giá '.Lamoc::money($gia).'.',
                'offer' => (array) DB::table('bao_gia_de_xuat')->where('id', $offerId)->first(),
                'quote' => $this->quoteDetail($quoteId)['quote'],
            ];
        });
    }

    public function agree(int $quoteId, array $data, object $user): array
    {
        return DB::transaction(function () use ($quoteId, $data, $user) {
            $quote = DB::table('bao_gia')->where('id', $quoteId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $quote) {
                throw ValidationException::withMessages(['id' => 'Báo giá không tồn tại.']);
            }
            if (! in_array($quote->trang_thai, ['XUONG_DE_XUAT', 'THUONG_LUONG', 'TINH_DU_TOAN', 'TRA_SUA'], true)) {
                throw ValidationException::withMessages(['trang_thai' => 'Báo giá không ở giai đoạn thương lượng.']);
            }

            $offers = DB::table('bao_gia_de_xuat')->where('bao_gia_id', $quoteId)->where('deleted', 0)->get();
            $xuong = $offers->where('ben_de_xuat', 'XUONG')->sortByDesc('id')->first();
            $vp = $offers->where('ben_de_xuat', 'VP')->sortByDesc('id')->first();
            if (! $xuong) {
                throw ValidationException::withMessages(['offers' => 'Chưa có đề xuất giá từ xưởng.']);
            }
            if (! $vp) {
                throw ValidationException::withMessages(['offers' => 'Chưa có đề xuất giá từ văn phòng. Hai bên cần thương lượng trước khi thống nhất.']);
            }

            $gia = array_key_exists('gia_thong_nhat', $data) && $data['gia_thong_nhat'] !== null && $data['gia_thong_nhat'] !== ''
                ? (float) $data['gia_thong_nhat'] : (float) ($data['gia'] ?? 0);
            if ($gia <= 0) {
                throw ValidationException::withMessages(['gia_thong_nhat' => 'Giá thống nhất phải lớn hơn 0.']);
            }

            $margin = $gia > 0 ? round(($gia - (float) $quote->gia_von_du_kien) / $gia * 100, 2) : 0;
            $round = (int) $offers->max('vong') + 1;
            DB::table('bao_gia_de_xuat')->insert([
                'bao_gia_id' => $quoteId,
                'vong' => $round,
                'ben_de_xuat' => 'HE_THONG',
                'gia' => round($gia, 2),
                'dieu_kien' => $data['dieu_kien'] ?? null,
                'ly_do' => $data['ly_do'] ?? 'Giá thống nhất giữa xưởng và văn phòng.',
                'la_thong_nhat' => 1,
                'nguoi_de_xuat_id' => $user->id,
                'thoi_diem' => now(),
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            DB::table('bao_gia')->where('id', $quoteId)->update([
                'gia_thong_nhat' => round($gia, 2),
                'bien_loi_nhuan_pct' => $margin,
                'trang_thai' => 'THONG_NHAT',
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'THONG_NHAT_GIA', 'bao_gia', $quoteId, ['gia' => $gia, 'bien' => $margin]);

            return [
                'message' => 'Đã ghi nhận giá thống nhất '.Lamoc::money($gia).'.',
                'quote' => $this->quoteDetail($quoteId)['quote'],
            ];
        });
    }

    public function submit(int $quoteId, object $user): array
    {
        return DB::transaction(function () use ($quoteId, $user) {
            $quote = DB::table('bao_gia')->where('id', $quoteId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $quote) {
                throw ValidationException::withMessages(['id' => 'Báo giá không tồn tại.']);
            }
            if ($quote->trang_thai !== 'THONG_NHAT') {
                throw ValidationException::withMessages(['trang_thai' => 'Chỉ trình duyệt báo giá đã thống nhất giá.']);
            }

            $this->assertApprovalReady($quote);
            $offers = DB::table('bao_gia_de_xuat')->where('bao_gia_id', $quoteId)->where('deleted', 0)->get();
            if (! $offers->where('ben_de_xuat', 'XUONG')->count()) {
                throw ValidationException::withMessages(['offers' => 'Hồ sơ thiếu đề xuất của xưởng.']);
            }
            if (! $offers->where('ben_de_xuat', 'VP')->count()) {
                throw ValidationException::withMessages(['offers' => 'Hồ sơ thiếu đề xuất của văn phòng.']);
            }

            DB::table('bao_gia')->where('id', $quoteId)->update([
                'trang_thai' => 'CHO_DUYET',
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'TRINH_DUYET_GIA', 'bao_gia', $quoteId);

            return [
                'message' => 'Đã trình Giám đốc duyệt giá.',
                'quote' => $this->quoteDetail($quoteId)['quote'],
            ];
        });
    }

    public function approve(int $quoteId, array $data, object $user): array
    {
        return DB::transaction(function () use ($quoteId, $data, $user) {
            if (! $user->isAdmin()) {
                throw ValidationException::withMessages(['quyen' => 'Chỉ Giám đốc/Quản trị viên được duyệt giá cuối.']);
            }
            $quote = DB::table('bao_gia')->where('id', $quoteId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $quote) {
                throw ValidationException::withMessages(['id' => 'Báo giá không tồn tại.']);
            }
            if ($quote->trang_thai !== 'CHO_DUYET') {
                throw ValidationException::withMessages(['trang_thai' => 'Báo giá không ở trạng thái chờ duyệt.']);
            }
            $this->assertApprovalReady($quote);

            $lyDoNgoaiLe = trim((string) ($data['ly_do_ngoai_le'] ?? ''));
            $giaChot = (float) ($data['gia_duyet'] ?? $quote->gia_thong_nhat);
            if ($giaChot <= 0) {
                throw ValidationException::withMessages(['gia_duyet' => 'Giá duyệt phải lớn hơn 0.']);
            }
            if ($giaChot + 0.01 < (float) $quote->gia_von_du_kien && $lyDoNgoaiLe === '') {
                throw ValidationException::withMessages([
                    'ly_do_ngoai_le' => 'Giá duyệt thấp hơn giá vốn dự kiến. Cần ghi lý do ngoại lệ trước khi duyệt.',
                ]);
            }

            $detail = $this->quoteDetail($quoteId);
            $snapshotPayload = [
                'quote' => [
                    'id' => $quote->id, 'ma' => $quote->ma, 'so_luong' => (float) $quote->so_luong,
                    'don_vi_tien' => $quote->don_vi_tien, 'phien_ban_id' => $quote->phien_ban_id,
                    'pham_vi' => $quote->pham_vi, 'gia_von_du_kien' => (float) $quote->gia_von_du_kien,
                    'gia_thong_nhat' => (float) $quote->gia_thong_nhat, 'gia_chot' => $giaChot,
                ],
                'lines' => array_map(fn ($l) => [
                    'loai_chi_phi' => $l['loai_chi_phi'], 'dinh_muc' => (float) $l['dinh_muc'],
                    'so_luong' => (float) $l['so_luong'], 'don_gia' => (float) $l['don_gia'],
                    'thanh_tien' => (float) $l['thanh_tien'],
                ], $detail['lines']),
                'offers' => array_map(fn ($o) => [
                    'vong' => (int) $o['vong'], 'ben_de_xuat' => $o['ben_de_xuat'], 'gia' => (float) $o['gia'],
                ], $detail['offers']),
            ];
            $snapshot = [
                'payload' => $snapshotPayload,
                'hash' => $this->snapshotHash($snapshotPayload),
                'locked_at' => now()->toDateTimeString(),
            ];

            DB::table('bao_gia')->where('id', $quoteId)->update([
                'gia_chot' => round($giaChot, 2),
                'bien_loi_nhuan_pct' => $giaChot > 0
                    ? round(($giaChot - (float) $quote->gia_von_du_kien) / $giaChot * 100, 2) : 0,
                'ly_do_ngoai_le' => $lyDoNgoaiLe !== '' ? $lyDoNgoaiLe : $quote->ly_do_ngoai_le,
                'nguoi_duyet_id' => $user->id,
                'ngay_duyet' => now()->toDateString(),
                'trang_thai' => 'DA_DUYET',
                'khoa_snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);

            DB::table('bao_gia_phe_duyet')->insert([
                'bao_gia_id' => $quoteId,
                'quyet_dinh' => 'DUYET',
                'gia_duyet' => round($giaChot, 2),
                'y_kien' => $data['y_kien'] ?? null,
                'nguoi_duyet_id' => $user->id,
                'thoi_diem' => now(),
                'snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            Lamoc::log($user, 'DUYET_GIA', 'bao_gia', $quoteId, ['gia_chot' => $giaChot, 'hash' => $snapshot['hash']]);

            return [
                'message' => 'Đã duyệt và khóa giá chốt '.Lamoc::money($giaChot).'.',
                'quote' => $this->quoteDetail($quoteId)['quote'],
            ];
        });
    }

    public function returnForRevision(int $quoteId, array $data, object $user): array
    {
        return DB::transaction(function () use ($quoteId, $data, $user) {
            $quote = DB::table('bao_gia')->where('id', $quoteId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $quote) {
                throw ValidationException::withMessages(['id' => 'Báo giá không tồn tại.']);
            }
            if ($quote->trang_thai !== 'CHO_DUYET') {
                throw ValidationException::withMessages(['trang_thai' => 'Chỉ trả sửa báo giá đang chờ duyệt.']);
            }
            $lyDo = trim((string) ($data['ly_do'] ?? ''));
            if ($lyDo === '') {
                throw ValidationException::withMessages(['ly_do' => 'Cần ghi lý do trả sửa.']);
            }

            DB::table('bao_gia')->where('id', $quoteId)->update([
                'trang_thai' => 'TRA_SUA',
                'ly_do_tra_sua' => $lyDo,
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            $this->logApproval($quoteId, 'TRA_SUA', (float) $quote->gia_thong_nhat, $lyDo, $user);
            Lamoc::log($user, 'TRA_SUA_GIA', 'bao_gia', $quoteId, ['ly_do' => $lyDo]);

            return [
                'message' => 'Đã trả sửa báo giá.',
                'quote' => $this->quoteDetail($quoteId)['quote'],
            ];
        });
    }

    public function reject(int $quoteId, array $data, object $user): array
    {
        return DB::transaction(function () use ($quoteId, $data, $user) {
            $quote = DB::table('bao_gia')->where('id', $quoteId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $quote) {
                throw ValidationException::withMessages(['id' => 'Báo giá không tồn tại.']);
            }
            if (in_array($quote->trang_thai, ['DA_DUYET', 'TU_CHOI'], true)) {
                throw ValidationException::withMessages(['trang_thai' => 'Báo giá đã kết thúc, không thể từ chối.']);
            }
            $lyDo = trim((string) ($data['ly_do'] ?? ''));
            if ($lyDo === '') {
                throw ValidationException::withMessages(['ly_do' => 'Cần ghi lý do từ chối.']);
            }

            DB::table('bao_gia')->where('id', $quoteId)->update([
                'trang_thai' => 'TU_CHOI',
                'ly_do_tu_choi' => $lyDo,
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            $this->logApproval($quoteId, 'TU_CHOI', (float) $quote->gia_thong_nhat, $lyDo, $user);
            Lamoc::log($user, 'TU_CHOI_GIA', 'bao_gia', $quoteId, ['ly_do' => $lyDo]);

            return [
                'message' => 'Đã từ chối báo giá.',
                'quote' => $this->quoteDetail($quoteId)['quote'],
            ];
        });
    }

    public function revise(int $quoteId, object $user): array
    {
        return DB::transaction(function () use ($quoteId, $user) {
            $quote = DB::table('bao_gia')->where('id', $quoteId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $quote) {
                throw ValidationException::withMessages(['id' => 'Báo giá không tồn tại.']);
            }
            if ($quote->trang_thai !== 'DA_DUYET') {
                throw ValidationException::withMessages(['trang_thai' => 'Chỉ tạo phiên bản mới từ báo giá đã duyệt.']);
            }

            $rootId = $quote->bao_gia_goc_id ?: $quote->id;
            $lastVersion = (int) DB::table('bao_gia')->where('deleted', 0)
                ->where(function ($sub) use ($quote, $rootId) {
                    $sub->where('id', $rootId)->orWhere('bao_gia_goc_id', $rootId);
                })->max('phien_ban_so');
            $newId = DB::table('bao_gia')->insertGetId([
                'ma' => $this->nextCode('bao_gia', 'ma', 'BG'),
                'bao_gia_goc_id' => $rootId,
                'khach_hang_id' => $quote->khach_hang_id,
                'yeu_cau_id' => $quote->yeu_cau_id,
                'don_hang_id' => $quote->don_hang_id,
                'san_pham_id' => $quote->san_pham_id,
                'bien_the_id' => $quote->bien_the_id,
                'phien_ban_id' => $quote->phien_ban_id,
                'pham_vi' => $quote->pham_vi,
                'don_vi_tien' => $quote->don_vi_tien,
                'so_luong' => $quote->so_luong,
                'ngay_can' => $quote->ngay_can,
                'trang_thai' => 'NHAP',
                'phien_ban_so' => $lastVersion + 1,
                'gia_von_he_thong' => $quote->gia_von_he_thong,
                'gia_von_du_kien' => $quote->gia_von_du_kien,
                'gia_xuong' => $quote->gia_xuong,
                'gia_vp' => $quote->gia_vp,
                'gia_thong_nhat' => 0,
                'gia_chot' => 0,
                'chi_phi_vp' => $quote->chi_phi_vp,
                'bien_loi_nhuan_pct' => 0,
                'nguoi_phu_trach_id' => $user->id,
                'ghi_chu' => 'Phiên bản điều chỉnh từ '.$quote->ma,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            $lines = DB::table('bao_gia_dong')->where('bao_gia_id', $quoteId)->where('deleted', 0)->get();
            foreach ($lines as $line) {
                DB::table('bao_gia_dong')->insert([
                    'bao_gia_id' => $newId,
                    'loai_chi_phi' => $line->loai_chi_phi,
                    'mo_ta' => $line->mo_ta,
                    'dinh_muc' => $line->dinh_muc,
                    'so_luong' => $line->so_luong,
                    'don_gia' => $line->don_gia,
                    'thanh_tien' => $line->thanh_tien,
                    'nguon_du_lieu' => $line->nguon_du_lieu,
                    'la_tam_tinh' => $line->la_tam_tinh,
                    'ghi_chu' => $line->ghi_chu,
                    'deleted' => 0,
                    'created_date' => now(),
                    'created_user' => $user->id,
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);
            }

            Lamoc::log($user, 'TAO_PHIEN_BAN_GIA', 'bao_gia', $newId, ['tu_bao_gia' => $quoteId]);

            return [
                'message' => 'Đã tạo phiên bản giá mới từ '.$quote->ma.'.',
                'quote' => $this->quoteDetail($newId)['quote'],
            ];
        });
    }

    protected function assertEditable(object $quote, string $message): void
    {
        if (! in_array($quote->trang_thai, self::EDITABLE, true)) {
            throw ValidationException::withMessages(['trang_thai' => $message]);
        }
    }

    protected function assertApprovalReady(object $quote): void
    {
        if ((float) $quote->gia_thong_nhat <= 0) {
            throw ValidationException::withMessages(['gia_thong_nhat' => 'Chưa có giá thống nhất.']);
        }
        if ((float) $quote->so_luong <= 0) {
            throw ValidationException::withMessages(['so_luong' => 'Số lượng báo giá phải lớn hơn 0.']);
        }
        if (trim((string) $quote->pham_vi) === '' && ! $quote->san_pham_id) {
            throw ValidationException::withMessages(['pham_vi' => 'Giá hiệu lực phải gắn phạm vi công việc.']);
        }
        if (! $quote->phien_ban_id) {
            throw ValidationException::withMessages(['phien_ban_id' => 'Giá hiệu lực phải gắn phiên bản kỹ thuật.']);
        }
        if (! DB::table('phien_ban')->where('id', $quote->phien_ban_id)->where('deleted', 0)->exists()) {
            throw ValidationException::withMessages(['phien_ban_id' => 'Phiên bản kỹ thuật không còn tồn tại.']);
        }
        $lineCount = DB::table('bao_gia_dong')->where('bao_gia_id', $quote->id)->where('deleted', 0)->count();
        if ($lineCount === 0) {
            throw ValidationException::withMessages(['lines' => 'Báo giá chưa có dòng dự toán.']);
        }
    }

    protected function logApproval(int $quoteId, string $decision, float $price, string $reason, object $user): void
    {
        DB::table('bao_gia_phe_duyet')->insert([
            'bao_gia_id' => $quoteId,
            'quyet_dinh' => $decision,
            'gia_duyet' => round($price, 2),
            'y_kien' => $reason,
            'nguoi_duyet_id' => $user->id,
            'thoi_diem' => now(),
            'deleted' => 0,
            'created_date' => now(),
            'created_user' => $user->id,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
    }

    protected function latestOffer(array $offers, string $side): ?array
    {
        $filtered = array_values(array_filter($offers, fn ($o) => ($o['ben_de_xuat'] ?? null) === $side));
        usort($filtered, fn ($a, $b) => (int) $b['id'] <=> (int) $a['id']);

        return $filtered[0] ?? null;
    }

    protected function snapshotHash(array $payload): string
    {
        return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE));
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
