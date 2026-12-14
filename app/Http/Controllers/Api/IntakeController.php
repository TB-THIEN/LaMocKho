<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\IntakeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IntakeController extends Controller
{
    public function __construct(protected IntakeService $intake) {}

    public function stats(): JsonResponse
    {
        return response()->json(['data' => $this->intake->stats()]);
    }

    public function lookups(): JsonResponse
    {
        return response()->json(['data' => $this->intake->lookups()]);
    }

    public function policies(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->intake->policies($request->query())]);
    }

    public function storePolicy(Request $request): JsonResponse
    {
        return $this->action($this->intake->savePolicy($request->all(), $request->user()), 201);
    }

    public function updatePolicy(Request $request, int $id): JsonResponse
    {
        return $this->action($this->intake->savePolicy($request->all(), $request->user(), $id));
    }

    public function deletePolicy(Request $request, int $id): JsonResponse
    {
        return $this->action($this->intake->deletePolicy($id, $request->user()));
    }

    public function cases(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->intake->cases($request->query())]);
    }

    public function caseDetail(int $id): JsonResponse
    {
        return response()->json(['data' => $this->intake->caseDetail($id)]);
    }

    public function storeCase(Request $request): JsonResponse
    {
        return $this->action($this->intake->saveCase($request->all(), $request->user()), 201);
    }

    public function updateCase(Request $request, int $id): JsonResponse
    {
        return $this->action($this->intake->saveCase($request->all(), $request->user(), $id));
    }

    public function submitCase(Request $request, int $id): JsonResponse
    {
        return $this->action($this->intake->submitCase($id, $request->user()));
    }

    public function evaluateCase(int $id): JsonResponse
    {
        return response()->json(['data' => $this->intake->evaluateCase($id)]);
    }

    public function approveCase(Request $request, int $id): JsonResponse
    {
        return $this->action($this->intake->approveCase($id, $request->all(), $request->user()));
    }

    public function returnCase(Request $request, int $id): JsonResponse
    {
        return $this->action($this->intake->returnCase($id, $request->all(), $request->user()));
    }

    public function rejectCase(Request $request, int $id): JsonResponse
    {
        return $this->action($this->intake->rejectCase($id, $request->all(), $request->user()));
    }

    public function reviseCase(Request $request, int $id): JsonResponse
    {
        return $this->action($this->intake->reviseCase($id, $request->all(), $request->user()));
    }

    public function deleteCase(Request $request, int $id): JsonResponse
    {
        return $this->action($this->intake->deleteCase($id, $request->user()));
    }

    public function commitments(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->intake->commitments($request->query())]);
    }

    public function storeCommitment(Request $request): JsonResponse
    {
        return $this->action($this->intake->saveCommitment($request->all(), $request->user()), 201);
    }

    public function updateCommitment(Request $request, int $id): JsonResponse
    {
        return $this->action($this->intake->saveCommitment($request->all(), $request->user(), $id));
    }

    public function confirmCommitment(Request $request, int $id): JsonResponse
    {
        return $this->action($this->intake->confirmCommitment($id, $request->user()));
    }

    public function deleteCommitment(Request $request, int $id): JsonResponse
    {
        return $this->action($this->intake->deleteCommitment($id, $request->user()));
    }

    protected function action(array $result, int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => $result['message'] ?? null,
            'data' => $result,
        ], $status);
    }
}
