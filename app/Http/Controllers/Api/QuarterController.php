<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\QuarterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QuarterController extends Controller
{
    public function __construct(protected QuarterService $quarter) {}

    public function stats(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->quarter->stats(
            $request->filled('ky_id') ? (int) $request->query('ky_id') : null,
            $request->user()
        )]);
    }

    public function lookups(): JsonResponse
    {
        return response()->json(['data' => $this->quarter->lookups()]);
    }

    public function periods(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->quarter->periods($request->query())]);
    }

    public function storePeriod(Request $request): JsonResponse
    {
        return $this->action($this->quarter->savePeriod($request->all(), $request->user()), 201);
    }

    public function updatePeriod(Request $request, int $id): JsonResponse
    {
        return $this->action($this->quarter->savePeriod($request->all(), $request->user(), $id));
    }

    public function closePeriod(Request $request, int $id): JsonResponse
    {
        return $this->action($this->quarter->closePeriod($id, $request->all(), $request->user()));
    }

    public function reopenPeriod(Request $request, int $id): JsonResponse
    {
        return $this->action($this->quarter->reopenPeriod($id, $request->all(), $request->user()));
    }

    public function results(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->quarter->results($request->query())]);
    }

    public function storeResult(Request $request): JsonResponse
    {
        return $this->action($this->quarter->saveResult($request->all(), $request->user()), 201);
    }

    public function updateResult(Request $request, int $id): JsonResponse
    {
        return $this->action($this->quarter->saveResult($request->all(), $request->user(), $id));
    }

    public function deleteResult(Request $request, int $id): JsonResponse
    {
        return $this->action($this->quarter->deleteResult($id, $request->user()));
    }

    public function forecasts(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->quarter->forecasts($request->query())]);
    }

    public function storeForecast(Request $request): JsonResponse
    {
        return $this->action($this->quarter->saveForecast($request->all(), $request->user()), 201);
    }

    public function updateForecast(Request $request, int $id): JsonResponse
    {
        return $this->action($this->quarter->saveForecast($request->all(), $request->user(), $id));
    }

    public function carryForward(Request $request, int $id): JsonResponse
    {
        return $this->action($this->quarter->carryForward($id, $request->all(), $request->user()));
    }

    public function convertForecast(Request $request, int $id): JsonResponse
    {
        return $this->action($this->quarter->convertForecast($id, $request->all(), $request->user()));
    }

    public function deleteForecast(Request $request, int $id): JsonResponse
    {
        return $this->action($this->quarter->deleteForecast($id, $request->user()));
    }

    public function scenarios(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->quarter->scenarios($request->query())]);
    }

    public function computeScenario(Request $request): JsonResponse
    {
        return $this->action($this->quarter->computeScenario($request->all(), $request->user()), 201);
    }

    public function deleteScenario(Request $request, int $id): JsonResponse
    {
        return $this->action($this->quarter->deleteScenario($id, $request->user()));
    }

    public function analysis(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->quarter->analysis($id, $request->user())]);
    }

    protected function action(array $result, int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => $result['message'] ?? null,
            'data' => $result,
        ], $status);
    }
}
