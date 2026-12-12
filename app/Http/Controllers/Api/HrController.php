<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\HrService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HrController extends Controller
{
    public function __construct(protected HrService $hr) {}

    public function stats(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->hr->stats($request->query('month') ?: null)]);
    }

    public function employees(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->hr->employees($request->query())]);
    }

    public function employeeDetail(int $id): JsonResponse
    {
        return response()->json(['data' => $this->hr->employeeDetail($id)]);
    }

    public function attendanceMonth(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->hr->attendanceMonth(
            $request->query('month') ?: null,
            $request->query('nhom_tho') ?: null
        )]);
    }

    public function attendanceDay(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->hr->attendanceDay(
            (string) ($request->query('date') ?: now()->toDateString()),
            $request->query('nhom_tho') ?: null
        )]);
    }

    public function saveAttendance(Request $request): JsonResponse
    {
        return $this->action($this->hr->saveAttendance($request->input('rows', []), $request->user()));
    }

    public function generateAttendance(Request $request): JsonResponse
    {
        return $this->action($this->hr->generateAttendance(
            (string) ($request->input('month') ?: now()->format('Y-m')),
            $request->user(),
            $request->input('nhom_tho') ?: null
        ));
    }

    public function payroll(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->hr->payroll(
            $request->query('month') ?: null,
            $request->query('nhom_tho') ?: null
        )]);
    }

    protected function action(array $result, int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => $result['message'] ?? null,
            'data' => $result,
        ], $status);
    }
}
