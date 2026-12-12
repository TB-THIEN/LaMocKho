<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\FinanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinanceController extends Controller
{
    public function __construct(protected FinanceService $finance) {}

    public function stats(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->finance->stats($request->query('thang'))]);
    }

    public function lookups(): JsonResponse
    {
        return response()->json(['data' => $this->finance->lookups()]);
    }

    public function costs(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->finance->costs($request->query())]);
    }

    public function costDetail(int $id): JsonResponse
    {
        return response()->json(['data' => $this->finance->costDetail($id)]);
    }

    public function storeCost(Request $request): JsonResponse
    {
        return $this->action($this->finance->saveCost($request->all(), $request->user()), 201);
    }

    public function updateCost(Request $request, int $id): JsonResponse
    {
        return $this->action($this->finance->saveCost($request->all(), $request->user(), $id));
    }

    public function deleteCost(Request $request, int $id): JsonResponse
    {
        return $this->action($this->finance->deleteCost($id, $request->user()));
    }

    public function submitCost(Request $request, int $id): JsonResponse
    {
        return $this->action($this->finance->submitCost($id, $request->user()));
    }

    public function approveCost(Request $request, int $id): JsonResponse
    {
        return $this->action($this->finance->approveCost($id, $request->user()));
    }

    public function rejectCost(Request $request, int $id): JsonResponse
    {
        return $this->action($this->finance->rejectCost($id, $request->all(), $request->user()));
    }

    public function allocateCost(Request $request, int $id): JsonResponse
    {
        return $this->action($this->finance->allocateCost($id, (array) $request->input('rows', []), $request->user()));
    }

    public function periods(): JsonResponse
    {
        return response()->json(['data' => ['rows' => $this->finance->lookups()['periods']]]);
    }

    public function closePeriod(Request $request, int $id): JsonResponse
    {
        return $this->action($this->finance->closePeriod($id, $request->user()));
    }

    public function reopenPeriod(Request $request, int $id): JsonResponse
    {
        return $this->action($this->finance->reopenPeriod($id, $request->user()));
    }

    public function kpi(): JsonResponse
    {
        return response()->json(['data' => ['rows' => $this->finance->kpiRows()]]);
    }

    protected function action(array $result, int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => $result['message'] ?? null,
            'data' => $result,
        ], $status);
    }
}
