<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\InternalBusinessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InternalController extends Controller
{
    public function __construct(protected InternalBusinessService $internal) {}

    public function stats(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->internal->stats($request->query('ky'), $request->user())]);
    }

    public function lookups(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->internal->lookups($request->user())]);
    }

    public function analysis(Request $request): JsonResponse
    {
        $ky = $request->query('ky') ?: now()->format('Y-m');

        return response()->json(['data' => $this->internal->analysis($ky, $request->user())]);
    }

    public function quotes(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->internal->quotes($request->query())]);
    }

    public function quoteDetail(int $id): JsonResponse
    {
        return response()->json(['data' => $this->internal->quoteDetail($id)]);
    }

    public function storeQuote(Request $request): JsonResponse
    {
        return $this->action($this->internal->saveQuote($request->all(), $request->user()), 201);
    }

    public function updateQuote(Request $request, int $id): JsonResponse
    {
        return $this->action($this->internal->saveQuote($request->all(), $request->user(), $id));
    }

    public function deleteQuote(Request $request, int $id): JsonResponse
    {
        return $this->action($this->internal->deleteQuote($id, $request->user()));
    }

    public function submitQuote(Request $request, int $id): JsonResponse
    {
        return $this->action($this->internal->submitQuote($id, $request->user()));
    }

    public function approveQuote(Request $request, int $id): JsonResponse
    {
        return $this->action($this->internal->approveQuote($id, $request->all(), $request->user()));
    }

    public function returnQuote(Request $request, int $id): JsonResponse
    {
        return $this->action($this->internal->returnQuote($id, $request->all(), $request->user()));
    }

    public function rejectQuote(Request $request, int $id): JsonResponse
    {
        return $this->action($this->internal->rejectQuote($id, $request->all(), $request->user()));
    }

    public function reviseQuote(Request $request, int $id): JsonResponse
    {
        return $this->action($this->internal->reviseQuote($id, $request->user()));
    }

    public function acceptances(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->internal->acceptances($request->query())]);
    }

    public function storeAcceptance(Request $request): JsonResponse
    {
        return $this->action($this->internal->addAcceptance($request->all(), $request->user()), 201);
    }

    public function deleteAcceptance(Request $request, int $id): JsonResponse
    {
        return $this->action($this->internal->deleteAcceptance($id, $request->user()));
    }

    public function costs(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->internal->costs($request->query())]);
    }

    public function storeCost(Request $request): JsonResponse
    {
        return $this->action($this->internal->saveCost($request->all(), $request->user()), 201);
    }

    public function updateCost(Request $request, int $id): JsonResponse
    {
        return $this->action($this->internal->saveCost($request->all(), $request->user(), $id));
    }

    public function approveCost(Request $request, int $id): JsonResponse
    {
        return $this->action($this->internal->approveCost($id, $request->user()));
    }

    public function rejectCost(Request $request, int $id): JsonResponse
    {
        return $this->action($this->internal->rejectCost($id, $request->all(), $request->user()));
    }

    public function deleteCost(Request $request, int $id): JsonResponse
    {
        return $this->action($this->internal->deleteCost($id, $request->user()));
    }

    public function references(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->internal->references($request->query())]);
    }

    public function storeReference(Request $request): JsonResponse
    {
        return $this->action($this->internal->saveReference($request->all(), $request->user()), 201);
    }

    public function updateReference(Request $request, int $id): JsonResponse
    {
        return $this->action($this->internal->saveReference($request->all(), $request->user(), $id));
    }

    public function deleteReference(Request $request, int $id): JsonResponse
    {
        return $this->action($this->internal->deleteReference($id, $request->user()));
    }

    public function categories(): JsonResponse
    {
        return response()->json(['data' => ['rows' => $this->internal->categories()]]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        return $this->action($this->internal->saveCategory($request->all(), $request->user()), 201);
    }

    public function updateCategory(Request $request, int $id): JsonResponse
    {
        return $this->action($this->internal->saveCategory($request->all(), $request->user(), $id));
    }

    public function deleteCategory(Request $request, int $id): JsonResponse
    {
        return $this->action($this->internal->deleteCategory($id, $request->user()));
    }

    public function estimates(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->internal->estimateLines($request->query())]);
    }

    public function storeEstimate(Request $request): JsonResponse
    {
        return $this->action($this->internal->saveEstimateLine($request->all(), $request->user()), 201);
    }

    public function updateEstimate(Request $request, int $id): JsonResponse
    {
        return $this->action($this->internal->saveEstimateLine($request->all(), $request->user(), $id));
    }

    public function deleteEstimate(Request $request, int $id): JsonResponse
    {
        return $this->action($this->internal->deleteEstimateLine($id, $request->user()));
    }

    public function policies(): JsonResponse
    {
        return response()->json(['data' => $this->internal->policies()]);
    }

    public function storePolicy(Request $request): JsonResponse
    {
        return $this->action($this->internal->savePolicy($request->all(), $request->user()), 201);
    }

    public function updatePolicy(Request $request, int $id): JsonResponse
    {
        return $this->action($this->internal->savePolicy($request->all(), $request->user(), $id));
    }

    public function deletePolicy(Request $request, int $id): JsonResponse
    {
        return $this->action($this->internal->deletePolicy($id, $request->user()));
    }

    public function scenarios(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->internal->scenarios($request->query())]);
    }

    public function computeScenario(Request $request): JsonResponse
    {
        return $this->action($this->internal->computeScenario($request->all(), $request->user()), 201);
    }

    public function deleteScenario(Request $request, int $id): JsonResponse
    {
        return $this->action($this->internal->deleteScenario($id, $request->user()));
    }

    protected function action(array $result, int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => $result['message'] ?? null,
            'data' => $result,
        ], $status);
    }
}
