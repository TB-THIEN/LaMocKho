<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\OrderFlowService;
use App\Support\Lamoc;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderFlowController extends Controller
{
    public function __construct(protected OrderFlowService $service) {}

    protected function authorizeFlow(): void
    {
        abort_unless(Lamoc::canModule(auth()->user(), 'don-hang'), 403, 'Bạn không có quyền truy cập quy trình đơn hàng.');
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeFlow();

        return response()->json(['data' => [
            'stats' => $this->service->stats(),
            'board' => $this->service->board($request->query()),
        ]]);
    }

    public function lookups(): JsonResponse
    {
        $this->authorizeFlow();

        return response()->json(['data' => $this->service->lookups()]);
    }

    public function kpi(Request $request): JsonResponse
    {
        $this->authorizeFlow();

        return response()->json(['data' => $this->service->kpis($request->query())]);
    }

    public function show(int $id): JsonResponse
    {
        $this->authorizeFlow();

        return response()->json(['data' => $this->service->detail($id)]);
    }

    public function setComplexity(Request $request, int $id): JsonResponse
    {
        $this->authorizeFlow();
        $data = $request->validate([
            'muc_do_phuc_tap' => ['required', 'string', 'max:20'],
        ]);

        return $this->action($this->service->setComplexity($id, $data['muc_do_phuc_tap'], $request->user()));
    }

    public function setStage(Request $request, int $id): JsonResponse
    {
        $this->authorizeFlow();
        $data = $request->validate([
            'giai_doan' => ['required', 'integer', 'between:1,9'],
            'ly_do' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->action($this->service->setStage($id, (int) $data['giai_doan'], $request->user(), $data['ly_do'] ?? null));
    }

    public function setGate(Request $request, int $id): JsonResponse
    {
        $this->authorizeFlow();
        $data = $request->validate([
            'ma_cg' => ['required', 'string', 'max:10'],
            'trang_thai' => ['required', 'string', 'max:20'],
            'du_lieu' => ['nullable', 'array'],
            'ghi_chu' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->action($this->service->setGate(
            $id,
            strtoupper($data['ma_cg']),
            $data['trang_thai'],
            $data['du_lieu'] ?? [],
            $request->user(),
            $data['ghi_chu'] ?? null
        ));
    }

    public function supplyDecision(Request $request, int $id, int $lineId): JsonResponse
    {
        $this->authorizeFlow();
        $data = $request->validate([
            'phuong_an' => ['required', 'string', 'max:20'],
            'nha_cung_cap_id' => ['nullable', 'integer'],
            'chi_phi_ke_hoach' => ['nullable', 'numeric', 'min:0'],
            'ngay_cam_ket' => ['nullable', 'date'],
            'ly_do' => ['nullable', 'string', 'max:500'],
            'diem' => ['nullable', 'array'],
            'diem.*' => ['numeric', 'between:0,10'],
        ]);

        return $this->action($this->service->supplyDecision($id, $lineId, $data, $request->user()));
    }

    public function reserve(Request $request, int $id, int $lineId): JsonResponse
    {
        $this->authorizeFlow();
        $data = $request->validate([
            'so_luong' => ['required', 'numeric', 'min:0.001'],
            'ton_thanh_pham_id' => ['nullable', 'integer'],
            'ghi_chu' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->action($this->service->reserve($id, $lineId, $data, $request->user()), 201);
    }

    public function releaseHold(Request $request, int $holdId): JsonResponse
    {
        $this->authorizeFlow();

        return $this->action($this->service->releaseHold($holdId, $request->user()));
    }

    public function createHandover(Request $request, int $id): JsonResponse
    {
        $this->authorizeFlow();
        $data = $request->validate([
            'nhom_th' => ['required', 'string', 'max:10'],
            'tieu_de' => ['nullable', 'string', 'max:180'],
            'nguoi_tiep_nhan_id' => ['nullable', 'integer'],
            'thoi_han_phan_hoi' => ['nullable', 'date'],
            'noi_dung' => ['nullable', 'array'],
            'yeu_cau_dac_biet' => ['nullable', 'string', 'max:500'],
            'khong_co_hinh_anh' => ['nullable', 'boolean'],
            'ghi_chu' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->action($this->service->createHandover($id, $data, $request->user()), 201);
    }

    public function respondHandover(Request $request, int $handoverId): JsonResponse
    {
        $this->authorizeFlow();
        $data = $request->validate([
            'hanh_dong' => ['required', 'string', 'in:tiep_nhan,bo_sung,tu_choi,dong'],
            'phan_hoi' => ['nullable', 'string', 'max:2000'],
            'ghi_chu' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->action($this->service->respondHandover(
            $handoverId,
            $data['hanh_dong'],
            $data,
            $request->user()
        ));
    }

    public function recordPayment(Request $request, int $id): JsonResponse
    {
        $this->authorizeFlow();
        $data = $request->validate([
            'loai' => ['nullable', 'string', 'max:30'],
            'so_tien' => ['required', 'numeric', 'min:0.01'],
            'phuong_thuc' => ['nullable', 'string', 'max:30'],
            'thoi_diem' => ['nullable', 'date'],
            'minh_chung' => ['nullable', 'string', 'max:255'],
            'ghi_chu' => ['nullable', 'string', 'max:500'],
            'xac_nhan_ngay' => ['nullable', 'boolean'],
        ]);

        return $this->action($this->service->recordPayment($id, $data, $request->user()), 201);
    }

    public function confirmPayment(Request $request, int $paymentId): JsonResponse
    {
        $this->authorizeFlow();
        $data = $request->validate([
            'dong_y' => ['nullable', 'boolean'],
            'ly_do' => ['nullable', 'string', 'max:500'],
            'ghi_chu' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->action($this->service->confirmPayment(
            $paymentId,
            (bool) ($data['dong_y'] ?? true),
            $data,
            $request->user()
        ));
    }

    public function recordDelivery(Request $request, int $id): JsonResponse
    {
        $this->authorizeFlow();
        $data = $request->validate([
            'ngay_giao' => ['nullable', 'date'],
            'hinh_thuc' => ['nullable', 'string', 'max:30'],
            'nguoi_nhan' => ['nullable', 'string', 'max:150'],
            'minh_chung' => ['nullable', 'string', 'max:255'],
            'ghi_chu' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.don_hang_san_pham_id' => ['required', 'integer'],
            'items.*.so_luong' => ['required', 'numeric', 'min:0.001'],
        ]);

        return $this->action($this->service->recordDelivery($id, $data, $request->user()), 201);
    }

    public function recordAcceptance(Request $request, int $deliveryId): JsonResponse
    {
        $this->authorizeFlow();
        $data = $request->validate([
            'ket_qua' => ['required', 'string', 'in:DAT,KHONG_DAT'],
            'ghi_chu' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->action($this->service->recordAcceptance(
            $deliveryId,
            $data['ket_qua'],
            $data,
            $request->user()
        ));
    }

    public function afterSales(Request $request, int $id): JsonResponse
    {
        $this->authorizeFlow();
        $data = $request->validate([
            'loai' => ['nullable', 'string', 'in:DOI_TRA,BAO_HANH'],
            'nhom_nguyen_nhan' => ['required', 'string', 'max:40'],
            'san_pham_id' => ['nullable', 'integer'],
            'tieu_de' => ['required', 'string', 'max:180'],
            'mo_ta' => ['nullable', 'string', 'max:500'],
            'hien_trang' => ['nullable', 'string', 'max:500'],
            'bang_chung' => ['nullable', 'string', 'max:500'],
            'ben_yeu_cau' => ['nullable', 'string', 'max:150'],
            'ngay_tiep_nhan' => ['nullable', 'date'],
            'han_xu_ly' => ['nullable', 'date'],
            'chi_phi_uoc_tinh' => ['nullable', 'numeric', 'min:0'],
            'is_thu_phi' => ['nullable', 'boolean'],
            'gia_thu' => ['nullable', 'numeric', 'min:0'],
            'nguoi_phu_trach_id' => ['nullable', 'integer'],
            'muc_do' => ['nullable', 'string', 'max:30'],
            'ket_luan' => ['nullable', 'string', 'max:500'],
            'ghi_chu' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->action($this->service->afterSales($id, $data, $request->user()), 201);
    }

    protected function action(array $result, int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => $result['message'] ?? null,
            'data' => $result,
        ], $status);
    }
}
