<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsController extends Controller
{
    public function __construct(protected AnalyticsService $analytics) {}

    public function stats(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->analytics->stats($request->user())]);
    }

    public function lookups(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->analytics->lookups($request->user())]);
    }

    public function templates(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->analytics->templates($request->user())]);
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        return $this->action($this->analytics->saveTemplate($request->all(), $request->user()), 201);
    }

    public function updateTemplate(Request $request, int $id): JsonResponse
    {
        return $this->action($this->analytics->saveTemplate($request->all(), $request->user(), $id));
    }

    public function deleteTemplate(Request $request, int $id): JsonResponse
    {
        return $this->action($this->analytics->deleteTemplate($id, $request->user()));
    }

    public function widgets(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->analytics->widgets($request->query(), $request->user())]);
    }

    public function storeWidget(Request $request): JsonResponse
    {
        return $this->action($this->analytics->saveWidget($request->all(), $request->user()), 201);
    }

    public function updateWidget(Request $request, int $id): JsonResponse
    {
        return $this->action($this->analytics->saveWidget($request->all(), $request->user(), $id));
    }

    public function deleteWidget(Request $request, int $id): JsonResponse
    {
        return $this->action($this->analytics->deleteWidget($id, $request->user()));
    }

    public function dashboard(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->analytics->dashboard($request->query(), $request->user())]);
    }

    public function saveConfig(Request $request): JsonResponse
    {
        return $this->action($this->analytics->saveConfig($request->all(), $request->user()));
    }

    public function alerts(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->analytics->alerts($request->query(), $request->user())]);
    }

    public function computeAlerts(Request $request): JsonResponse
    {
        return $this->action($this->analytics->computeAlerts($request->user()), 201);
    }

    public function ackAlert(Request $request, int $id): JsonResponse
    {
        return $this->action($this->analytics->ackAlert($id, $request->user()));
    }

    public function resolveAlert(Request $request, int $id): JsonResponse
    {
        return $this->action($this->analytics->resolveAlert($id, $request->all(), $request->user()));
    }

    public function dismissAlert(Request $request, int $id): JsonResponse
    {
        return $this->action($this->analytics->dismissAlert($id, $request->all(), $request->user()));
    }

    public function drilldown(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->analytics->drilldown($id, $request->user())]);
    }

    public function forecast(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->analytics->forecast($request->query(), $request->user())]);
    }

    public function export(Request $request, int $id): StreamedResponse
    {
        $payload = $this->analytics->exportRows($id, $request->user());
        $filename = 'chi-tiet-kpi-'.$id.'-'.now()->format('Ymd-His').'.csv';
        $columns = $payload['columns'] ?? [];
        $rows = $payload['rows'] ?? [];

        return response()->streamDownload(function () use ($columns, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            if ($columns) {
                fputcsv($out, $columns);
            }
            foreach ($rows as $row) {
                fputcsv($out, array_values((array) $row));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    protected function action(array $result, int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => $result['message'] ?? null,
            'data' => $result,
        ], $status);
    }
}
