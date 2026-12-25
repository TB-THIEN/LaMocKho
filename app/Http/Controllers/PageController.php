<?php

namespace App\Http\Controllers;

use App\Services\AiAssistantService;
use App\Support\Lamoc;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class PageController extends Controller
{
    public function dashboard(): View
    {
        if (auth()->user()->vai_tro_chinh === 'XUONG') {
            return view('app.dashboard');
        }

        return view('app.dashboard', [
            'stageProgress' => $this->stageProgress(),
            'attentionOrders' => $this->attentionOrders(),
            'groupLoad' => $this->groupLoad(),
        ]);
    }

    public function ai(Request $request): View
    {
        abort_unless(Lamoc::canModule($request->user(), 'tro-ly-ai'), 403, 'Bạn không có quyền dùng trợ lý AI.');

        $ai = app(AiAssistantService::class);

        return view('app.ai', [
            'aiConfigured' => $ai->configured(),
            'aiModel' => (string) config('ai.model'),
            'proposals' => $ai->myProposals($request->user()),
            'canReview' => in_array($request->user()->vai_tro_chinh ?? null, ['ADMIN', 'QUAN_LY'], true),
            'context' => $ai->operationContext($request->user()),
        ]);
    }

    /** Tiến độ theo nhóm thợ Chính/Phụ/Sơn từ nhiệm vụ MES (lượng đạt / giao). */
    private function stageProgress(): array
    {
        $labels = ['CHINH' => 'Chính', 'PHU' => 'Phụ', 'SON' => 'Sơn'];
        $rows = [];

        if (Schema::hasTable('mes_nhiem_vu')) {
            $rows = DB::table('mes_nhiem_vu')->where('deleted', 0)
                ->selectRaw('nhom_tho, SUM(so_luong_giao) as giao, SUM(so_luong_dat) as dat')
                ->groupBy('nhom_tho')->get();
        }

        if ($rows->isEmpty() && Schema::hasTable('lenh_cong')) {
            $rows = DB::table('lenh_cong')->where('deleted', 0)
                ->selectRaw('nhom_tho, SUM(gio_dinh_muc) as giao, SUM(gio_thuc_te) as dat')
                ->groupBy('nhom_tho')->get();
        }

        $out = [];
        foreach ($labels as $key => $label) {
            $row = $rows->firstWhere('nhom_tho', $key);
            $giao = (float) ($row->giao ?? 0);
            $dat = (float) ($row->dat ?? 0);
            $out[] = [
                'key' => $key, 'label' => $label, 'class' => mb_strtolower($key),
                'giao' => $giao, 'dat' => $dat,
                'pct' => $giao > 0 ? min(100, round($dat * 100 / $giao)) : 0,
            ];
        }

        return $out;
    }

    /** Lệnh quá hoặc sắp tới mốc cam kết trong 7 ngày, kèm tiến độ nhiệm vụ. */
    private function attentionOrders(): array
    {
        if (! Schema::hasTable('lenh')) {
            return [];
        }

        $orders = DB::table('lenh')->where('deleted', 0)
            ->whereNotIn('trang_thai', ['DONG', 'HUY'])
            ->whereNotNull('ngay_cam_ket')
            ->whereDate('ngay_cam_ket', '<=', now()->addDays(7)->toDateString())
            ->orderBy('ngay_cam_ket')->limit(8)->get();

        if ($orders->isEmpty()) {
            return [];
        }

        $progress = Schema::hasTable('mes_nhiem_vu')
            ? DB::table('mes_nhiem_vu')->where('deleted', 0)->whereIn('lenh_id', $orders->pluck('id'))
                ->selectRaw('lenh_id, SUM(so_luong_giao) as giao, SUM(so_luong_dat) as dat')
                ->groupBy('lenh_id')->get()->keyBy('lenh_id')
            : collect();

        $today = now()->toDateString();

        return $orders->map(function ($o) use ($progress, $today) {
            $p = $progress->get($o->id);
            $giao = (float) ($p->giao ?? 0);
            $dat = (float) ($p->dat ?? 0);

            return [
                'ma' => $o->ma, 'muc_dich' => $o->muc_dich ?? '',
                'ngay_cam_ket' => $o->ngay_cam_ket, 'trang_thai' => $o->trang_thai,
                'uu_tien' => $o->uu_tien ?? '',
                'giao' => $giao, 'dat' => $dat,
                'pct' => $giao > 0 ? min(100, round($dat * 100 / $giao)) : 0,
                'qua_han' => $o->ngay_cam_ket !== null && $o->ngay_cam_ket < $today,
            ];
        })->all();
    }

    /** Tải đã bố trí 7 ngày tới theo nhóm thợ. */
    private function groupLoad(): array
    {
        if (! Schema::hasTable('lich_san_xuat')) {
            return [];
        }

        return DB::table('lich_san_xuat')->where('deleted', 0)
            ->whereBetween('ngay', [now()->toDateString(), now()->addDays(7)->toDateString()])
            ->selectRaw('nhom_tho, SUM(gio_bo_tri) as gio')
            ->groupBy('nhom_tho')->pluck('gio', 'nhom_tho')->all();
    }

    public function module(Request $request, string $module, ?string $resource = null): View|RedirectResponse
    {
        $modules = Lamoc::modulesFor($request->user());
        abort_if(! isset($modules[$module]), 404, 'Không tìm thấy phân hệ.');

        $moduleData = $modules[$module];
        abort_if(empty($moduleData['resources']), 404, 'Phân hệ chưa có dữ liệu.');

        if ($resource === null) {
            return redirect()->route('module', ['module' => $module, 'resource' => $moduleData['resources'][0]]);
        }

        abort_if(! in_array($resource, $moduleData['resources'], true), 404, 'Không tìm thấy bảng dữ liệu trong phân hệ.');

        $resourceData = Lamoc::resource($resource);

        return view('app.module', [
            'moduleKey' => $module,
            'module' => $moduleData,
            'activeResource' => $resource,
            'resource' => $resourceData,
        ]);
    }

    public function reports(): View
    {
        $reports = [];
        foreach (Lamoc::config('reports', []) as $key => $report) {
            $reports[] = ['key' => $key] + $report;
        }

        return view('app.reports', ['reports' => $reports]);
    }

    public function pdm(Request $request): View
    {
        abort_unless(Lamoc::canModule($request->user(), 'san-pham'), 403, 'Bạn không có quyền truy cập không gian kỹ thuật.');

        return view('app.pdm');
    }

    public function warehouse(Request $request): View
    {
        abort_unless(Lamoc::canModule($request->user(), 'kho-vat-tu'), 403, 'Bạn không có quyền truy cập điều hành kho.');

        return view('app.warehouse');
    }

    public function mrp(Request $request): View
    {
        abort_unless(Lamoc::canModule($request->user(), 'mua-hang'), 403, 'Bạn không có quyền truy cập hoạch định MRP.');

        return view('app.mrp');
    }

    public function planning(Request $request): View
    {
        abort_unless(Lamoc::canModule($request->user(), 'ke-hoach'), 403, 'Bạn không có quyền truy cập lịch xưởng.');

        return view('app.planning');
    }

    public function hr(Request $request): View
    {
        abort_unless(Lamoc::canModule($request->user(), 'nhan-su'), 403, 'Bạn không có quyền truy cập nhân sự.');

        return view('app.hr');
    }

    public function orders(Request $request): View
    {
        abort_unless(Lamoc::canModule($request->user(), 'don-hang'), 403, 'Bạn không có quyền truy cập đơn hàng.');

        return view('app.orders');
    }

    public function quality(Request $request): View
    {
        abort_unless(Lamoc::canModule($request->user(), 'chat-luong'), 403, 'Bạn không có quyền truy cập chất lượng.');

        return view('app.quality');
    }

    public function finance(Request $request): View
    {
        abort_unless(Lamoc::canModule($request->user(), 'tai-chinh'), 403, 'Bạn không có quyền truy cập tài chính.');

        return view('app.finance');
    }

    public function pricing(Request $request): View
    {
        abort_unless(Lamoc::canModule($request->user(), 'dinh-gia'), 403, 'Bạn không có quyền truy cập định giá.');

        return view('app.pricing');
    }

    public function warranty(Request $request): View
    {
        abort_unless(Lamoc::canModule($request->user(), 'bao-hanh'), 403, 'Bạn không có quyền truy cập bảo hành.');

        return view('app.warranty');
    }

    public function internal(Request $request): View
    {
        abort_unless(Lamoc::canModule($request->user(), 'noi-bo'), 403, 'Bạn không có quyền truy cập mô hình kinh doanh nội bộ.');

        return view('app.internal');
    }

    public function intake(Request $request): View
    {
        abort_unless(Lamoc::canModule($request->user(), 'tiep-nhan'), 403, 'Bạn không có quyền truy cập chính sách tiếp nhận đơn hàng.');

        return view('app.intake');
    }

    public function aps(Request $request): View
    {
        abort_unless(Lamoc::canModule($request->user(), 'dieu-do'), 403, 'Bạn không có quyền truy cập điều độ sản xuất APS/MES.');

        return view('app.aps');
    }

    public function admin(Request $request): View
    {
        abort_unless(Lamoc::canModule($request->user(), 'quan-tri'), 403, 'Bạn không có quyền truy cập quản trị hệ thống.');

        return view('app.admin');
    }
}
