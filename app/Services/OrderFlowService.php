<?php

namespace App\Services;

use App\Support\Lamoc;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderFlowService
{
    /*
    |--------------------------------------------------------------------------
    | Tổng quan & danh sách đơn theo quy trình 9 bước
    |--------------------------------------------------------------------------
    */

    public function stats(): array
    {
        $orders = DB::table('don_hang')->where('deleted', 0)->where('phien_ban_quy_trinh','<>','XUONG');
        $open = (clone $orders)->whereNotIn('trang_thai', ['DA_GIAO', 'HUY'])->count();
        $late = (clone $orders)->whereNotIn('trang_thai', ['DA_GIAO', 'HUY'])
            ->whereNotNull('ngay_hen_giao')->whereDate('ngay_hen_giao', '<', now()->toDateString())->count();

        return [
            'don_mo' => $open,
            'don_tre' => $late,
            'don_dong' => (clone $orders)->whereNotNull('ngay_dong_don')->count(),
            'gia_tri_mo' => round((float) (clone $orders)->whereNotIn('trang_thai', ['DA_GIAO', 'HUY'])->sum('tong_tien'), 2),
            'cong_cho' => DB::table('don_hang_cong')->where('deleted', 0)->where('trang_thai', 'CHUA_DAT')->where('bat_buoc', 1)->count(),
            'ban_giao_cho' => DB::table('ban_giao_sales_supply')->where('deleted', 0)->where('trang_thai', 'CHO_TIEP_NHAN')->count(),
            'thanh_toan_cho' => DB::table('thanh_toan_don_hang')->where('deleted', 0)->where('trang_thai', 'CHO_XAC_NHAN')->count(),
            'giu_hang' => DB::table('giu_hang')->where('deleted', 0)->where('trang_thai', 'DANG_GIU')->count(),
        ];
    }

    public function board(array $filters = []): array
    {
        $query = DB::table('don_hang as d')
            ->where('d.phien_ban_quy_trinh','<>','XUONG')
            ->leftJoin('khach_hang as k', 'k.id', '=', 'd.khach_hang_id')
            ->leftJoin('nhan_vien as nv', 'nv.id', '=', 'd.nguoi_phu_trach_id')
            ->leftJoin('yeu_cau as y', 'y.id', '=', 'd.yeu_cau_id')
            ->where('d.deleted', 0)
            ->select('d.*', 'k.ma as khach_hang_ma', 'k.ten as khach_hang_ten',
                'nv.ten as nguoi_phu_trach_ten', 'y.ma as yeu_cau_ma')
            ->selectSub(
                DB::table('don_hang_san_pham')->selectRaw('count(*)')->whereColumn('don_hang_san_pham.don_hang_id', 'd.id')->where('don_hang_san_pham.deleted', 0),
                'so_dong'
            )
            ->selectSub(
                DB::table('don_hang_san_pham')->selectRaw('coalesce(sum(so_luong), 0)')->whereColumn('don_hang_san_pham.don_hang_id', 'd.id')->where('don_hang_san_pham.deleted', 0),
                'tong_so_luong'
            )
            ->selectSub(
                DB::table('don_hang_san_pham')->selectRaw('coalesce(sum(so_luong_da_giao), 0)')->whereColumn('don_hang_san_pham.don_hang_id', 'd.id')->where('don_hang_san_pham.deleted', 0),
                'da_giao'
            )
            ->selectSub(
                DB::table('thanh_toan_don_hang')->selectRaw("coalesce(sum(case when loai = 'HOAN' then -so_tien else so_tien end), 0)")->whereColumn('thanh_toan_don_hang.don_hang_id', 'd.id')->where('thanh_toan_don_hang.deleted', 0)->where('thanh_toan_don_hang.trang_thai', 'DA_XAC_NHAN'),
                'da_thanh_toan'
            )
            ->selectSub(
                DB::table('ban_giao_sales_supply')->selectRaw('count(*)')->whereColumn('ban_giao_sales_supply.don_hang_id', 'd.id')->where('ban_giao_sales_supply.deleted', 0)->where('ban_giao_sales_supply.trang_thai', 'CHO_TIEP_NHAN'),
                'ban_giao_cho'
            )
            ->orderByDesc('d.id');

        foreach (['trang_thai', 'muc_do_phuc_tap'] as $field) {
            if (! empty($filters[$field])) {
                $query->where('d.'.$field, $filters[$field]);
            }
        }
        if (! empty($filters['giai_doan'])) {
            $query->where('d.giai_doan', (int) $filters['giai_doan']);
        }
        if (! empty($filters['khach_hang_id'])) {
            $query->where('d.khach_hang_id', (int) $filters['khach_hang_id']);
        }
        if (! empty($filters['q'])) {
            $q = '%'.trim($filters['q']).'%';
            $query->where(function ($sub) use ($q) {
                $sub->where('d.ma', 'like', $q)->orWhere('d.ghi_chu', 'like', $q)
                    ->orWhere('k.ten', 'like', $q)->orWhere('k.ma', 'like', $q);
            });
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('d.ngay_dat', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('d.ngay_dat', '<=', $filters['date_to']);
        }

        $rows = $query->limit(300)->get()->map(fn ($r) => (array) $r)->all();
        if (! $rows) {
            return ['rows' => []];
        }

        $orderIds = array_column($rows, 'id');
        $gates = DB::table('don_hang_cong')->where('deleted', 0)->whereIn('don_hang_id', $orderIds)
            ->get(['don_hang_id', 'ma_cg', 'trang_thai'])->groupBy('don_hang_id');

        foreach ($rows as &$row) {
            $required = $this->requiredGates($row['muc_do_phuc_tap'] ?? 'TIEU_CHUAN');
            $statuses = [];
            foreach ($gates->get($row['id'], collect()) as $gate) {
                $statuses[$gate->ma_cg] = $gate->trang_thai;
            }
            $met = 0;
            $next = null;
            foreach ($required as $code) {
                $status = $statuses[$code] ?? 'CHUA_DAT';
                if (in_array($status, ['DA_DAT', 'MIEN_TRU'], true)) {
                    $met++;
                } elseif ($next === null) {
                    $next = $code;
                }
            }
            $row['cong_dat'] = $met;
            $row['cong_bat_buoc'] = count($required);
            $row['tien_do'] = $required ? round($met / count($required) * 100, 1) : 0;
            $row['cong_ke_tiep'] = $next;
            $row['ten_cong_ke_tiep'] = $next ? (config("order_flow.gates.$next.ten") ?: $next) : null;
            $row['qua_han'] = ! empty($row['ngay_hen_giao'])
                && ! in_array($row['trang_thai'], ['DA_GIAO', 'HUY'], true)
                && substr((string) $row['ngay_hen_giao'], 0, 10) < now()->toDateString();
            $row['so_ngay_con_lai'] = $row['ngay_hen_giao']
                ? (int) now()->startOfDay()->diffInDays(Carbon::parse($row['ngay_hen_giao'])->startOfDay(), false)
                : null;
        }
        unset($row);

        return ['rows' => $rows];
    }

    public function detail(int $id): array
    {
        app(OrderService::class)->guardWorkshop($id);
        $order = DB::table('don_hang as d')
            ->leftJoin('khach_hang as k', 'k.id', '=', 'd.khach_hang_id')
            ->leftJoin('nhan_vien as nv', 'nv.id', '=', 'd.nguoi_phu_trach_id')
            ->leftJoin('yeu_cau as y', 'y.id', '=', 'd.yeu_cau_id')
            ->where('d.id', $id)->where('d.deleted', 0)
            ->select('d.*', 'k.ma as khach_hang_ma', 'k.ten as khach_hang_ten',
                'k.dien_thoai as khach_hang_dien_thoai', 'k.dia_chi as khach_hang_dia_chi',
                'nv.ten as nguoi_phu_trach_ten', 'y.ma as yeu_cau_ma')
            ->first();
        if (! $order) {
            throw ValidationException::withMessages(['id' => 'Đơn hàng không tồn tại.']);
        }

        $order = (array) $order;
        $lines = DB::table('don_hang_san_pham as sp')
            ->leftJoin('san_pham as s', 's.id', '=', 'sp.san_pham_id')
            ->leftJoin('phien_ban as p', 'p.id', '=', 'sp.phien_ban_id')
            ->leftJoin('nha_cung_cap as ncc', 'ncc.id', '=', 'sp.nha_cung_cap_id')
            ->where('sp.don_hang_id', $id)->where('sp.deleted', 0)
            ->select('sp.*', 's.ma as san_pham_ma', 's.ten as san_pham_ten', 's.don_vi_tinh',
                'p.ma as phien_ban_ma', 'p.phien_ban_so', 'ncc.ma as nha_cung_cap_ma', 'ncc.ten as nha_cung_cap_ten')
            ->selectSub(
                DB::table('giu_hang')->selectRaw('coalesce(sum(so_luong_giu - so_luong_da_xuat), 0)')->whereColumn('giu_hang.don_hang_san_pham_id', 'sp.id')->where('giu_hang.deleted', 0)->where('giu_hang.trang_thai', 'DANG_GIU'),
                'so_luong_giu'
            )
            ->orderBy('sp.id')->get()->map(fn ($r) => (array) $r)->all();

        $productIds = array_values(array_unique(array_filter(array_column($lines, 'san_pham_id'))));
        $stock = $productIds
            ? DB::table('ton_thanh_pham')->where('deleted', 0)->whereIn('san_pham_id', $productIds)
                ->selectRaw('san_pham_id, coalesce(sum(so_luong_ton - so_luong_giu), 0) as kha_dung, coalesce(sum(so_luong_ton), 0) as ton')
                ->groupBy('san_pham_id')->get()->keyBy('san_pham_id')
            : collect();
        $lineIds = array_column($lines, 'id');
        $decisions = $lineIds
            ? DB::table('quyet_dinh_cung_ung')->where('deleted', 0)->whereIn('don_hang_san_pham_id', $lineIds)
                ->orderByDesc('id')->get()->groupBy('don_hang_san_pham_id')
            : collect();

        foreach ($lines as &$line) {
            $line['ton_kha_dung'] = round((float) ($stock->get($line['san_pham_id'])?->kha_dung ?? 0), 3);
            $line['ton_thuc_te'] = round((float) ($stock->get($line['san_pham_id'])?->ton ?? 0), 3);
            $latest = $decisions->get($line['id'])?->first();
            $line['quyet_dinh'] = $latest ? $this->decodeRow($latest) : null;
            $line['so_luong_con_lai'] = round(max(0, (float) $line['so_luong'] - (float) $line['so_luong_da_giao']), 3);
            $line['san_sang_giao'] = (float) $line['so_luong_giu'] + (float) $line['so_luong_da_giao'] + 0.0001 >= (float) $line['so_luong'];
        }
        unset($line);

        $gates = $this->gateRows($order);
        $required = array_values(array_filter($gates, fn ($g) => $g['bat_buoc']));
        $met = array_values(array_filter($required, fn ($g) => in_array($g['trang_thai'], ['DA_DAT', 'MIEN_TRU'], true)));
        $nextGate = null;
        foreach ($required as $gate) {
            if (! in_array($gate['trang_thai'], ['DA_DAT', 'MIEN_TRU'], true)) {
                $nextGate = $gate;
                break;
            }
        }

        $handovers = DB::table('ban_giao_sales_supply as b')
            ->leftJoin('nhan_vien as nb', 'nb.id', '=', 'b.nguoi_ban_giao_id')
            ->leftJoin('nhan_vien as nt', 'nt.id', '=', 'b.nguoi_tiep_nhan_id')
            ->where('b.don_hang_id', $id)->where('b.deleted', 0)
            ->select('b.*', 'nb.ten as nguoi_ban_giao_ten', 'nt.ten as nguoi_tiep_nhan_ten')
            ->orderByDesc('b.id')->get()->map(fn ($r) => $this->decodeRow($r))->all();

        $payments = DB::table('thanh_toan_don_hang as t')
            ->leftJoin('nhan_vien as ng', 'ng.id', '=', 't.nguoi_ghi_nhan_id')
            ->leftJoin('nhan_vien as nx', 'nx.id', '=', 't.nguoi_xac_nhan_id')
            ->where('t.don_hang_id', $id)->where('t.deleted', 0)
            ->select('t.*', 'ng.ten as nguoi_ghi_nhan_ten', 'nx.ten as nguoi_xac_nhan_ten')
            ->orderByDesc('t.id')->get()->map(fn ($r) => (array) $r)->all();

        $holds = DB::table('giu_hang as g')
            ->leftJoin('san_pham as s', 's.id', '=', 'g.san_pham_id')
            ->leftJoin('ton_thanh_pham as t', 't.id', '=', 'g.ton_thanh_pham_id')
            ->where('g.don_hang_id', $id)->where('g.deleted', 0)
            ->select('g.*', 's.ma as san_pham_ma', 's.ten as san_pham_ten', 't.ma_vi_tri')
            ->orderByDesc('g.id')->get()->map(fn ($r) => (array) $r)->all();

        $deliveries = DB::table('giao_hang_don_hang as g')
            ->leftJoin('nhan_vien as nv', 'nv.id', '=', 'g.nguoi_giao_id')
            ->where('g.don_hang_id', $id)->where('g.deleted', 0)
            ->select('g.*', 'nv.ten as nguoi_giao_ten')
            ->orderBy('g.dot')->orderBy('g.id')->get()->map(fn ($r) => (array) $r)->all();
        $deliveryIds = array_column($deliveries, 'id');
        $deliveryLines = $deliveryIds
            ? DB::table('giao_hang_dong as d')
                ->leftJoin('don_hang_san_pham as sp', 'sp.id', '=', 'd.don_hang_san_pham_id')
                ->leftJoin('san_pham as s', 's.id', '=', 'sp.san_pham_id')
                ->whereIn('d.giao_hang_id', $deliveryIds)->where('d.deleted', 0)
                ->select('d.*', 's.ma as san_pham_ma', 's.ten as san_pham_ten')
                ->get()->groupBy('giao_hang_id')
            : collect();
        foreach ($deliveries as &$delivery) {
            $delivery['lines'] = $deliveryLines->get($delivery['id'], collect())->map(fn ($r) => (array) $r)->values()->all();
        }
        unset($delivery);

        $afterSales = DB::table('ho_so_phat_sinh as h')
            ->leftJoin('san_pham as s', 's.id', '=', 'h.san_pham_id')
            ->leftJoin('nhan_vien as nv', 'nv.id', '=', 'h.nguoi_phu_trach_id')
            ->where('h.don_hang_id', $id)->where('h.deleted', 0)
            ->select('h.*', 's.ma as san_pham_ma', 's.ten as san_pham_ten', 'nv.ten as nguoi_phu_trach_ten')
            ->orderByDesc('h.id')->get()->map(fn ($r) => (array) $r)->all();

        $totalPaid = round(array_sum(array_map(
            fn ($p) => $p['trang_thai'] === 'DA_XAC_NHAN' ? ($p['loai'] === 'HOAN' ? -(float) $p['so_tien'] : (float) $p['so_tien']) : 0,
            $payments
        )), 2);
        $totalOrdered = round(array_sum(array_column($lines, 'so_luong')), 3);
        $totalDelivered = round(array_sum(array_column($lines, 'so_luong_da_giao')), 3);
        $totalHeld = round(array_sum(array_column($lines, 'so_luong_giu')), 3);
        $totalAccepted = round(array_sum(array_map(
            fn ($d) => $d['ket_qua_nghiem_thu'] === 'DAT' ? (float) $d['so_luong'] : 0,
            $deliveries
        )), 3);

        return [
            'order' => $order,
            'lines' => $lines,
            'gates' => $gates,
            'handovers' => $handovers,
            'payments' => $payments,
            'holds' => $holds,
            'deliveries' => $deliveries,
            'after_sales' => $afterSales,
            'progress' => $required ? round(count($met) / count($required) * 100, 1) : 0,
            'next_gate' => $nextGate,
            'totals' => [
                'so_dong' => count($lines),
                'tong_so_luong' => $totalOrdered,
                'da_giao' => $totalDelivered,
                'da_giu' => $totalHeld,
                'da_nghiem_thu' => $totalAccepted,
                'tong_tien' => (float) $order['tong_tien'],
                'da_thanh_toan' => $totalPaid,
                'cong_no' => round((float) $order['tong_tien'] - $totalPaid, 2),
                'tien_coc_yeu_cau' => $this->requiredDeposit($order),
                'coc_da_xac_nhan' => $this->confirmedDeposit($id),
            ],
        ];
    }

    /**
     * Danh sách cổng của đơn: gộp cấu hình 8 cổng với dữ liệu đã ghi nhận.
     */
    public function gateRows(array $order): array
    {
        $required = $this->requiredGates($order['muc_do_phuc_tap'] ?? 'TIEU_CHUAN');
        $saved = DB::table('don_hang_cong')->where('don_hang_id', $order['id'])->where('deleted', 0)
            ->get()->keyBy('ma_cg');
        $rows = [];
        foreach (config('order_flow.gates', []) as $code => $gate) {
            $row = $saved->get($code);
            $data = $row?->du_lieu ? json_decode($row->du_lieu, true) : null;
            $rows[] = [
                'ma_cg' => $code,
                'ten' => $gate['ten'],
                'giai_doan' => $gate['giai_doan'],
                'sau_giai_doan' => $gate['sau_giai_doan'],
                'vai_tro' => $gate['vai_tro'],
                'dieu_kien' => $gate['dieu_kien'],
                'bat_buoc' => in_array($code, $required, true),
                'trang_thai' => $row->trang_thai ?? 'CHUA_DAT',
                'du_lieu' => is_array($data) ? $data : null,
                'ghi_chu' => $row->ghi_chu ?? null,
                'nguoi_xac_nhan_id' => $row->nguoi_xac_nhan_id ?? null,
                'xac_nhan_luc' => $row->xac_nhan_luc ?? null,
            ];
        }

        return $rows;
    }

    public function lookups(): array
    {
        return [
            'suppliers' => DB::table('nha_cung_cap')->where('deleted', 0)
                ->orderBy('ten')->get(['id', 'ma', 'ten'])->map(fn ($r) => (array) $r)->all(),
            'employees' => DB::table('nhan_vien')->where('deleted', 0)
                ->orderBy('ten')->get(['id', 'ma', 'ten'])->map(fn ($r) => (array) $r)->all(),
            'stock' => DB::table('ton_thanh_pham as t')
                ->leftJoin('san_pham as s', 's.id', '=', 't.san_pham_id')
                ->leftJoin('phien_ban as p', 'p.id', '=', 't.phien_ban_id')
                ->where('t.deleted', 0)
                ->select('t.*', 's.ma as san_pham_ma', 's.ten as san_pham_ten', 'p.ma as phien_ban_ma')
                ->selectRaw('(t.so_luong_ton - t.so_luong_giu) as kha_dung')
                ->orderBy('s.ten')->orderByDesc('t.id')->limit(500)
                ->get()->map(fn ($r) => (array) $r)->all(),
            'handover_groups' => config('order_flow.integrations', []),
            'stages' => config('order_flow.stages', []),
            'gates' => config('order_flow.gates', []),
        ];
    }

    /**
     * Mã cổng bắt buộc theo kịch bản phức tạp.
     */
    public function requiredGates(string $complexity): array
    {
        $gates = config("order_flow.complexity.$complexity.gates");
        if (! is_array($gates) || ! $gates) {
            $gates = array_keys(config('order_flow.gates', []));
        }

        return array_values($gates);
    }

    protected function requiredDeposit(array $order): float
    {
        return round(max((float) ($order['tien_coc'] ?? 0), (float) ($order['tong_tien'] ?? 0) * (float) ($order['ty_le_coc_pct'] ?? 0) / 100), 2);
    }

    protected function confirmedDeposit(int $orderId): float
    {
        return round((float) DB::table('thanh_toan_don_hang')->where('don_hang_id', $orderId)
            ->where('deleted', 0)->where('trang_thai', 'DA_XAC_NHAN')
            ->where('loai', 'COC')->sum('so_tien'), 2);
    }

    protected function decodeRow(object $row): array
    {
        $data = (array) $row;
        foreach (['du_lieu', 'noi_dung'] as $column) {
            if (isset($data[$column]) && is_string($data[$column]) && $data[$column] !== '') {
                $decoded = json_decode($data[$column], true);
                $data[$column] = is_array($decoded) ? $decoded : null;
            }
        }

        return $data;
    }

    /*
    |--------------------------------------------------------------------------
    | Kịch bản, giai đoạn và cổng kiểm soát
    |--------------------------------------------------------------------------
    */

    public function setComplexity(int $id, string $complexity, object $user): array
    {
        if (! config("order_flow.complexity.$complexity")) {
            throw ValidationException::withMessages(['muc_do_phuc_tap' => 'Kịch bản vận hành không hợp lệ.']);
        }
        $order = $this->orderOrFail($id);
        DB::table('don_hang')->where('id', $id)->update([
            'muc_do_phuc_tap' => $complexity,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
        $this->syncGateRows($order, $complexity);
        Lamoc::log($user, 'DOI_KICH_BAN_DON', 'don_hang', $id, ['muc_do_phuc_tap' => $complexity]);

        return ['message' => 'Đã cập nhật kịch bản vận hành đơn hàng.', 'detail' => $this->detail($id)];
    }

    public function setStage(int $id, int $stage, object $user, ?string $reason = null): array
    {
        if ($stage < 1 || $stage > 9) {
            throw ValidationException::withMessages(['giai_doan' => 'Giai đoạn phải nằm trong khoảng 1–9.']);
        }
        $order = $this->orderOrFail($id);
        if ((int) $order['giai_doan'] === $stage) {
            return ['message' => 'Đơn hàng đang ở giai đoạn này.', 'detail' => $this->detail($id)];
        }
        if ($stage > (int) $order['giai_doan']) {
            $this->assertGatesThrough($order, $stage);
        } elseif (! $reason) {
            throw ValidationException::withMessages(['ly_do' => 'Cần ghi lý do khi lùi giai đoạn.']);
        }
        $this->applyStage($order, $stage, $user);
        Lamoc::log($user, 'DOI_GIAI_DOAN_DON', 'don_hang', $id, ['giai_doan' => $stage, 'ly_do' => $reason]);

        return ['message' => 'Đã chuyển đơn sang giai đoạn '.$stage.'.', 'detail' => $this->detail($id)];
    }

    public function setGate(int $id, string $code, string $status, array $data, object $user, ?string $note = null): array
    {
        $gate = config("order_flow.gates.$code");
        if (! $gate) {
            throw ValidationException::withMessages(['ma_cg' => 'Cổng kiểm soát không hợp lệ.']);
        }
        if (! config("order_flow.gate_status.$status")) {
            throw ValidationException::withMessages(['trang_thai' => 'Trạng thái cổng không hợp lệ.']);
        }
        $order = $this->orderOrFail($id);
        if ($status === 'MIEN_TRU') {
            if (! in_array($user->vai_tro_chinh ?? '', ['ADMIN', 'QUAN_LY'], true)) {
                throw ValidationException::withMessages(['trang_thai' => 'Chỉ quản lý mới được miễn trừ cổng kiểm soát.']);
            }
            if (! $note) {
                throw ValidationException::withMessages(['ghi_chu' => 'Cần ghi lý do miễn trừ cổng.']);
            }
        }
        if ($status === 'DA_DAT') {
            $this->assertGate($code, $order, $data, $note);
        }

        $existing = DB::table('don_hang_cong')->where('don_hang_id', $id)->where('ma_cg', $code)->first();
        $payload = [
            'ten' => $gate['ten'],
            'giai_doan' => $gate['giai_doan'],
            'bat_buoc' => in_array($code, $this->requiredGates($order['muc_do_phuc_tap'] ?? 'TIEU_CHUAN'), true) ? 1 : 0,
            'trang_thai' => $status,
            'dieu_kien' => $gate['dieu_kien'],
            'nguoi_xac_nhan_id' => $status === 'CHUA_DAT' ? null : $user->id,
            'xac_nhan_luc' => $status === 'CHUA_DAT' ? null : now(),
            'du_lieu' => $data ? json_encode($data, JSON_UNESCAPED_UNICODE) : null,
            'ghi_chu' => $note,
            'deleted' => 0,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ];
        if ($existing) {
            $gateId = $existing->id;
            DB::table('don_hang_cong')->where('id', $existing->id)->update($payload);
        } else {
            $gateId = DB::table('don_hang_cong')->insertGetId($payload + [
                'don_hang_id' => $id,
                'ma_cg' => $code,
                'created_date' => now(),
                'created_user' => $user->id,
            ]);
        }
        Lamoc::log($user, 'XAC_NHAN_CONG_DON', 'don_hang_cong', $gateId, [
            'don_hang_id' => $id, 'ma_cg' => $code, 'trang_thai' => $status,
        ]);

        $fresh = $this->orderOrFail($id);
        $this->advanceIfReady($fresh, $user);

        return ['message' => 'Đã cập nhật cổng '.$code.'.', 'detail' => $this->detail($id)];
    }

    protected function assertGatesThrough(array $order, int $stage): void
    {
        $missing = [];
        foreach ($this->gateRows($order) as $gate) {
            if (! $gate['bat_buoc'] || (int) $gate['sau_giai_doan'] > $stage) {
                continue;
            }
            if (! in_array($gate['trang_thai'], ['DA_DAT', 'MIEN_TRU'], true)) {
                $missing[] = $gate['ma_cg'];
            }
        }
        if ($missing) {
            throw ValidationException::withMessages([
                'giai_doan' => 'Còn cổng bắt buộc chưa đạt: '.implode(', ', $missing).'.',
            ]);
        }
    }

    protected function advanceIfReady(array $order, object $user): void
    {
        $original = (int) $order['giai_doan'];
        $stage = $original;
        while ($stage < 9) {
            $next = $stage + 1;
            $blocked = false;
            foreach ($this->gateRows($order) as $gate) {
                if (! $gate['bat_buoc'] || (int) $gate['sau_giai_doan'] > $next) {
                    continue;
                }
                if (! in_array($gate['trang_thai'], ['DA_DAT', 'MIEN_TRU'], true)) {
                    $blocked = true;
                    break;
                }
            }
            if ($blocked) {
                break;
            }
            $stage = $next;
        }
        if ($stage !== $original) {
            $this->applyStage($order, $stage, $user, false);
        }
    }

    protected function applyStage(array $order, int $stage, object $user, bool $log = true): void
    {
        $payload = [
            'giai_doan' => $stage,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ];
        if ($order['trang_thai'] !== 'HUY') {
            $payload['trang_thai'] = $this->stageStatus($stage);
        }
        if ($stage >= 8) {
            $payload['trang_thai_giao'] = $this->computeDeliveryStatus((int) $order['id']);
        }
        if ($stage === 9) {
            $payload['ngay_dong_don'] = $order['ngay_dong_don'] ?? now()->toDateString();
        }
        DB::table('don_hang')->where('id', $order['id'])->update($payload);
    }

    protected function stageStatus(int $stage): string
    {
        return match (true) {
            $stage <= 2 => 'NHAP',
            $stage <= 3 => 'CHOT',
            $stage <= 6 => 'DANG_SAN_XUAT',
            $stage <= 8 => 'CHO_GIAO',
            default => 'DA_GIAO',
        };
    }

    /**
     * Kiểm tra điều kiện thực tế của từng cổng trước khi cho xác nhận đạt.
     */
    protected function assertGate(string $code, array $order, array $data, ?string $note): void
    {
        $lines = DB::table('don_hang_san_pham')->where('don_hang_id', $order['id'])->where('deleted', 0)->get();

        switch ($code) {
            case 'CG01':
                if (empty($order['khach_hang_id'])) {
                    throw ValidationException::withMessages(['cg01' => 'Đơn hàng chưa gắn khách hàng.']);
                }
                if ($lines->isEmpty()) {
                    throw ValidationException::withMessages(['cg01' => 'Đơn hàng chưa có dòng sản phẩm.']);
                }
                foreach ($lines as $line) {
                    if ((float) $line->so_luong <= 0) {
                        throw ValidationException::withMessages(['cg01' => 'Có dòng sản phẩm chưa có số lượng.']);
                    }
                }
                if (empty($order['ngay_hen_giao'])) {
                    throw ValidationException::withMessages(['cg01' => 'Chưa có hạn giao đã cam kết.']);
                }
                if (! $this->hasApprovedPrice($order)) {
                    throw ValidationException::withMessages(['cg01' => 'Chưa có báo giá hoặc giá bán đã duyệt làm căn cứ tính giá.']);
                }
                break;

            case 'CG02':
                $ability = $data['kha_nang_dap_ung'] ?? null;
                if (! in_array($ability, ['CO', 'MOT_PHAN'], true)) {
                    throw ValidationException::withMessages(['cg02' => 'Supply chưa xác nhận khả năng đáp ứng (Có hoặc Một phần).']);
                }
                if ($ability === 'MOT_PHAN' && empty($data['ghi_chu']) && empty($note)) {
                    throw ValidationException::withMessages(['cg02' => 'Đáp ứng một phần cần ghi rõ phần thiếu và phương án bù.']);
                }
                break;

            case 'CG03':
                if (! $this->hasApprovedPrice($order)) {
                    throw ValidationException::withMessages(['cg03' => 'Báo giá chưa được duyệt.']);
                }
                $required = $this->requiredDeposit($order);
                $confirmed = $this->confirmedDeposit((int) $order['id']);
                if ($required > 0 && $confirmed + 0.009 < $required) {
                    throw ValidationException::withMessages([
                        'cg03' => 'Khoản cọc bắt buộc '.Lamoc::money($required).' chưa được Kế toán xác nhận (đã nhận '.Lamoc::money($confirmed).').',
                    ]);
                }
                break;

            case 'CG04':
                $accepted = DB::table('ban_giao_sales_supply')->where('don_hang_id', $order['id'])
                    ->where('nhom_th', 'TH2')->where('deleted', 0)
                    ->whereIn('trang_thai', ['DA_TIEP_NHAN', 'DA_DONG'])->exists();
                if (! $accepted) {
                    throw ValidationException::withMessages(['cg04' => 'Bàn giao TH2 chưa được Supply tiếp nhận.']);
                }
                break;

            case 'CG05':
                if ($lines->isEmpty()) {
                    throw ValidationException::withMessages(['cg05' => 'Đơn hàng chưa có dòng để lập kế hoạch.']);
                }
                $methods = array_keys(config('order_flow.supply_methods', []));
                foreach ($lines as $line) {
                    $name = $line->san_pham_id ? ('dòng #'.$line->id) : ('dòng #'.$line->id);
                    if (! in_array((string) $line->phuong_an_cung_ung, $methods, true)) {
                        throw ValidationException::withMessages(['cg05' => 'Dòng '.$name.' chưa chọn phương án Make/Buy/Hybrid.']);
                    }
                    if (empty($line->ngay_cam_ket)) {
                        throw ValidationException::withMessages(['cg05' => 'Dòng '.$name.' chưa có ngày cam kết hoàn thành.']);
                    }
                    $decision = DB::table('quyet_dinh_cung_ung')->where('don_hang_san_pham_id', $line->id)
                        ->where('deleted', 0)->where('trang_thai', 'DA_DUYET')->exists();
                    if (! $decision) {
                        throw ValidationException::withMessages(['cg05' => 'Dòng '.$name.' chưa có quyết định cung ứng được duyệt.']);
                    }
                }
                break;

            case 'CG06':
                $open = DB::table('ban_giao_sales_supply')->where('don_hang_id', $order['id'])
                    ->where('nhom_th', 'TH4')->where('deleted', 0)
                    ->whereIn('trang_thai', ['CHO_TIEP_NHAN', 'YEU_CAU_BO_SUNG'])->count();
                if ($open > 0) {
                    throw ValidationException::withMessages(['cg06' => 'Còn '.$open.' bàn giao phát sinh TH4 chưa xử lý xong.']);
                }
                $hasTh4 = DB::table('ban_giao_sales_supply')->where('don_hang_id', $order['id'])
                    ->where('nhom_th', 'TH4')->where('deleted', 0)->exists();
                if (! $hasTh4 && empty($data['xac_nhan'])) {
                    throw ValidationException::withMessages(['cg06' => 'Cần xác nhận đơn không có phát sinh ảnh hưởng cam kết.']);
                }
                break;

            case 'CG07':
                foreach ($lines as $line) {
                    $held = (float) DB::table('giu_hang')->where('don_hang_san_pham_id', $line->id)
                        ->where('deleted', 0)->where('trang_thai', 'DANG_GIU')->sum(DB::raw('so_luong_giu - so_luong_da_xuat'));
                    $ready = (float) $line->so_luong_da_giao + $held + 0.0001 >= (float) $line->so_luong
                        || in_array($line->trang_thai_cung_ung, ['DU_HANG', 'DA_GIAO'], true);
                    if (! $ready) {
                        throw ValidationException::withMessages(['cg07' => 'Dòng #'.$line->id.' chưa đủ hàng hoặc chưa giữ hàng để giao.']);
                    }
                }
                $failed = DB::table('kiem_tra as k')
                    ->join('lenh as l', 'l.id', '=', 'k.lenh_id')
                    ->where('l.don_hang_id', $order['id'])->where('l.deleted', 0)
                    ->where('k.deleted', 0)->where('k.ket_qua', 'KHONG_DAT')->count();
                if ($failed > 0) {
                    throw ValidationException::withMessages(['cg07' => 'Còn '.$failed.' phiếu kiểm tra không đạt, chưa thể giao hàng.']);
                }
                break;

            case 'CG08':
                foreach ($lines as $line) {
                    if ((float) $line->so_luong_da_giao + 0.0001 < (float) $line->so_luong) {
                        throw ValidationException::withMessages(['cg08' => 'Dòng #'.$line->id.' chưa giao đủ số lượng.']);
                    }
                }
                $deliveries = DB::table('giao_hang_don_hang')->where('don_hang_id', $order['id'])->where('deleted', 0)->get();
                if ($deliveries->isEmpty()) {
                    throw ValidationException::withMessages(['cg08' => 'Chưa có phiếu giao hàng.']);
                }
                foreach ($deliveries as $delivery) {
                    if ($delivery->ket_qua_nghiem_thu !== 'DAT') {
                        throw ValidationException::withMessages(['cg08' => 'Còn đợt giao chưa được nghiệm thu đạt.']);
                    }
                }
                $total = (float) $order['tong_tien'];
                if ($total > 0.009) {
                    $paidRow = DB::table('thanh_toan_don_hang')->where('don_hang_id', $order['id'])
                        ->where('deleted', 0)->where('trang_thai', 'DA_XAC_NHAN')
                        ->selectRaw("coalesce(sum(case when loai = 'HOAN' then -so_tien else so_tien end), 0) as paid")
                        ->first();
                    $paid = (float) ($paidRow->paid ?? 0);
                    $approvedDebt = $order['trang_thai_thanh_toan'] === 'CONG_NO' && ! empty($order['cong_no_den_ngay']);
                    if ($paid + 0.009 < $total && ! $approvedDebt) {
                        throw ValidationException::withMessages([
                            'cg08' => 'Chưa thu đủ tiền và chưa có công nợ được duyệt (đã thu '.Lamoc::money($paid).' / '.Lamoc::money($total).').',
                        ]);
                    }
                }
                break;
        }
    }

    protected function hasApprovedPrice(array $order): bool
    {
        $quote = DB::table('bao_gia')->where('deleted', 0)->where('trang_thai', 'DA_DUYET')
            ->where(function ($q) use ($order) {
                $q->where('don_hang_id', $order['id']);
                if (! empty($order['yeu_cau_id'])) {
                    $q->orWhere('yeu_cau_id', $order['yeu_cau_id']);
                }
            })->exists();
        if ($quote) {
            return true;
        }
        $price = DB::table('lich_su_gia')->where('deleted', 0)->where('trang_thai', 'DA_DUYET')
            ->where('doi_tuong', 'DON_HANG')->where('doi_tuong_id', $order['id'])->exists();
        if ($price) {
            return true;
        }

        return ! empty($order['yeu_cau_id']) && DB::table('lich_su_gia')->where('deleted', 0)
            ->where('trang_thai', 'DA_DUYET')->where('doi_tuong', 'YEU_CAU')->where('doi_tuong_id', $order['yeu_cau_id'])->exists();
    }

    /*
    |--------------------------------------------------------------------------
    | Quyết định cung ứng & giữ hàng thành phẩm
    |--------------------------------------------------------------------------
    */

    public function supplyDecision(int $orderId, int $lineId, array $data, object $user): array
    {
        $order = $this->orderOrFail($orderId);
        $line = $this->lineOrFail($orderId, $lineId);
        $method = $data['phuong_an'] ?? null;
        if (! config("order_flow.supply_methods.$method")) {
            throw ValidationException::withMessages(['phuong_an' => 'Phương án cung ứng không hợp lệ.']);
        }
        $supplierId = ! empty($data['nha_cung_cap_id']) ? (int) $data['nha_cung_cap_id'] : null;
        if ($supplierId && ! DB::table('nha_cung_cap')->where('id', $supplierId)->where('deleted', 0)->exists()) {
            throw ValidationException::withMessages(['nha_cung_cap_id' => 'Nhà cung cấp không tồn tại.']);
        }
        $scores = [];
        $make = [];
        $buy = [];
        foreach (array_keys(config('order_flow.criteria', [])) as $criterion) {
            $makeScore = (float) ($data['diem'][$criterion.'_make'] ?? 0);
            $buyScore = (float) ($data['diem'][$criterion.'_buy'] ?? 0);
            if ($makeScore < 0 || $makeScore > 10 || $buyScore < 0 || $buyScore > 10) {
                throw ValidationException::withMessages(['diem' => 'Điểm tiêu chí phải nằm trong khoảng 0–10.']);
            }
            $scores['diem_'.$criterion.'_make'] = $makeScore;
            $scores['diem_'.$criterion.'_buy'] = $buyScore;
            $make[] = $makeScore;
            $buy[] = $buyScore;
        }
        $avgMake = $make ? round(array_sum($make) / count($make), 2) : 0;
        $avgBuy = $buy ? round(array_sum($buy) / count($buy), 2) : 0;
        $planCost = (float) ($data['chi_phi_ke_hoach'] ?? 0);
        if ($planCost < 0) {
            throw ValidationException::withMessages(['chi_phi_ke_hoach' => 'Chi phí kế hoạch không được âm.']);
        }
        $commitDate = $data['ngay_cam_ket'] ?? null;
        $reason = $data['ly_do'] ?? null;

        return DB::transaction(function () use ($order, $line, $method, $supplierId, $scores, $avgMake, $avgBuy, $planCost, $commitDate, $reason, $user) {
            $id = DB::table('quyet_dinh_cung_ung')->insertGetId($scores + [
                'don_hang_san_pham_id' => $line['id'],
                'phuong_an' => $method,
                'tong_diem_make' => $avgMake,
                'tong_diem_buy' => $avgBuy,
                'nha_cung_cap_id' => $supplierId,
                'ly_do' => $reason,
                'nguoi_de_xuat_id' => $user->id,
                'nguoi_phe_duyet_id' => $user->id,
                'trang_thai' => 'DA_DUYET',
                'ngay_phe_duyet' => now(),
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            DB::table('don_hang_san_pham')->where('id', $line['id'])->update([
                'phuong_an_cung_ung' => $method,
                'nha_cung_cap_id' => $supplierId,
                'chi_phi_ke_hoach' => round($planCost, 2),
                'ngay_cam_ket' => $commitDate,
                'trang_thai_cung_ung' => (float) $line['so_luong_da_giao'] + 0.0001 >= (float) $line['so_luong'] ? 'DA_GIAO' : 'DANG_CUNG_UNG',
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'QUYET_DINH_CUNG_UNG', 'quyet_dinh_cung_ung', $id, [
                'don_hang_id' => $order['id'], 'dong_id' => $line['id'], 'phuong_an' => $method,
            ]);

            return [
                'message' => 'Đã ghi nhận phương án '.config("order_flow.supply_methods.$method").'.',
                'decision' => $this->decodeRow(DB::table('quyet_dinh_cung_ung')->where('id', $id)->first()),
            ];
        });
    }

    public function reserve(int $orderId, int $lineId, array $data, object $user): array
    {
        $order = $this->orderOrFail($orderId);
        $line = $this->lineOrFail($orderId, $lineId);
        $quantity = (float) ($data['so_luong'] ?? 0);
        $tonId = ! empty($data['ton_thanh_pham_id']) ? (int) $data['ton_thanh_pham_id'] : null;
        if ($quantity <= 0) {
            throw ValidationException::withMessages(['so_luong' => 'Số lượng giữ hàng phải lớn hơn 0.']);
        }

        return DB::transaction(function () use ($order, $line, $quantity, $tonId, $user) {
            $activeHeld = (float) DB::table('giu_hang')->where('don_hang_san_pham_id', $line['id'])
                ->where('deleted', 0)->where('trang_thai', 'DANG_GIU')->sum(DB::raw('so_luong_giu - so_luong_da_xuat'));
            $remaining = (float) $line['so_luong'] - (float) $line['so_luong_da_giao'] - $activeHeld;
            if ($quantity > $remaining + 0.0001) {
                throw ValidationException::withMessages(['so_luong' => 'Số lượng vượt phần còn lại cần giữ ('.number_format(max(0, $remaining), 3, ',', '.').').']);
            }
            $query = DB::table('ton_thanh_pham')->where('deleted', 0)
                ->where('san_pham_id', $line['san_pham_id'])
                ->whereRaw('so_luong_ton - so_luong_giu > 0');
            if ($tonId) {
                $query->where('id', $tonId);
            }
            $tons = $query->orderBy('id')->lockForUpdate()->get();
            $need = $quantity;
            $holds = [];
            foreach ($tons as $ton) {
                if ($need <= 0.0001) {
                    break;
                }
                $available = (float) $ton->so_luong_ton - (float) $ton->so_luong_giu;
                $take = min($available, $need);
                if ($take <= 0.0001) {
                    continue;
                }
                $holdId = DB::table('giu_hang')->insertGetId([
                    'ma' => $this->nextCode('giu_hang', 'ma', 'GH'),
                    'don_hang_id' => $order['id'],
                    'don_hang_san_pham_id' => $line['id'],
                    'ton_thanh_pham_id' => $ton->id,
                    'san_pham_id' => $line['san_pham_id'],
                    'phien_ban_id' => $line['phien_ban_id'],
                    'so_luong_giu' => round($take, 3),
                    'so_luong_da_xuat' => 0,
                    'ngay_giu' => now()->toDateString(),
                    'ngay_het_han' => $order['ngay_hen_giao'] ?? null,
                    'trang_thai' => 'DANG_GIU',
                    'nguoi_giu_id' => $user->id,
                    'ghi_chu' => $data['ghi_chu'] ?? null,
                    'deleted' => 0,
                    'created_date' => now(),
                    'created_user' => $user->id,
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);
                DB::table('ton_thanh_pham')->where('id', $ton->id)->update([
                    'so_luong_giu' => round((float) $ton->so_luong_giu + $take, 3),
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);
                $holds[] = $holdId;
                $need -= $take;
            }
            if ($need > 0.0001) {
                throw ValidationException::withMessages(['so_luong' => 'Tồn thành phẩm khả dụng không đủ để giữ '.number_format($quantity, 3, ',', '.').'.']);
            }
            $this->refreshLineSupplyStatus($line['id'], $user);
            Lamoc::log($user, 'GIU_HANG_THANH_PHAM', 'don_hang', $order['id'], [
                'dong_id' => $line['id'], 'so_luong' => $quantity, 'giu_hang' => $holds,
            ]);

            return [
                'message' => 'Đã giữ '.number_format($quantity, 3, ',', '.').' sản phẩm cho dòng đơn.',
                'holds' => DB::table('giu_hang')->whereIn('id', $holds)->get()->map(fn ($r) => (array) $r)->all(),
            ];
        });
    }

    public function releaseHold(int $holdId, object $user): array
    {
        return DB::transaction(function () use ($holdId, $user) {
            $hold = DB::table('giu_hang')->where('id', $holdId)->where('deleted', 0)->lockForUpdate()->first();
            if (! $hold) {
                throw ValidationException::withMessages(['id' => 'Bản ghi giữ hàng không tồn tại.']);
            }
            if ($hold->trang_thai !== 'DANG_GIU') {
                throw ValidationException::withMessages(['trang_thai' => 'Bản ghi giữ hàng không còn hiệu lực.']);
            }
            $left = max(0, (float) $hold->so_luong_giu - (float) $hold->so_luong_da_xuat);
            $ton = DB::table('ton_thanh_pham')->where('id', $hold->ton_thanh_pham_id)->lockForUpdate()->first();
            if ($ton && $left > 0) {
                DB::table('ton_thanh_pham')->where('id', $ton->id)->update([
                    'so_luong_giu' => round(max(0, (float) $ton->so_luong_giu - $left), 3),
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);
            }
            DB::table('giu_hang')->where('id', $holdId)->update([
                'trang_thai' => 'DA_NHA',
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            $this->refreshLineSupplyStatus((int) $hold->don_hang_san_pham_id, $user);
            Lamoc::log($user, 'NHA_GIU_HANG', 'giu_hang', $holdId, ['so_luong' => $left]);

            return ['message' => 'Đã nhả giữ hàng.'];
        });
    }

    protected function refreshLineSupplyStatus(int $lineId, object $user): void
    {
        $line = DB::table('don_hang_san_pham')->where('id', $lineId)->first();
        if (! $line) {
            return;
        }
        $delivered = (float) $line->so_luong_da_giao;
        $held = (float) DB::table('giu_hang')->where('don_hang_san_pham_id', $lineId)
            ->where('deleted', 0)->where('trang_thai', 'DANG_GIU')->sum(DB::raw('so_luong_giu - so_luong_da_xuat'));
        $status = 'CHO_CUNG_UNG';
        if ($delivered + 0.0001 >= (float) $line->so_luong) {
            $status = 'DA_GIAO';
        } elseif ($delivered + $held + 0.0001 >= (float) $line->so_luong) {
            $status = 'DU_HANG';
        } elseif ($line->phuong_an_cung_ung) {
            $status = 'DANG_CUNG_UNG';
        }
        DB::table('don_hang_san_pham')->where('id', $lineId)->update([
            'trang_thai_cung_ung' => $status,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Bàn giao Sales – Supply (TH1–TH5)
    |--------------------------------------------------------------------------
    */

    public function createHandover(int $orderId, array $data, object $user): array
    {
        $order = $this->orderOrFail($orderId);
        $group = $data['nhom_th'] ?? null;
        $config = config("order_flow.integrations.$group");
        if (! $config) {
            throw ValidationException::withMessages(['nhom_th' => 'Nhóm bàn giao không hợp lệ.']);
        }
        $receiverId = ! empty($data['nguoi_tiep_nhan_id']) ? (int) $data['nguoi_tiep_nhan_id'] : null;
        $contents = is_array($data['noi_dung'] ?? null) ? $data['noi_dung'] : [];
        if ($group === 'TH2') {
            $lines = DB::table('don_hang_san_pham as sp')
                ->leftJoin('san_pham as s', 's.id', '=', 'sp.san_pham_id')
                ->leftJoin('phien_ban as p', 'p.id', '=', 'sp.phien_ban_id')
                ->where('sp.don_hang_id', $orderId)->where('sp.deleted', 0)
                ->select('sp.*', 's.ma as san_pham_ma', 's.ten as san_pham_ten', 'p.ma as phien_ban_ma')
                ->get();
            $contents = array_merge([
                'ma_don' => $order['ma'],
                'san_pham' => $lines->map(fn ($l) => trim(($l->san_pham_ma ?: '').' '.($l->san_pham_ten ?: '')))->filter()->implode('; '),
                'so_luong' => (string) round((float) $lines->sum('so_luong'), 3),
                'quy_cach' => $lines->map(fn ($l) => $l->phien_ban_ma ?: ($l->ghi_chu ?: 'Theo xác nhận'))->filter()->implode('; '),
                'han_giao' => (string) ($order['ngay_hen_giao'] ?? ''),
                'yeu_cau_dac_biet' => (string) ($data['yeu_cau_dac_biet'] ?? ($contents['yeu_cau_dac_biet'] ?? 'Không')),
            ], $contents);
            $missing = [];
            foreach ($config['checklist_bat_buoc'] ?? [] as $key => $label) {
                if (in_array($key, ['hinh_anh'], true) && ! empty($data['khong_co_hinh_anh'])) {
                    $contents[$key] = 'Chưa có ảnh – Sales bổ sung sau';
                    continue;
                }
                if (trim((string) ($contents[$key] ?? '')) === '') {
                    $missing[] = $label;
                }
            }
            if ($missing) {
                throw ValidationException::withMessages(['noi_dung' => 'Thiếu thông tin bắt buộc: '.implode(', ', $missing).'.']);
            }
        }

        $id = DB::table('ban_giao_sales_supply')->insertGetId([
            'ma' => $this->nextCode('ban_giao_sales_supply', 'ma', 'BG'),
            'don_hang_id' => $orderId,
            'nhom_th' => $group,
            'tieu_de' => $data['tieu_de'] ?? $config['ten'],
            'nguoi_ban_giao_id' => $user->id,
            'nguoi_tiep_nhan_id' => $receiverId,
            'thoi_diem_ban_giao' => now(),
            'thoi_han_phan_hoi' => ! empty($data['thoi_han_phan_hoi'])
                ? Carbon::parse($data['thoi_han_phan_hoi'])
                : now()->addHours(4),
            'trang_thai' => 'CHO_TIEP_NHAN',
            'noi_dung' => json_encode($contents, JSON_UNESCAPED_UNICODE),
            'ghi_chu' => $data['ghi_chu'] ?? null,
            'deleted' => 0,
            'created_date' => now(),
            'created_user' => $user->id,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'TAO_BAN_GIAO_SALES_SUPPLY', 'ban_giao_sales_supply', $id, [
            'don_hang_id' => $orderId, 'nhom_th' => $group,
        ]);

        return [
            'message' => 'Đã tạo bàn giao '.$group.'.',
            'handover' => $this->decodeRow(DB::table('ban_giao_sales_supply')->where('id', $id)->first()),
        ];
    }

    public function respondHandover(int $handoverId, string $action, array $data, object $user): array
    {
        $map = [
            'tiep_nhan' => 'DA_TIEP_NHAN',
            'bo_sung' => 'YEU_CAU_BO_SUNG',
            'tu_choi' => 'TU_CHOI',
            'dong' => 'DA_DONG',
        ];
        $status = $map[$action] ?? null;
        if (! $status) {
            throw ValidationException::withMessages(['action' => 'Hành động xử lý bàn giao không hợp lệ.']);
        }
        $handover = DB::table('ban_giao_sales_supply')->where('id', $handoverId)->where('deleted', 0)->first();
        if (! $handover) {
            throw ValidationException::withMessages(['id' => 'Bàn giao không tồn tại.']);
        }
        if (! in_array($handover->trang_thai, ['CHO_TIEP_NHAN', 'YEU_CAU_BO_SUNG'], true) && $action !== 'dong') {
            throw ValidationException::withMessages(['trang_thai' => 'Bàn giao đã được xử lý.']);
        }
        DB::table('ban_giao_sales_supply')->where('id', $handoverId)->update([
            'trang_thai' => $status,
            'nguoi_tiep_nhan_id' => $user->id,
            'thoi_diem_tiep_nhan' => in_array($status, ['DA_TIEP_NHAN', 'DA_DONG'], true) ? now() : $handover->thoi_diem_tiep_nhan,
            'phan_hoi' => $data['phan_hoi'] ?? null,
            'ghi_chu' => $data['ghi_chu'] ?? $handover->ghi_chu,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'PHAN_HOI_BAN_GIAO_SALES_SUPPLY', 'ban_giao_sales_supply', $handoverId, [
            'trang_thai' => $status,
        ]);

        return [
            'message' => 'Đã cập nhật bàn giao: '.config("order_flow.handover_status.$status"),
            'handover' => $this->decodeRow(DB::table('ban_giao_sales_supply')->where('id', $handoverId)->first()),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Thanh toán
    |--------------------------------------------------------------------------
    */

    public function recordPayment(int $orderId, array $data, object $user): array
    {
        $order = $this->orderOrFail($orderId);
        $type = $data['loai'] ?? 'THANH_TOAN';
        if (! config("order_flow.payment_types.$type")) {
            throw ValidationException::withMessages(['loai' => 'Loại thanh toán không hợp lệ.']);
        }
        $amount = (float) ($data['so_tien'] ?? 0);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['so_tien' => 'Số tiền phải lớn hơn 0.']);
        }
        $method = $data['phuong_thuc'] ?? 'CHUYEN_KHOAN';
        if (! config("order_flow.payment_methods.$method")) {
            throw ValidationException::withMessages(['phuong_thuc' => 'Phương thức thanh toán không hợp lệ.']);
        }
        $autoConfirm = ! empty($data['xac_nhan_ngay']) && in_array($user->vai_tro_chinh ?? '', ['ADMIN', 'KE_TOAN', 'QUAN_LY'], true);
        $id = DB::table('thanh_toan_don_hang')->insertGetId([
            'ma' => $this->nextCode('thanh_toan_don_hang', 'ma', 'TT'),
            'don_hang_id' => $orderId,
            'loai' => $type,
            'so_tien' => round($amount, 2),
            'phuong_thuc' => $method,
            'thoi_diem' => ! empty($data['thoi_diem']) ? Carbon::parse($data['thoi_diem']) : now(),
            'minh_chung' => $data['minh_chung'] ?? null,
            'nguoi_ghi_nhan_id' => $user->id,
            'trang_thai' => $autoConfirm ? 'DA_XAC_NHAN' : 'CHO_XAC_NHAN',
            'nguoi_xac_nhan_id' => $autoConfirm ? $user->id : null,
            'xac_nhan_luc' => $autoConfirm ? now() : null,
            'ghi_chu' => $data['ghi_chu'] ?? null,
            'deleted' => 0,
            'created_date' => now(),
            'created_user' => $user->id,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
        if ($autoConfirm) {
            $this->recalcPaymentStatus($orderId);
        }
        Lamoc::log($user, 'GHI_NHAN_THANH_TOAN', 'thanh_toan_don_hang', $id, [
            'don_hang_id' => $orderId, 'so_tien' => $amount, 'loai' => $type,
        ]);

        return [
            'message' => $autoConfirm ? 'Đã ghi nhận và xác nhận thanh toán.' : 'Đã ghi nhận, chờ Kế toán xác nhận.',
            'payment' => (array) DB::table('thanh_toan_don_hang')->where('id', $id)->first(),
        ];
    }

    public function confirmPayment(int $paymentId, bool $approve, array $data, object $user): array
    {
        if (! in_array($user->vai_tro_chinh ?? '', ['ADMIN', 'KE_TOAN', 'QUAN_LY'], true)) {
            throw ValidationException::withMessages(['quyen' => 'Chỉ Kế toán hoặc quản lý được xác nhận thanh toán.']);
        }
        $payment = DB::table('thanh_toan_don_hang')->where('id', $paymentId)->where('deleted', 0)->first();
        if (! $payment) {
            throw ValidationException::withMessages(['id' => 'Khoản thanh toán không tồn tại.']);
        }
        if ($payment->trang_thai !== 'CHO_XAC_NHAN') {
            throw ValidationException::withMessages(['trang_thai' => 'Khoản thanh toán đã được xử lý.']);
        }
        DB::table('thanh_toan_don_hang')->where('id', $paymentId)->update([
            'trang_thai' => $approve ? 'DA_XAC_NHAN' : 'TU_CHOI',
            'nguoi_xac_nhan_id' => $user->id,
            'xac_nhan_luc' => now(),
            'ly_do_tu_choi' => $approve ? null : ($data['ly_do'] ?? null),
            'ghi_chu' => $data['ghi_chu'] ?? $payment->ghi_chu,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
        $this->recalcPaymentStatus((int) $payment->don_hang_id);
        Lamoc::log($user, $approve ? 'XAC_NHAN_THANH_TOAN' : 'TU_CHOI_THANH_TOAN', 'thanh_toan_don_hang', $paymentId);

        return [
            'message' => $approve ? 'Đã xác nhận thanh toán.' : 'Đã từ chối khoản thanh toán.',
            'payment' => (array) DB::table('thanh_toan_don_hang')->where('id', $paymentId)->first(),
        ];
    }

    protected function recalcPaymentStatus(int $orderId): void
    {
        $order = DB::table('don_hang')->where('id', $orderId)->first();
        if (! $order) {
            return;
        }
        $paidRow = DB::table('thanh_toan_don_hang')->where('don_hang_id', $orderId)
            ->where('deleted', 0)->where('trang_thai', 'DA_XAC_NHAN')
            ->selectRaw("coalesce(sum(case when loai = 'HOAN' then -so_tien else so_tien end), 0) as paid")
            ->first();
        $paid = (float) ($paidRow->paid ?? 0);
        $total = (float) $order->tong_tien;
        $status = 'CHUA_THANH_TOAN';
        if ($total > 0 && $paid + 0.009 >= $total) {
            $status = 'DA_THANH_TOAN';
        } elseif ($paid > 0) {
            $status = 'THANH_TOAN_MOT_PHAN';
        } elseif ($order->trang_thai_thanh_toan === 'CONG_NO' && $order->cong_no_den_ngay) {
            $status = 'CONG_NO';
        }
        DB::table('don_hang')->where('id', $orderId)->update([
            'trang_thai_thanh_toan' => $status,
            'updated_date' => now(),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Giao hàng & nghiệm thu
    |--------------------------------------------------------------------------
    */

    public function recordDelivery(int $orderId, array $data, object $user): array
    {
        $order = $this->orderOrFail($orderId);
        if ($order['trang_thai'] === 'HUY') {
            throw ValidationException::withMessages(['don_hang' => 'Đơn hàng đã hủy.']);
        }
        $readyGate = DB::table('don_hang_cong')->where('don_hang_id', $orderId)->where('ma_cg', 'CG07')
            ->where('deleted', 0)->value('trang_thai');
        if (! in_array($readyGate, ['DA_DAT', 'MIEN_TRU'], true)) {
            throw ValidationException::withMessages(['cg07' => 'Cần xác nhận CG07 (kiểm tra hàng trước khi giao) trước khi ghi nhận giao hàng.']);
        }
        $items = $data['items'] ?? [];
        if (! is_array($items) || ! $items) {
            throw ValidationException::withMessages(['items' => 'Cần chọn ít nhất một dòng để giao.']);
        }
        $deliveryMethod = $data['hinh_thuc'] ?? 'KHACH_TU_NHAN';
        if (! config("order_flow.delivery_methods.$deliveryMethod")) {
            throw ValidationException::withMessages(['hinh_thuc' => 'Hình thức giao hàng không hợp lệ.']);
        }
        $lines = DB::table('don_hang_san_pham')->where('don_hang_id', $orderId)->where('deleted', 0)
            ->get()->keyBy('id');

        return DB::transaction(function () use ($order, $items, $data, $deliveryMethod, $lines, $user) {
            $prepared = [];
            $totalQty = 0;
            foreach ($items as $item) {
                $lineId = (int) ($item['don_hang_san_pham_id'] ?? 0);
                $qty = (float) ($item['so_luong'] ?? 0);
                $line = $lines->get($lineId);
                if (! $line) {
                    throw ValidationException::withMessages(['items' => 'Dòng đơn hàng #'.$lineId.' không thuộc đơn này.']);
                }
                if ($qty <= 0) {
                    continue;
                }
                $remaining = (float) $line->so_luong - (float) $line->so_luong_da_giao;
                if ($qty > $remaining + 0.0001) {
                    throw ValidationException::withMessages(['items' => 'Dòng #'.$lineId.' chỉ còn '.number_format(max(0, $remaining), 3, ',', '.').' chưa giao.']);
                }
                $prepared[] = ['line' => $line, 'so_luong' => round($qty, 3)];
                $totalQty += $qty;
            }
            if (! $prepared) {
                throw ValidationException::withMessages(['items' => 'Số lượng giao phải lớn hơn 0.']);
            }
            $dot = (int) DB::table('giao_hang_don_hang')->where('don_hang_id', $order['id'])->max('dot') + 1;
            $deliveryId = DB::table('giao_hang_don_hang')->insertGetId([
                'ma' => $this->nextCode('giao_hang_don_hang', 'ma', 'GH'),
                'don_hang_id' => $order['id'],
                'dot' => $dot,
                'ngay_giao' => $data['ngay_giao'] ?? now()->toDateString(),
                'hinh_thuc' => $deliveryMethod,
                'nguoi_giao_id' => $user->id,
                'nguoi_nhan' => $data['nguoi_nhan'] ?? null,
                'so_luong' => round($totalQty, 3),
                'trang_thai' => 'DA_GIAO',
                'ket_qua_nghiem_thu' => 'CHUA_NGHIEM_THU',
                'minh_chung' => $data['minh_chung'] ?? null,
                'ghi_chu' => $data['ghi_chu'] ?? null,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            foreach ($prepared as $row) {
                $line = $row['line'];
                $qty = $row['so_luong'];
                DB::table('giao_hang_dong')->insert([
                    'giao_hang_id' => $deliveryId,
                    'don_hang_san_pham_id' => $line->id,
                    'so_luong' => $qty,
                    'trang_thai' => 'DA_GIAO',
                    'deleted' => 0,
                    'created_date' => now(),
                    'created_user' => $user->id,
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);
                DB::table('don_hang_san_pham')->where('id', $line->id)->update([
                    'so_luong_da_giao' => round((float) $line->so_luong_da_giao + $qty, 3),
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);
                $this->consumeHolds((int) $line->id, $qty, $user);
                $this->refreshLineSupplyStatus((int) $line->id, $user);
            }

            $deliveryStatus = $this->computeDeliveryStatus((int) $order['id']);
            DB::table('don_hang')->where('id', $order['id'])->update([
                'trang_thai_giao' => $deliveryStatus,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'GIAO_HANG_DON', 'giao_hang_don_hang', $deliveryId, [
                'don_hang_id' => $order['id'], 'so_luong' => $totalQty, 'dot' => $dot,
            ]);

            return [
                'message' => 'Đã ghi nhận giao hàng đợt '.$dot.'.',
                'delivery' => (array) DB::table('giao_hang_don_hang')->where('id', $deliveryId)->first(),
            ];
        });
    }

    protected function consumeHolds(int $lineId, float $quantity, object $user): void
    {
        $need = $quantity;
        $holds = DB::table('giu_hang')->where('don_hang_san_pham_id', $lineId)->where('deleted', 0)
            ->where('trang_thai', 'DANG_GIU')->orderBy('id')->lockForUpdate()->get();
        foreach ($holds as $hold) {
            if ($need <= 0.0001) {
                break;
            }
            $left = (float) $hold->so_luong_giu - (float) $hold->so_luong_da_xuat;
            $take = min($left, $need);
            if ($take <= 0.0001) {
                continue;
            }
            $ton = DB::table('ton_thanh_pham')->where('id', $hold->ton_thanh_pham_id)->lockForUpdate()->first();
            if ($ton) {
                DB::table('ton_thanh_pham')->where('id', $ton->id)->update([
                    'so_luong_ton' => round(max(0, (float) $ton->so_luong_ton - $take), 3),
                    'so_luong_giu' => round(max(0, (float) $ton->so_luong_giu - $take), 3),
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);
            }
            $newIssued = round((float) $hold->so_luong_da_xuat + $take, 3);
            DB::table('giu_hang')->where('id', $hold->id)->update([
                'so_luong_da_xuat' => $newIssued,
                'trang_thai' => $newIssued + 0.0001 >= (float) $hold->so_luong_giu ? 'DA_XUAT' : 'DANG_GIU',
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            $need -= $take;
        }
    }

    public function recordAcceptance(int $deliveryId, string $result, array $data, object $user): array
    {
        if (! config("order_flow.acceptance_status.$result") || $result === 'CHUA_NGHIEM_THU') {
            throw ValidationException::withMessages(['ket_qua' => 'Kết quả nghiệm thu không hợp lệ.']);
        }
        $delivery = DB::table('giao_hang_don_hang')->where('id', $deliveryId)->where('deleted', 0)->first();
        if (! $delivery) {
            throw ValidationException::withMessages(['id' => 'Phiếu giao hàng không tồn tại.']);
        }
        app(OrderService::class)->guardWorkshop((int) $delivery->don_hang_id);
        DB::table('giao_hang_don_hang')->where('id', $deliveryId)->update([
            'ket_qua_nghiem_thu' => $result,
            'ghi_chu' => $data['ghi_chu'] ?? $delivery->ghi_chu,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
        $orderStatus = $this->computeAcceptanceStatus((int) $delivery->don_hang_id);
        DB::table('don_hang')->where('id', $delivery->don_hang_id)->update([
            'trang_thai_nghiem_thu' => $orderStatus,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'NGHIEM_THU_GIAO_HANG', 'giao_hang_don_hang', $deliveryId, ['ket_qua' => $result]);

        return ['message' => 'Đã ghi nhận nghiệm thu đợt giao.', 'delivery' => (array) DB::table('giao_hang_don_hang')->where('id', $deliveryId)->first()];
    }

    protected function computeDeliveryStatus(int $orderId): string
    {
        $lines = DB::table('don_hang_san_pham')->where('don_hang_id', $orderId)->where('deleted', 0)->get();
        if ($lines->isEmpty()) {
            return 'CHUA_GIAO';
        }
        $ordered = (float) $lines->sum('so_luong');
        $delivered = (float) $lines->sum('so_luong_da_giao');
        if ($delivered <= 0.0001) {
            return 'CHUA_GIAO';
        }

        return $delivered + 0.0001 >= $ordered ? 'DA_GIAO' : 'GIAO_MOT_PHAN';
    }

    protected function computeAcceptanceStatus(int $orderId): string
    {
        $deliveries = DB::table('giao_hang_don_hang')->where('don_hang_id', $orderId)->where('deleted', 0)->get();
        if ($deliveries->isEmpty()) {
            return 'CHUA_NGHIEM_THU';
        }
        if ($deliveries->contains(fn ($d) => $d->ket_qua_nghiem_thu === 'KHONG_DAT')) {
            return 'KHONG_DAT';
        }
        if ($deliveries->every(fn ($d) => $d->ket_qua_nghiem_thu === 'DAT') && $this->computeDeliveryStatus($orderId) === 'DA_GIAO') {
            return 'DAT';
        }

        return 'CHUA_NGHIEM_THU';
    }

    /*
    |--------------------------------------------------------------------------
    | Đổi trả & bảo hành
    |--------------------------------------------------------------------------
    */

    public function afterSales(int $orderId, array $data, object $user): array
    {
        $order = $this->orderOrFail($orderId);
        $causeKey = $data['nhom_nguyen_nhan'] ?? null;
        $cause = config("order_flow.after_sales_causes.$causeKey");
        if (! $cause) {
            throw ValidationException::withMessages(['nhom_nguyen_nhan' => 'Nhóm nguyên nhân sau bán không hợp lệ.']);
        }
        $title = trim((string) ($data['tieu_de'] ?? ''));
        if ($title === '') {
            throw ValidationException::withMessages(['tieu_de' => 'Cần nhập tiêu đề phản ánh.']);
        }
        $type = in_array($data['loai'] ?? '', ['DOI_TRA', 'BAO_HANH'], true) ? $data['loai'] : 'BAO_HANH';
        $received = $data['ngay_tiep_nhan'] ?? now()->toDateString();
        $due = $data['han_xu_ly'] ?? Carbon::parse($received)->addDays(7)->toDateString();
        $productId = ! empty($data['san_pham_id']) ? (int) $data['san_pham_id'] : null;
        if ($productId && ! DB::table('san_pham')->where('id', $productId)->where('deleted', 0)->exists()) {
            throw ValidationException::withMessages(['san_pham_id' => 'Sản phẩm không tồn tại.']);
        }

        return DB::transaction(function () use ($order, $orderId, $causeKey, $cause, $title, $type, $received, $due, $productId, $data, $user) {
            $id = DB::table('ho_so_phat_sinh')->insertGetId([
                'ma' => $this->nextCode('ho_so_phat_sinh', 'ma', 'HS'),
                'loai' => $type,
                'don_hang_id' => $orderId,
                'khach_hang_id' => $order['khach_hang_id'],
                'san_pham_id' => $productId,
                'tieu_de' => $title,
                'mo_ta' => $data['mo_ta'] ?? null,
                'hien_trang' => $data['hien_trang'] ?? null,
                'bang_chung' => $data['bang_chung'] ?? null,
                'ben_yeu_cau' => $data['ben_yeu_cau'] ?? 'KHACH_HANG',
                'ngay_tiep_nhan' => $received,
                'han_xu_ly' => $due,
                'trang_thai' => 'MOI',
                'chi_phi_uoc_tinh' => (float) ($data['chi_phi_uoc_tinh'] ?? 0),
                'chi_phi_thuc_te' => 0,
                'is_thu_phi' => ! empty($data['is_thu_phi']),
                'gia_thu' => (float) ($data['gia_thu'] ?? 0),
                'nguoi_phu_trach_id' => ! empty($data['nguoi_phu_trach_id']) ? (int) $data['nguoi_phu_trach_id'] : $user->id,
                'ghi_chu' => $data['ghi_chu'] ?? null,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            DB::table('danh_gia_nguyen_nhan')->insert([
                'ho_so_id' => $id,
                'nhom_nguyen_nhan' => $causeKey,
                'nguyen_nhan' => $cause['ten'],
                'muc_do' => $data['muc_do'] ?? 'TRUNG_BINH',
                'bang_chung' => $data['bang_chung'] ?? null,
                'ket_luan' => $data['ket_luan'] ?? ('Đầu mối xử lý: '.$cause['dau_moi']),
                'nguoi_danh_gia_id' => $user->id,
                'ngay_danh_gia' => now(),
                'trang_thai' => 'DA_XAC_NHAN',
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'TAO_HO_SO_SAU_BAN', 'ho_so_phat_sinh', $id, [
                'don_hang_id' => $orderId, 'nhom_nguyen_nhan' => $causeKey,
            ]);

            return [
                'message' => 'Đã ghi nhận hồ sơ sau bán, đầu mối xử lý: '.$cause['dau_moi'].'.',
                'after_sale' => (array) DB::table('ho_so_phat_sinh')->where('id', $id)->first(),
            ];
        });
    }

    /*
    |--------------------------------------------------------------------------
    | KPI quản trị đơn hàng
    |--------------------------------------------------------------------------
    */

    public function kpis(array $filters = []): array
    {
        $query = DB::table('don_hang')->where('deleted', 0);
        if (! empty($filters['date_from'])) {
            $query->whereDate('ngay_dat', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('ngay_dat', '<=', $filters['date_to']);
        }
        $orders = $query->get();
        $orderIds = $orders->pluck('id')->all();
        $handovers = $orderIds
            ? DB::table('ban_giao_sales_supply')->where('deleted', 0)->whereIn('don_hang_id', $orderIds)->get()
            : collect();
        $deliveries = $orderIds
            ? DB::table('giao_hang_don_hang')->where('deleted', 0)->whereIn('don_hang_id', $orderIds)->get()
            : collect();
        $afterSales = $orderIds
            ? DB::table('ho_so_phat_sinh')->where('deleted', 0)->whereIn('don_hang_id', $orderIds)->get()
            : collect();
        $inspections = $orderIds
            ? DB::table('kiem_tra as k')->join('lenh as l', 'l.id', '=', 'k.lenh_id')
                ->where('l.deleted', 0)->where('k.deleted', 0)->whereIn('l.don_hang_id', $orderIds)
                ->get(['k.ket_qua'])
            : collect();
        $lines = $orderIds
            ? DB::table('don_hang_san_pham')->where('deleted', 0)->whereIn('don_hang_id', $orderIds)->get()
            : collect();

        $values = [];
        $values['DH01'] = $this->averageHours(
            $handovers->where('nhom_th', 'TH1')->filter(fn ($h) => $h->thoi_diem_ban_giao && $h->thoi_diem_tiep_nhan),
            'thoi_diem_ban_giao',
            'thoi_diem_tiep_nhan'
        );
        $values['DH02'] = $this->averageHoursBetweenOrdersAndHandovers($orders, $handovers, 'TH2');
        $values['DH03'] = $this->averageDaysClosed($orders);
        $values['DH04'] = $this->firstPassRate($handovers, 'TH2');
        $values['DH05'] = $this->revisionRate($handovers, 'TH3');
        $values['DH06'] = $this->onTimeDeliveryRate($orders, $deliveries);
        $values['DH07'] = $inspections->isEmpty() ? null
            : round($inspections->where('ket_qua', 'DAT')->count() / $inspections->count() * 100, 1);
        $values['DH08'] = $this->costOverrunRate($lines);
        $values['DH09'] = $orders->isEmpty() ? null
            : round($afterSales->pluck('don_hang_id')->unique()->count() / $orders->count() * 100, 1);
        $values['DH10'] = $this->averageAfterSalesDays($afterSales);

        $rows = [];
        $counts = ['TOT' => 0, 'TRONG_NGUONG' => 0, 'CAN_CAI_THIEN' => 0, 'CHUA_DU_DU_LIEU' => 0];
        foreach (config('order_flow.kpi', []) as $definition) {
            $value = $values[$definition['ma']] ?? null;
            $state = $this->kpiState($definition, $value);
            $counts[$state] = ($counts[$state] ?? 0) + 1;
            $rows[] = $definition + [
                'gia_tri' => $value === null ? null : round((float) $value, 1),
                'trang_thai' => $state,
            ];
        }

        return [
            'rows' => $rows,
            'tong_quan' => [
                'so_don' => $orders->count(),
                'so_kpi' => count($rows),
                'tot' => $counts['TOT'],
                'trong_nguong' => $counts['TRONG_NGUONG'],
                'can_cai_thien' => $counts['CAN_CAI_THIEN'],
                'chua_du_du_lieu' => $counts['CHUA_DU_DU_LIEU'],
            ],
        ];
    }

    protected function averageHours($rows, string $from, string $to): ?float
    {
        if ($rows->isEmpty()) {
            return null;
        }
        $minutes = [];
        foreach ($rows as $row) {
            if (empty($row->{$from}) || empty($row->{$to})) {
                continue;
            }
            $minutes[] = abs(Carbon::parse($row->{$from})->diffInMinutes(Carbon::parse($row->{$to})));
        }

        return $minutes ? round(array_sum($minutes) / count($minutes) / 60, 1) : null;
    }

    protected function averageHoursBetweenOrdersAndHandovers($orders, $handovers, string $group): ?float
    {
        $hours = [];
        $grouped = $handovers->where('nhom_th', $group)->groupBy('don_hang_id');
        foreach ($orders as $order) {
            $first = $grouped->get($order->id)?->sortBy('id')->first();
            if (! $first) {
                continue;
            }
            $start = $order->ngay_xac_nhan ?? $order->created_date ?? $order->ngay_dat;
            if (! $start || ! $first->thoi_diem_ban_giao) {
                continue;
            }
            $hours[] = abs(Carbon::parse($start)->diffInMinutes(Carbon::parse($first->thoi_diem_ban_giao))) / 60;
        }

        return $hours ? round(array_sum($hours) / count($hours), 1) : null;
    }

    protected function averageDaysClosed($orders): ?float
    {
        $days = [];
        foreach ($orders as $order) {
            if (empty($order->ngay_dong_don)) {
                continue;
            }
            $start = $order->created_date ?? $order->ngay_dat;
            if (! $start) {
                continue;
            }
            $days[] = abs(Carbon::parse($start)->diffInDays(Carbon::parse($order->ngay_dong_don)));
        }

        return $days ? round(array_sum($days) / count($days), 1) : null;
    }

    protected function firstPassRate($handovers, string $group): ?float
    {
        $groups = $handovers->where('nhom_th', $group)->groupBy('don_hang_id');
        if ($groups->isEmpty()) {
            return null;
        }
        $ok = 0;
        foreach ($groups as $items) {
            $first = $items->sortBy('id')->first();
            if (in_array($first->trang_thai, ['DA_TIEP_NHAN', 'DA_DONG'], true)) {
                $ok++;
            }
        }

        return round($ok / $groups->count() * 100, 1);
    }

    protected function revisionRate($handovers, string $group): ?float
    {
        $groups = $handovers->where('nhom_th', $group)->groupBy('don_hang_id');
        if ($groups->isEmpty()) {
            return null;
        }
        $revised = 0;
        foreach ($groups as $items) {
            if ($items->count() > 1 || $items->contains(fn ($h) => $h->trang_thai === 'YEU_CAU_BO_SUNG')) {
                $revised++;
            }
        }

        return round($revised / $groups->count() * 100, 1);
    }

    protected function onTimeDeliveryRate($orders, $deliveries): ?float
    {
        $groups = $deliveries->groupBy('don_hang_id');
        $ordersById = $orders->keyBy('id');
        $total = 0;
        $onTime = 0;
        foreach ($groups as $orderId => $items) {
            $order = $ordersById->get($orderId);
            if (! $order) {
                continue;
            }
            $total++;
            $last = $items->sortByDesc('ngay_giao')->first();
            if ($order->ngay_hen_giao && $last->ngay_giao && Carbon::parse($last->ngay_giao)->lte(Carbon::parse($order->ngay_hen_giao))) {
                $onTime++;
            }
        }

        return $total ? round($onTime / $total * 100, 1) : null;
    }

    protected function costOverrunRate($lines): ?float
    {
        $groups = $lines->groupBy('don_hang_id');
        if ($groups->isEmpty()) {
            return null;
        }
        $planned = 0;
        $over = 0;
        foreach ($groups as $items) {
            $plan = (float) $items->sum('chi_phi_ke_hoach');
            $actual = (float) $items->sum('chi_phi_thuc_te');
            if ($plan <= 0) {
                continue;
            }
            $planned++;
            if ($actual > $plan + 0.009) {
                $over++;
            }
        }

        return $planned ? round($over / $planned * 100, 1) : null;
    }

    protected function averageAfterSalesDays($afterSales): ?float
    {
        $days = [];
        foreach ($afterSales as $case) {
            if (empty($case->ngay_dong) || empty($case->ngay_tiep_nhan)) {
                continue;
            }
            $days[] = abs(Carbon::parse($case->ngay_tiep_nhan)->diffInDays(Carbon::parse($case->ngay_dong)));
        }

        return $days ? round(array_sum($days) / count($days), 1) : null;
    }

    protected function kpiState(array $definition, ?float $value): string
    {
        if ($value === null) {
            return 'CHUA_DU_DU_LIEU';
        }
        $target = (float) ($definition['muc_tieu'] ?? 0);
        if ($target <= 0) {
            return 'TRONG_NGUONG';
        }
        $lowerBetter = ($definition['huong'] ?? 'CAO_TOT') === 'THAP_TOT';
        if ($lowerBetter) {
            if ($value <= $target) {
                return 'TOT';
            }

            return $value <= $target * 1.25 ? 'TRONG_NGUONG' : 'CAN_CAI_THIEN';
        }
        if ($value >= $target) {
            return 'TOT';
        }

        return $value >= $target * 0.9 ? 'TRONG_NGUONG' : 'CAN_CAI_THIEN';
    }

    /*
    |--------------------------------------------------------------------------
    | Tiện ích nội bộ
    |--------------------------------------------------------------------------
    */

    protected function syncGateRows(array $order, string $complexity): void
    {
        $required = $this->requiredGates($complexity);
        foreach (config('order_flow.gates', []) as $code => $gate) {
            $payload = [
                'ten' => $gate['ten'],
                'giai_doan' => $gate['giai_doan'],
                'bat_buoc' => in_array($code, $required, true) ? 1 : 0,
                'dieu_kien' => $gate['dieu_kien'],
                'updated_date' => now(),
            ];
            $existing = DB::table('don_hang_cong')->where('don_hang_id', $order['id'])->where('ma_cg', $code)->first();
            if ($existing) {
                DB::table('don_hang_cong')->where('id', $existing->id)->update($payload);
            } else {
                DB::table('don_hang_cong')->insert($payload + [
                    'don_hang_id' => $order['id'],
                    'ma_cg' => $code,
                    'trang_thai' => 'CHUA_DAT',
                    'deleted' => 0,
                    'created_date' => now(),
                ]);
            }
        }
    }

    protected function orderOrFail(int $id, bool $lock = false): array
    {
        app(OrderService::class)->guardWorkshop($id);
        $query = DB::table('don_hang')->where('id', $id)->where('deleted', 0);
        if ($lock) {
            $query->lockForUpdate();
        }
        $order = $query->first();
        if (! $order) {
            throw ValidationException::withMessages(['id' => 'Đơn hàng không tồn tại.']);
        }

        return (array) $order;
    }

    protected function lineOrFail(int $orderId, int $lineId): array
    {
        $line = DB::table('don_hang_san_pham')->where('id', $lineId)->where('don_hang_id', $orderId)
            ->where('deleted', 0)->first();
        if (! $line) {
            throw ValidationException::withMessages(['line_id' => 'Dòng đơn hàng không tồn tại.']);
        }

        return (array) $line;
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
