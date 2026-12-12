<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PlanningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlanningController extends Controller
{
    public function __construct(protected PlanningService $planning) {}

    public function stats(): JsonResponse
    {
        return response()->json(['data' => $this->planning->stats()]);
    }

    public function board(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->planning->board(
            (string) $request->query('from', ''),
            (string) $request->query('to', ''),
            $request->query('nhom_tho') ?: null
        )]);
    }

    public function schedule(Request $request): JsonResponse
    {
        [$from, $to] = [
            $request->query('from') ?: now()->startOfWeek()->toDateString(),
            $request->query('to') ?: now()->endOfWeek()->toDateString(),
        ];

        return response()->json([
            'data' => [
                'rows' => $this->planning->scheduleRows($from, $to, $request->query('nhom_tho') ?: null),
                'from' => $from,
                'to' => $to,
            ],
        ]);
    }

    public function storeSchedule(Request $request): JsonResponse
    {
        $result = $this->planning->createSchedule($request->all(), $request->user());

        return response()->json([
            'message' => 'Đã xếp lịch sản xuất.',
            'data' => $result,
        ], 201);
    }

    public function updateSchedule(Request $request, int $id): JsonResponse
    {
        $result = $this->planning->updateSchedule($id, $request->all(), $request->user());

        return response()->json(['message' => 'Đã cập nhật dòng lịch.', 'data' => $result]);
    }

    public function deleteSchedule(Request $request, int $id): JsonResponse
    {
        return $this->action($this->planning->deleteSchedule($id, $request->user()));
    }

    public function bulkCapacity(Request $request): JsonResponse
    {
        return $this->action($this->planning->bulkCapacity($request->all(), $request->user()));
    }

    public function worklogs(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->planning->worklogs($request->query())]);
    }

    public function storeWorklog(Request $request): JsonResponse
    {
        return $this->action($this->planning->createWorklog($request->all(), $request->user()), 201);
    }

    public function updateWorklog(Request $request, int $id): JsonResponse
    {
        return $this->action($this->planning->updateWorklog($id, $request->all(), $request->user()));
    }

    public function deleteWorklog(Request $request, int $id): JsonResponse
    {
        return $this->action($this->planning->deleteWorklog($id, $request->user()));
    }

    public function lookups(): JsonResponse
    {
        return response()->json(['data' => $this->planning->lookups()]);
    }

    public function planLenh(Request $request, int $id): JsonResponse
    {
        $result = $this->planning->planLenh($id, $request->user(), true);

        return response()->json([
            'message' => 'Đã xếp lịch cho lệnh.',
            'data' => $result,
        ]);
    }

    protected function action(array $result, int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => $result['message'] ?? null,
            'data' => $result,
        ], $status);
    }
}
