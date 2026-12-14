<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ApsMesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApsMesController extends Controller
{
    public function __construct(protected ApsMesService $aps) {}

    public function stats(): JsonResponse
    {
        return response()->json(['data' => $this->aps->stats()]);
    }

    public function lookups(): JsonResponse
    {
        return response()->json(['data' => $this->aps->lookups()]);
    }

    public function routings(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->aps->routings($request->query())]);
    }

    public function storeRouting(Request $request): JsonResponse
    {
        return $this->action($this->aps->saveRouting($request->all(), $request->user()), 201);
    }

    public function updateRouting(Request $request, int $id): JsonResponse
    {
        return $this->action($this->aps->saveRouting($request->all(), $request->user(), $id));
    }

    public function deleteRouting(Request $request, int $id): JsonResponse
    {
        return $this->action($this->aps->deleteRouting($id, $request->user()));
    }

    public function priorities(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->aps->priorities($request->query())]);
    }

    public function storePriority(Request $request): JsonResponse
    {
        return $this->action($this->aps->savePriority($request->all(), $request->user()), 201);
    }

    public function updatePriority(Request $request, int $id): JsonResponse
    {
        return $this->action($this->aps->savePriority($request->all(), $request->user(), $id));
    }

    public function deletePriority(Request $request, int $id): JsonResponse
    {
        return $this->action($this->aps->deletePriority($id, $request->user()));
    }

    public function schedules(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->aps->schedules($request->query())]);
    }

    public function scheduleDetail(int $id): JsonResponse
    {
        return response()->json(['data' => $this->aps->scheduleDetail($id)]);
    }

    public function generateSchedule(Request $request): JsonResponse
    {
        return $this->action($this->aps->generateSchedule($request->all(), $request->user()), 201);
    }

    public function submitSchedule(Request $request, int $id): JsonResponse
    {
        return $this->action($this->aps->submitSchedule($id, $request->user()));
    }

    public function approveSchedule(Request $request, int $id): JsonResponse
    {
        return $this->action($this->aps->approveSchedule($id, $request->all(), $request->user()));
    }

    public function reviseSchedule(Request $request, int $id): JsonResponse
    {
        return $this->action($this->aps->reviseSchedule($id, $request->all(), $request->user()));
    }

    public function deleteSchedule(Request $request, int $id): JsonResponse
    {
        return $this->action($this->aps->deleteSchedule($id, $request->user()));
    }

    public function commitments(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->aps->commitments($request->query())]);
    }

    public function storeCommitment(Request $request): JsonResponse
    {
        return $this->action($this->aps->saveCommitment($request->all(), $request->user()), 201);
    }

    public function updateCommitment(Request $request, int $id): JsonResponse
    {
        return $this->action($this->aps->saveCommitment($request->all(), $request->user(), $id));
    }

    public function approveCommitment(Request $request, int $id): JsonResponse
    {
        return $this->action($this->aps->approveCommitment($id, $request->all(), $request->user()));
    }

    public function tasks(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->aps->tasks($request->query())]);
    }

    public function storeTask(Request $request): JsonResponse
    {
        return $this->action($this->aps->saveTask($request->all(), $request->user()), 201);
    }

    public function updateTask(Request $request, int $id): JsonResponse
    {
        return $this->action($this->aps->saveTask($request->all(), $request->user(), $id));
    }

    public function logs(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->aps->logs($request->query())]);
    }

    public function storeLog(Request $request): JsonResponse
    {
        return $this->action($this->aps->addLog($request->all(), $request->user()), 201);
    }

    public function confirmLog(Request $request, int $id): JsonResponse
    {
        return $this->action($this->aps->confirmLog($id, $request->user()));
    }

    public function reviseLog(Request $request, int $id): JsonResponse
    {
        return $this->action($this->aps->reviseLog($id, $request->all(), $request->user()));
    }

    public function issues(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->aps->issues($request->query())]);
    }

    public function storeIssue(Request $request): JsonResponse
    {
        return $this->action($this->aps->addIssue($request->all(), $request->user()), 201);
    }

    public function resolveIssue(Request $request, int $id): JsonResponse
    {
        return $this->action($this->aps->resolveIssue($id, $request->user()));
    }

    public function workerView(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->aps->workerView($request->query())]);
    }

    protected function action(array $result, int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => $result['message'] ?? null,
            'data' => $result,
        ], $status);
    }
}
