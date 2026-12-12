<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\QualityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QualityController extends Controller
{
    public function __construct(protected QualityService $quality) {}

    public function stats(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->quality->stats($request->query('thang'))]);
    }

    public function lookups(): JsonResponse
    {
        return response()->json(['data' => $this->quality->lookups()]);
    }

    public function inspections(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->quality->inspections($request->query())]);
    }

    public function inspectionDetail(int $id): JsonResponse
    {
        return response()->json(['data' => $this->quality->inspectionDetail($id)]);
    }

    public function storeInspection(Request $request): JsonResponse
    {
        return $this->action($this->quality->saveInspection($request->all(), $request->user()), 201);
    }

    public function updateInspection(Request $request, int $id): JsonResponse
    {
        return $this->action($this->quality->saveInspection($request->all(), $request->user(), $id));
    }

    public function addDefect(Request $request, int $id): JsonResponse
    {
        return $this->action($this->quality->addDefect($id, $request->all(), $request->user()), 201);
    }

    public function deleteDefect(Request $request, int $id): JsonResponse
    {
        return $this->action($this->quality->deleteDefect($id, $request->user()));
    }

    public function deliveries(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->quality->deliveries($request->query())]);
    }

    public function deliveryDetail(int $id): JsonResponse
    {
        return response()->json(['data' => $this->quality->deliveryDetail($id)]);
    }

    public function storeDelivery(Request $request): JsonResponse
    {
        return $this->action($this->quality->createDelivery($request->all(), $request->user()), 201);
    }

    public function acceptDelivery(Request $request, int $id): JsonResponse
    {
        return $this->action($this->quality->acceptDelivery($id, $request->all(), $request->user()));
    }

    public function incidents(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->quality->incidents($request->query())]);
    }

    public function incidentDetail(int $id): JsonResponse
    {
        return response()->json(['data' => $this->quality->incidentDetail($id)]);
    }

    public function storeIncident(Request $request): JsonResponse
    {
        return $this->action($this->quality->saveIncident($request->all(), $request->user()), 201);
    }

    public function updateIncident(Request $request, int $id): JsonResponse
    {
        return $this->action($this->quality->saveIncident($request->all(), $request->user(), $id));
    }

    public function addResponsibility(Request $request, int $id): JsonResponse
    {
        return $this->action($this->quality->addResponsibility($id, $request->all(), $request->user()), 201);
    }

    public function deleteResponsibility(Request $request, int $id): JsonResponse
    {
        return $this->action($this->quality->deleteResponsibility($id, $request->user()));
    }

    public function closeIncident(Request $request, int $id): JsonResponse
    {
        return $this->action($this->quality->closeIncident($id, $request->user()));
    }

    protected function action(array $result, int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => $result['message'] ?? null,
            'data' => $result,
        ], $status);
    }
}
