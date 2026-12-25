<?php

namespace App\Services;

use App\Models\WorkshopLine;
use App\Services\WorkshopProduction as Production;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WorkshopSettlement
{
    public function __construct(private WarehouseService $warehouse, private Production $production, private WoodEstimate $calculator) {}

    private function actual(WorkshopLine $line): array
    {
        $rows = DB::table('xuong_dot')->where('xuong_dong_id', $line->id)->get();

        return $this->production->progress($line, $rows)['actual'];
    }

    public function reconcile(WorkshopLine $line, Request $request, object $user): void
    {
        Production::check($line->dat == $line->mau['qty'] && empty($line->phan_cong['returned']), 'Cần đạt QC và chưa đối chiếu kho.');
        $d = $request->validate(['note' => 'required|string|max:180', 'offcuts' => 'nullable|array|max:100',
            'offcuts.*.x' => 'required|integer|min:1', 'offcuts.*.y' => 'required|integer|min:1', 'offcuts.*.z' => 'required|integer|min:1', 'offcuts.*.qty' => 'required|integer|between:1,10000']);
        $actual = $this->actual($line);
        $e = $line->du_toan;
        $lot = $e['wood'];
        $left = 0;
        foreach ($d['offcuts'] ?? [] as $part) {
            $fraction = 1;
            foreach (['x' => 'dai_mm', 'y' => 'rong_mm', 'z' => 'day_mm'] as $axis => $dim) {
                Production::check($part[$axis] <= $lot[$dim], 'Phần dư lớn hơn phôi gốc.');
                $fraction *= $part[$axis] / $lot[$dim];
            }
            $left += $fraction * $part['qty'];
            $this->warehouse->receive(['vat_tu_id' => $lot['vat_tu_id'], 'dai_mm' => $part['x'], 'rong_mm' => $part['y'], 'day_mm' => $part['z'], 'so_luong' => $part['qty'], 'don_gia' => round($fraction * $lot['don_gia'], 2), 'ghi_chu' => 'Phôi dư lệnh #'.$line->lenh_id.' · '.$d['note']], $user);
        }
        foreach (Production::MATERIALS as $type => $key) {
            $lot = $e[$type];
            $used = $type === 'wood' ? $actual['go'] : ceil($actual['son'] * 100 - 1e-8) / 100;
            $movement = DB::table('giao_dich_kho')->where('lenh_id', $line->lenh_id)->where('lo_vat_tu_id', $lot['id'])->where('deleted', 0);
            $issued = (float) (clone $movement)->where('loai', 'XUAT')->sum('so_luong');
            $returned = (float) (clone $movement)->where('loai', 'TRA')->sum('so_luong');
            $balance = round($issued - $returned - $used, 5);
            Production::check($balance >= 0, 'Thiếu xuất kho cho '.$lot['ma_lo'].'. Xuất bổ sung theo lệnh trước khi xác nhận.');
            if ($type === 'wood') {
                Production::check(round($left, 5) <= $balance, 'Thể tích gỗ trả vượt lượng dư.');
            } elseif ($balance > 0) {
                $this->warehouse->returnStock(['lo_vat_tu_id' => $lot['id'], 'lenh_id' => $line->lenh_id, 'so_luong' => $balance, 'ghi_chu' => $d['note']], $user, true);
                $returned += $balance;
            }
            DB::table('lenh_nvl')->where('lenh_id', $line->lenh_id)->where('vat_tu_id', $lot['vat_tu_id'])->update(['so_luong_da_cap' => $issued, 'so_luong_hoan' => $returned + ($type === 'wood' ? $left : 0)]);
        }
        $line->phan_cong = $line->phan_cong + ['returned' => $d + ['user' => $user->id, 'at' => now()->toDateTimeString()]];
    }

    public function finish(object $order, $lines, Request $request, string $action, object $user): void
    {
        $audit = ['updated_user' => $user->id, 'updated_date' => now()];
        $orders = DB::table('don_hang')->where('id', $order->id);
        $slip = DB::table('giao_hang_don_hang')->where('don_hang_id', $order->id)->where('deleted', 0)->first();
        if ($action === 'price') {
            Production::check(! $slip && ! $lines->first()->gia, 'Đơn đã chốt giá.');
            $total = 0;
            foreach ($lines as $l) {
                $rules = [];
                foreach (['transport', 'other', 'unit'] as $field) {
                    $rules["prices.$l->id.$field"] = 'required|integer|max:100000000000|min:'.($field === 'unit' ? 1 : 0);
                }
                $data = $request->validate($rules)['prices'][$l->id];
                $price = $this->calculator->price($l->du_toan, $this->actual($l), $l->phan_cong + $data, $l->dat);
                $l->gia = $price + ['transport' => $data['transport'], 'other' => $data['other'], 'final' => $data['unit'], 'user' => $user->id];
                $l->save();
                $amount = $data['unit'] * $l->dat;
                DB::table('don_hang_san_pham')->where('id', $l->dong_id)->update($audit + ['don_gia' => $data['unit'], 'thanh_tien' => $amount, 'trang_thai' => 'DA_XAC_NHAN']);
                $total += $amount;
            }
            $orders->update($audit + ['tong_tien' => $total, 'trang_thai' => 'CHO_GIAO', 'giai_doan' => 8]);

            return;
        }
        Production::check($order->trang_thai === 'CHO_GIAO' && $order->tong_tien > 0, 'Cần chốt giá và đơn còn chờ giao.');
        if ($action === 'slip') {
            Production::check(! $slip, 'Đã có phiếu giao.');
            $d = $request->validate(['method' => ['required', Rule::in(array_keys(config('order_flow.delivery_methods')))], 'recipient' => 'required|string|max:150', 'note' => 'nullable|string|max:255', 'date' => 'required|date_format:Y-m-d', 'worker' => 'nullable|integer|exists:nhan_vien,id,deleted,0']);
            $audit += ['created_user' => $user->id, 'created_date' => now()];
            $id = DB::table('giao_hang_don_hang')->insertGetId($audit + ['ma' => Production::code('PG'), 'don_hang_id' => $order->id, 'ngay_giao' => $d['date'], 'nguoi_giao_id' => $d['worker'] ?? null, 'nguoi_nhan' => $d['recipient'], 'hinh_thuc' => $d['method'], 'so_luong' => $lines->sum('dat'), 'ghi_chu' => $d['note'] ?? null]);
            foreach ($lines as $l) {
                DB::table('giao_hang_dong')->insert($audit + ['giao_hang_id' => $id, 'don_hang_san_pham_id' => $l->dong_id, 'so_luong' => $l->dat, 'trang_thai' => 'CHUA_GIAO']);
            }

            return;
        }
        Production::check($slip && $slip->trang_thai === 'CHUA_GIAO', 'Kiểm tra phiếu chờ giao.');
        $request->validate(['confirm' => 'accepted']);
        $status = $audit + ['trang_thai' => 'DA_GIAO'];
        DB::table('giao_hang_don_hang')->where('id', $slip->id)->update($status + ['ngay_giao' => today()]);
        DB::table('giao_hang_dong')->where('giao_hang_id', $slip->id)->update($status);
        foreach ($lines as $l) {
            DB::table('don_hang_san_pham')->where('id', $l->dong_id)->update($status + ['so_luong_da_giao' => $l->dat]);
            DB::table('lenh_nhu_cau')->where('lenh_id', $l->lenh_id)->update($audit + ['so_luong_da_giao' => $l->dat]);
        }
        $orders->update($status + ['trang_thai_giao' => 'DA_GIAO', 'giai_doan' => 9]);
    }
}
