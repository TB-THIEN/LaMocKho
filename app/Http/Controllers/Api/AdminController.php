<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    public function __construct(protected AdminService $admin)
    {
        abort_unless(auth()->user()?->isAdmin(), 403, 'Chỉ quản trị viên được truy cập phân hệ quản trị.');
    }

    public function stats(): JsonResponse
    {
        return response()->json(['data' => $this->admin->overview()]);
    }

    public function accounts(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->admin->accounts($request->query())]);
    }

    public function accountDetail(int $id): JsonResponse
    {
        return response()->json(['data' => $this->admin->accountDetail($id)]);
    }

    public function storeAccount(Request $request): JsonResponse
    {
        return $this->action($this->admin->saveAccount($request->all(), $request->user()), 201);
    }

    public function updateAccount(Request $request, int $id): JsonResponse
    {
        return $this->action($this->admin->saveAccount($request->all(), $request->user(), $id));
    }

    public function deleteAccount(Request $request, int $id): JsonResponse
    {
        return $this->action($this->admin->deleteAccount($id, $request->user()));
    }

    public function resetPassword(Request $request, int $id): JsonResponse
    {
        return $this->action($this->admin->resetPassword($id, $request->all(), $request->user()));
    }

    public function toggleAccount(Request $request, int $id): JsonResponse
    {
        return $this->action($this->admin->toggleAccount($id, $request->user()));
    }

    public function assignRole(Request $request, int $id): JsonResponse
    {
        return $this->action($this->admin->assignRole($id, (int) $request->input('vai_tro_id'), $request->user()), 201);
    }

    public function removeRole(Request $request, int $id): JsonResponse
    {
        return $this->action($this->admin->removeRole($id, $request->user()));
    }

    public function roles(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->admin->roles($request->query())]);
    }

    public function roleDetail(int $id): JsonResponse
    {
        return response()->json(['data' => $this->admin->roleDetail($id)]);
    }

    public function storeRole(Request $request): JsonResponse
    {
        return $this->action($this->admin->saveRole($request->all(), $request->user()), 201);
    }

    public function updateRole(Request $request, int $id): JsonResponse
    {
        return $this->action($this->admin->saveRole($request->all(), $request->user(), $id));
    }

    public function deleteRole(Request $request, int $id): JsonResponse
    {
        return $this->action($this->admin->deleteRole($id, $request->user()));
    }

    public function syncPermissions(Request $request, int $id): JsonResponse
    {
        return $this->action($this->admin->syncPermissions($id, (array) $request->input('permission_ids', []), $request->user()));
    }

    public function permissions(): JsonResponse
    {
        return response()->json(['data' => $this->admin->permissions()]);
    }

    public function storePermission(Request $request): JsonResponse
    {
        return $this->action($this->admin->savePermission($request->all(), $request->user()), 201);
    }

    public function updatePermission(Request $request, int $id): JsonResponse
    {
        return $this->action($this->admin->savePermission($request->all(), $request->user(), $id));
    }

    public function deletePermission(Request $request, int $id): JsonResponse
    {
        return $this->action($this->admin->deletePermission($id, $request->user()));
    }

    public function tokens(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->admin->tokens($request->query())]);
    }

    public function issueToken(Request $request): JsonResponse
    {
        return $this->action($this->admin->issueToken($request->all(), $request->user()), 201);
    }

    public function revokeToken(Request $request, int $id): JsonResponse
    {
        return $this->action($this->admin->revokeToken($id, $request->user()));
    }

    public function revokeUserTokens(Request $request, int $id): JsonResponse
    {
        return $this->action($this->admin->revokeAllForUser($id, $request->user()));
    }

    public function logs(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->admin->logs($request->query())]);
    }

    public function logFilters(): JsonResponse
    {
        return response()->json(['data' => $this->admin->logFilters()]);
    }

    public function configs(): JsonResponse
    {
        return response()->json(['data' => $this->admin->configs()]);
    }

    public function storeConfig(Request $request): JsonResponse
    {
        return $this->action($this->admin->saveConfig($request->all(), $request->user()), 201);
    }

    public function updateConfig(Request $request, int $id): JsonResponse
    {
        return $this->action($this->admin->saveConfig($request->all(), $request->user(), $id));
    }

    public function deleteConfig(Request $request, int $id): JsonResponse
    {
        return $this->action($this->admin->deleteConfig($id, $request->user()));
    }

    protected function action(array $result, int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => $result['message'] ?? null,
            'data' => $result,
        ], $status);
    }
}
