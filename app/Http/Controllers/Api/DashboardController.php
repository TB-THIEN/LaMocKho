<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Lamoc;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(): JsonResponse
    {
        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();

        $activeOrders = DB::table('don_hang')
            ->where('deleted', 0)
            ->whereNotIn('trang_thai', ['DA_GIAO', 'HUY'])
            ->count();

        $openWorkOrders = DB::table('lenh')
            ->where('deleted', 0)
            ->whereNotIn('trang_thai', ['DONG', 'HUY'])
            ->count();

        $pendingQc = DB::table('kiem_tra')
            ->where('deleted', 0)
            ->where('ket_qua', 'CHO_KIEM')
            ->count();

        $lowStock = $this->lowStockRows(50);

        $monthOrderValue = (float) DB::table('don_hang')
            ->where('deleted', 0)
            ->whereBetween('ngay_dat', [$monthStart, $monthEnd])
            ->sum('tong_tien');

        $monthLaborHours = (float) DB::table('nhat_ky_cong')
            ->where('deleted', 0)
            ->whereBetween('ngay', [$monthStart, $monthEnd])
            ->sum('gio');

        $monthDeliveryValue = (float) DB::table('ban_giao')
            ->where('deleted', 0)
            ->whereBetween('ngay_ban_giao', [$monthStart, $monthEnd])
            ->sum(DB::raw('so_luong * gia_noi_bo'));

        $recentOrders = DB::table('don_hang as d')
            ->leftJoin('khach_hang as k', 'k.id', '=', 'd.khach_hang_id')
            ->where('d.deleted', 0)
            ->orderByDesc('d.id')
            ->limit(6)
            ->get([
                'd.id', 'd.ma', 'd.ngay_dat', 'd.ngay_hen_giao', 'd.tong_tien', 'd.trang_thai',
                'k.ten as khach_hang', 'k.ma as khach_hang_ma',
            ])->map(fn ($row) => (array) $row)->all();

        $workOrders = DB::table('lenh')
            ->where('deleted', 0)
            ->orderByDesc('id')
            ->limit(5)
            ->get(['id', 'ma', 'muc_dich', 'ngay_cam_ket', 'trang_thai'])
            ->map(function ($row) {
                $row = (array) $row;
                $planned = (float) DB::table('lenh_nhu_cau')->where('lenh_id', $row['id'])->where('deleted', 0)->sum('so_luong_phan_bo');
                $received = (float) DB::table('lenh_nhu_cau')->where('lenh_id', $row['id'])->where('deleted', 0)->sum('so_luong_da_nhan');
                $row['phan_bo'] = $planned;
                $row['da_nhan'] = $received;
                $row['tien_do'] = $planned > 0 ? min(100, round($received / $planned * 100)) : 0;

                return $row;
            })->all();

        $flow = [];
        for ($i = 5; $i >= 0; $i--) {
            $start = now()->subMonths($i)->startOfMonth();
            $end = now()->subMonths($i)->endOfMonth();
            $flow[] = [
                'label' => 'T'.$start->format('m'),
                'value' => (float) DB::table('don_hang')
                    ->where('deleted', 0)
                    ->whereBetween('ngay_dat', [$start->toDateString(), $end->toDateString()])
                    ->sum('tong_tien'),
            ];
        }

        return response()->json([
            'kpis' => [
                'active_orders' => $activeOrders,
                'open_work_orders' => $openWorkOrders,
                'pending_qc' => $pendingQc,
                'low_stock' => count($lowStock),
                'month_order_value' => $monthOrderValue,
                'month_labor_hours' => $monthLaborHours,
                'month_delivery_value' => $monthDeliveryValue,
            ],
            'flow' => $flow,
            'recent_orders' => $recentOrders,
            'work_orders' => $workOrders,
            'low_stock' => array_slice($lowStock, 0, 6),
            'option_sets' => Lamoc::config('option_sets', []),
        ]);
    }

    protected function lowStockRows(int $limit): array
    {
        return DB::table('vat_tu as v')
            ->where('v.deleted', 0)
            ->where('v.trang_thai', 'HOAT_DONG')
            ->where('v.ton_toi_thieu', '>', 0)
            ->whereRaw('(select coalesce(sum(l.so_luong_con), 0) from lo_vat_tu l where l.vat_tu_id = v.id and l.deleted = 0) < v.ton_toi_thieu')
            ->orderBy('v.ten')
            ->limit($limit)
            ->get([
                'v.id', 'v.ma', 'v.ten', 'v.don_vi_tinh', 'v.ton_toi_thieu',
                DB::raw('(select coalesce(sum(l.so_luong_con), 0) from lo_vat_tu l where l.vat_tu_id = v.id and l.deleted = 0) as ton_kha_dung'),
            ])
            ->map(fn ($row) => (array) $row)
            ->all();
    }
}
