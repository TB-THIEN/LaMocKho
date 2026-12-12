<?php

namespace App\Services;

use App\Support\Lamoc;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MrpService
{
    public function __construct(protected WarehouseService $warehouse) {}

    public function runs(): array
    {
        $rows = DB::table('mrp_dot as d')
            ->where('d.deleted', 0)
            ->select('d.*')
            ->selectSub(
                DB::table('mrp_dong')->selectRaw('count(*)')->whereColumn('mrp_dong.mrp_dot_id', 'd.id')->where('mrp_dong.deleted', 0),
                'so_dong'
            )
            ->selectSub(
                DB::table('mrp_dong')->selectRaw('count(*)')->whereColumn('mrp_dong.mrp_dot_id', 'd.id')->where('mrp_dong.deleted', 0)->whereIn('mrp_dong.trang_thai', ['DE_XUAT', 'TRE_HAN']),
                'so_de_xuat'
            )
            ->selectSub(
                DB::table('mrp_dong')->selectRaw('coalesce(sum(mrp_dong.so_luong_thieu), 0)')->whereColumn('mrp_dong.mrp_dot_id', 'd.id')->where('mrp_dong.deleted', 0),
                'tong_thieu'
            )
            ->orderByDesc('d.id')
            ->limit(50)
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();

        return ['rows' => $rows];
    }

    public function run(array $data, object $user): array
    {
        $demands = $data['demands'] ?? [];
        if (! is_array($demands) || $demands === []) {
            throw ValidationException::withMessages(['demands' => 'Cần ít nhất một dòng nhu cầu để chạy MRP.']);
        }

        $bufferDays = (int) ($data['buffer_days'] ?? Lamoc::config('mrp.buffer_days', 2));
        $defaultLead = (int) Lamoc::config('mrp.default_lead_days', 7);

        return DB::transaction(function () use ($data, $demands, $bufferDays, $defaultLead, $user) {
            $demandRows = [];
            $errors = [];

            foreach ($demands as $index => $demand) {
                $versionId = (int) ($demand['phien_ban_id'] ?? 0);
                $qty = (float) ($demand['so_luong'] ?? 0);
                $needDate = $demand['ngay_can'] ?? null;
                if ($qty <= 0 || ! $needDate) {
                    $errors[] = 'Dòng nhu cầu #'.($index + 1).' thiếu số lượng hoặc ngày cần.';
                    continue;
                }
                $version = DB::table('phien_ban')->where('id', $versionId)->where('deleted', 0)->first();
                if (! $version) {
                    $errors[] = 'Không tìm thấy phiên bản kỹ thuật #'.$versionId.'.';
                    continue;
                }
                if ($version->trang_thai !== 'DA_DUYET' || (int) $version->khoa_snapshot !== 1) {
                    $errors[] = 'Phiên bản '.$version->ma.' chưa được duyệt, không dùng để tính MRP.';
                    continue;
                }

                $bom = DB::table('dinh_muc_nvl')->where('phien_ban_id', $versionId)->where('deleted', 0)->get();
                if ($bom->isEmpty()) {
                    $errors[] = 'Phiên bản '.$version->ma.' chưa có BOM.';
                    continue;
                }

                $batch = max(0.001, (float) $version->so_luong_lo);
                $batches = (int) ceil($qty / $batch);
                foreach ($bom as $line) {
                    if (! $line->vat_tu_id) {
                        continue;
                    }
                    $materialQty = ($qty * (float) $line->so_luong_moi_chiec) + ($batches * (float) $line->so_luong_moi_lo);
                    $materialQty *= 1 + ((float) $line->hao_hut_pct / 100);
                    if ($materialQty <= 0) {
                        continue;
                    }
                    $specId = $line->quy_cach_id ? (int) $line->quy_cach_id : null;
                    $key = (int) $line->vat_tu_id.'|'.($specId ?? 0);
                    if (! isset($demandRows[$key])) {
                        $material = DB::table('vat_tu')->where('id', $line->vat_tu_id)->first();
                        $demandRows[$key] = [
                            'vat_tu_id' => (int) $line->vat_tu_id,
                            'quy_cach_id' => $specId,
                            'vat_tu_ma' => $material->ma ?? null,
                            'vat_tu_ten' => $material->ten ?? null,
                            'don_vi_tinh' => $material->don_vi_tinh ?? null,
                            'by_date' => [],
                            'details' => [],
                        ];
                    }
                    $demandRows[$key]['by_date'][$needDate] = ($demandRows[$key]['by_date'][$needDate] ?? 0) + $materialQty;
                    $demandRows[$key]['details'][] = [
                        'phien_ban_id' => $versionId,
                        'phien_ban_ma' => $version->ma,
                        'so_luong' => $qty,
                        'ngay_can' => $needDate,
                        'vat_tu_so_luong' => round($materialQty, 4),
                    ];
                }
            }

            if ($demandRows === []) {
                throw ValidationException::withMessages([
                    'demands' => $errors ?: ['Không có nhu cầu hợp lệ để tính MRP.'],
                ]);
            }

            $dotCode = $this->nextCode('mrp_dot', 'ma', 'MRP-'.now()->format('Ymd').'-');
            $dotId = DB::table('mrp_dot')->insertGetId([
                'ma' => $dotCode,
                'thoi_diem' => now(),
                'pham_vi' => $data['pham_vi'] ?? ('MRP '.now()->format('d/m/Y H:i')),
                'trang_thai' => 'DA_TINH',
                'ghi_chu' => $errors ? implode(' ', $errors) : null,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            $results = [];
            $maxNeedDate = null;
            foreach ($demandRows as $key => $group) {
                ksort($group['by_date']);
                $supply = $this->supplyFor($group['vat_tu_id'], $group['quy_cach_id']);
                $available = $supply['available'];
                $incoming = $supply['incoming'];

                $maxDate = max(array_keys($group['by_date']));
                $maxNeedDate = ! $maxNeedDate || $maxDate > $maxNeedDate ? $maxDate : $maxNeedDate;

                $running = $available;
                $incomingUsed = 0.0;
                $shortage = 0.0;
                $firstShortageDate = null;
                $timeline = [];
                $pendingIncoming = $incoming;

                foreach ($group['by_date'] as $needDate => $qty) {
                    $arrived = 0.0;
                    foreach ($pendingIncoming as $index => $arrival) {
                        if ($arrival['ngay'] !== null && $arrival['ngay'] <= $needDate) {
                            $arrived += $arrival['so_luong'];
                            $incomingUsed += $arrival['so_luong'];
                            unset($pendingIncoming[$index]);
                        }
                    }
                    $running += $arrived;
                    $running -= $qty;
                    $deficit = max(0, -$running);
                    if ($deficit > $shortage) {
                        $shortage = $deficit;
                    }
                    if ($deficit > 0 && $firstShortageDate === null) {
                        $firstShortageDate = $needDate;
                    }
                    $timeline[] = [
                        'ngay' => $needDate,
                        'nhu_cau' => round($qty, 3),
                        'nhan_ve' => round($arrived, 3),
                        'ton_sau' => round($running, 3),
                        'thieu_luy_ke' => round($deficit, 3),
                    ];
                }

                $totalDemand = array_sum($group['by_date']);
                $earliestNeed = $firstShortageDate ?: array_key_first($group['by_date']);
                $supplier = $this->suggestedSupplier($group['vat_tu_id'], $group['quy_cach_id']);
                $leadTime = $supplier['lead_time'] ?? $defaultLead;
                $orderBy = Carbon::parse($earliestNeed)->subDays($leadTime + $bufferDays);
                $today = now()->startOfDay();

                if ($shortage <= 0.0001) {
                    $status = 'DU_HANG';
                } elseif ($orderBy->lt($today)) {
                    $status = 'TRE_HAN';
                } else {
                    $status = 'DE_XUAT';
                }

                $detail = [
                    'vat_tu_ma' => $group['vat_tu_ma'],
                    'vat_tu_ten' => $group['vat_tu_ten'],
                    'don_vi_tinh' => $group['don_vi_tinh'],
                    'nhu_cau' => $group['details'],
                    'dong_thoi_gian' => $timeline,
                    'ton_kha_dung' => round($available, 3),
                    'dang_mua' => round((float) $supply['on_order_total'], 3),
                    'lead_time' => $leadTime,
                    'buffer_ngay' => $bufferDays,
                ];

                $lineId = DB::table('mrp_dong')->insertGetId([
                    'mrp_dot_id' => $dotId,
                    'vat_tu_id' => $group['vat_tu_id'],
                    'quy_cach_id' => $group['quy_cach_id'],
                    'loai' => 'NHU_CAU',
                    'nguon_nhu_cau' => $data['nguon'] ?? 'THU_CONG',
                    'nhu_cau_chi_tiet' => json_encode($detail, JSON_UNESCAPED_UNICODE),
                    'so_luong_can' => round($totalDemand, 3),
                    'so_luong_kha_dung' => round($available, 3),
                    'so_luong_dang_mua' => round((float) $supply['on_order_total'], 3),
                    'so_luong_thieu' => round($shortage, 3),
                    'ngay_can' => $earliestNeed,
                    'ngay_dat_de_xuat' => $orderBy->toDateString(),
                    'nha_cung_cap_id' => $supplier['id'] ?? null,
                    'lead_time_ngay' => $leadTime,
                    'trang_thai' => $status,
                    'ghi_chu' => $firstShortageDate ? 'Thiếu từ ngày '.Carbon::parse($firstShortageDate)->format('d/m/Y') : 'Đủ nguồn cho toàn bộ nhu cầu.',
                    'deleted' => 0,
                    'created_date' => now(),
                    'created_user' => $user->id,
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);

                $results[] = [
                    'id' => (int) $lineId,
                    'vat_tu' => trim(($group['vat_tu_ma'] ? $group['vat_tu_ma'].' · ' : '').$group['vat_tu_ten']),
                    'so_luong_can' => round($totalDemand, 3),
                    'kha_dung' => round($available, 3),
                    'dang_mua' => round((float) $supply['on_order_total'], 3),
                    'thieu' => round($shortage, 3),
                    'ngay_can' => $earliestNeed,
                    'ngay_dat_de_xuat' => $orderBy->toDateString(),
                    'lead_time' => $leadTime,
                    'trang_thai' => $status,
                ];
            }

            foreach ($errors as $index => $error) {
                DB::table('mrp_dong')->insert([
                    'mrp_dot_id' => $dotId,
                    'vat_tu_id' => null,
                    'quy_cach_id' => null,
                    'loai' => 'LOI',
                    'nguon_nhu_cau' => 'THU_CONG',
                    'nhu_cau_chi_tiet' => json_encode(['loi' => $error], JSON_UNESCAPED_UNICODE),
                    'so_luong_can' => 0,
                    'so_luong_kha_dung' => 0,
                    'so_luong_dang_mua' => 0,
                    'so_luong_thieu' => 0,
                    'ngay_can' => $maxNeedDate,
                    'trang_thai' => 'LOI_DINH_MUC',
                    'ghi_chu' => $error,
                    'deleted' => 0,
                    'created_date' => now(),
                    'created_user' => $user->id,
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);
            }

            Lamoc::log($user, 'CHAY_MRP', 'mrp_dot', $dotId, ['ma' => $dotCode, 'so_dong' => count($results)]);

            return [
                'dot' => $this->dot($dotId),
                'lines' => $this->lines($dotId)['rows'],
                'warnings' => $errors,
            ];
        });
    }

    public function dot(int $id): array
    {
        $dot = DB::table('mrp_dot')->where('id', $id)->where('deleted', 0)->first();
        abort_if(! $dot, 404, 'Không tìm thấy lần chạy MRP.');

        return (array) $dot;
    }

    public function lines(int $dotId): array
    {
        $rows = DB::table('mrp_dong as d')
            ->leftJoin('vat_tu as v', 'd.vat_tu_id', '=', 'v.id')
            ->leftJoin('quy_cach as q', 'd.quy_cach_id', '=', 'q.id')
            ->leftJoin('nha_cung_cap as ncc', 'd.nha_cung_cap_id', '=', 'ncc.id')
            ->where('d.mrp_dot_id', $dotId)
            ->where('d.deleted', 0)
            ->select('d.*', 'v.ma as vat_tu_ma', 'v.ten as vat_tu_ten', 'v.don_vi_tinh', 'q.ma as quy_cach_ma', 'q.ten as quy_cach_ten', 'ncc.ten as nha_cung_cap_ten')
            ->orderByRaw("field(d.trang_thai, 'TRE_HAN', 'DE_XUAT', 'LOI_DINH_MUC', 'DU_HANG', 'DA_TAO_YEU_CAU')")
            ->orderBy('d.id')
            ->get()
            ->map(function ($row) {
                $row = (array) $row;
                $row['chi_tiet'] = $row['nhu_cau_chi_tiet'] ? json_decode((string) $row['nhu_cau_chi_tiet'], true) : null;

                return $row;
            })
            ->all();

        return ['rows' => $rows];
    }

    public function createRequest(array $data, object $user): array
    {
        $dotId = (int) ($data['mrp_dot_id'] ?? 0);
        $dot = DB::table('mrp_dot')->where('id', $dotId)->where('deleted', 0)->first();
        if (! $dot) {
            throw ValidationException::withMessages(['mrp_dot_id' => 'Lần chạy MRP không tồn tại.']);
        }

        $query = DB::table('mrp_dong')
            ->where('mrp_dot_id', $dotId)
            ->where('deleted', 0)
            ->whereIn('trang_thai', ['DE_XUAT', 'TRE_HAN'])
            ->where('so_luong_thieu', '>', 0);
        if (! empty($data['line_ids']) && is_array($data['line_ids'])) {
            $query->whereIn('id', array_map('intval', $data['line_ids']));
        }
        $lines = $query->orderBy('ngay_can')->get();

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['line_ids' => 'Không có dòng thiếu hụt nào cần tạo yêu cầu mua.']);
        }

        return DB::transaction(function () use ($dotId, $dot, $lines, $data, $user) {
            $code = $this->nextCode('yeu_cau_mua', 'ma', 'YCM-'.now()->format('Ymd').'-');
            $urgent = $lines->contains(fn ($line) => $line->trang_thai === 'TRE_HAN');
            $needDate = $lines->min('ngay_can');

            $requestId = DB::table('yeu_cau_mua')->insertGetId([
                'ma' => $code,
                'nguon' => 'MRP',
                'nguoi_yeu_cau_id' => $user->id,
                'ngay_yeu_cau' => now()->toDateString(),
                'ngay_can' => $needDate,
                'muc_do_uu_tien' => $urgent ? 'GAP' : 'BINH_THUONG',
                'trang_thai' => 'CHO_DUYET',
                'ly_do' => 'Đề xuất từ lần chạy '.$dot->ma,
                'mrp_dot_id' => $dotId,
                'ghi_chu' => $data['ghi_chu'] ?? null,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            foreach ($lines as $line) {
                $lineId = DB::table('yeu_cau_mua_vat_tu')->insertGetId([
                    'yeu_cau_mua_id' => $requestId,
                    'vat_tu_id' => $line->vat_tu_id,
                    'quy_cach_id' => $line->quy_cach_id,
                    'nha_cung_cap_id' => $line->nha_cung_cap_id,
                    'so_luong_can' => $line->so_luong_thieu,
                    'so_luong_da_dat' => 0,
                    'don_gia_du_kien' => $this->suggestedSupplier((int) $line->vat_tu_id, $line->quy_cach_id ? (int) $line->quy_cach_id : null)['don_gia'] ?? 0,
                    'ngay_can' => $line->ngay_can,
                    'ngay_dat_de_xuat' => $line->ngay_dat_de_xuat,
                    'trang_thai' => 'CHO_DUYET',
                    'mrp_dong_id' => $line->id,
                    'ghi_chu' => $line->ghi_chu,
                    'deleted' => 0,
                    'created_date' => now(),
                    'created_user' => $user->id,
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);

                DB::table('mrp_dong')->where('id', $line->id)->update([
                    'trang_thai' => 'DA_TAO_YEU_CAU',
                    'yeu_cau_mua_id' => $requestId,
                    'yeu_cau_mua_vat_tu_id' => $lineId,
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);
            }

            Lamoc::log($user, 'TAO_YEU_CAU_MUA', 'yeu_cau_mua', $requestId, ['ma' => $code, 'mrp' => $dot->ma]);

            return ['id' => (int) $requestId, 'ma' => $code, 'message' => 'Đã tạo yêu cầu mua '.$code.' để chờ duyệt.'];
        });
    }

    public function requests(): array
    {
        $rows = DB::table('yeu_cau_mua as r')
            ->leftJoin('tai_khoan as t', 'r.nguoi_yeu_cau_id', '=', 't.id')
            ->leftJoin('mrp_dot as d', 'r.mrp_dot_id', '=', 'd.id')
            ->where('r.deleted', 0)
            ->select('r.*', 't.ho_ten as nguoi_yeu_cau_ten', 'd.ma as mrp_ma')
            ->selectSub(
                DB::table('yeu_cau_mua_vat_tu')->selectRaw('count(*)')->whereColumn('yeu_cau_mua_vat_tu.yeu_cau_mua_id', 'r.id')->where('yeu_cau_mua_vat_tu.deleted', 0),
                'so_dong'
            )
            ->selectSub(
                DB::table('yeu_cau_mua_vat_tu')->selectRaw('coalesce(sum(so_luong_can), 0)')->whereColumn('yeu_cau_mua_vat_tu.yeu_cau_mua_id', 'r.id')->where('yeu_cau_mua_vat_tu.deleted', 0),
                'tong_so_luong'
            )
            ->orderByDesc('r.id')
            ->limit(100)
            ->get()->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows];
    }

    public function requestDetail(int $id): array
    {
        $header = DB::table('yeu_cau_mua as r')
            ->leftJoin('tai_khoan as t', 'r.nguoi_yeu_cau_id', '=', 't.id')
            ->leftJoin('tai_khoan as a', 'r.nguoi_duyet_id', '=', 'a.id')
            ->where('r.id', $id)
            ->where('r.deleted', 0)
            ->select('r.*', 't.ho_ten as nguoi_yeu_cau_ten', 'a.ho_ten as nguoi_duyet_ten')
            ->first();
        abort_if(! $header, 404, 'Không tìm thấy yêu cầu mua.');

        $lines = DB::table('yeu_cau_mua_vat_tu as l')
            ->leftJoin('vat_tu as v', 'l.vat_tu_id', '=', 'v.id')
            ->leftJoin('quy_cach as q', 'l.quy_cach_id', '=', 'q.id')
            ->leftJoin('nha_cung_cap as n', 'l.nha_cung_cap_id', '=', 'n.id')
            ->where('l.yeu_cau_mua_id', $id)
            ->where('l.deleted', 0)
            ->select('l.*', 'v.ma as vat_tu_ma', 'v.ten as vat_tu_ten', 'v.don_vi_tinh', 'q.ma as quy_cach_ma', 'q.ten as quy_cach_ten', 'n.ten as nha_cung_cap_ten')
            ->orderBy('l.id')
            ->get()->map(fn ($r) => (array) $r)->all();

        return ['header' => (array) $header, 'lines' => $lines];
    }

    public function approveRequest(int $id, object $user, ?string $note = null): array
    {
        $request = DB::table('yeu_cau_mua')->where('id', $id)->where('deleted', 0)->first();
        if (! $request) {
            throw ValidationException::withMessages(['id' => 'Không tìm thấy yêu cầu mua.']);
        }
        if (! in_array($request->trang_thai, ['NHAP', 'CHO_DUYET'], true)) {
            throw ValidationException::withMessages(['id' => 'Yêu cầu này không ở trạng thái chờ duyệt.']);
        }

        DB::transaction(function () use ($id, $note, $user) {
            DB::table('yeu_cau_mua')->where('id', $id)->update([
                'trang_thai' => 'DA_DUYET',
                'ngay_duyet' => now(),
                'nguoi_duyet_id' => $user->id,
                'ghi_chu' => $note,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            DB::table('yeu_cau_mua_vat_tu')->where('yeu_cau_mua_id', $id)->where('deleted', 0)->update([
                'trang_thai' => 'DA_DUYET',
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
        });
        Lamoc::log($user, 'DUYET_YEU_CAU_MUA', 'yeu_cau_mua', $id);

        return ['message' => 'Đã duyệt yêu cầu mua '.$request->ma.'.'];
    }

    public function rejectRequest(int $id, string $reason, object $user): array
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['ly_do' => 'Cần ghi lý do từ chối yêu cầu mua.']);
        }
        $request = DB::table('yeu_cau_mua')->where('id', $id)->where('deleted', 0)->first();
        if (! $request) {
            throw ValidationException::withMessages(['id' => 'Không tìm thấy yêu cầu mua.']);
        }
        if (! in_array($request->trang_thai, ['NHAP', 'CHO_DUYET'], true)) {
            throw ValidationException::withMessages(['id' => 'Chỉ có thể từ chối yêu cầu đang chờ duyệt.']);
        }

        DB::transaction(function () use ($id, $reason, $user) {
            DB::table('yeu_cau_mua')->where('id', $id)->update([
                'trang_thai' => 'TU_CHOI',
                'ly_do_tu_choi' => $reason,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            $lines = DB::table('yeu_cau_mua_vat_tu')->where('yeu_cau_mua_id', $id)->where('deleted', 0)->get();
            foreach ($lines as $line) {
                DB::table('yeu_cau_mua_vat_tu')->where('id', $line->id)->update([
                    'trang_thai' => 'DONG',
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);
                if ($line->mrp_dong_id) {
                    $mrp = DB::table('mrp_dong')->where('id', $line->mrp_dong_id)->first();
                    DB::table('mrp_dong')->where('id', $line->mrp_dong_id)->update([
                        'trang_thai' => $mrp && $mrp->ngay_dat_de_xuat && Carbon::parse($mrp->ngay_dat_de_xuat)->lt(now()->startOfDay()) ? 'TRE_HAN' : 'DE_XUAT',
                        'yeu_cau_mua_id' => null,
                        'yeu_cau_mua_vat_tu_id' => null,
                        'updated_date' => now(),
                        'updated_user' => $user->id,
                    ]);
                }
            }
        });
        Lamoc::log($user, 'TU_CHOI_YEU_CAU_MUA', 'yeu_cau_mua', $id, ['ly_do' => $reason]);

        return ['message' => 'Đã từ chối yêu cầu mua '.$request->ma.'.'];
    }

    public function createOrders(int $requestId, object $user): array
    {
        $request = DB::table('yeu_cau_mua')->where('id', $requestId)->where('deleted', 0)->first();
        if (! $request) {
            throw ValidationException::withMessages(['id' => 'Không tìm thấy yêu cầu mua.']);
        }
        if ($request->trang_thai !== 'DA_DUYET') {
            throw ValidationException::withMessages(['id' => 'Yêu cầu mua phải được duyệt trước khi tạo đơn mua.']);
        }

        $lines = DB::table('yeu_cau_mua_vat_tu as l')
            ->leftJoin('vat_tu as v', 'l.vat_tu_id', '=', 'v.id')
            ->where('l.yeu_cau_mua_id', $requestId)
            ->where('l.deleted', 0)
            ->where('l.trang_thai', 'DA_DUYET')
            ->whereRaw('l.so_luong_can > l.so_luong_da_dat')
            ->select('l.*', 'v.ma as vat_tu_ma')
            ->get();
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['id' => 'Không còn dòng nào chưa đặt hàng.']);
        }

        $missingSupplier = $lines->filter(fn ($line) => ! $line->nha_cung_cap_id)->pluck('vat_tu_ma')->filter()->all();
        if ($missingSupplier !== []) {
            throw ValidationException::withMessages([
                'id' => 'Cần chọn nhà cung cấp cho các dòng: '.implode(', ', $missingSupplier).'.',
            ]);
        }

        return DB::transaction(function () use ($requestId, $request, $lines, $user) {
            $orders = [];
            foreach ($lines->groupBy('nha_cung_cap_id') as $supplierId => $group) {
                $code = $this->nextCode('don_mua', 'ma', 'DM-'.now()->format('Ymd').'-');
                $total = $group->sum(fn ($line) => ((float) $line->so_luong_can - (float) $line->so_luong_da_dat) * (float) $line->don_gia_du_kien);
                $maxDate = $group->max('ngay_can');

                $orderId = DB::table('don_mua')->insertGetId([
                    'ma' => $code,
                    'nha_cung_cap_id' => (int) $supplierId,
                    'yeu_cau_mua_id' => $requestId,
                    'ngay_dat' => now()->toDateString(),
                    'ngay_giao_du_kien' => $maxDate,
                    'trang_thai' => 'NHAP',
                    'tong_tien' => round($total, 2),
                    'ghi_chu' => 'Tạo từ yêu cầu mua '.$request->ma,
                    'deleted' => 0,
                    'created_date' => now(),
                    'created_user' => $user->id,
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);

                foreach ($group as $line) {
                    $qty = round((float) $line->so_luong_can - (float) $line->so_luong_da_dat, 3);
                    DB::table('don_mua_dong')->insert([
                        'don_mua_id' => $orderId,
                        'yeu_cau_mua_vat_tu_id' => $line->id,
                        'vat_tu_id' => $line->vat_tu_id,
                        'quy_cach_id' => $line->quy_cach_id,
                        'so_luong_dat' => $qty,
                        'so_luong_nhan' => 0,
                        'don_gia' => $line->don_gia_du_kien,
                        'thanh_tien' => round($qty * (float) $line->don_gia_du_kien, 2),
                        'ngay_giao_du_kien' => $line->ngay_can,
                        'trang_thai' => 'DANG_MUA',
                        'deleted' => 0,
                        'created_date' => now(),
                        'created_user' => $user->id,
                        'updated_date' => now(),
                        'updated_user' => $user->id,
                    ]);
                    DB::table('yeu_cau_mua_vat_tu')->where('id', $line->id)->update([
                        'so_luong_da_dat' => $line->so_luong_can,
                        'trang_thai' => 'DA_DAT',
                        'updated_date' => now(),
                        'updated_user' => $user->id,
                    ]);
                }

                $orders[] = ['id' => (int) $orderId, 'ma' => $code];
            }

            DB::table('yeu_cau_mua')->where('id', $requestId)->update([
                'trang_thai' => 'DA_DAT',
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'TAO_DON_MUA', 'yeu_cau_mua', $requestId, ['orders' => $orders]);

            return ['orders' => $orders, 'message' => 'Đã tạo '.count($orders).' đơn mua nháp để duyệt.'];
        });
    }

    public function orders(): array
    {
        $rows = DB::table('don_mua as m')
            ->leftJoin('nha_cung_cap as n', 'm.nha_cung_cap_id', '=', 'n.id')
            ->where('m.deleted', 0)
            ->select('m.*', 'n.ma as nha_cung_cap_ma', 'n.ten as nha_cung_cap_ten')
            ->selectSub(
                DB::table('don_mua_dong')->selectRaw('count(*)')->whereColumn('don_mua_dong.don_mua_id', 'm.id')->where('don_mua_dong.deleted', 0),
                'so_dong'
            )
            ->orderByDesc('m.id')
            ->limit(100)
            ->get()->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows];
    }

    public function orderDetail(int $id): array
    {
        $header = DB::table('don_mua as m')
            ->leftJoin('nha_cung_cap as n', 'm.nha_cung_cap_id', '=', 'n.id')
            ->where('m.id', $id)
            ->where('m.deleted', 0)
            ->select('m.*', 'n.ma as nha_cung_cap_ma', 'n.ten as nha_cung_cap_ten')
            ->first();
        abort_if(! $header, 404, 'Không tìm thấy đơn mua.');

        $lines = DB::table('don_mua_dong as l')
            ->leftJoin('vat_tu as v', 'l.vat_tu_id', '=', 'v.id')
            ->leftJoin('quy_cach as q', 'l.quy_cach_id', '=', 'q.id')
            ->where('l.don_mua_id', $id)
            ->where('l.deleted', 0)
            ->select('l.*', 'v.ma as vat_tu_ma', 'v.ten as vat_tu_ten', 'v.don_vi_tinh', 'q.ma as quy_cach_ma', 'q.ten as quy_cach_ten')
            ->orderBy('l.id')
            ->get()->map(fn ($r) => (array) $r)->all();

        return ['header' => (array) $header, 'lines' => $lines];
    }

    public function approveOrder(int $id, object $user): array
    {
        $order = DB::table('don_mua')->where('id', $id)->where('deleted', 0)->first();
        if (! $order) {
            throw ValidationException::withMessages(['id' => 'Không tìm thấy đơn mua.']);
        }
        if ($order->trang_thai !== 'NHAP') {
            throw ValidationException::withMessages(['id' => 'Chỉ duyệt được đơn mua đang ở trạng thái nháp.']);
        }
        DB::table('don_mua')->where('id', $id)->update([
            'trang_thai' => 'DA_DAT',
            'ngay_duyet' => now(),
            'nguoi_duyet_id' => $user->id,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
        DB::table('don_mua_dong')->where('don_mua_id', $id)->where('deleted', 0)->update([
            'trang_thai' => 'DANG_MUA',
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'DUYET_DON_MUA', 'don_mua', $id);

        return ['message' => 'Đã duyệt đơn mua '.$order->ma.'.'];
    }

    public function receiveOrderLine(int $lineId, array $data, object $user): array
    {
        $line = DB::table('don_mua_dong')->where('id', $lineId)->where('deleted', 0)->first();
        if (! $line) {
            throw ValidationException::withMessages(['id' => 'Không tìm thấy dòng đơn mua.']);
        }
        $order = DB::table('don_mua')->where('id', $line->don_mua_id)->where('deleted', 0)->first();
        if (! $order) {
            throw ValidationException::withMessages(['id' => 'Không tìm thấy đơn mua.']);
        }
        if (! in_array($order->trang_thai, ['DA_DAT', 'MOT_PHAN'], true)) {
            throw ValidationException::withMessages(['id' => 'Đơn mua phải được duyệt trước khi nhận hàng.']);
        }
        $qty = (float) ($data['so_luong'] ?? 0);
        $remaining = (float) $line->so_luong_dat - (float) $line->so_luong_nhan;
        if ($qty <= 0) {
            throw ValidationException::withMessages(['so_luong' => 'Số lượng nhận phải lớn hơn 0.']);
        }
        if ($qty > $remaining + 0.0001) {
            throw ValidationException::withMessages(['so_luong' => 'Số lượng nhận vượt quá lượng còn lại ('.$remaining.').']);
        }

        return DB::transaction(function () use ($line, $order, $lineId, $qty, $data, $user) {
            $received = $this->warehouse->receive([
                'vat_tu_id' => $line->vat_tu_id,
                'quy_cach_id' => $line->quy_cach_id,
                'nha_cung_cap_id' => $order->nha_cung_cap_id,
                'so_luong' => $qty,
                'don_gia' => $line->don_gia,
                'vi_tri' => $data['vi_tri'] ?? null,
                'ngay_nhap' => $data['ngay_nhap'] ?? now()->toDateString(),
                'dai_mm' => $data['dai_mm'] ?? null,
                'rong_mm' => $data['rong_mm'] ?? null,
                'day_mm' => $data['day_mm'] ?? null,
                'so_tam' => $data['so_tam'] ?? null,
                'ghi_chu' => $data['ghi_chu'] ?? ('Nhận đơn mua '.$order->ma),
                'don_mua_id' => $order->id,
                'don_mua_dong_id' => $lineId,
                'ly_do' => 'Nhận hàng đơn mua '.$order->ma,
                'doi_tuong' => $order->ma,
            ], $user);

            $newReceived = (float) $line->so_luong_nhan + $qty;
            DB::table('don_mua_dong')->where('id', $lineId)->update([
                'so_luong_nhan' => $newReceived,
                'trang_thai' => $newReceived >= (float) $line->so_luong_dat - 0.0001 ? 'DA_NHAN' : 'DANG_MUA',
                'ngay_giao_thuc_te' => $data['ngay_nhap'] ?? now()->toDateString(),
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            $lines = DB::table('don_mua_dong')->where('don_mua_id', $order->id)->where('deleted', 0)->get();
            $allReceived = $lines->every(fn ($row) => (float) $row->so_luong_nhan >= (float) $row->so_luong_dat - 0.0001);
            $anyReceived = $lines->contains(fn ($row) => (float) $row->so_luong_nhan > 0);
            DB::table('don_mua')->where('id', $order->id)->update([
                'trang_thai' => $allReceived ? 'DA_NHAN' : ($anyReceived ? 'MOT_PHAN' : $order->trang_thai),
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            Lamoc::log($user, 'NHAN_DON_MUA', 'don_mua', $order->id, ['line' => $lineId, 'so_luong' => $qty]);

            return $received + ['message' => 'Đã nhận '.$qty.' vào kho.'];
        });
    }

    protected function supplyFor(int $vatTuId, ?int $specId): array
    {
        $lots = DB::table('lo_vat_tu')
            ->where('vat_tu_id', $vatTuId)
            ->when($specId, fn ($q) => $q->where('quy_cach_id', $specId), fn ($q) => $q->whereNull('quy_cach_id'))
            ->where('deleted', 0)
            ->where('trang_thai', 'KHADUNG')
            ->get();

        $held = 0.0;
        foreach ($lots as $lot) {
            $held += (float) DB::table('giu_vat_tu')
                ->where('lo_vat_tu_id', $lot->id)
                ->where('deleted', 0)
                ->where('trang_thai', 'DANG_GIU')
                ->sum(DB::raw('case when so_luong_giu > so_luong_da_xuat then so_luong_giu - so_luong_da_xuat else 0 end'));
        }
        $onHand = (float) $lots->sum('so_luong_con');
        $available = max(0, $onHand - $held);

        $incoming = DB::table('don_mua_dong as l')
            ->join('don_mua as m', 'l.don_mua_id', '=', 'm.id')
            ->where('l.deleted', 0)
            ->where('m.deleted', 0)
            ->whereIn('m.trang_thai', ['DA_DAT', 'MOT_PHAN'])
            ->where('l.vat_tu_id', $vatTuId)
            ->when($specId, fn ($q) => $q->where('l.quy_cach_id', $specId), fn ($q) => $q->whereNull('l.quy_cach_id'))
            ->whereRaw('l.so_luong_dat > l.so_luong_nhan')
            ->select('l.so_luong_dat', 'l.so_luong_nhan', 'l.ngay_giao_du_kien', 'm.ngay_giao_du_kien as m_ngay_giao')
            ->get()
            ->map(fn ($row) => [
                'ngay' => $row->ngay_giao_du_kien ?: $row->m_ngay_giao ?: null,
                'so_luong' => (float) $row->so_luong_dat - (float) $row->so_luong_nhan,
            ])
            ->sortBy('ngay')
            ->values()
            ->all();

        return [
            'available' => $available,
            'incoming' => $incoming,
            'on_order_total' => array_sum(array_column($incoming, 'so_luong')),
        ];
    }

    protected function suggestedSupplier(int $vatTuId, ?int $specId): ?array
    {
        $row = DB::table('nha_cung_cap_vat_tu as s')
            ->join('nha_cung_cap as n', 's.nha_cung_cap_id', '=', 'n.id')
            ->where('s.vat_tu_id', $vatTuId)
            ->when($specId, fn ($q) => $q->where('s.quy_cach_id', $specId), fn ($q) => $q->whereNull('s.quy_cach_id'))
            ->where('s.deleted', 0)
            ->where('n.deleted', 0)
            ->where('n.trang_thai', 'HOAT_DONG')
            ->select('s.*', 'n.ten as nha_cung_cap_ten')
            ->orderByDesc('s.uu_tien')
            ->orderBy('s.thoi_gian_giao_ngay')
            ->first();

        if (! $row) {
            // Nới điều kiện quy cách: chọn nhà cung cấp theo vật tư.
            $row = DB::table('nha_cung_cap_vat_tu as s')
                ->join('nha_cung_cap as n', 's.nha_cung_cap_id', '=', 'n.id')
                ->where('s.vat_tu_id', $vatTuId)
                ->where('s.deleted', 0)
                ->where('n.deleted', 0)
                ->where('n.trang_thai', 'HOAT_DONG')
                ->select('s.*', 'n.ten as nha_cung_cap_ten')
                ->orderByDesc('s.uu_tien')
                ->orderBy('s.thoi_gian_giao_ngay')
                ->first();
        }
        if (! $row) {
            return null;
        }

        return [
            'id' => (int) $row->nha_cung_cap_id,
            'ten' => $row->nha_cung_cap_ten,
            'lead_time' => $row->thoi_gian_giao_ngay !== null ? (int) $row->thoi_gian_giao_ngay : null,
            'don_gia' => (float) $row->don_gia,
        ];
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
