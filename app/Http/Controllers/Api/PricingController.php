<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PricingController extends Controller
{
    public function __construct(protected PricingService $pricing) {}

    public function stats(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->pricing->stats($request->query('thang'))]);
    }

    public function lookups(): JsonResponse
    {
        return response()->json(['data' => $this->pricing->lookups()]);
    }

    public function quotes(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->pricing->quotes($request->query())]);
    }

    public function quoteDetail(int $id): JsonResponse
    {
        return response()->json(['data' => $this->pricing->quoteDetail($id)]);
    }

    public function storeQuote(Request $request): JsonResponse
    {
        return $this->action($this->pricing->saveQuote($request->all(), $request->user()), 201);
    }

    public function updateQuote(Request $request, int $id): JsonResponse
    {
        return $this->action($this->pricing->saveQuote($request->all(), $request->user(), $id));
    }

    public function deleteQuote(Request $request, int $id): JsonResponse
    {
        return $this->action($this->pricing->deleteQuote($id, $request->user()));
    }

    public function addLine(Request $request, int $id): JsonResponse
    {
        return $this->action($this->pricing->addLine($id, $request->all(), $request->user()), 201);
    }

    public function deleteLine(Request $request, int $id): JsonResponse
    {
        return $this->action($this->pricing->deleteLine($id, $request->user()));
    }

    public function calculate(Request $request, int $id): JsonResponse
    {
        return $this->action($this->pricing->calculate($id, $request->user()));
    }

    public function addOffer(Request $request, int $id): JsonResponse
    {
        return $this->action($this->pricing->addOffer($id, $request->all(), $request->user()), 201);
    }

    public function agree(Request $request, int $id): JsonResponse
    {
        return $this->action($this->pricing->agree($id, $request->all(), $request->user()));
    }

    public function submit(Request $request, int $id): JsonResponse
    {
        return $this->action($this->pricing->submit($id, $request->user()));
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        return $this->action($this->pricing->approve($id, $request->all(), $request->user()));
    }

    public function returnQuote(Request $request, int $id): JsonResponse
    {
        return $this->action($this->pricing->returnForRevision($id, $request->all(), $request->user()));
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        return $this->action($this->pricing->reject($id, $request->all(), $request->user()));
    }

    public function revise(Request $request, int $id): JsonResponse
    {
        return $this->action($this->pricing->revise($id, $request->user()), 201);
    }

    protected function action(array $result, int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => $result['message'] ?? null,
            'data' => $result,
        ], $status);
    }
}
