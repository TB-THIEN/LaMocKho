<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\OrderService;
use App\Services\ResourceService;
use App\Services\ResourceValidator;
use App\Services\SchemaMeta;
use App\Services\TokenService;
use App\Support\Lamoc;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ResourceController extends Controller
{
    public function __construct(
        protected ResourceService $service,
        protected SchemaMeta $schema,
        protected ResourceValidator $validator,
        protected OrderService $orders,
    ) {}

    protected function resourceOrFail(string $key): array
    {
        $resource = Lamoc::resource($key);
        abort_if(! $resource, 404, 'Không tìm thấy phân hệ dữ liệu.');

        return $resource;
    }

    protected function authorizeResource(array $resource): void
    {
        abort_unless(Lamoc::canResource(auth()->user(), $resource['key']), 403, 'Bạn không có quyền truy cập dữ liệu này.');
    }

    protected function readOnly(array $resource): bool
    {
        return (bool) ($resource['read_only'] ?? false);
    }

    /**
     * Hồ sơ kỹ thuật đã duyệt là bất biến (R07.1).
     * Chặn mọi thao tác ghi vào phiên bản đã khóa snapshot và các dòng con của nó.
     */
    protected function guardPdmWrite(string $table, ?int $versionId): void
    {
        if (! in_array($table, ['phien_ban', 'cau_tao', 'dinh_muc_nvl', 'dinh_muc_cong'], true) || ! $versionId) {
            return;
        }
        $version = DB::table('phien_ban')->where('id', $versionId)->first();
        if ($version && ($version->trang_thai === 'DA_DUYET' || (int) $version->khoa_snapshot === 1)) {
            abort(422, 'Phiên bản đã duyệt là bất biến. Hãy tạo phiên bản mới để thay đổi định mức.');
        }
    }

    public function meta(string $key): JsonResponse
    {
        $resource = $this->resourceOrFail($key);
        $this->authorizeResource($resource);
        $module = $resource['module'] ? Lamoc::module($resource['module']) : null;
        $user = auth()->user();
        $readOnly = $this->readOnly($resource);

        $sections = $this->schema->sections($resource);
        $sectionOrder = array_map(fn ($s) => $s['title'], $sections);
        if (! in_array('Thông tin khác', $sectionOrder, true)) {
            $sectionOrder[] = 'Thông tin khác';
        }

        return response()->json([
            'resource' => [
                'key' => $resource['key'],
                'table' => $resource['table'],
                'label' => $resource['label'],
                'code' => $resource['code'] ?? null,
                'desc' => $resource['desc'] ?? '',
                'module_key' => $resource['module'],
                'module_title' => $module['title'] ?? null,
            ],
            'columns' => $this->schema->listColumns($resource),
            'filters' => $this->schema->filters($resource),
            'fields' => $this->schema->fields($resource['table'], $resource),
            'sections' => $sectionOrder,
            'date_column' => $resource['date_column'] ?? 'created_date',
            'can_create' => ! $readOnly && empty($resource['no_create']),
            'can_edit' => ! $readOnly && empty($resource['no_edit']),
            'can_delete' => ! $readOnly,
            'current_user_id' => $user?->id,
        ]);
    }

    public function index(Request $request, string $key): JsonResponse
    {
        $resource = $this->resourceOrFail($key);
        $this->authorizeResource($resource);

        $result = $this->service->paginate($resource, $this->params($request));

        return response()->json($result);
    }

    public function show(Request $request, string $key, int $id): JsonResponse
    {
        $resource = $this->resourceOrFail($key);
        $this->authorizeResource($resource);

        $row = $this->service->find($resource, $id, $request->boolean('include_deleted'));
        abort_if(! $row, 404, 'Không tìm thấy bản ghi.');

        return response()->json(['data' => $row]);
    }

    private function guardWorkshop(string $table, array $row): void
    {
        if ($table === 'lich_su_gia' && ($row['doi_tuong'] ?? null) === 'DON_HANG') {
            $this->orders->guardWorkshop((int) ($row['doi_tuong_id'] ?? 0));
        }
        if (in_array($table, ['lenh_nhu_cau','lenh_cong','lenh_nvl','nhat_ky_cong','kiem_tra','ban_giao','giu_vat_tu'], true) && !empty($row['lenh_id'])) {
            abort_if(DB::table('xuong_dong')->where('lenh_id', $row['lenh_id'])->exists(), 422, 'Chỉ cập nhật lệnh đặt làm tại chi tiết đơn xưởng.');
        }
        if (in_array($table,['don_hang','don_hang_san_pham','lenh','giao_hang_don_hang'],true)) {
            $this->orders->guardWorkshop((int) ($row[$table === 'don_hang' ? 'id' : 'don_hang_id'] ?? 0));
        }
    }

    public function store(Request $request, string $key): JsonResponse
    {
        $resource = $this->resourceOrFail($key);
        $this->authorizeResource($resource);
        abort_if($this->readOnly($resource) || ! empty($resource['no_create']), 403, 'Dữ liệu này không cho phép thêm mới.');

        $this->guardPdmWrite($resource['table'], $request->filled('phien_ban_id') ? (int) $request->input('phien_ban_id') : null);

        $data = $this->validator->validate($resource, $request->all(), null, true);
        $this->guardWorkshop($resource['table'], $data);
        $row = $this->service->create($resource, $data, auth()->user());

        if ($resource['table'] === 'don_hang_san_pham') {
            $this->orders->recalcOrder((int) ($row['don_hang_id'] ?? 0));
        }

        return response()->json(['message' => 'Đã thêm bản ghi mới.', 'data' => $row], 201);
    }

    public function update(Request $request, string $key, int $id, TokenService $tokens): JsonResponse
    {
        $resource = $this->resourceOrFail($key);
        $this->authorizeResource($resource);
        abort_if($this->readOnly($resource) || ! empty($resource['no_edit']), 403, 'Dữ liệu này không cho phép chỉnh sửa.');

        $existing = $this->service->find($resource, $id, true);
        abort_if(! $existing, 404, 'Không tìm thấy bản ghi.');

        if ($resource['table'] === 'phien_ban') {
            $this->guardPdmWrite('phien_ban', $id);
        } elseif (in_array($resource['table'], ['cau_tao', 'dinh_muc_nvl', 'dinh_muc_cong'], true)) {
            $this->guardPdmWrite($resource['table'], (int) ($existing['phien_ban_id'] ?? 0));
            if ($request->filled('phien_ban_id') && (int) $request->input('phien_ban_id') !== (int) $existing['phien_ban_id']) {
                $this->guardPdmWrite($resource['table'], (int) $request->input('phien_ban_id'));
            }
        }

        $user = auth()->user();
        if ($resource['table'] === 'tai_khoan' && $id === (int) $user->id) {
            $requestedStatus = $request->input('trang_thai', $existing['trang_thai']);
            $requestedRole = $request->input('vai_tro_chinh', $existing['vai_tro_chinh']);
            abort_if($requestedStatus !== 'HOAT_DONG', 422, 'Bạn không thể khóa chính tài khoản đang đăng nhập.');
            abort_if($requestedRole !== 'ADMIN', 422, 'Bạn không thể tự hạ quyền quản trị của chính mình.');
        }

        $data = $this->validator->validate($resource, $request->all(), $id, false);
        $this->guardWorkshop($resource['table'], $existing);
        $this->guardWorkshop($resource['table'], $data + $existing);
        $row = $this->service->update($resource, $id, $data, $user);

        if ($resource['table'] === 'don_hang_san_pham') {
            $this->orders->recalcOrder((int) ($existing['don_hang_id'] ?? 0));
            if ((int) ($row['don_hang_id'] ?? 0) !== (int) ($existing['don_hang_id'] ?? 0)) {
                $this->orders->recalcOrder((int) ($row['don_hang_id'] ?? 0));
            }
        }

        if ($resource['table'] === 'tai_khoan') {
            $passwordChanged = ! empty($data['mat_khau']);
            $locked = isset($data['trang_thai']) && $data['trang_thai'] !== 'HOAT_DONG';
            if ($passwordChanged || $locked) {
                $tokens->revokeAllForUser($id);
            }
        }

        return response()->json(['message' => 'Đã cập nhật bản ghi.', 'data' => $row]);
    }

    public function destroy(string $key, int $id, TokenService $tokens): JsonResponse
    {
        $resource = $this->resourceOrFail($key);
        $this->authorizeResource($resource);
        abort_if($this->readOnly($resource), 403, 'Dữ liệu này không cho phép xóa.');

        $user = auth()->user();
        if ($resource['table'] === 'tai_khoan' && $id === (int) $user->id) {
            return response()->json(['message' => 'Bạn không thể xóa tài khoản đang đăng nhập.'], 422);
        }

        $existing = $this->service->find($resource, $id, true);
        abort_if(! $existing, 404, 'Không tìm thấy bản ghi.');

        if ($resource['table'] === 'phien_ban') {
            $this->guardPdmWrite('phien_ban', $id);
        } elseif (in_array($resource['table'], ['cau_tao', 'dinh_muc_nvl', 'dinh_muc_cong'], true)) {
            $this->guardPdmWrite($resource['table'], (int) ($existing['phien_ban_id'] ?? 0));
        }

        $this->guardWorkshop($resource['table'], $existing);
        $ok = $this->service->delete($resource, $id, $user);
        abort_if(! $ok, 500, 'Không thể xóa bản ghi.');

        if ($resource['table'] === 'don_hang_san_pham') {
            $this->orders->recalcOrder((int) ($existing['don_hang_id'] ?? 0));
        }

        if ($resource['table'] === 'tai_khoan') {
            $tokens->revokeAllForUser($id);
        }

        return response()->json(['message' => 'Đã chuyển bản ghi vào trạng thái đã xóa.']);
    }

    public function options(string $key, string $field, Request $request): JsonResponse
    {
        $resource = $this->resourceOrFail($key);
        $this->authorizeResource($resource);

        $allowed = [];
        foreach ($this->schema->fields($resource['table'], $resource) as $fieldMeta) {
            $allowed[$fieldMeta['name']] = true;
        }
        foreach ($resource['list'] ?? [] as $column) {
            $allowed[$column] = true;
        }
        foreach ($this->schema->filters($resource) as $filter) {
            $allowed[$filter['name']] = true;
        }

        abort_if(! isset($allowed[$field]), 422, 'Trường dữ liệu không hợp lệ.');
        abort_if(! Lamoc::ref($field), 422, 'Trường dữ liệu không phải tham chiếu.');

        return response()->json([
            'options' => $this->service->options($field, $request->query('q')),
        ]);
    }

    public function export(Request $request, string $key)
    {
        $resource = $this->resourceOrFail($key);
        $this->authorizeResource($resource);

        $columns = $this->schema->listColumns($resource);
        $rows = $this->service->export($resource, $this->params($request));

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, array_map(fn ($c) => $c['label'], $columns));

        foreach ($rows as $row) {
            $line = [];
            foreach ($columns as $column) {
                $name = $column['name'];
                $value = $row[$name] ?? null;

                if ($column['type'] === 'option' && $value !== null && isset($column['options'][$value])) {
                    $value = $column['options'][$value];
                } elseif ($column['type'] === 'ref') {
                    $code = $row[$name.'__code'] ?? null;
                    $label = $row[$name.'__label'] ?? null;
                    $value = trim(($code ? $code.' · ' : '').($label ?: ($value ?? '')));
                } elseif ($column['type'] === 'boolean') {
                    $value = $value ? 'Có' : 'Không';
                }

                $line[] = $value;
            }
            fputcsv($stream, $line);
        }

        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        $filename = 'lamoc-'.$resource['key'].'-'.now()->format('Ymd-His').'.csv';

        return response($content, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    protected function params(Request $request): array
    {
        return [
            'page' => $request->query('page', 1),
            'per_page' => $request->query('per_page', 25),
            'q' => $request->query('q', ''),
            'sort' => $request->query('sort', 'id'),
            'direction' => $request->query('direction', 'desc'),
            'date_from' => $request->query('date_from'),
            'date_to' => $request->query('date_to'),
            'include_deleted' => $request->query('include_deleted', '0'),
            'filters' => $request->query('filters', []),
        ];
    }
}
