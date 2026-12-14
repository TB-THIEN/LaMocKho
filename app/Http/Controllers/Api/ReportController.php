<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Lamoc;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function index(): JsonResponse
    {
        $reports = [];
        foreach (Lamoc::config('reports', []) as $key => $report) {
            $reports[] = ['key' => $key] + $report;
        }

        return response()->json(['reports' => $reports]);
    }

    public function filters(): JsonResponse
    {
        $rows = DB::select(<<<'SQL'
            SELECT DISTINCT nam FROM (
                SELECT YEAR(ngay_ghi_nhan) AS nam FROM chi_phi WHERE deleted = 0 AND ngay_ghi_nhan IS NOT NULL
                UNION SELECT YEAR(ngay_gd) FROM giao_dich_kho WHERE deleted = 0 AND ngay_gd IS NOT NULL
                UNION SELECT YEAR(ngay_bat_dau) FROM lenh WHERE deleted = 0 AND ngay_bat_dau IS NOT NULL
                UNION SELECT YEAR(ngay_ban_giao) FROM ban_giao WHERE deleted = 0 AND ngay_ban_giao IS NOT NULL
                UNION SELECT YEAR(ngay_du_lieu) FROM kpi_snapshot WHERE deleted = 0 AND ngay_du_lieu IS NOT NULL
                UNION SELECT YEAR(ngay_dat) FROM don_hang WHERE deleted = 0 AND ngay_dat IS NOT NULL
                UNION SELECT YEAR(ngay_hen_giao) FROM don_hang WHERE deleted = 0 AND ngay_hen_giao IS NOT NULL
            ) AS x
            WHERE nam IS NOT NULL
            ORDER BY nam DESC
        SQL);

        return response()->json([
            'years' => array_map(fn ($row) => (int) $row->nam, $rows),
        ]);
    }

    public function show(Request $request, string $key): JsonResponse
    {
        $config = Lamoc::config("reports.$key");
        abort_if(! $config, 404, 'Không tìm thấy báo cáo.');

        $from = $request->query('date_from');
        $to = $request->query('date_to');

        [$columns, $rows] = match ($key) {
            'chi-phi-lenh' => $this->costByWorkOrder(),
            'nang-suat-nhom' => $this->productivityByTeam($from, $to),
            'ton-kho' => $this->stockBySpec(),
            'tien-do-lenh' => $this->workOrderProgress(),
            'ban-giao-thang' => $this->deliveryByMonth($from, $to),
            'hieu-qua-kpi' => $this->kpiEffectiveness(),
            'rui-ro-giao-hang' => $this->deliveryRisk(),
            default => [[], []],
        };

        $totals = [];
        foreach ($columns as $column) {
            if (in_array($column['type'], ['money', 'number'], true)) {
                $totals[$column['name']] = array_sum(array_map(fn ($row) => (float) ($row[$column['name']] ?? 0), $rows));
            }
        }

        return response()->json([
            'key' => $key,
            'title' => $config['title'] ?? $key,
            'desc' => $config['desc'] ?? '',
            'columns' => $columns,
            'rows' => $rows,
            'totals' => $totals,
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    protected function costByWorkOrder(): array
    {
        $columns = [
            ['name' => 'ma', 'label' => 'Lệnh sản xuất', 'type' => 'text'],
            ['name' => 'muc_dich', 'label' => 'Mục đích', 'type' => 'text'],
            ['name' => 'chi_phi_truc_tiep', 'label' => 'Chi phí trực tiếp', 'type' => 'money'],
            ['name' => 'chi_phi_phan_bo', 'label' => 'Chi phí phân bổ', 'type' => 'money'],
            ['name' => 'tong_chi_phi', 'label' => 'Tổng chi phí', 'type' => 'money'],
        ];

        $rows = DB::table('lenh as l')
            ->where('l.deleted', 0)
            ->orderByDesc('l.id')
            ->limit(500)
            ->get([
                'l.id', 'l.ma', 'l.muc_dich', 'l.trang_thai',
                DB::raw('(select coalesce(sum(cp.so_tien), 0) from chi_phi cp where cp.doi_tuong = "LENH" and cp.doi_tuong_id = l.id and cp.deleted = 0) as chi_phi_truc_tiep'),
                DB::raw('(select coalesce(sum(pb.so_tien), 0) from phan_bo_chi_phi pb where pb.lenh_id = l.id and pb.deleted = 0) as chi_phi_phan_bo'),
            ])
            ->map(function ($row) {
                $row = (array) $row;
                $row['tong_chi_phi'] = (float) $row['chi_phi_truc_tiep'] + (float) $row['chi_phi_phan_bo'];

                return $row;
            })->all();

        return [$columns, $rows];
    }

    protected function productivityByTeam(?string $from, ?string $to): array
    {
        $columns = [
            ['name' => 'nhom_tho', 'label' => 'Nhóm thợ', 'type' => 'text'],
            ['name' => 'so_cong_doan', 'label' => 'Số công đoạn', 'type' => 'number'],
            ['name' => 'gio_dinh_muc', 'label' => 'Giờ định mức', 'type' => 'number'],
            ['name' => 'gio_thuc_te', 'label' => 'Giờ thực tế', 'type' => 'number'],
            ['name' => 'chenh_lech', 'label' => 'Chênh lệch giờ', 'type' => 'number'],
        ];

        $query = DB::table('lenh_cong as lc')
            ->join('lenh as l', 'l.id', '=', 'lc.lenh_id')
            ->where('lc.deleted', 0)
            ->where('l.deleted', 0)
            ->when($from, fn ($q) => $q->whereDate('l.ngay_bat_dau', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('l.ngay_bat_dau', '<=', $to))
            ->groupBy('lc.nhom_tho')
            ->select([
                'lc.nhom_tho',
                DB::raw('count(*) as so_cong_doan'),
                DB::raw('coalesce(sum(lc.gio_dinh_muc), 0) as gio_dinh_muc'),
                DB::raw('coalesce(sum(lc.gio_thuc_te), 0) as gio_thuc_te'),
            ])
            ->orderBy('lc.nhom_tho');

        $labels = ['CHINH' => 'Chính', 'PHU' => 'Phụ', 'SON' => 'Sơn'];
        $rows = $query->get()->map(function ($row) use ($labels) {
            $row = (array) $row;
            $row['nhom_tho'] = $labels[$row['nhom_tho']] ?? $row['nhom_tho'];
            $row['chenh_lech'] = (float) $row['gio_thuc_te'] - (float) $row['gio_dinh_muc'];

            return $row;
        })->all();

        return [$columns, $rows];
    }

    protected function stockBySpec(): array
    {
        $columns = [
            ['name' => 'ma', 'label' => 'Mã vật tư', 'type' => 'text'],
            ['name' => 'ten', 'label' => 'Vật tư', 'type' => 'text'],
            ['name' => 'don_vi_tinh', 'label' => 'ĐVT', 'type' => 'text'],
            ['name' => 'ton_thuc_te', 'label' => 'Tồn thực tế', 'type' => 'number'],
            ['name' => 'dang_giu', 'label' => 'Đang giữ', 'type' => 'number'],
            ['name' => 'kha_dung', 'label' => 'Khả dụng', 'type' => 'number'],
            ['name' => 'gia_tri_ton', 'label' => 'Giá trị tồn', 'type' => 'money'],
        ];

        $rows = DB::table('vat_tu as v')
            ->leftJoin('lo_vat_tu as l', function ($join) {
                $join->on('l.vat_tu_id', '=', 'v.id')->where('l.deleted', 0);
            })
            ->where('v.deleted', 0)
            ->groupBy('v.id', 'v.ma', 'v.ten', 'v.don_vi_tinh')
            ->orderBy('v.ten')
            ->limit(500)
            ->get([
                'v.id', 'v.ma', 'v.ten', 'v.don_vi_tinh',
                DB::raw('coalesce(sum(l.so_luong_con), 0) as ton_thuc_te'),
                DB::raw('coalesce(sum(l.so_luong_con * l.don_gia), 0) as gia_tri_ton'),
                DB::raw('(select coalesce(sum(g.so_luong_giu - g.so_luong_da_xuat), 0) from giu_vat_tu g where g.lo_vat_tu_id in (select l2.id from lo_vat_tu l2 where l2.vat_tu_id = v.id and l2.deleted = 0) and g.deleted = 0 and g.trang_thai = "DANG_GIU") as dang_giu'),
            ])
            ->map(function ($row) {
                $row = (array) $row;
                $row['kha_dung'] = (float) $row['ton_thuc_te'] - (float) $row['dang_giu'];

                return $row;
            })->all();

        return [$columns, $rows];
    }

    protected function workOrderProgress(): array
    {
        $columns = [
            ['name' => 'ma', 'label' => 'Lệnh sản xuất', 'type' => 'text'],
            ['name' => 'muc_dich', 'label' => 'Mục đích', 'type' => 'text'],
            ['name' => 'phan_bo', 'label' => 'SL phân bổ', 'type' => 'number'],
            ['name' => 'da_nhan', 'label' => 'SL đã nhận', 'type' => 'number'],
            ['name' => 'con_lai', 'label' => 'SL còn lại', 'type' => 'number'],
            ['name' => 'tien_do', 'label' => 'Tiến độ', 'type' => 'percent'],
        ];

        $rows = DB::table('lenh as l')
            ->where('l.deleted', 0)
            ->orderByDesc('l.id')
            ->limit(500)
            ->get([
                'l.id', 'l.ma', 'l.muc_dich', 'l.trang_thai',
                DB::raw('(select coalesce(sum(nc.so_luong_phan_bo), 0) from lenh_nhu_cau nc where nc.lenh_id = l.id and nc.deleted = 0) as phan_bo'),
                DB::raw('(select coalesce(sum(nc.so_luong_da_nhan), 0) from lenh_nhu_cau nc where nc.lenh_id = l.id and nc.deleted = 0) as da_nhan'),
            ])
            ->map(function ($row) {
                $row = (array) $row;
                $row['con_lai'] = max(0, (float) $row['phan_bo'] - (float) $row['da_nhan']);
                $row['tien_do'] = (float) $row['phan_bo'] > 0
                    ? min(100, round((float) $row['da_nhan'] / (float) $row['phan_bo'] * 100, 1))
                    : 0;

                return $row;
            })->all();

        return [$columns, $rows];
    }

    protected function kpiEffectiveness(): array
    {
        $columns = [
            ['name' => 'ky', 'label' => 'Kỳ', 'type' => 'text'],
            ['name' => 'chi_so', 'label' => 'Chỉ số', 'type' => 'text'],
            ['name' => 'doi_tuong', 'label' => 'Đối tượng', 'type' => 'text'],
            ['name' => 'ket_qua', 'label' => 'Giá trị', 'type' => 'decimal'],
            ['name' => 'don_vi', 'label' => 'Đơn vị', 'type' => 'text'],
            ['name' => 'trang_thai', 'label' => 'Nguồn dữ liệu', 'type' => 'text'],
            ['name' => 'ngay_du_lieu', 'label' => 'Ngày dữ liệu', 'type' => 'date'],
        ];

        $scopes = Lamoc::config('option_sets.kpi_scope', []);
        $states = Lamoc::config('option_sets.kpi_data_state', []);

        $latest = DB::table('kpi_snapshot')
            ->where('deleted', 0)
            ->groupBy('kpi_definition_id', 'ky', 'doi_tuong')
            ->selectRaw('MAX(id) as id');

        $rows = DB::table('kpi_snapshot as s')
            ->joinSub($latest, 'x', fn ($join) => $join->on('x.id', '=', 's.id'))
            ->join('kpi_definition as d', function ($join) {
                $join->on('d.id', '=', 's.kpi_definition_id')->where('d.deleted', 0);
            })
            ->orderByDesc('s.ngay_du_lieu')
            ->orderByDesc('s.id')
            ->limit(500)
            ->get([
                's.ky', 's.doi_tuong', 's.doi_tuong_ten', 's.gia_tri as ket_qua',
                's.trang_thai_du_lieu', 's.ngay_du_lieu', 'd.ten as chi_so', 'd.don_vi',
            ])
            ->map(function ($row) use ($scopes, $states) {
                $row = (array) $row;
                $scope = $scopes[$row['doi_tuong']] ?? $row['doi_tuong'];
                $row['doi_tuong'] = $row['doi_tuong_ten'] ? $scope.' · '.$row['doi_tuong_ten'] : $scope;
                $row['trang_thai'] = $states[$row['trang_thai_du_lieu']] ?? $row['trang_thai_du_lieu'];

                return $row;
            })->all();

        return [$columns, $rows];
    }

    protected function deliveryRisk(): array
    {
        $columns = [
            ['name' => 'ma', 'label' => 'Đơn hàng', 'type' => 'text'],
            ['name' => 'khach_hang', 'label' => 'Khách hàng', 'type' => 'text'],
            ['name' => 'ngay_hen_giao', 'label' => 'Hẹn giao', 'type' => 'date'],
            ['name' => 'so_ngay_con', 'label' => 'Còn lại (ngày)', 'type' => 'number'],
            ['name' => 'tong_tien', 'label' => 'Giá trị đơn', 'type' => 'money'],
            ['name' => 'phu_trach', 'label' => 'Phụ trách', 'type' => 'text'],
            ['name' => 'trang_thai', 'label' => 'Trạng thái', 'type' => 'text'],
        ];

        $statuses = Lamoc::config('option_sets.order', []);
        $today = now()->startOfDay();
        $horizon = $today->copy()->addDays(7);

        $rows = DB::table('don_hang as o')
            ->leftJoin('khach_hang as c', function ($join) {
                $join->on('c.id', '=', 'o.khach_hang_id')->where('c.deleted', 0);
            })
            ->leftJoin('tai_khoan as u', function ($join) {
                $join->on('u.id', '=', 'o.nguoi_phu_trach_id')->where('u.deleted', 0);
            })
            ->where('o.deleted', 0)
            ->whereNotIn('o.trang_thai', ['DA_GIAO', 'HUY'])
            ->whereNotNull('o.ngay_hen_giao')
            ->whereDate('o.ngay_hen_giao', '<=', $horizon->toDateString())
            ->orderBy('o.ngay_hen_giao')
            ->limit(500)
            ->get([
                'o.ma', 'o.ngay_hen_giao', 'o.tong_tien', 'o.trang_thai',
                'c.ten as khach_hang', 'u.ho_ten as phu_trach',
            ])
            ->map(function ($row) use ($statuses, $today) {
                $row = (array) $row;
                $row['so_ngay_con'] = $today->diffInDays(
                    \Illuminate\Support\Carbon::parse($row['ngay_hen_giao'])->startOfDay(),
                    false
                );
                $row['trang_thai'] = $statuses[$row['trang_thai']] ?? $row['trang_thai'];

                return $row;
            })->all();

        return [$columns, $rows];
    }

    protected function deliveryByMonth(?string $from, ?string $to): array
    {
        $columns = [
            ['name' => 'thang', 'label' => 'Tháng', 'type' => 'text'],
            ['name' => 'so_lan', 'label' => 'Số lần bàn giao', 'type' => 'number'],
            ['name' => 'so_luong', 'label' => 'Sản lượng', 'type' => 'number'],
            ['name' => 'gia_tri', 'label' => 'Giá trị nội bộ', 'type' => 'money'],
        ];

        $rows = DB::table('ban_giao')
            ->where('deleted', 0)
            ->whereNotNull('ngay_ban_giao')
            ->when($from, fn ($q) => $q->whereDate('ngay_ban_giao', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('ngay_ban_giao', '<=', $to))
            ->groupByRaw("DATE_FORMAT(ngay_ban_giao, '%Y-%m')")
            ->orderByRaw("DATE_FORMAT(ngay_ban_giao, '%Y-%m') desc")
            ->get([
                DB::raw("DATE_FORMAT(ngay_ban_giao, '%Y-%m') as thang"),
                DB::raw('count(*) as so_lan'),
                DB::raw('coalesce(sum(so_luong), 0) as so_luong'),
                DB::raw('coalesce(sum(so_luong * gia_noi_bo), 0) as gia_tri'),
            ])->map(fn ($row) => (array) $row)->all();

        return [$columns, $rows];
    }
}
