<?php

namespace App\Http\Controllers;

use App\Support\Lamoc;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PageController extends Controller
{
    public function dashboard(): View
    {
        return view('app.dashboard');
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

    public function evaluation(Request $request): View
    {
        abort_unless(Lamoc::canModule($request->user(), 'danh-gia'), 403, 'Bạn không có quyền truy cập đánh giá hiệu quả.');

        return view('app.evaluation');
    }

    public function analytics(Request $request): View
    {
        abort_unless(Lamoc::canModule($request->user(), 'phan-tich'), 403, 'Bạn không có quyền truy cập báo cáo & hỗ trợ quyết định.');

        return view('app.analytics');
    }

    public function internal(Request $request): View
    {
        abort_unless(Lamoc::canModule($request->user(), 'noi-bo'), 403, 'Bạn không có quyền truy cập mô hình kinh doanh nội bộ.');

        return view('app.internal');
    }

    public function quarterly(Request $request): View
    {
        abort_unless(Lamoc::canModule($request->user(), 'loi-nhuan-quy'), 403, 'Bạn không có quyền truy cập lợi nhuận quý.');

        return view('app.quarterly');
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
