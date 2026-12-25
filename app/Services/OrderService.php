<?php

namespace App\Services;

use App\Support\Lamoc;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function stats(): array
    {
        $monthStart = now()->startOfMonth()->toDateString();
        $byStatus = DB::table('yeu_cau')->where('deleted', 0)
            ->selectRaw('trang_thai, count(*) as so_luong')->groupBy('trang_thai')->pluck('so_luong', 'trang_thai')->all();
        $orderStatus = DB::table('don_hang')->where('deleted', 0)
            ->selectRaw('trang_thai, count(*) as so_luong, coalesce(sum(tong_tien), 0) as tien')
            ->groupBy('trang_thai')->get()->keyBy('trang_thai');

        $openOrders = DB::table('don_hang')->where('deleted', 0)->whereNotIn('trang_thai', ['DA_GIAO', 'HUY'])->count();
        $lateOrders = DB::table('don_hang')->where('deleted', 0)->whereNotIn('trang_thai', ['DA_GIAO', 'HUY'])
            ->whereNotNull('ngay_hen_giao')->whereDate('ngay_hen_giao', '<', now()->toDateString())->count();

        return [
            'yeu_cau_moi' => (int) ($byStatus['NHAP'] ?? 0),
            'yeu_cau_du_thong_tin' => (int) ($byStatus['DU_THONG_TIN'] ?? 0),
            'yeu_cau_xac_nhan' => (int) ($byStatus['DA_XAC_NHAN'] ?? 0),
            'don_mo' => $openOrders,
            'don_tre' => $lateOrders,
            'don_thang' => DB::table('don_hang')->where('deleted', 0)
                ->whereBetween('ngay_dat', [$monthStart, now()->toDateString()])->count(),
            'doanh_thu' => round((float) DB::table('don_hang')->where('deleted', 0)
                ->whereBetween('ngay_dat', [$monthStart, now()->toDateString()])->sum('tong_tien'), 2),
            'lenh_mo' => DB::table('lenh')->where('deleted', 0)->whereNotIn('trang_thai', ['DONG', 'HUY'])->count(),
            'lenh_dang_lam' => DB::table('lenh')->where('deleted', 0)->where('trang_thai', 'DANG_LAM')->count(),
            'order_status' => $orderStatus,
            'request_status' => $byStatus,
        ];
    }

    public function requests(array $filters = []): array
    {
        $query = DB::table('yeu_cau as y')
            ->leftJoin('khach_hang as k', 'k.id', '=', 'y.khach_hang_id')
            ->where('y.deleted', 0)
            ->select('y.*', 'k.ma as khach_hang_ma', 'k.ten as khach_hang_ten')
            ->selectSub(
                DB::table('yeu_cau_dong')->selectRaw('count(*)')->whereColumn('yeu_cau_dong.yeu_cau_id', 'y.id')->where('yeu_cau_dong.deleted', 0),
                'so_dong'
            )
            ->selectSub(
                DB::table('yeu_cau_dong')->selectRaw('coalesce(sum(so_luong), 0)')->whereColumn('yeu_cau_dong.yeu_cau_id', 'y.id')->where('yeu_cau_dong.deleted', 0),
                'tong_so_luong'
            )
            ->selectSub(
                DB::table('yeu_cau_dong')->selectRaw('coalesce(sum(so_luong * don_gia_du_kien), 0)')->whereColumn('yeu_cau_dong.yeu_cau_id', 'y.id')->where('yeu_cau_dong.deleted', 0),
                'tong_du_kien'
            )
            ->selectSub(
                DB::table('don_hang')->select('ma')->whereColumn('don_hang.yeu_cau_id', 'y.id')->where('don_hang.deleted', 0)->orderByDesc('id')->limit(1),
                'don_hang_ma'
            )
            ->orderByDesc('y.id');

        foreach (['loai_viec', 'trang_thai', 'uu_tien'] as $field) {
            if (! empty($filters[$field])) {
                $query->where('y.'.$field, $filters[$field]);
            }
        }
        if (! empty($filters['q'])) {
            $q = '%'.trim($filters['q']).'%';
            $query->where(function ($sub) use ($q) {
                $sub->where('y.ma', 'like', $q)->orWhere('y.ly_do', 'like', $q)
                    ->orWhere('y.ghi_chu', 'like', $q)->orWhere('k.ten', 'like', $q);
            });
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('y.ngay_yeu_cau', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('y.ngay_yeu_cau', '<=', $filters['date_to']);
        }

        $rows = $query->limit(300)->get()->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows];
    }

    public function requestDetail(int $id): array
    {
        $request = DB::table('yeu_cau as y')
            ->leftJoin('khach_hang as k', 'k.id', '=', 'y.khach_hang_id')
            ->leftJoin('nhan_vien as nv', 'nv.id', '=', 'y.nguoi_phu_trach_id')
            ->where('y.id', $id)->where('y.deleted', 0)
            ->select('y.*', 'k.ma as khach_hang_ma', 'k.ten as khach_hang_ten', 'k.dien_thoai as khach_hang_dien_thoai', 'nv.ten as nguoi_phu_trach_ten')
            ->first();
        if (! $request) {
            throw ValidationException::withMessages(['id' => 'Yêu cầu không tồn tại.']);
        }

        $lines = DB::table('yeu_cau_dong as d')
            ->leftJoin('san_pham as sp', 'sp.id', '=', 'd.san_pham_id')
            ->leftJoin('bien_the as bt', 'bt.id', '=', 'd.bien_the_id')
            ->leftJoin('phien_ban as p', 'p.id', '=', 'd.phien_ban_id')
            ->where('d.yeu_cau_id', $id)->where('d.deleted', 0)
            ->select('d.*', 'sp.ma as san_pham_ma', 'sp.ten as san_pham_ten', 'bt.ma as bien_the_ma', 'bt.ten as bien_the_ten', 'p.ma as phien_ban_ma', 'p.phien_ban_so')
            ->orderBy('d.id')->get()->map(fn ($r) => (array) $r)->all();

        $prices = DB::table('lich_su_gia')->where('doi_tuong', 'YEU_CAU')->where('doi_tuong_id', $id)->where('deleted', 0)
            ->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

        $order = DB::table('don_hang')->where('yeu_cau_id', $id)->where('deleted', 0)->orderByDesc('id')->first();

        return [
            'request' => (array) $request,
            'lines' => $lines,
            'prices' => $prices,
            'order' => $order ? (array) $order : null,
            'tong_du_kien' => round(array_sum(array_map(fn ($l) => (float) $l['so_luong'] * (float) $l['don_gia_du_kien'], $lines)), 2),
        ];
    }

    public function confirmRequest(int $id, object $user): array
    {
        return DB::transaction(function () use ($id, $user) {
            $request = DB::table('yeu_cau')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $request) {
                throw ValidationException::withMessages(['id' => 'Yêu cầu không tồn tại.']);
            }
            if (in_array($request->trang_thai, ['DA_XAC_NHAN', 'DONG', 'TU_CHOI'], true)) {
                throw ValidationException::withMessages(['trang_thai' => 'Yêu cầu đã ở trạng thái không thể xác nhận.']);
            }
            $lines = DB::table('yeu_cau_dong')->where('yeu_cau_id', $id)->where('deleted', 0)->count();
            if ($lines === 0) {
                throw ValidationException::withMessages(['lines' => 'Yêu cầu chưa có dòng sản phẩm để xác nhận.']);
            }
            DB::table('yeu_cau')->where('id', $id)->update([
                'trang_thai' => 'DA_XAC_NHAN',
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            DB::table('yeu_cau_dong')->where('yeu_cau_id', $id)->where('deleted', 0)->update([
                'trang_thai' => 'DA_XAC_NHAN',
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'XAC_NHAN_YEU_CAU', 'yeu_cau', $id);

            return ['message' => 'Đã xác nhận yêu cầu.', 'request' => (array) DB::table('yeu_cau')->where('id', $id)->first()];
        });
    }

    public function convertRequest(int $id, array $data, object $user): array
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $request = DB::table('yeu_cau')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $request) {
                throw ValidationException::withMessages(['id' => 'Yêu cầu không tồn tại.']);
            }
            if ($request->trang_thai !== 'DA_XAC_NHAN') {
                throw ValidationException::withMessages(['trang_thai' => 'Chỉ chuyển yêu cầu đã xác nhận thành đơn hàng.']);
            }
            if (DB::table('don_hang')->where('yeu_cau_id', $id)->where('deleted', 0)->exists()) {
                throw ValidationException::withMessages(['don_hang' => 'Yêu cầu này đã được chuyển thành đơn hàng.']);
            }
            $lines = DB::table('yeu_cau_dong')->where('yeu_cau_id', $id)->where('deleted', 0)->orderBy('id')->get();
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['lines' => 'Yêu cầu chưa có dòng sản phẩm.']);
            }
            if (! $request->khach_hang_id) {
                throw ValidationException::withMessages(['khach_hang_id' => 'Yêu cầu chưa gắn khách hàng.']);
            }

            $approved = DB::table('lich_su_gia')->where('doi_tuong', 'YEU_CAU')->where('doi_tuong_id', $id)
                ->where('trang_thai', 'DA_DUYET')->where('deleted', 0)->orderByDesc('id')->first();

            $orderId = DB::table('don_hang')->insertGetId([
                'ma' => $this->nextCode('don_hang', 'ma', 'DH'),
                'yeu_cau_id' => $id,
                'khach_hang_id' => $request->khach_hang_id,
                'nguoi_phu_trach_id' => $request->nguoi_phu_trach_id ?: $user->id,
                'ngay_dat' => now()->toDateString(),
                'ngay_hen_giao' => $data['ngay_hen_giao'] ?? $request->ngay_can,
                'trang_thai' => 'CHOT',
                'tong_tien' => 0,
                'tien_coc' => (float) ($data['tien_coc'] ?? 0),
                'ghi_chu' => $data['ghi_chu'] ?? null,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            $total = 0;
            foreach ($lines as $line) {
                $price = $approved ? (float) $approved->gia_duyet : (float) $line->don_gia_du_kien;
                $qty = (float) $line->so_luong;
                $amount = round($qty * $price, 2);
                $total += $amount;
                DB::table('don_hang_san_pham')->insert([
                    'don_hang_id' => $orderId,
                    'yeu_cau_dong_id' => $line->id,
                    'san_pham_id' => $line->san_pham_id,
                    'phien_ban_id' => $line->phien_ban_id,
                    'so_luong' => $qty,
                    'don_gia' => $price,
                    'thanh_tien' => $amount,
                    'trang_thai' => 'CHOT',
                    'ghi_chu' => $line->ghi_chu,
                    'deleted' => 0,
                    'created_date' => now(),
                    'created_user' => $user->id,
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);
            }

            DB::table('don_hang')->where('id', $orderId)->update([
                'tong_tien' => round($total, 2),
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            DB::table('yeu_cau')->where('id', $id)->update([
                'trang_thai' => 'DONG',
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            Lamoc::log($user, 'CHUYEN_YEU_CAU', 'don_hang', $orderId, ['yeu_cau_id' => $id, 'tong_tien' => $total]);

            return ['message' => 'Đã tạo đơn hàng từ yêu cầu.', 'don_hang_id' => $orderId, 'order' => $this->orderDetail($orderId)['order']];
        });
    }

    public function orders(array $filters = []): array
    {
        $query = DB::table('don_hang as d')
            ->leftJoin('khach_hang as k', 'k.id', '=', 'd.khach_hang_id')
            ->leftJoin('yeu_cau as y', 'y.id', '=', 'd.yeu_cau_id')
            ->where('d.deleted', 0)
            ->select('d.*', 'k.ma as khach_hang_ma', 'k.ten as khach_hang_ten', 'y.ma as yeu_cau_ma')
            ->selectSub(
                DB::table('don_hang_san_pham')->selectRaw('count(*)')->whereColumn('don_hang_san_pham.don_hang_id', 'd.id')->where('don_hang_san_pham.deleted', 0),
                'so_dong'
            )
            ->selectSub(
                DB::table('don_hang_san_pham')->selectRaw('coalesce(sum(so_luong), 0)')->whereColumn('don_hang_san_pham.don_hang_id', 'd.id')->where('don_hang_san_pham.deleted', 0),
                'tong_so_luong'
            )
            ->selectSub(
                DB::table('lenh_nhu_cau as a')->join('don_hang_san_pham as sp', 'sp.id', '=', 'a.don_hang_san_pham_id')
                    ->selectRaw('coalesce(sum(a.so_luong_phan_bo), 0)')->whereColumn('sp.don_hang_id', 'd.id')->where('a.deleted', 0),
                'da_phan_bo'
            )
            ->selectSub(
                DB::table('lenh as l')->selectRaw('count(*)')->whereColumn('l.don_hang_id', 'd.id')->where('l.deleted', 0),
                'so_lenh'
            )
            ->orderByDesc('d.id');

        foreach (['trang_thai'] as $field) {
            if (! empty($filters[$field])) {
                $query->where('d.'.$field, $filters[$field]);
            }
        }
        if (! empty($filters['khach_hang_id'])) {
            $query->where('d.khach_hang_id', (int) $filters['khach_hang_id']);
        }
        if (! empty($filters['q'])) {
            $q = '%'.trim($filters['q']).'%';
            $query->where(function ($sub) use ($q) {
                $sub->where('d.ma', 'like', $q)->orWhere('d.ghi_chu', 'like', $q)->orWhere('k.ten', 'like', $q);
            });
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('d.ngay_dat', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('d.ngay_dat', '<=', $filters['date_to']);
        }

        return ['rows' => $query->limit(300)->get()->map(fn ($r) => (array) $r)->all()];
    }

    public function orderDetail(int $id): array
    {
        $order = DB::table('don_hang as d')
            ->leftJoin('khach_hang as k', 'k.id', '=', 'd.khach_hang_id')
            ->leftJoin('nhan_vien as nv', 'nv.id', '=', 'd.nguoi_phu_trach_id')
            ->leftJoin('yeu_cau as y', 'y.id', '=', 'd.yeu_cau_id')
            ->where('d.id', $id)->where('d.deleted', 0)
            ->select('d.*', 'k.ma as khach_hang_ma', 'k.ten as khach_hang_ten', 'k.dien_thoai as khach_hang_dien_thoai',
                'nv.ten as nguoi_phu_trach_ten', 'y.ma as yeu_cau_ma')
            ->first();
        if (! $order) {
            throw ValidationException::withMessages(['id' => 'Đơn hàng không tồn tại.']);
        }

        $lines = DB::table('don_hang_san_pham as sp')
            ->leftJoin('san_pham as s', 's.id', '=', 'sp.san_pham_id')
            ->leftJoin('phien_ban as p', 'p.id', '=', 'sp.phien_ban_id')
            ->where('sp.don_hang_id', $id)->where('sp.deleted', 0)
            ->select('sp.*', 's.ma as san_pham_ma', 's.ten as san_pham_ten', 'p.ma as phien_ban_ma', 'p.phien_ban_so')
            ->selectSub(
                DB::table('lenh_nhu_cau')->selectRaw('coalesce(sum(so_luong_phan_bo), 0)')->whereColumn('lenh_nhu_cau.don_hang_san_pham_id', 'sp.id')->where('lenh_nhu_cau.deleted', 0),
                'da_phan_bo'
            )
            ->selectSub(
                DB::table('lenh_nhu_cau')->selectRaw('coalesce(sum(so_luong_da_nhan), 0)')->whereColumn('lenh_nhu_cau.don_hang_san_pham_id', 'sp.id')->where('lenh_nhu_cau.deleted', 0),
                'da_nhan'
            )
            ->orderBy('sp.id')->get()->map(fn ($r) => (array) $r)->all();

        $workOrders = DB::table('lenh')->where('don_hang_id', $id)->where('deleted', 0)
            ->select('id', 'ma', 'muc_dich', 'trang_thai', 'ngay_bat_dau', 'ngay_cam_ket')
            ->orderByDesc('id')->get()->map(fn ($r) => (array) $r)->all();

        return [
            'order' => (array) $order,
            'lines' => $lines,
            'work_orders' => $workOrders,
            'tong_so_luong' => round(array_sum(array_column($lines, 'so_luong')), 3),
            'con_lai' => round(array_sum(array_map(fn ($l) => max(0, (float) $l['so_luong'] - (float) $l['da_phan_bo']), $lines)), 3),
        ];
    }

    public function guardWorkshop(int $id): void
    {
        if (DB::table('don_hang')->where('id', $id)->where('phien_ban_quy_trinh','XUONG')->exists()) {
            throw ValidationException::withMessages(['id' => 'Đơn đặt làm được quản lý tại bảng tiến độ xưởng.']);
        }
    }

    public function recalcOrder(int $orderId): void
    {
        $this->guardWorkshop($orderId);
        $lines = DB::table('don_hang_san_pham')->where('don_hang_id', $orderId)->where('deleted', 0)->get();
        $total = 0;
        foreach ($lines as $line) {
            $amount = round((float) $line->so_luong * (float) $line->don_gia, 2);
            $total += $amount;
            if (abs((float) $line->thanh_tien - $amount) > 0.0001) {
                DB::table('don_hang_san_pham')->where('id', $line->id)->update(['thanh_tien' => $amount]);
            }
        }
        DB::table('don_hang')->where('id', $orderId)->update(['tong_tien' => round($total, 2), 'updated_date' => now()]);
    }

    public function setOrderStatus(int $id, string $status, object $user): array
    {
        $this->guardWorkshop($id);
        $allowed = array_keys(Lamoc::config('option_sets.order', []));
        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages(['trang_thai' => 'Trạng thái đơn hàng không hợp lệ.']);
        }
        $order = DB::table('don_hang')->where('id', $id)->where('deleted', 0)->first();
        if (! $order) {
            throw ValidationException::withMessages(['id' => 'Đơn hàng không tồn tại.']);
        }
        if ($status === 'DA_GIAO' && DB::table('lenh')->where('don_hang_id', $id)->where('deleted', 0)->whereNotIn('trang_thai', ['DONG', 'HUY'])->exists()) {
            throw ValidationException::withMessages(['trang_thai' => 'Còn lệnh sản xuất chưa đóng, chưa thể giao đơn.']);
        }
        DB::table('don_hang')->where('id', $id)->update([
            'trang_thai' => $status,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'DOI_TRANG_THAI_DON', 'don_hang', $id, ['trang_thai' => $status]);

        return ['message' => 'Đã cập nhật trạng thái đơn hàng.', 'order' => $this->orderDetail($id)['order']];
    }

    public function convertOrder(int $id, array $data, object $user): array
    {
        $this->guardWorkshop($id);
        return DB::transaction(function () use ($id, $data, $user) {
            $order = DB::table('don_hang')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $order) {
                throw ValidationException::withMessages(['id' => 'Đơn hàng không tồn tại.']);
            }
            if (in_array($order->trang_thai, ['HUY', 'NHAP'], true)) {
                throw ValidationException::withMessages(['trang_thai' => 'Chỉ chuyển đơn đã chốt sang lệnh sản xuất.']);
            }
            $lines = DB::table('don_hang_san_pham as sp')
                ->where('sp.don_hang_id', $id)->where('sp.deleted', 0)->whereNotIn('sp.trang_thai', ['HUY', 'DA_GIAO'])
                ->select('sp.*')
                ->selectSub(
                    DB::table('lenh_nhu_cau')->selectRaw('coalesce(sum(so_luong_phan_bo), 0)')->whereColumn('lenh_nhu_cau.don_hang_san_pham_id', 'sp.id')->where('lenh_nhu_cau.deleted', 0),
                    'da_phan_bo'
                )->get();

            $todo = $lines->filter(fn ($l) => (float) $l->so_luong - (float) $l->da_phan_bo > 0.0001);
            if ($todo->isEmpty()) {
                throw ValidationException::withMessages(['lines' => 'Không còn sản lượng chưa phân bổ để tạo lệnh.']);
            }

            $lenhId = DB::table('lenh')->insertGetId([
                'ma' => $this->nextCode('lenh', 'ma', 'LH'),
                'don_hang_id' => $id,
                'muc_dich' => $data['muc_dich'] ?? ('Sản xuất đơn '.$order->ma),
                'nguoi_quan_ly_id' => $data['nguoi_quan_ly_id'] ?? $user->id,
                'ngay_bat_dau' => $data['ngay_bat_dau'] ?? now()->toDateString(),
                'ngay_cam_ket' => $data['ngay_cam_ket'] ?? $order->ngay_hen_giao,
                'trang_thai' => 'NHAP',
                'uu_tien' => $data['uu_tien'] ?? 'BINH_THUONG',
                'ghi_chu' => $data['ghi_chu'] ?? null,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            foreach ($todo as $line) {
                $qty = round((float) $line->so_luong - (float) $line->da_phan_bo, 3);
                DB::table('lenh_nhu_cau')->insert([
                    'lenh_id' => $lenhId,
                    'yeu_cau_dong_id' => $line->yeu_cau_dong_id,
                    'don_hang_san_pham_id' => $line->id,
                    'so_luong_phan_bo' => $qty,
                    'so_luong_da_nhan' => 0,
                    'so_luong_huy' => 0,
                    'ghi_chu' => null,
                    'deleted' => 0,
                    'created_date' => now(),
                    'created_user' => $user->id,
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);
            }

            if (in_array($order->trang_thai, ['CHOT'], true)) {
                DB::table('don_hang')->where('id', $id)->update([
                    'trang_thai' => 'DANG_SAN_XUAT',
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);
            }

            $requirements = $this->generateRequirements($lenhId, $user);
            Lamoc::log($user, 'TAO_LENH', 'lenh', $lenhId, ['don_hang_id' => $id, 'so_dong' => $todo->count()]);

            return [
                'message' => 'Đã tạo lệnh sản xuất '.$requirements['lenh_ma'].'.',
                'lenh_id' => $lenhId,
                'lenh' => $this->workOrderDetail($lenhId, false)['work_order'],
                'requirements' => $requirements,
            ];
        });
    }

    public function workOrders(array $filters = []): array
    {
        $query = DB::table('lenh as l')
            ->leftJoin('don_hang as d', 'd.id', '=', 'l.don_hang_id')
            ->leftJoin('nhan_vien as nv', 'nv.id', '=', 'l.nguoi_quan_ly_id')
            ->where('l.deleted', 0)
            ->select('l.*', 'd.ma as don_hang_ma', 'nv.ten as nguoi_quan_ly_ten')
            ->selectSub(
                DB::table('lenh_nhu_cau')->selectRaw('coalesce(sum(so_luong_phan_bo), 0)')->whereColumn('lenh_nhu_cau.lenh_id', 'l.id')->where('lenh_nhu_cau.deleted', 0),
                'so_luong_phan_bo'
            )
            ->selectSub(
                DB::table('lenh_nhu_cau')->selectRaw('coalesce(sum(so_luong_da_nhan), 0)')->whereColumn('lenh_nhu_cau.lenh_id', 'l.id')->where('lenh_nhu_cau.deleted', 0),
                'so_luong_da_nhan'
            )
            ->selectSub(
                DB::table('lenh_cong')->selectRaw('coalesce(sum(gio_dinh_muc), 0)')->whereColumn('lenh_cong.lenh_id', 'l.id')->where('lenh_cong.deleted', 0),
                'gio_dinh_muc'
            )
            ->selectSub(
                DB::table('lenh_cong')->selectRaw('coalesce(sum(gio_thuc_te), 0)')->whereColumn('lenh_cong.lenh_id', 'l.id')->where('lenh_cong.deleted', 0),
                'gio_thuc_te'
            )
            ->selectSub(
                DB::table('lenh_nvl')->selectRaw('count(*)')->whereColumn('lenh_nvl.lenh_id', 'l.id')->where('lenh_nvl.deleted', 0),
                'so_vat_tu'
            )
            ->orderByDesc('l.id');

        foreach (['trang_thai', 'uu_tien'] as $field) {
            if (! empty($filters[$field])) {
                $query->where('l.'.$field, $filters[$field]);
            }
        }
        if (! empty($filters['q'])) {
            $q = '%'.trim($filters['q']).'%';
            $query->where(function ($sub) use ($q) {
                $sub->where('l.ma', 'like', $q)->orWhere('l.muc_dich', 'like', $q)
                    ->orWhere('l.ghi_chu', 'like', $q)->orWhere('d.ma', 'like', $q);
            });
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('l.ngay_bat_dau', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('l.ngay_bat_dau', '<=', $filters['date_to']);
        }

        $rows = $query->limit(300)->get()->map(function ($r) {
            $row = (array) $r;
            $row['tien_do'] = (float) $row['so_luong_phan_bo'] > 0
                ? round((float) $row['so_luong_da_nhan'] / (float) $row['so_luong_phan_bo'] * 100, 1)
                : 0;

            return $row;
        })->all();

        return ['rows' => $rows];
    }

    public function workOrderDetail(int $id, bool $withSchedule = true): array
    {
        $work = DB::table('lenh as l')
            ->leftJoin('don_hang as d', 'd.id', '=', 'l.don_hang_id')
            ->leftJoin('nhan_vien as nv', 'nv.id', '=', 'l.nguoi_quan_ly_id')
            ->where('l.id', $id)->where('l.deleted', 0)
            ->select('l.*', 'd.ma as don_hang_ma', 'd.ngay_hen_giao', 'nv.ten as nguoi_quan_ly_ten')
            ->first();
        if (! $work) {
            throw ValidationException::withMessages(['id' => 'Lệnh sản xuất không tồn tại.']);
        }

        $allocations = DB::table('lenh_nhu_cau as a')
            ->leftJoin('don_hang_san_pham as sp', 'sp.id', '=', 'a.don_hang_san_pham_id')
            ->leftJoin('yeu_cau_dong as yd', 'yd.id', '=', 'a.yeu_cau_dong_id')
            ->leftJoin('san_pham as s', 's.id', '=', DB::raw('coalesce(sp.san_pham_id, yd.san_pham_id)'))
            ->leftJoin('bien_the as b', 'b.id', '=', 'yd.bien_the_id')
            ->where('a.lenh_id', $id)->where('a.deleted', 0)
            ->select('a.*', 's.ma as san_pham_ma', 's.ten as san_pham_ten', 'b.ma as bien_the_ma', 'b.ten as bien_the_ten')
            ->orderBy('a.id')->get()->map(fn ($r) => (array) $r)->all();

        $materials = DB::table('lenh_nvl as n')
            ->leftJoin('vat_tu as v', 'v.id', '=', 'n.vat_tu_id')
            ->leftJoin('quy_cach as q', 'q.id', '=', 'n.quy_cach_id')
            ->where('n.lenh_id', $id)->where('n.deleted', 0)
            ->select('n.*', 'v.ma as vat_tu_ma', 'v.ten as vat_tu_ten', 'v.loai as vat_tu_loai', 'q.ma as quy_cach_ma', 'q.ten as quy_cach_ten')
            ->orderBy('n.id')->get()->map(fn ($r) => (array) $r)->all();

        $labors = DB::table('lenh_cong')->where('lenh_id', $id)->where('deleted', 0)
            ->orderByRaw("field(nhom_tho, 'CHINH', 'PHU', 'SON')")->orderBy('id')
            ->get()->map(fn ($r) => (array) $r)->all();

        $schedule = $withSchedule ? DB::table('lich_san_xuat as s')
            ->leftJoin('nhan_vien as nv', 'nv.id', '=', 's.nhan_vien_id')
            ->where('s.lenh_id', $id)->where('s.deleted', 0)
            ->select('s.*', 'nv.ma as nhan_vien_ma', 'nv.ten as nhan_vien_ten')
            ->orderBy('s.ngay')->orderBy('s.id')->get()->map(fn ($r) => (array) $r)->all() : [];

        $worklogs = DB::table('nhat_ky_cong as w')
            ->leftJoin('nhan_vien as nv', 'nv.id', '=', 'w.nhan_vien_id')
            ->where('w.lenh_id', $id)->where('w.deleted', 0)
            ->select('w.*', 'nv.ma as nhan_vien_ma', 'nv.ten as nhan_vien_ten')
            ->orderByDesc('w.ngay')->orderByDesc('w.id')->get()->map(fn ($r) => (array) $r)->all();

        $allocated = array_sum(array_column($allocations, 'so_luong_phan_bo'));
        $received = array_sum(array_column($allocations, 'so_luong_da_nhan'));
        $plannedHours = array_sum(array_column($labors, 'gio_dinh_muc'));
        $actualHours = array_sum(array_column($labors, 'gio_thuc_te'));

        return [
            'work_order' => (array) $work,
            'allocations' => $allocations,
            'materials' => $materials,
            'labors' => $labors,
            'schedule' => $schedule,
            'worklogs' => $worklogs,
            'so_luong_phan_bo' => round($allocated, 3),
            'so_luong_da_nhan' => round($received, 3),
            'gio_dinh_muc' => round($plannedHours, 3),
            'gio_thuc_te' => round($actualHours, 3),
            'tien_cong' => round(array_sum(array_map(fn ($l) => (float) $l['gio_dinh_muc'] * (float) $l['don_gia_gio'], $labors)), 2),
            'tien_vat_tu' => round(array_sum(array_map(fn ($m) => (float) $m['so_luong_can'] * (float) $m['don_gia'], $materials)), 2),
        ];
    }

    public function generateRequirements(int $lenhId, object $user): array
    {
        $this->guardWorkshop((int) DB::table('lenh')->where('id',$lenhId)->value('don_hang_id'));
        $work = DB::table('lenh')->where('id', $lenhId)->where('deleted', 0)->first();
        if (! $work) {
            throw ValidationException::withMessages(['id' => 'Lệnh sản xuất không tồn tại.']);
        }

        $hasActual = DB::table('lenh_nvl')->where('lenh_id', $lenhId)->where('deleted', 0)->where('so_luong_da_cap', '>', 0)->exists()
            || DB::table('lenh_cong')->where('lenh_id', $lenhId)->where('deleted', 0)->where('gio_thuc_te', '>', 0)->exists();
        if ($hasActual) {
            throw ValidationException::withMessages(['lenh_id' => 'Lệnh đã phát sinh cấp vật tư/giờ thực tế, không thể tính lại nhu cầu.']);
        }

        $allocations = DB::table('lenh_nhu_cau as a')
            ->leftJoin('don_hang_san_pham as sp', 'sp.id', '=', 'a.don_hang_san_pham_id')
            ->leftJoin('yeu_cau_dong as yd', 'yd.id', '=', 'a.yeu_cau_dong_id')
            ->where('a.lenh_id', $lenhId)->where('a.deleted', 0)
            ->select(
                'a.so_luong_phan_bo',
                DB::raw('coalesce(sp.phien_ban_id, yd.phien_ban_id) as phien_ban_id'),
                DB::raw('coalesce(sp.san_pham_id, yd.san_pham_id) as san_pham_id'),
                DB::raw('coalesce(sp.id, 0) as don_hang_san_pham_id')
            )->get();

        $materials = [];
        $labors = [];
        $warnings = [];

        foreach ($allocations as $allocation) {
            $qty = (float) $allocation->so_luong_phan_bo;
            if ($qty <= 0) {
                continue;
            }
            $versionId = (int) ($allocation->phien_ban_id ?? 0);
            if (! $versionId) {
                $version = $this->approvedVersion((int) ($allocation->san_pham_id ?? 0));
                $versionId = $version ? (int) $version->id : 0;
            }
            $version = $versionId ? DB::table('phien_ban')->where('id', $versionId)->first() : null;
            if (! $version) {
                $warnings[] = 'Chưa có phiên bản kỹ thuật đã duyệt cho dòng phân bổ #'.$allocation->don_hang_san_pham_id.'.';
                continue;
            }

            $nvl = DB::table('dinh_muc_nvl')->where('phien_ban_id', $version->id)->where('deleted', 0)->get();
            foreach ($nvl as $row) {
                $need = (float) $row->so_luong_moi_chiec * $qty * (1 + (float) $row->hao_hut_pct / 100);
                if ((float) $row->so_luong_moi_lo > 0) {
                    $need += (float) $row->so_luong_moi_lo;
                }
                $key = (int) ($row->vat_tu_id ?? 0).'|'.(int) ($row->quy_cach_id ?? 0);
                if (! isset($materials[$key])) {
                    $materials[$key] = [
                        'vat_tu_id' => $row->vat_tu_id,
                        'quy_cach_id' => $row->quy_cach_id,
                        'so_luong_can' => 0,
                        'don_gia' => (float) $row->don_gia,
                    ];
                }
                $materials[$key]['so_luong_can'] += $need;
            }

            $cong = DB::table('dinh_muc_cong')->where('phien_ban_id', $version->id)->where('deleted', 0)->get();
            foreach ($cong as $row) {
                $hours = (float) $row->gio_moi_chiec * $qty;
                if ((float) $row->gio_moi_lo > 0) {
                    $hours += (float) $row->gio_moi_lo;
                }
                $key = $row->nhom_tho.'|'.mb_strtolower(trim((string) $row->cong_doan));
                if (! isset($labors[$key])) {
                    $labors[$key] = [
                        'nhom_tho' => $row->nhom_tho,
                        'cong_doan' => $row->cong_doan,
                        'gio_dinh_muc' => 0,
                        'don_gia_gio' => (float) $row->don_gia_gio,
                    ];
                }
                $labors[$key]['gio_dinh_muc'] += $hours;
            }
        }

        DB::transaction(function () use ($lenhId, $materials, $labors, $user) {
            DB::table('lenh_nvl')->where('lenh_id', $lenhId)->where('deleted', 0)->update([
                'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            DB::table('lenh_cong')->where('lenh_id', $lenhId)->where('deleted', 0)->update([
                'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            foreach ($materials as $row) {
                DB::table('lenh_nvl')->insert($row + [
                    'lenh_id' => $lenhId,
                    'so_luong_da_cap' => 0,
                    'so_luong_hoan' => 0,
                    'so_luong_can' => round($row['so_luong_can'], 3),
                    'deleted' => 0,
                    'created_date' => now(),
                    'created_user' => $user->id,
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);
            }
            foreach ($labors as $row) {
                DB::table('lenh_cong')->insert($row + [
                    'lenh_id' => $lenhId,
                    'gio_dinh_muc' => round($row['gio_dinh_muc'], 3),
                    'gio_thuc_te' => 0,
                    'trang_thai' => 'CHUA_LAM',
                    'deleted' => 0,
                    'created_date' => now(),
                    'created_user' => $user->id,
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);
            }
        });

        if ($materials) {
            DB::table('lenh')->where('id', $lenhId)->update([
                'trang_thai' => 'CHO_VAT_TU',
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
        }

        Lamoc::log($user, 'TINH_NHU_CAU', 'lenh', $lenhId, ['vat_tu' => count($materials), 'cong' => count($labors)]);

        return [
            'lenh_id' => $lenhId,
            'lenh_ma' => $work->ma,
            'vat_tu' => count($materials),
            'cong_doan' => count($labors),
            'warning' => $warnings ? implode(' ', array_unique($warnings)) : null,
        ];
    }

    public function setWorkStatus(int $id, string $status, object $user): array
    {
        $this->guardWorkshop((int) DB::table('lenh')->where('id',$id)->value('don_hang_id'));
        $allowed = array_keys(Lamoc::config('option_sets.work', []));
        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages(['trang_thai' => 'Trạng thái lệnh không hợp lệ.']);
        }
        $work = DB::table('lenh')->where('id', $id)->where('deleted', 0)->first();
        if (! $work) {
            throw ValidationException::withMessages(['id' => 'Lệnh sản xuất không tồn tại.']);
        }
        if ($status === 'DONG') {
            $open = DB::table('lenh_cong')->where('lenh_id', $id)->where('deleted', 0)->where('trang_thai', '<>', 'DA_XONG')->count();
            if ($open > 0) {
                throw ValidationException::withMessages(['trang_thai' => 'Còn '.$open.' công đoạn chưa xong, chưa thể đóng lệnh.']);
            }
        }
        DB::table('lenh')->where('id', $id)->update([
            'trang_thai' => $status,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'DOI_TRANG_THAI_LENH', 'lenh', $id, ['trang_thai' => $status]);

        return ['message' => 'Đã cập nhật trạng thái lệnh.', 'work_order' => $this->workOrderDetail($id, false)['work_order']];
    }

    public function updateAllocation(array $data, object $user): array
    {
        $id = (int) ($data['id'] ?? 0);
        $allocation = DB::table('lenh_nhu_cau')->where('id', $id)->where('deleted', 0)->first();
        if (! $allocation) {
            throw ValidationException::withMessages(['id' => 'Dòng phân bổ không tồn tại.']);
        }
        $this->guardWorkshop((int) DB::table('lenh')->where('id',$allocation->lenh_id)->value('don_hang_id'));
        $received = (float) ($data['so_luong_da_nhan'] ?? $allocation->so_luong_da_nhan);
        $cancelled = (float) ($data['so_luong_huy'] ?? $allocation->so_luong_huy);
        if ($received < 0 || $cancelled < 0) {
            throw ValidationException::withMessages(['so_luong_da_nhan' => 'Số lượng không được âm.']);
        }
        if ($received + $cancelled > (float) $allocation->so_luong_phan_bo + 0.0001) {
            throw ValidationException::withMessages(['so_luong_da_nhan' => 'Tổng nhận và hủy vượt số lượng phân bổ.']);
        }

        DB::table('lenh_nhu_cau')->where('id', $id)->update([
            'so_luong_da_nhan' => round($received, 3),
            'so_luong_huy' => round($cancelled, 3),
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);

        if ($allocation->don_hang_san_pham_id) {
            $line = DB::table('don_hang_san_pham')->where('id', $allocation->don_hang_san_pham_id)->first();
            if ($line) {
                $totalReceived = (float) DB::table('lenh_nhu_cau')->where('don_hang_san_pham_id', $line->id)->where('deleted', 0)->sum('so_luong_da_nhan');
                if ($totalReceived + 0.0001 >= (float) $line->so_luong) {
                    DB::table('don_hang_san_pham')->where('id', $line->id)->update([
                        'trang_thai' => 'DA_GIAO', 'updated_date' => now(), 'updated_user' => $user->id,
                    ]);
                }
            }
        }

        Lamoc::log($user, 'CAP_NHAT_PHAN_BO', 'lenh_nhu_cau', $id, ['da_nhan' => $received, 'huy' => $cancelled]);

        return ['message' => 'Đã cập nhật phân bổ nhu cầu.', 'allocation' => (array) DB::table('lenh_nhu_cau')->where('id', $id)->first()];
    }

    public function proposePrice(array $data, object $user): array
    {
        $target = $data['doi_tuong'] ?? 'YEU_CAU';
        $targetId = (int) ($data['doi_tuong_id'] ?? 0);
        if ($target === 'DON_HANG') {
            $this->guardWorkshop($targetId);
        }
        $price = (float) ($data['gia_de_xuat'] ?? 0);
        if ($price <= 0) {
            throw ValidationException::withMessages(['gia_de_xuat' => 'Giá đề xuất phải lớn hơn 0.']);
        }
        $exists = match ($target) {
            'YEU_CAU' => DB::table('yeu_cau')->where('id', $targetId)->where('deleted', 0)->exists(),
            'DON_HANG' => DB::table('don_hang')->where('id', $targetId)->where('deleted', 0)->exists(),
            default => false,
        };
        if (! $exists) {
            throw ValidationException::withMessages(['doi_tuong_id' => 'Đối tượng giá không tồn tại.']);
        }
        $last = DB::table('lich_su_gia')->where('doi_tuong', $target)->where('doi_tuong_id', $targetId)->orderByDesc('id')->value('phien_ban_gia');
        $next = $last ? 'V'.((int) preg_replace('/\D/', '', $last) + 1) : 'V1';

        $id = DB::table('lich_su_gia')->insertGetId([
            'doi_tuong' => $target,
            'doi_tuong_id' => $targetId,
            'phien_ban_gia' => $next,
            'gia_de_xuat' => $price,
            'gia_duyet' => 0,
            'ben_de_xuat' => $data['ben_de_xuat'] ?? null,
            'nguoi_duyet_id' => null,
            'trang_thai' => 'DE_XUAT',
            'ly_do' => $data['ly_do'] ?? null,
            'ngay_hieu_luc' => null,
            'deleted' => 0,
            'created_date' => now(),
            'created_user' => $user->id,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'DE_XUAT_GIA', 'lich_su_gia', $id, ['gia' => $price]);

        return ['message' => 'Đã ghi nhận đề xuất giá '.$next.'.', 'price' => (array) DB::table('lich_su_gia')->where('id', $id)->first()];
    }

    public function approvePrice(int $id, array $data, object $user): array
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $price = DB::table('lich_su_gia')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $price) {
                throw ValidationException::withMessages(['id' => 'Bản ghi giá không tồn tại.']);
            }
            if ($price->doi_tuong === 'DON_HANG') {
                $this->guardWorkshop((int) $price->doi_tuong_id);
            }
            if ($price->trang_thai === 'DA_DUYET') {
                throw ValidationException::withMessages(['trang_thai' => 'Giá này đã được duyệt.']);
            }
            $approved = (float) ($data['gia_duyet'] ?? $price->gia_de_xuat);
            if ($approved <= 0) {
                throw ValidationException::withMessages(['gia_duyet' => 'Giá duyệt phải lớn hơn 0.']);
            }
            DB::table('lich_su_gia')->where('id', $id)->update([
                'gia_duyet' => $approved,
                'nguoi_duyet_id' => $user->id,
                'trang_thai' => 'DA_DUYET',
                'ngay_hieu_luc' => $data['ngay_hieu_luc'] ?? now()->toDateString(),
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            if ($price->doi_tuong === 'YEU_CAU') {
                DB::table('yeu_cau_dong')->where('yeu_cau_id', $price->doi_tuong_id)->where('deleted', 0)->update([
                    'don_gia_du_kien' => $approved,
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ]);
            }
            Lamoc::log($user, 'DUYET_GIA', 'lich_su_gia', $id, ['gia' => $approved]);

            return ['message' => 'Đã duyệt giá.', 'price' => (array) DB::table('lich_su_gia')->where('id', $id)->first()];
        });
    }

    public function lookups(): array
    {
        return [
            'customers' => DB::table('khach_hang')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
                ->orderBy('ten')->get(['id', 'ma', 'ten', 'dien_thoai'])->map(fn ($r) => (array) $r)->all(),
            'employees' => DB::table('nhan_vien')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
                ->orderBy('ten')->get(['id', 'ma', 'ten', 'nhom_tho'])->map(fn ($r) => (array) $r)->all(),
            'products' => DB::table('san_pham')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
                ->orderBy('ten')->get(['id', 'ma', 'ten'])->map(fn ($r) => (array) $r)->all(),
            'versions' => DB::table('phien_ban as p')
                ->join('bien_the as b', 'b.id', '=', 'p.bien_the_id')
                ->where('p.deleted', 0)->where('p.trang_thai', 'DA_DUYET')
                ->orderByDesc('p.id')
                ->get(['p.id', 'p.ma', 'p.ten', 'p.phien_ban_so', 'b.san_pham_id', 'b.ten as bien_the_ten'])
                ->map(fn ($r) => (array) $r)->all(),
            'requests' => DB::table('yeu_cau')->where('deleted', 0)->whereIn('trang_thai', ['DU_THONG_TIN', 'DA_XAC_NHAN'])
                ->orderByDesc('id')->get(['id', 'ma', 'khach_hang_id', 'trang_thai', 'ngay_can'])->map(fn ($r) => (array) $r)->all(),
            'orders' => DB::table('don_hang')->where('deleted', 0)->whereNotIn('trang_thai', ['HUY', 'DA_GIAO'])
                ->orderByDesc('id')->get(['id', 'ma', 'khach_hang_id', 'trang_thai', 'ngay_hen_giao', 'tong_tien'])->map(fn ($r) => (array) $r)->all(),
            'work_orders' => DB::table('lenh')->where('deleted', 0)->orderByDesc('id')
                ->get(['id', 'ma', 'muc_dich', 'trang_thai', 'don_hang_id'])->map(fn ($r) => (array) $r)->all(),
        ];
    }

    protected function approvedVersion(int $sanPhamId): ?object
    {
        if (! $sanPhamId) {
            return null;
        }

        return DB::table('phien_ban as p')
            ->join('bien_the as b', 'b.id', '=', 'p.bien_the_id')
            ->where('p.deleted', 0)->where('p.trang_thai', 'DA_DUYET')->where('b.san_pham_id', $sanPhamId)
            ->orderByDesc('p.ngay_duyet')->orderByDesc('p.id')->first();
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
