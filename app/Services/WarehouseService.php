<?php

namespace App\Services;

use App\Support\Lamoc;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WarehouseService
{
    /**
     * Tồn kho khả dụng = tồn thực tế của lô − lượng đang giữ chưa xuất.
     * Chỉ lô đang ở trạng thái khả dụng mới được tính (R08.1).
     */
    public function summary(array $filters = []): array
    {
        $lots = DB::table('lo_vat_tu as l')
            ->join('vat_tu as v', 'l.vat_tu_id', '=', 'v.id')
            ->leftJoin('quy_cach as q', 'l.quy_cach_id', '=', 'q.id')
            ->where('l.deleted', 0)
            ->where('v.deleted', 0)
            ->select(
                'l.vat_tu_id',
                'l.quy_cach_id',
                'v.ma as vat_tu_ma',
                'v.ten as vat_tu_ten',
                'v.don_vi_tinh',
                'v.loai',
                'v.ton_toi_thieu',
                'q.ma as quy_cach_ma',
                'q.ten as quy_cach_ten',
                'l.dai_mm',
                'l.rong_mm',
                'l.day_mm'
            )
            ->selectRaw('sum(l.so_luong_con) as ton_thuc_te')
            ->selectRaw("sum(case when l.trang_thai = 'KHADUNG' then l.so_luong_con else 0 end) as ton_kha_dung_goc")
            ->selectRaw('sum(l.so_luong_con * l.don_gia) as gia_tri_ton')
            ->selectRaw('count(distinct l.id) as so_lo')
            ->groupBy('l.vat_tu_id', 'l.quy_cach_id', 'v.ma', 'v.ten', 'v.don_vi_tinh', 'v.loai', 'v.ton_toi_thieu', 'q.ma', 'q.ten', 'l.dai_mm', 'l.rong_mm', 'l.day_mm')
            ->get();

        $holds = DB::table('giu_vat_tu as g')
            ->join('lo_vat_tu as l', 'g.lo_vat_tu_id', '=', 'l.id')
            ->where('g.deleted', 0)
            ->where('g.trang_thai', 'DANG_GIU')
            ->where('l.deleted', 0)
            ->select('l.vat_tu_id', 'l.quy_cach_id', 'l.dai_mm', 'l.rong_mm', 'l.day_mm')
            ->selectRaw('sum(case when g.so_luong_giu > g.so_luong_da_xuat then g.so_luong_giu - g.so_luong_da_xuat else 0 end) as dang_giu')
            ->groupBy('l.vat_tu_id', 'l.quy_cach_id', 'l.dai_mm', 'l.rong_mm', 'l.day_mm')
            ->get()
            ->keyBy(fn ($row) => $this->specKey($row->vat_tu_id, $row->quy_cach_id, $row->dai_mm, $row->rong_mm, $row->day_mm));

        $search = trim((string) ($filters['q'] ?? ''));
        $onlyLow = ! empty($filters['low_stock']);

        $rows = $lots->map(function ($row) use ($holds) {
            $key = $this->specKey($row->vat_tu_id, $row->quy_cach_id, $row->dai_mm, $row->rong_mm, $row->day_mm);
            $held = (float) ($holds[$key]->dang_giu ?? 0);
            $onHand = (float) $row->ton_thuc_te;
            $available = max(0, (float) $row->ton_kha_dung_goc - $held);
            $min = (float) $row->ton_toi_thieu;
            $row = (array) $row;
            $row['dang_giu'] = round($held, 3);
            $row['kha_dung'] = round($available, 3);
            $row['thieu_toi_thieu'] = round(max(0, $min - $available), 3);
            $row['duoi_dinh_muc'] = $available < $min;
            $row['trang_thai_ton'] = $available <= 0 ? 'HET_KHA_DUNG' : ($available < $min ? 'CHO_KIEM' : 'KHADUNG');
            $row['gia_tri_ton'] = round((float) $row['gia_tri_ton'], 2);

            return $row;
        })->filter(function ($row) use ($search, $onlyLow) {
            if ($onlyLow && ! $row['duoi_dinh_muc']) {
                return false;
            }
            if ($search === '') {
                return true;
            }
            $haystack = mb_strtolower(implode(' ', [$row['vat_tu_ma'], $row['vat_tu_ten'], $row['quy_cach_ma'], $row['quy_cach_ten']]));

            return str_contains($haystack, mb_strtolower($search));
        })->values()->all();

        usort($rows, fn ($a, $b) => ($b['duoi_dinh_muc'] <=> $a['duoi_dinh_muc']) ?: strcmp($a['vat_tu_ma'], $b['vat_tu_ma']));

        return [
            'rows' => $rows,
            'total' => count($rows),
            'stats' => [
                'vat_tu' => DB::table('vat_tu')->where('deleted', 0)->count(),
                'lo' => DB::table('lo_vat_tu')->where('deleted', 0)->count(),
                'gia_tri_ton' => round((float) DB::table('lo_vat_tu')->where('deleted', 0)->sum(DB::raw('so_luong_con * don_gia')), 2),
                'dang_giu' => round((float) DB::table('giu_vat_tu')->where('deleted', 0)->where('trang_thai', 'DANG_GIU')->sum(DB::raw('so_luong_giu - so_luong_da_xuat')), 3),
                'duoi_dinh_muc' => collect($rows)->where('duoi_dinh_muc', true)->count(),
            ],
        ];
    }

    public function lots(array $filters = []): array
    {
        $held = DB::table('giu_vat_tu')
            ->selectRaw('coalesce(sum(case when so_luong_giu > so_luong_da_xuat then so_luong_giu - so_luong_da_xuat else 0 end), 0)')
            ->whereColumn('giu_vat_tu.lo_vat_tu_id', 'l.id')
            ->where('giu_vat_tu.deleted', 0)
            ->where('giu_vat_tu.trang_thai', 'DANG_GIU');

        $query = DB::table('lo_vat_tu as l')
            ->join('vat_tu as v', 'l.vat_tu_id', '=', 'v.id')
            ->leftJoin('quy_cach as q', 'l.quy_cach_id', '=', 'q.id')
            ->leftJoin('nha_cung_cap as ncc', 'l.nha_cung_cap_id', '=', 'ncc.id')
            ->where('l.deleted', 0)
            ->select('l.*', 'v.ma as vat_tu_ma', 'v.ten as vat_tu_ten', 'v.don_vi_tinh', 'q.ma as quy_cach_ma', 'q.ten as quy_cach_ten', 'ncc.ten as nha_cung_cap_ten')
            ->addSelect('v.loai','v.deleted as vat_tu_deleted','v.trang_thai as vat_tu_status','q.dai_mm as q_dai','q.rong_mm as q_rong','q.day_mm as q_day')
            ->selectSub($held, 'dang_giu');

        if (! empty($filters['vat_tu_id'])) {
            $query->where('l.vat_tu_id', (int) $filters['vat_tu_id']);
        }
        if (! empty($filters['trang_thai'])) {
            $query->where('l.trang_thai', $filters['trang_thai']);
        }
        if (! empty($filters['available'])) {
            $query->where('l.so_luong_con', '>', 0);
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('l.ma_lo', 'like', '%'.$q.'%')
                    ->orWhere('l.vi_tri', 'like', '%'.$q.'%')
                    ->orWhere('v.ma', 'like', '%'.$q.'%')
                    ->orWhere('v.ten', 'like', '%'.$q.'%');
            });
        }

        $rows = $query->orderByDesc('l.id')->limit((int) ($filters['limit'] ?? 300))->get()
            ->map(function ($row) {
                $row = (array) $row;
                $row['kha_dung'] = round(max(0, (float) $row['so_luong_con'] - (float) $row['dang_giu']), 3);

                return $row;
            })->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function holds(array $filters = []): array
    {
        $query = DB::table('giu_vat_tu as g')
            ->leftJoin('lo_vat_tu as l', 'g.lo_vat_tu_id', '=', 'l.id')
            ->leftJoin('vat_tu as v', 'l.vat_tu_id', '=', 'v.id')
            ->leftJoin('lenh as lh', 'g.lenh_id', '=', 'lh.id')
            ->where('g.deleted', 0)
            ->select('g.*', 'l.ma_lo', 'l.vat_tu_id', 'l.quy_cach_id', 'v.ma as vat_tu_ma', 'v.ten as vat_tu_ten', 'lh.ma as lenh_ma')
            ->selectRaw('case when g.so_luong_giu > g.so_luong_da_xuat then g.so_luong_giu - g.so_luong_da_xuat else 0 end as con_giu');

        if (! empty($filters['trang_thai'])) {
            $query->where('g.trang_thai', $filters['trang_thai']);
        }
        if (! empty($filters['lenh_id'])) {
            $query->where('g.lenh_id', (int) $filters['lenh_id']);
        }

        return ['rows' => $query->orderByDesc('g.id')->limit(300)->get()->map(fn ($r) => (array) $r)->all()];
    }

    public function transactions(array $filters = []): array
    {
        $query = DB::table('giao_dich_kho as gd')
            ->leftJoin('lo_vat_tu as l', 'gd.lo_vat_tu_id', '=', 'l.id')
            ->leftJoin('vat_tu as v', 'l.vat_tu_id', '=', 'v.id')
            ->where('gd.deleted', 0)
            ->select('gd.*', 'l.ma_lo', 'v.ma as vat_tu_ma', 'v.ten as vat_tu_ten', 'v.don_vi_tinh');

        if (! empty($filters['lo_vat_tu_id'])) {
            $query->where('gd.lo_vat_tu_id', (int) $filters['lo_vat_tu_id']);
        }
        if (! empty($filters['loai'])) {
            $query->where('gd.loai', $filters['loai']);
        }

        return ['rows' => $query->orderByDesc('gd.id')->limit(300)->get()->map(fn ($r) => (array) $r)->all()];
    }

    public function stocktakes(): array
    {
        $rows = DB::table('kiem_ke as k')
            ->leftJoin('tai_khoan as t', 'k.nguoi_kiem_id', '=', 't.id')
            ->leftJoin('tai_khoan as c', 'k.nguoi_chot_id', '=', 'c.id')
            ->where('k.deleted', 0)
            ->select('k.*', 't.ho_ten as nguoi_kiem_ten', 'c.ho_ten as nguoi_chot_ten')
            ->selectSub(
                DB::table('kiem_ke_dong')->selectRaw('count(*)')->whereColumn('kiem_ke_dong.kiem_ke_id', 'k.id')->where('kiem_ke_dong.deleted', 0),
                'so_dong'
            )
            ->orderByDesc('k.id')
            ->limit(100)
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();

        return ['rows' => $rows];
    }

    public function stocktakeDetail(int $id): array
    {
        $header = DB::table('kiem_ke')->where('id', $id)->where('deleted', 0)->first();
        abort_if(! $header, 404, 'Không tìm thấy phiếu kiểm kê.');

        $lines = DB::table('kiem_ke_dong as d')
            ->leftJoin('lo_vat_tu as l', 'd.lo_vat_tu_id', '=', 'l.id')
            ->leftJoin('vat_tu as v', 'l.vat_tu_id', '=', 'v.id')
            ->where('d.kiem_ke_id', $id)
            ->where('d.deleted', 0)
            ->select('d.*', 'l.ma_lo', 'v.ma as vat_tu_ma', 'v.ten as vat_tu_ten', 'v.don_vi_tinh')
            ->orderBy('d.id')
            ->get()->map(fn ($r) => (array) $r)->all();

        return ['header' => (array) $header, 'lines' => $lines];
    }

    public function receive(array $data, object $user): array
    {
        $qty = (float) ($data['so_luong'] ?? 0);
        if ($qty <= 0) {
            throw ValidationException::withMessages(['so_luong' => 'Số lượng nhập phải lớn hơn 0.']);
        }
        $material = DB::table('vat_tu')->where('id', (int) $data['vat_tu_id'])->where('deleted', 0)->first();
        if (! $material) {
            throw ValidationException::withMessages(['vat_tu_id' => 'Vật tư không tồn tại.']);
        }

        return DB::transaction(function () use ($data, $qty, $material, $user) {
            $code = $this->nextCode('lo_vat_tu', 'ma_lo', 'LO-'.now()->format('Ymd').'-');
            $lotId = DB::table('lo_vat_tu')->insertGetId([
                'ma_lo' => $code,
                'vat_tu_id' => (int) $data['vat_tu_id'],
                'quy_cach_id' => ($data['quy_cach_id'] ?? null) ?: null,
                'nha_cung_cap_id' => ($data['nha_cung_cap_id'] ?? null) ?: null,
                'vi_tri' => $data['vi_tri'] ?? null,
                'so_luong_nhap' => $qty,
                'so_luong_con' => $qty,
                'so_tam' => isset($data['so_tam']) && $data['so_tam'] !== '' ? (int) $data['so_tam'] : null,
                'dai_mm' => ($data['dai_mm'] ?? null) ?: null,
                'rong_mm' => ($data['rong_mm'] ?? null) ?: null,
                'day_mm' => ($data['day_mm'] ?? null) ?: null,
                'the_tich_m3' => $data['the_tich_m3'] ?? $this->volume($data['dai_mm'] ?? null, $data['rong_mm'] ?? null, $data['day_mm'] ?? null),
                'don_gia' => (float) ($data['don_gia'] ?? 0),
                'ngay_nhap' => $data['ngay_nhap'] ?? now()->toDateString(),
                'trang_thai' => 'KHADUNG',
                'ghi_chu' => $data['ghi_chu'] ?? null,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            $this->movement([
                'lo_vat_tu_id' => $lotId,
                'loai' => 'NHAP',
                'so_luong' => $qty,
                'so_luong_truoc' => 0,
                'so_luong_sau' => $qty,
                'don_gia' => (float) ($data['don_gia'] ?? 0),
                'ngay_gd' => $data['ngay_nhap'] ?? now()->toDateString(),
                'don_mua_id' => $data['don_mua_id'] ?? null,
                'don_mua_dong_id' => $data['don_mua_dong_id'] ?? null,
                'ly_do' => $data['ly_do'] ?? 'Nhập kho',
                'doi_tuong' => $data['doi_tuong'] ?? null,
                'ghi_chu' => $data['ghi_chu'] ?? null,
            ], $user);

            Lamoc::log($user, 'NHAP_KHO', 'lo_vat_tu', $lotId, ['ma_lo' => $code, 'vat_tu' => $material->ma, 'so_luong' => $qty]);

            return ['lot' => $this->lot($lotId), 'message' => 'Đã nhập lô '.$code.'.'];
        });
    }

    private function guardWorkshopJob($job): void
    {
        if ($job && DB::table('xuong_dong')->where('lenh_id', $job)->exists()) {
            throw ValidationException::withMessages(['lenh_id' => 'Xuất, bổ sung và trả vật tư của lệnh đặt làm tại chi tiết đơn xưởng.']);
        }
    }

    public function issue(array $data, object $user, bool $workshop = false): array
    {
        $qty = (float) ($data['so_luong'] ?? 0);
        if ($qty <= 0) {
            throw ValidationException::withMessages(['so_luong' => 'Số lượng xuất phải lớn hơn 0.']);
        }

        return DB::transaction(function () use ($data, $qty, $user, $workshop) {
            $lot = DB::table('lo_vat_tu')->where('id', (int) $data['lo_vat_tu_id'])->where('deleted', 0)->lockForUpdate()->first();
            if (! $lot) {
                throw ValidationException::withMessages(['lo_vat_tu_id' => 'Lô vật tư không tồn tại.']);
            }
            $before = (float) $lot->so_luong_con;
            $hold = null;
            if (! $workshop) {
                $this->guardWorkshopJob($data['lenh_id'] ?? null);
            } elseif ($lot->trang_thai !== 'KHADUNG' || $lot->don_gia != $data['expected_price']) {
                throw ValidationException::withMessages(['lo_vat_tu_id' => 'Lô đã đổi giá hoặc không còn khả dụng. Kiểm tra lại với kho.']);
            }

            if (! empty($data['giu_vat_tu_id'])) {
                $hold = DB::table('giu_vat_tu')->where('id', (int) $data['giu_vat_tu_id'])->where('deleted', 0)->lockForUpdate()->first();
                if (! $hold || (int) $hold->lo_vat_tu_id !== (int) $lot->id) {
                    throw ValidationException::withMessages(['giu_vat_tu_id' => 'Lượng giữ không thuộc lô đã chọn.']);
                }
                if ($hold->trang_thai !== 'DANG_GIU') {
                    throw ValidationException::withMessages(['giu_vat_tu_id' => 'Lượng giữ này đã được xuất hoặc giải phóng.']);
                }
                if (! $workshop) {
                    $this->guardWorkshopJob($hold->lenh_id);
                }
                $holdRemaining = round((float) $hold->so_luong_giu - (float) $hold->so_luong_da_xuat, 4);
                if ($qty > $holdRemaining) {
                    throw ValidationException::withMessages(['so_luong' => 'Số lượng xuất vượt quá lượng đang giữ (còn '.$holdRemaining.').']);
                }
            } else {
                $held = $this->activeHeld((int) $lot->id);
                if ($qty > round($before - $held, 4)) {
                    throw ValidationException::withMessages([
                        'so_luong' => 'Không đủ tồn khả dụng. Tồn khả dụng còn '.max(0, $before - $held).'.',
                    ]);
                }
            }

            if ($qty > $before) {
                throw ValidationException::withMessages(['so_luong' => 'Số lượng xuất vượt quá tồn thực tế của lô.']);
            }

            $after = $before - $qty;
            DB::table('lo_vat_tu')->where('id', $lot->id)->update([
                'so_luong_con' => $after,
                'trang_thai' => $after <= 0 ? 'HET_KHA_DUNG' : $lot->trang_thai,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            $this->movement([
                'lo_vat_tu_id' => $lot->id,
                'loai' => 'XUAT',
                'so_luong' => $qty,
                'so_luong_truoc' => $before,
                'so_luong_sau' => $after,
                'don_gia' => (float) $lot->don_gia,
                'ngay_gd' => $data['ngay_gd'] ?? now()->toDateString(),
                'lenh_id' => $data['lenh_id'] ?? ($hold->lenh_id ?? null),
                'ly_do' => $data['ly_do'] ?? 'Xuất kho',
                'doi_tuong' => $data['doi_tuong'] ?? null,
                'ghi_chu' => $data['ghi_chu'] ?? null,
            ], $user);

            if ($hold) {
                $issued = (float) $hold->so_luong_da_xuat + $qty;
                DB::table('giu_vat_tu')->where('id', $hold->id)->update([
                    'so_luong_da_xuat' => $issued,
                    'trang_thai' => $issued >= (float) $hold->so_luong_giu ? 'DA_XUAT' : 'DANG_GIU',
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);
            }

            Lamoc::log($user, 'XUAT_KHO', 'lo_vat_tu', $lot->id, ['ma_lo' => $lot->ma_lo, 'so_luong' => $qty]);

            return ['lot' => $this->lot((int) $lot->id), 'message' => 'Đã xuất '.$qty.' từ lô '.$lot->ma_lo.'.'];
        });
    }

    public function returnStock(array $data, object $user, bool $workshop = false): array
    {
        if (! $workshop) {
            $this->guardWorkshopJob($data['lenh_id'] ?? null);
        }
        $qty = (float) ($data['so_luong'] ?? 0);
        if ($qty <= 0) {
            throw ValidationException::withMessages(['so_luong' => 'Số lượng trả phải lớn hơn 0.']);
        }

        return DB::transaction(function () use ($data, $qty, $user) {
            $lot = DB::table('lo_vat_tu')->where('id', (int) $data['lo_vat_tu_id'])->where('deleted', 0)->lockForUpdate()->first();
            if (! $lot) {
                throw ValidationException::withMessages(['lo_vat_tu_id' => 'Lô vật tư không tồn tại.']);
            }
            $before = (float) $lot->so_luong_con;
            $after = $before + $qty;
            DB::table('lo_vat_tu')->where('id', $lot->id)->update([
                'so_luong_con' => $after,
                'trang_thai' => 'KHADUNG',
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            $this->movement([
                'lo_vat_tu_id' => $lot->id,
                'loai' => 'TRA',
                'so_luong' => $qty,
                'so_luong_truoc' => $before,
                'so_luong_sau' => $after,
                'don_gia' => (float) $lot->don_gia,
                'ngay_gd' => $data['ngay_gd'] ?? now()->toDateString(),
                'lenh_id' => $data['lenh_id'] ?? null,
                'ly_do' => $data['ly_do'] ?? 'Hoàn trả vật tư',
                'ghi_chu' => $data['ghi_chu'] ?? null,
            ], $user);

            Lamoc::log($user, 'TRA_KHO', 'lo_vat_tu', $lot->id, ['ma_lo' => $lot->ma_lo, 'so_luong' => $qty]);

            return ['lot' => $this->lot((int) $lot->id), 'message' => 'Đã hoàn trả '.$qty.' vào lô '.$lot->ma_lo.'.'];
        });
    }

    public function adjust(array $data, object $user): array
    {
        $reason = trim((string) ($data['ly_do'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['ly_do' => 'Điều chỉnh tồn kho bắt buộc phải ghi lý do.']);
        }
        $target = (float) ($data['so_luong_thuc_te'] ?? -1);
        if ($target < 0) {
            throw ValidationException::withMessages(['so_luong_thuc_te' => 'Số lượng thực tế không hợp lệ.']);
        }

        return DB::transaction(function () use ($data, $target, $reason, $user) {
            $lot = DB::table('lo_vat_tu')->where('id', (int) $data['lo_vat_tu_id'])->where('deleted', 0)->lockForUpdate()->first();
            if (! $lot) {
                throw ValidationException::withMessages(['lo_vat_tu_id' => 'Lô vật tư không tồn tại.']);
            }
            $before = (float) $lot->so_luong_con;
            $held = $this->activeHeld((int) $lot->id);
            if ($target < $held) {
                throw ValidationException::withMessages([
                    'so_luong_thuc_te' => 'Không thể điều chỉnh xuống dưới lượng đang giữ ('.$held.').',
                ]);
            }
            $delta = round($target - $before, 4);
            if (abs($delta) < 0.0001) {
                throw ValidationException::withMessages(['so_luong_thuc_te' => 'Số lượng thực tế bằng tồn hệ thống, không cần điều chỉnh.']);
            }

            DB::table('lo_vat_tu')->where('id', $lot->id)->update([
                'so_luong_con' => $target,
                'trang_thai' => $target <= 0 ? 'HET_KHA_DUNG' : 'KHADUNG',
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            $this->movement([
                'lo_vat_tu_id' => $lot->id,
                'loai' => 'DIEU_CHINH',
                'so_luong' => abs($delta),
                'so_luong_truoc' => $before,
                'so_luong_sau' => $target,
                'don_gia' => (float) $lot->don_gia,
                'ngay_gd' => $data['ngay_gd'] ?? now()->toDateString(),
                'ly_do' => $reason,
                'ghi_chu' => $data['ghi_chu'] ?? null,
            ], $user);

            Lamoc::log($user, 'DIEU_CHINH_KHO', 'lo_vat_tu', $lot->id, ['ma_lo' => $lot->ma_lo, 'truoc' => $before, 'sau' => $target, 'ly_do' => $reason]);

            return ['lot' => $this->lot((int) $lot->id), 'message' => 'Đã điều chỉnh tồn lô '.$lot->ma_lo.'.'];
        });
    }

    public function hold(array $data, object $user): array
    {
        $this->guardWorkshopJob($data['lenh_id'] ?? null);
        $qty = (float) ($data['so_luong_giu'] ?? 0);
        if ($qty <= 0) {
            throw ValidationException::withMessages(['so_luong_giu' => 'Số lượng giữ phải lớn hơn 0.']);
        }

        return DB::transaction(function () use ($data, $qty, $user) {
            $lot = DB::table('lo_vat_tu')->where('id', (int) $data['lo_vat_tu_id'])->where('deleted', 0)->lockForUpdate()->first();
            if (! $lot) {
                throw ValidationException::withMessages(['lo_vat_tu_id' => 'Lô vật tư không tồn tại.']);
            }
            if ($lot->trang_thai !== 'KHADUNG') {
                throw ValidationException::withMessages(['lo_vat_tu_id' => 'Lô này không ở trạng thái khả dụng để giữ.']);
            }
            $available = round((float) $lot->so_luong_con - $this->activeHeld((int) $lot->id), 4);
            if ($qty > $available) {
                throw ValidationException::withMessages(['so_luong_giu' => 'Không đủ tồn khả dụng để giữ. Còn '.max(0, $available).'.']);
            }

            $id = DB::table('giu_vat_tu')->insertGetId([
                'lenh_id' => (int) $data['lenh_id'],
                'lo_vat_tu_id' => (int) $lot->id,
                'so_luong_giu' => $qty,
                'so_luong_da_xuat' => 0,
                'ngay_can' => $data['ngay_can'] ?? null,
                'trang_thai' => 'DANG_GIU',
                'ghi_chu' => $data['ghi_chu'] ?? null,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'GIU_VAT_TU', 'giu_vat_tu', $id, ['lot' => $lot->ma_lo, 'so_luong' => $qty]);

            return ['message' => 'Đã giữ '.$qty.' từ lô '.$lot->ma_lo.'.'];
        });
    }

    public function release(array $data, object $user): array
    {
        $hold = DB::table('giu_vat_tu')->where('id', (int) ($data['id'] ?? 0))->where('deleted', 0)->first();
        if (! $hold) {
            throw ValidationException::withMessages(['id' => 'Không tìm thấy lượng giữ.']);
        }
        if ($hold->trang_thai !== 'DANG_GIU') {
            throw ValidationException::withMessages(['id' => 'Lượng giữ này không còn ở trạng thái đang giữ.']);
        }
        if (DB::table('xuong_dong')->where('lenh_id', $hold->lenh_id)->exists()) {
            throw ValidationException::withMessages(['id' => 'Vật tư đang giữ cho lệnh xưởng đã duyệt.']);
        }
        DB::table('giu_vat_tu')->where('id', $hold->id)->update([
            'trang_thai' => 'GIAI_PHONG',
            'ghi_chu' => trim((string) ($hold->ghi_chu ?? '').' | Giải phóng: '.trim((string) ($data['ly_do'] ?? 'Thủ công'))),
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'GIAI_PHONG_GIU', 'giu_vat_tu', $hold->id);

        return ['message' => 'Đã giải phóng lượng giữ.'];
    }

    public function createStocktake(array $data, object $user): array
    {
        $lines = $data['lines'] ?? [];
        if (! is_array($lines) || $lines === []) {
            throw ValidationException::withMessages(['lines' => 'Cần ít nhất một dòng kiểm kê.']);
        }

        return DB::transaction(function () use ($data, $lines, $user) {
            $code = $this->nextCode('kiem_ke', 'ma', 'KK-'.now()->format('Ymd').'-');
            $id = DB::table('kiem_ke')->insertGetId([
                'ma' => $code,
                'ky' => $data['ky'] ?? now()->format('m/Y'),
                'ngay_kiem' => $data['ngay_kiem'] ?? now()->toDateString(),
                'nguoi_kiem_id' => $user->id,
                'trang_thai' => 'NHAP',
                'ghi_chu' => $data['ghi_chu'] ?? null,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            foreach ($lines as $line) {
                $lot = DB::table('lo_vat_tu')->where('id', (int) ($line['lo_vat_tu_id'] ?? 0))->where('deleted', 0)->first();
                if (! $lot) {
                    throw ValidationException::withMessages(['lines' => 'Có dòng kiểm kê trỏ tới lô không tồn tại.']);
                }
                $system = (float) $lot->so_luong_con;
                $actual = (float) ($line['so_luong_thuc_te'] ?? $system);
                $diff = round($actual - $system, 4);
                $reason = trim((string) ($line['ly_do'] ?? ''));
                if (abs($diff) > 0.0001 && $reason === '') {
                    throw ValidationException::withMessages(['lines' => 'Dòng lô '.$lot->ma_lo.' lệch '.$diff.' nhưng chưa ghi lý do.']);
                }
                DB::table('kiem_ke_dong')->insert([
                    'kiem_ke_id' => $id,
                    'lo_vat_tu_id' => $lot->id,
                    'so_luong_he_thong' => $system,
                    'so_luong_thuc_te' => $actual,
                    'chenh_lech' => $diff,
                    'ly_do' => $reason ?: null,
                    'deleted' => 0,
                    'created_date' => now(),
                    'created_user' => $user->id,
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);
            }

            Lamoc::log($user, 'TAO_KIEM_KE', 'kiem_ke', $id, ['ma' => $code]);

            return ['id' => (int) $id, 'ma' => $code, 'message' => 'Đã tạo phiếu kiểm kê '.$code.' ở trạng thái nháp.'];
        });
    }

    public function postStocktake(int $id, object $user): array
    {
        return DB::transaction(function () use ($id, $user) {
            $header = DB::table('kiem_ke')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $header) {
                throw ValidationException::withMessages(['id' => 'Không tìm thấy phiếu kiểm kê.']);
            }
            if ($header->trang_thai !== 'NHAP') {
                throw ValidationException::withMessages(['id' => 'Phiếu kiểm kê đã được chốt trước đó.']);
            }

            $lines = DB::table('kiem_ke_dong')->where('kiem_ke_id', $id)->where('deleted', 0)->get();
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['id' => 'Phiếu kiểm kê chưa có dòng nào.']);
            }

            foreach ($lines as $line) {
                $lot = DB::table('lo_vat_tu')->where('id', $line->lo_vat_tu_id)->lockForUpdate()->first();
                if (! $lot) {
                    continue;
                }
                $before = (float) $lot->so_luong_con;
                $actual = (float) $line->so_luong_thuc_te;
                $held = $this->activeHeld((int) $lot->id);
                if ($actual < $held) {
                    throw ValidationException::withMessages(['id' => 'Lô '.$lot->ma_lo.' có thực tế nhỏ hơn lượng đang giữ ('.$held.').']);
                }
                if (abs($actual - $before) < 0.0001) {
                    continue;
                }
                if (trim((string) $line->ly_do) === '') {
                    throw ValidationException::withMessages(['id' => 'Dòng lô '.$lot->ma_lo.' chênh lệch nhưng chưa ghi lý do.']);
                }
                DB::table('lo_vat_tu')->where('id', $lot->id)->update([
                    'so_luong_con' => $actual,
                    'trang_thai' => $actual <= 0 ? 'HET_KHA_DUNG' : 'KHADUNG',
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);
                $this->movement([
                    'lo_vat_tu_id' => $lot->id,
                    'loai' => 'DIEU_CHINH',
                    'so_luong' => abs($actual - $before),
                    'so_luong_truoc' => $before,
                    'so_luong_sau' => $actual,
                    'don_gia' => (float) $lot->don_gia,
                    'ngay_gd' => now()->toDateString(),
                    'ly_do' => 'Chốt kiểm kê '.$header->ma.' · '.$line->ly_do,
                ], $user);
            }

            DB::table('kiem_ke')->where('id', $id)->update([
                'trang_thai' => 'DA_DUYET',
                'ngay_chot' => now(),
                'nguoi_chot_id' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'CHOT_KIEM_KE', 'kiem_ke', $id);

            return ['message' => 'Đã chốt phiếu kiểm kê và ghi nhận điều chỉnh.'];
        });
    }

    protected function lot(int $id): ?array
    {
        $lots = $this->lots(['limit' => 1000])['rows'];

        return collect($lots)->firstWhere('id', $id);
    }

    protected function movement(array $data, object $user): void
    {
        $code = $this->nextCode('giao_dich_kho', 'ma_gd', 'GD-'.now()->format('Ymd').'-');
        DB::table('giao_dich_kho')->insert([
            'ma_gd' => $code,
            'lo_vat_tu_id' => $data['lo_vat_tu_id'],
            'lenh_id' => $data['lenh_id'] ?? null,
            'don_mua_id' => $data['don_mua_id'] ?? null,
            'don_mua_dong_id' => $data['don_mua_dong_id'] ?? null,
            'loai' => $data['loai'],
            'so_luong' => $data['so_luong'],
            'so_luong_truoc' => $data['so_luong_truoc'] ?? 0,
            'so_luong_sau' => $data['so_luong_sau'] ?? 0,
            'don_gia' => $data['don_gia'] ?? 0,
            'ngay_gd' => $data['ngay_gd'] ?? now()->toDateString(),
            'ly_do' => $data['ly_do'] ?? null,
            'doi_tuong' => $data['doi_tuong'] ?? null,
            'ghi_chu' => $data['ghi_chu'] ?? null,
            'deleted' => 0,
            'created_date' => now(),
            'created_user' => $user->id,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
    }

    protected function activeHeld(int $lotId, ?int $excludeHoldId = null): float
    {
        $query = DB::table('giu_vat_tu')
            ->where('lo_vat_tu_id', $lotId)
            ->where('deleted', 0)
            ->where('trang_thai', 'DANG_GIU');
        if ($excludeHoldId) {
            $query->where('id', '<>', $excludeHoldId);
        }

        return $query->lockForUpdate()->get(['so_luong_giu', 'so_luong_da_xuat'])
            ->sum(fn ($row) => max(0, $row->so_luong_giu - $row->so_luong_da_xuat));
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

    protected function specKey($vatTuId, $quyCachId, $dai = null, $rong = null, $day = null): string
    {
        return (int) $vatTuId.'|'.(int) ($quyCachId ?? 0).'|'.(string) ($dai ?? '').'|'.(string) ($rong ?? '').'|'.(string) ($day ?? '');
    }

    protected function volume($dai, $rong, $day): float
    {
        if (! $dai || ! $rong || ! $day) {
            return 0;
        }

        return round(((float) $dai * (float) $rong * (float) $day) / 1_000_000_000, 4);
    }
}
