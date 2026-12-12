<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PdmService;
use App\Support\Lamoc;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PdmController extends Controller
{
    public function __construct(protected PdmService $service) {}

    protected function authorizePdm(): void
    {
        abort_unless(Lamoc::canModule(auth()->user(), 'san-pham'), 403, 'Bạn không có quyền truy cập không gian kỹ thuật.');
    }

    public function stats(): JsonResponse
    {
        $this->authorizePdm();

        return response()->json(['data' => $this->service->stats()]);
    }

    public function versions(Request $request): JsonResponse
    {
        $this->authorizePdm();

        return response()->json($this->service->versions([
            'q' => $request->query('q', ''),
            'trang_thai' => $request->query('trang_thai'),
            'san_pham_id' => $request->query('san_pham_id'),
            'bien_the_id' => $request->query('bien_the_id'),
            'limit' => $request->query('limit', 100),
        ]));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizePdm();

        $data = $request->validate([
            'bien_the_id' => ['required', 'integer'],
            'chep_tu_id' => ['nullable', 'integer'],
            'ten' => ['nullable', 'string', 'max:180'],
            'so_luong_lo' => ['nullable', 'numeric', 'min:0.001'],
            'tieu_chuan_chat_luong' => ['nullable', 'string', 'max:2000'],
            'dung_sai' => ['nullable', 'string', 'max:255'],
            'ban_ve' => ['nullable', 'string', 'max:255'],
            'ly_do_thay_doi' => ['nullable', 'string', 'max:500'],
            'ghi_chu' => ['nullable', 'string', 'max:500'],
        ]);

        $workspace = $this->service->create($data, auth()->user());

        return response()->json([
            'message' => 'Đã tạo phiên bản kỹ thuật mới ở trạng thái Nháp.',
            'data' => $workspace,
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $this->authorizePdm();

        return response()->json(['data' => $this->service->workspace($id)]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $this->authorizePdm();

        $data = $request->validate([
            'ten' => ['nullable', 'string', 'max:180'],
            'so_luong_lo' => ['nullable', 'numeric', 'min:0.001'],
            'tieu_chuan_chat_luong' => ['nullable', 'string', 'max:2000'],
            'dung_sai' => ['nullable', 'string', 'max:255'],
            'ban_ve' => ['nullable', 'string', 'max:255'],
            'ly_do_thay_doi' => ['nullable', 'string', 'max:500'],
            'ghi_chu' => ['nullable', 'string', 'max:500'],
        ]);

        return response()->json([
            'message' => 'Đã cập nhật hồ sơ phiên bản.',
            'data' => $this->service->updateHeader($id, $data, auth()->user()),
        ]);
    }

    public function clone(Request $request, int $id): JsonResponse
    {
        $this->authorizePdm();

        $data = $request->validate([
            'ly_do_thay_doi' => ['nullable', 'string', 'max:500'],
        ]);

        return response()->json([
            'message' => 'Đã tạo phiên bản nháp mới từ phiên bản nguồn.',
            'data' => $this->service->clone($id, auth()->user(), $data['ly_do_thay_doi'] ?? null),
        ], 201);
    }

    public function submit(int $id): JsonResponse
    {
        $this->authorizePdm();

        return response()->json([
            'message' => 'Đã trình duyệt phiên bản kỹ thuật.',
            'data' => $this->service->submit($id, auth()->user()),
        ]);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $this->authorizePdm();

        $data = $request->validate([
            'ghi_chu' => ['nullable', 'string', 'max:500'],
        ]);

        return response()->json([
            'message' => 'Đã duyệt và khóa snapshot phiên bản kỹ thuật.',
            'data' => $this->service->approve($id, auth()->user(), $data['ghi_chu'] ?? null),
        ]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $this->authorizePdm();

        $data = $request->validate([
            'ly_do' => ['required', 'string', 'max:500'],
        ]);

        return response()->json([
            'message' => 'Đã từ chối phiên bản kỹ thuật.',
            'data' => $this->service->reject($id, auth()->user(), $data['ly_do']),
        ]);
    }

    public function compare(int $id, int $otherId): JsonResponse
    {
        $this->authorizePdm();

        if ($id === $otherId) {
            throw ValidationException::withMessages(['other' => 'Cần chọn hai phiên bản khác nhau để so sánh.']);
        }

        return response()->json(['data' => $this->service->compare($id, $otherId)]);
    }
}
