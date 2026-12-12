<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\EvaluationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EvaluationController extends Controller
{
    public function __construct(protected EvaluationService $evaluation) {}

    public function stats(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->evaluation->stats($request->query('ky'), $request->user())]);
    }

    public function lookups(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->evaluation->lookups($request->user())]);
    }

    public function definitions(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->evaluation->definitions($request->query(), $request->user())]);
    }

    public function definitionDetail(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->evaluation->definitionDetail($id, $request->user())]);
    }

    public function storeDefinition(Request $request): JsonResponse
    {
        return $this->action($this->evaluation->saveDefinition($request->all(), $request->user()), 201);
    }

    public function updateDefinition(Request $request, int $id): JsonResponse
    {
        return $this->action($this->evaluation->saveDefinition($request->all(), $request->user(), $id));
    }

    public function deleteDefinition(Request $request, int $id): JsonResponse
    {
        return $this->action($this->evaluation->deleteDefinition($id, $request->user()));
    }

    public function snapshots(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->evaluation->snapshots($request->query(), $request->user())]);
    }

    public function compute(Request $request): JsonResponse
    {
        return $this->action($this->evaluation->computeSnapshots($request->all(), $request->user()), 201);
    }

    public function snapshotDetail(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->evaluation->snapshotDetail($id, $request->user())]);
    }

    public function lock(Request $request, int $id): JsonResponse
    {
        return $this->action($this->evaluation->lockSnapshot($id, $request->user()));
    }

    public function unlock(Request $request, int $id): JsonResponse
    {
        return $this->action($this->evaluation->unlockSnapshot($id, $request->user()));
    }

    public function improvements(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->evaluation->improvements($request->query(), $request->user())]);
    }

    public function storeImprovement(Request $request): JsonResponse
    {
        return $this->action($this->evaluation->addImprovement($request->all(), $request->user()), 201);
    }

    public function updateImprovement(Request $request, int $id): JsonResponse
    {
        return $this->action($this->evaluation->updateImprovement($id, $request->all(), $request->user()));
    }

    public function deleteImprovement(Request $request, int $id): JsonResponse
    {
        return $this->action($this->evaluation->deleteImprovement($id, $request->user()));
    }

    public function notes(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->evaluation->notes($request->query(), $request->user())]);
    }

    public function storeNote(Request $request): JsonResponse
    {
        return $this->action($this->evaluation->addNote($request->all(), $request->user()), 201);
    }

    public function deleteNote(Request $request, int $id): JsonResponse
    {
        return $this->action($this->evaluation->deleteNote($id, $request->user()));
    }

    public function analysis(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->evaluation->analysis($request->query(), $request->user())]);
    }

    protected function action(array $result, int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => $result['message'] ?? null,
            'data' => $result,
        ], $status);
    }
}
