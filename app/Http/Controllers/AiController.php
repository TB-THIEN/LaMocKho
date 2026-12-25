<?php

namespace App\Http\Controllers;

use App\Services\AiAssistantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiController extends Controller
{
    public function __construct(private AiAssistantService $ai) {}

    /** Hỏi đáp trợ lý AI (LLM khi có key, phân tích nội bộ khi không). */
    public function ask(Request $request): JsonResponse
    {
        $data = $request->validate([
            'cau_hoi' => ['required', 'string', 'max:2000'],
        ]);

        $result = $this->ai->ask($request->user(), $data['cau_hoi']);

        return response()->json($result);
    }

    /** Gợi ý BOM/định mức nháp từ mô tả + ảnh mẫu (chờ duyệt). */
    public function bom(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ten_mau' => ['required', 'string', 'max:255'],
            'kich_thuoc' => ['nullable', 'string', 'max:255'],
            'vat_lieu' => ['nullable', 'string', 'max:255'],
            'mo_ta' => ['nullable', 'string', 'max:2000'],
            'anh' => ['nullable', 'image', 'max:5120'],
        ]);

        $result = $this->ai->suggestBom($request->user(), $data, $request->file('anh'));

        return response()->json($result);
    }

    /** Duyệt / từ chối đề xuất AI (QLX, Giám đốc). */
    public function review(Request $request, int $id, string $decision): JsonResponse
    {
        abort_unless(in_array($decision, ['duyet', 'tu-choi'], true), 404);

        $this->ai->reviewProposal($request->user(), $id, $decision);

        return response()->json(['ok' => true, 'trang_thai' => $decision === 'duyet' ? 'DA_DUYET' : 'TU_CHOI']);
    }
}
