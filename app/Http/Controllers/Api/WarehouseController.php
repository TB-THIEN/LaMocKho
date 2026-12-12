<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WarehouseService;
use App\Support\Lamoc;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WarehouseController extends Controller
{
    public function __construct(protected WarehouseService $service) {}

    protected function authorizeWarehouse(): void
    {
        abort_unless(Lamoc::canModule(auth()->user(), 'kho-vat-tu'), 403, 'Bạn không có quyền truy cập kho vật tư.');
    }

    public function summary(Request $request): JsonResponse
    {
        $this->authorizeWarehouse();

        return response()->json($this->service->summary([
            'q' => $request->query('q', ''),
            'low_stock' => $request->boolean('low_stock'),
        ]));
    }

    public function lots(Request $request): JsonResponse
    {
        $this->authorizeWarehouse();

        return response()->json($this->service->lots([
            'q' => $request->query('q', ''),
            'vat_tu_id' => $request->query('vat_tu_id'),
            'trang_thai' => $request->query('trang_thai'),
            'available' => $request->boolean('available'),
            'limit' => $request->query('limit', 300),
        ]));
    }

    public function holds(Request $request): JsonResponse
    {
        $this->authorizeWarehouse();

        return response()->json($this->service->holds([
            'trang_thai' => $request->query('trang_thai'),
            'lenh_id' => $request->query('lenh_id'),
        ]));
    }

    public function transactions(Request $request): JsonResponse
    {
        $this->authorizeWarehouse();

        return response()->json($this->service->transactions([
            'lo_vat_tu_id' => $request->query('lo_vat_tu_id'),
            'loai' => $request->query('loai'),
        ]));
    }

    public function lookups(): JsonResponse
    {
        $this->authorizeWarehouse();

        $lots = DB::table('lo_vat_tu as l')
            ->join('vat_tu as v', 'l.vat_tu_id', '=', 'v.id')
            ->leftJoin('quy_cach as q', 'l.quy_cach_id', '=', 'q.id')
            ->where('l.deleted', 0)
            ->where('l.so_luong_con', '>', 0)
            ->select('l.id', 'l.ma_lo', 'l.vat_tu_id', 'l.quy_cach_id', 'l.so_luong_con', 'l.don_gia', 'l.vi_tri', 'v.ma as vat_tu_ma', 'v.ten as vat_tu_ten', 'v.don_vi_tinh', 'q.ma as quy_cach_ma')
            ->orderBy('v.ten')
            ->limit(1000)
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        return response()->json([
            'materials' => DB::table('vat_tu')->where('deleted', 0)->orderBy('ten')->get(['id', 'ma', 'ten', 'don_vi_tinh', 'loai', 'ton_toi_thieu'])->map(fn ($r) => (array) $r)->all(),
            'specs' => DB::table('quy_cach')->where('deleted', 0)->orderBy('ten')->get(['id', 'ma', 'ten', 'loai_vat_tu', 'dai_mm', 'rong_mm', 'day_mm', 'don_vi'])->map(fn ($r) => (array) $r)->all(),
            'suppliers' => DB::table('nha_cung_cap')->where('deleted', 0)->orderBy('ten')->get(['id', 'ma', 'ten'])->map(fn ($r) => (array) $r)->all(),
            'lots' => $lots,
            'work_orders' => DB::table('lenh')->where('deleted', 0)->orderByDesc('id')->limit(200)->get(['id', 'ma', 'muc_dich', 'trang_thai'])->map(fn ($r) => (array) $r)->all(),
        ]);
    }

    public function receive(Request $request): JsonResponse
    {
        $this->authorizeWarehouse();

        $data = $request->validate([
            'vat_tu_id' => ['required', 'integer'],
            'quy_cach_id' => ['nullable', 'integer'],
            'nha_cung_cap_id' => ['nullable', 'integer'],
            'so_luong' => ['required', 'numeric', 'min:0.001'],
            'don_gia' => ['nullable', 'numeric', 'min:0'],
            'vi_tri' => ['nullable', 'string', 'max:120'],
            'ngay_nhap' => ['nullable', 'date'],
            'dai_mm' => ['nullable', 'numeric', 'min:0'],
            'rong_mm' => ['nullable', 'numeric', 'min:0'],
            'day_mm' => ['nullable', 'numeric', 'min:0'],
            'so_tam' => ['nullable', 'integer', 'min:0'],
            'ghi_chu' => ['nullable', 'string', 'max:500'],
        ]);

        return response()->json(['data' => $this->service->receive($data, auth()->user())], 201);
    }

    public function issue(Request $request): JsonResponse
    {
        $this->authorizeWarehouse();

        $data = $request->validate([
            'lo_vat_tu_id' => ['required', 'integer'],
            'giu_vat_tu_id' => ['nullable', 'integer'],
            'so_luong' => ['required', 'numeric', 'min:0.001'],
            'lenh_id' => ['nullable', 'integer'],
            'ngay_gd' => ['nullable', 'date'],
            'ly_do' => ['nullable', 'string', 'max:255'],
            'doi_tuong' => ['nullable', 'string', 'max:150'],
            'ghi_chu' => ['nullable', 'string', 'max:500'],
        ]);

        return response()->json(['data' => $this->service->issue($data, auth()->user())]);
    }

    public function returnStock(Request $request): JsonResponse
    {
        $this->authorizeWarehouse();

        $data = $request->validate([
            'lo_vat_tu_id' => ['required', 'integer'],
            'so_luong' => ['required', 'numeric', 'min:0.001'],
            'lenh_id' => ['nullable', 'integer'],
            'ngay_gd' => ['nullable', 'date'],
            'ly_do' => ['nullable', 'string', 'max:255'],
            'ghi_chu' => ['nullable', 'string', 'max:500'],
        ]);

        return response()->json(['data' => $this->service->returnStock($data, auth()->user())]);
    }

    public function adjust(Request $request): JsonResponse
    {
        $this->authorizeWarehouse();

        $data = $request->validate([
            'lo_vat_tu_id' => ['required', 'integer'],
            'so_luong_thuc_te' => ['required', 'numeric', 'min:0'],
            'ly_do' => ['required', 'string', 'max:255'],
            'ngay_gd' => ['nullable', 'date'],
            'ghi_chu' => ['nullable', 'string', 'max:500'],
        ]);

        return response()->json(['data' => $this->service->adjust($data, auth()->user())]);
    }

    public function hold(Request $request): JsonResponse
    {
        $this->authorizeWarehouse();

        $data = $request->validate([
            'lenh_id' => ['required', 'integer'],
            'lo_vat_tu_id' => ['required', 'integer'],
            'so_luong_giu' => ['required', 'numeric', 'min:0.001'],
            'ngay_can' => ['nullable', 'date'],
            'ghi_chu' => ['nullable', 'string', 'max:500'],
        ]);

        return response()->json(['data' => $this->service->hold($data, auth()->user())], 201);
    }

    public function release(Request $request, int $id): JsonResponse
    {
        $this->authorizeWarehouse();

        $data = $request->validate([
            'ly_do' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json(['data' => $this->service->release(['id' => $id] + $data, auth()->user())]);
    }

    public function stocktakes(): JsonResponse
    {
        $this->authorizeWarehouse();

        return response()->json($this->service->stocktakes());
    }

    public function stocktake(int $id): JsonResponse
    {
        $this->authorizeWarehouse();

        return response()->json(['data' => $this->service->stocktakeDetail($id)]);
    }

    public function createStocktake(Request $request): JsonResponse
    {
        $this->authorizeWarehouse();

        $data = $request->validate([
            'ky' => ['nullable', 'string', 'max:40'],
            'ngay_kiem' => ['nullable', 'date'],
            'ghi_chu' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.lo_vat_tu_id' => ['required', 'integer'],
            'lines.*.so_luong_thuc_te' => ['required', 'numeric', 'min:0'],
            'lines.*.ly_do' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json(['data' => $this->service->createStocktake($data, auth()->user())], 201);
    }

    public function postStocktake(int $id): JsonResponse
    {
        $this->authorizeWarehouse();

        return response()->json(['data' => $this->service->postStocktake($id, auth()->user())]);
    }
}
