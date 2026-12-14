<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WarrantyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WarrantyController extends Controller
{
    public function __construct(protected WarrantyService $warranty) {}

    public function stats(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->warranty->stats($request->query('thang'))]);
    }

    public function lookups(): JsonResponse
    {
        return response()->json(['data' => $this->warranty->lookups()]);
    }

    public function cases(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->warranty->cases($request->query())]);
    }

    public function reworks(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->warranty->reworks($request->query())]);
    }

    public function caseDetail(int $id): JsonResponse
    {
        return response()->json(['data' => $this->warranty->caseDetail($id)]);
    }

    public function storeCase(Request $request): JsonResponse
    {
        return $this->action($this->warranty->saveCase($request->all(), $request->user()), 201);
    }

    public function updateCase(Request $request, int $id): JsonResponse
    {
        return $this->action($this->warranty->saveCase($request->all(), $request->user(), $id));
    }

    public function addCause(Request $request, int $id): JsonResponse
    {
        return $this->action($this->warranty->addCause($id, $request->all(), $request->user()), 201);
    }

    public function deleteCause(Request $request, int $id): JsonResponse
    {
        return $this->action($this->warranty->deleteCause($id, $request->user()));
    }

    public function addAllocation(Request $request, int $id): JsonResponse
    {
        return $this->action($this->warranty->addAllocation($id, $request->all(), $request->user()), 201);
    }

    public function deleteAllocation(Request $request, int $id): JsonResponse
    {
        return $this->action($this->warranty->deleteAllocation($id, $request->user()));
    }

    public function submit(Request $request, int $id): JsonResponse
    {
        return $this->action($this->warranty->submit($id, $request->user()));
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        return $this->action($this->warranty->approve($id, $request->all(), $request->user()));
    }

    public function returnCase(Request $request, int $id): JsonResponse
    {
        return $this->action($this->warranty->returnForAssessment($id, $request->all(), $request->user()));
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        return $this->action($this->warranty->reject($id, $request->all(), $request->user()));
    }

    public function addRework(Request $request, int $id): JsonResponse
    {
        return $this->action($this->warranty->addRework($id, $request->all(), $request->user()), 201);
    }

    public function updateRework(Request $request, int $id): JsonResponse
    {
        return $this->action($this->warranty->updateRework($id, $request->all(), $request->user()));
    }

    public function finish(Request $request, int $id): JsonResponse
    {
        return $this->action($this->warranty->finish($id, $request->all(), $request->user()));
    }

    public function close(Request $request, int $id): JsonResponse
    {
        return $this->action($this->warranty->close($id, $request->user()));
    }

    protected function action(array $result, int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => $result['message'] ?? null,
            'data' => $result,
        ], $status);
    }
}
