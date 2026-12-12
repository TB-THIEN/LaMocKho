<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MrpService;
use App\Support\Lamoc;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MrpController extends Controller
{
    public function __construct(protected MrpService $service) {}

    protected function authorizeMrp(): void
    {
        abort_unless(Lamoc::canModule(auth()->user(), 'mua-hang'), 403, 'Bạn không có quyền truy cập hoạch định MRP.');
    }

    public function runs(): JsonResponse
    {
        $this->authorizeMrp();

        return response()->json($this->service->runs());
    }

    public function run(Request $request): JsonResponse
    {
        $this->authorizeMrp();

        $data = $request->validate([
            'pham_vi' => ['nullable', 'string', 'max:120'],
            'nguon' => ['nullable', 'string', 'max:40'],
            'buffer_days' => ['nullable', 'integer', 'min:0', 'max:60'],
            'demands' => ['required', 'array', 'min:1'],
            'demands.*.phien_ban_id' => ['required', 'integer'],
            'demands.*.so_luong' => ['required', 'numeric', 'min:0.001'],
            'demands.*.ngay_can' => ['required', 'date'],
        ]);

        return response()->json(['data' => $this->service->run($data, auth()->user())], 201);
    }

    public function show(int $id): JsonResponse
    {
        $this->authorizeMrp();

        return response()->json([
            'data' => [
                'dot' => $this->service->dot($id),
                'lines' => $this->service->lines($id)['rows'],
            ],
        ]);
    }

    public function versions(): JsonResponse
    {
        $this->authorizeMrp();

        $rows = DB::table('phien_ban as pb')
            ->join('bien_the as bt', 'pb.bien_the_id', '=', 'bt.id')
            ->join('san_pham as sp', 'bt.san_pham_id', '=', 'sp.id')
            ->where('pb.deleted', 0)
            ->where('pb.trang_thai', 'DA_DUYET')
            ->where('pb.khoa_snapshot', 1)
            ->select('pb.id', 'pb.ma', 'pb.ten', 'pb.so_luong_lo', 'bt.ma as bien_the_ma', 'bt.ten as bien_the_ten', 'sp.ma as san_pham_ma', 'sp.ten as san_pham_ten')
            ->selectSub(
                DB::table('dinh_muc_nvl')->selectRaw('count(*)')->whereColumn('dinh_muc_nvl.phien_ban_id', 'pb.id')->where('dinh_muc_nvl.deleted', 0),
                'so_bom'
            )
            ->orderBy('sp.ten')
            ->orderByDesc('pb.id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        return response()->json(['rows' => $rows]);
    }

    public function requests(): JsonResponse
    {
        $this->authorizeMrp();

        return response()->json($this->service->requests());
    }

    public function requestDetail(int $id): JsonResponse
    {
        $this->authorizeMrp();

        return response()->json(['data' => $this->service->requestDetail($id)]);
    }

    public function createRequest(Request $request): JsonResponse
    {
        $this->authorizeMrp();

        $data = $request->validate([
            'mrp_dot_id' => ['required', 'integer'],
            'line_ids' => ['nullable', 'array'],
            'line_ids.*' => ['integer'],
            'ghi_chu' => ['nullable', 'string', 'max:500'],
        ]);

        return response()->json(['data' => $this->service->createRequest($data, auth()->user())], 201);
    }

    public function approveRequest(int $id): JsonResponse
    {
        $this->authorizeMrp();

        return response()->json(['data' => $this->service->approveRequest($id, auth()->user())]);
    }

    public function rejectRequest(Request $request, int $id): JsonResponse
    {
        $this->authorizeMrp();

        $data = $request->validate([
            'ly_do' => ['required', 'string', 'max:500'],
        ]);

        return response()->json(['data' => $this->service->rejectRequest($id, $data['ly_do'], auth()->user())]);
    }

    public function createOrders(int $id): JsonResponse
    {
        $this->authorizeMrp();

        return response()->json(['data' => $this->service->createOrders($id, auth()->user())], 201);
    }

    public function orders(): JsonResponse
    {
        $this->authorizeMrp();

        return response()->json($this->service->orders());
    }

    public function orderDetail(int $id): JsonResponse
    {
        $this->authorizeMrp();

        return response()->json(['data' => $this->service->orderDetail($id)]);
    }

    public function approveOrder(int $id): JsonResponse
    {
        $this->authorizeMrp();

        return response()->json(['data' => $this->service->approveOrder($id, auth()->user())]);
    }

    public function receiveOrderLine(Request $request, int $lineId): JsonResponse
    {
        $this->authorizeMrp();

        $data = $request->validate([
            'so_luong' => ['required', 'numeric', 'min:0.001'],
            'vi_tri' => ['nullable', 'string', 'max:120'],
            'ngay_nhap' => ['nullable', 'date'],
            'dai_mm' => ['nullable', 'numeric', 'min:0'],
            'rong_mm' => ['nullable', 'numeric', 'min:0'],
            'day_mm' => ['nullable', 'numeric', 'min:0'],
            'so_tam' => ['nullable', 'integer', 'min:0'],
            'ghi_chu' => ['nullable', 'string', 'max:500'],
        ]);

        return response()->json(['data' => $this->service->receiveOrderLine($lineId, $data, auth()->user())], 201);
    }
}
