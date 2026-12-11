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
}
