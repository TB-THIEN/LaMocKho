<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(protected OrderService $orders) {}

    public function stats(): JsonResponse
    {
        return response()->json(['data' => $this->orders->stats()]);
    }

    public function requests(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->orders->requests($request->query())]);
    }

    public function requestDetail(int $id): JsonResponse
    {
        return response()->json(['data' => $this->orders->requestDetail($id)]);
    }

    public function confirmRequest(Request $request, int $id): JsonResponse
    {
        return $this->action($this->orders->confirmRequest($id, $request->user()));
    }

    public function convertRequest(Request $request, int $id): JsonResponse
    {
        return $this->action($this->orders->convertRequest($id, $request->all(), $request->user()), 201);
    }

    public function orders(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->orders->orders($request->query())]);
    }

    public function orderDetail(int $id): JsonResponse
    {
        return response()->json(['data' => $this->orders->orderDetail($id)]);
    }

    public function setOrderStatus(Request $request, int $id): JsonResponse
    {
        return $this->action($this->orders->setOrderStatus($id, (string) $request->input('trang_thai'), $request->user()));
    }

    public function convertOrder(Request $request, int $id): JsonResponse
    {
        return $this->action($this->orders->convertOrder($id, $request->all(), $request->user()), 201);
    }

    public function workOrders(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->orders->workOrders($request->query())]);
    }

    public function workOrderDetail(int $id): JsonResponse
    {
        return response()->json(['data' => $this->orders->workOrderDetail($id)]);
    }

    public function generateRequirements(Request $request, int $id): JsonResponse
    {
        $result = $this->orders->generateRequirements($id, $request->user());

        return response()->json(['message' => 'Đã tính lại nhu cầu vật tư và công.', 'data' => $result]);
    }

    public function setWorkStatus(Request $request, int $id): JsonResponse
    {
        return $this->action($this->orders->setWorkStatus($id, (string) $request->input('trang_thai'), $request->user()));
    }

    public function updateAllocation(Request $request): JsonResponse
    {
        return $this->action($this->orders->updateAllocation($request->all(), $request->user()));
    }

    public function proposePrice(Request $request): JsonResponse
    {
        return $this->action($this->orders->proposePrice($request->all(), $request->user()), 201);
    }

    public function approvePrice(Request $request, int $id): JsonResponse
    {
        return $this->action($this->orders->approvePrice($id, $request->all(), $request->user()));
    }

    public function lookups(): JsonResponse
    {
        return response()->json(['data' => $this->orders->lookups()]);
    }

    protected function action(array $result, int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => $result['message'] ?? null,
            'data' => $result,
        ], $status);
    }
}
