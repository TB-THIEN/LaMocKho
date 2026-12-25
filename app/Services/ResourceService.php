<?php

namespace App\Services;

use App\Support\Lamoc;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ResourceService
{
    public function __construct(protected SchemaMeta $schema) {}

    public function paginate(array $resource, array $params): array
    {
        $table = $resource['table'];
        $query = $this->baseQuery($resource);
        $columns = $this->schema->tableColumns($table);

        $search = trim((string) ($params['q'] ?? ''));
        if ($search !== '') {
            $searchable = array_values(array_intersect($resource['search'] ?? [], $columns));
            if ($searchable) {
                $query->where(function ($q) use ($searchable, $search, $table) {
                    foreach ($searchable as $column) {
                        $q->orWhere($table.'.'.$column, 'like', '%'.$search.'%');
                    }
                });
            }
        }

        $filters = $params['filters'] ?? [];
        if (is_array($filters)) {
            foreach ($filters as $column => $value) {
                if ($value === '' || $value === null || ! in_array($column, $columns, true)) {
                    continue;
                }
                if (in_array($column, ['deleted', 'mat_khau', 'token_hash'], true)) {
                    continue;
                }
                $query->where($table.'.'.$column, $value);
            }
        }

        $dateColumn = $resource['date_column'] ?? 'created_date';
        if (in_array($dateColumn, $columns, true)) {
            if (! empty($params['date_from'])) {
                $query->whereDate($table.'.'.$dateColumn, '>=', $params['date_from']);
            }
            if (! empty($params['date_to'])) {
                $query->whereDate($table.'.'.$dateColumn, '<=', $params['date_to']);
            }
        }

        $includeDeleted = $params['include_deleted'] ?? null;
        if (! ($includeDeleted === '1' || $includeDeleted === 1 || $includeDeleted === true)) {
            if (in_array('deleted', $columns, true)) {
                $query->where($table.'.deleted', 0);
            }
        }

        $total = (clone $query)->count();

        $sort = $params['sort'] ?? 'id';
        if (! in_array($sort, $columns, true) || in_array($sort, ['mat_khau', 'token_hash'], true)) {
            $sort = in_array('created_date', $columns, true) ? 'created_date' : 'id';
        }
        $direction = strtolower((string) ($params['direction'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $query->orderBy($table.'.'.$sort, $direction);
        if ($sort !== 'id') {
            $query->orderBy($table.'.id', 'desc');
        }

        $perPage = (int) ($params['per_page'] ?? 25);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 25;
        }
        $page = max(1, (int) ($params['page'] ?? 1));
        $rows = $query->forPage($page, $perPage)->get()
            ->map(fn ($row) => $this->stripRow((array) $row))
            ->all();

        return [
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    protected function baseQuery(array $resource)
    {
        $table = $resource['table'];
        $query = DB::table($table)->select($table.'.*');

        foreach ($resource['list'] ?? [] as $column) {
            $ref = Lamoc::ref($column);
            if (! $ref || $ref['table'] === $table) {
                continue;
            }
            $alias = 'ref_'.$column;
            $refColumns = $this->schema->tableColumns($ref['table']);
            if (! in_array($ref['label'], $refColumns, true)) {
                continue;
            }
            $query->leftJoin($ref['table'].' as '.$alias, $table.'.'.$column, '=', $alias.'.id');
            $query->addSelect($alias.'.'.$ref['label'].' as '.$column.'__label');
            if (! empty($ref['code']) && in_array($ref['code'], $refColumns, true)) {
                $query->addSelect($alias.'.'.$ref['code'].' as '.$column.'__code');
            }
        }

        return $query;
    }

    public function find(array $resource, int $id, bool $withDeleted = false): ?array
    {
        $query = $this->baseQuery($resource)->where($resource['table'].'.id', $id);
        if (! $withDeleted) {
            $query->where($resource['table'].'.deleted', 0);
        }
        $row = $query->first();

        return $row ? $this->stripRow((array) $row) : null;
    }

    public function create(array $resource, array $data, object $user): array
    {
        $table = $resource['table'];
        $values = $this->normalize($table, $resource, $data, true);
        $values = $this->autoCodes($table, $values);

        $values['deleted'] = 0;
        $values['created_date'] = now();
        $values['created_user'] = $user->id;
        $values['updated_date'] = now();
        $values['updated_user'] = $user->id;

        $id = DB::table($table)->insertGetId($values);
        Lamoc::log($user, 'THEM', $table, $id, $this->safeLogPayload($resource, $values));

        return $this->find($resource, (int) $id) ?? ['id' => $id];
    }

    public function update(array $resource, int $id, array $data, object $user): array
    {
        $table = $resource['table'];
        $values = $this->normalize($table, $resource, $data, false);

        $values['updated_date'] = now();
        $values['updated_user'] = $user->id;

        DB::table($table)->where('id', $id)->update($values);
        Lamoc::log($user, 'SUA', $table, $id, $this->safeLogPayload($resource, $values));

        $row = $this->find($resource, $id, true);

        return $row ? $this->stripRow($row) : ['id' => $id];
    }

    public function delete(array $resource, int $id, object $user): bool
    {
        $table = $resource['table'];
        $affected = DB::table($table)->where('id', $id)->update([
            'deleted' => 1,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);

        if ($affected) {
            Lamoc::log($user, 'XOA', $table, $id);
        }

        return (bool) $affected;
    }

    protected function normalize(string $table, array $resource, array $data, bool $creating): array
    {
        $values = [];
        $schemaColumns = $this->schema->columns($table);

        foreach ($this->schema->editableColumns($table, $resource) as $column) {
            if (! array_key_exists($column, $data)) {
                continue;
            }
            $value = $data[$column];
            $meta = $schemaColumns[$column];
            $typeName = $this->schema->typeName($meta);

            if ($column === 'mat_khau') {
                if ($value === null || $value === '') {
                    continue;
                }
                $values[$column] = Hash::make((string) $value);
                continue;
            }

            if ($value === '') {
                $value = null;
            }

            if (in_array($typeName, ['tinyint', 'boolean', 'bit'], true) && in_array($column, ['thu_hoi', 'uu_tien'], true)) {
                $value = (int) filter_var($value, FILTER_VALIDATE_BOOLEAN);
            }

            if (in_array($typeName, ['datetime', 'timestamp'], true) && is_string($value)) {
                $value = str_replace('T', ' ', $value);
                if (strlen($value) === 16) {
                    $value .= ':00';
                }
            }

            $values[$column] = $value;
        }

        return $values;
    }

    protected function autoCodes(string $table, array $values): array
    {
        if ($table === 'ky_ke_toan') {
            $date = \Illuminate\Support\Carbon::parse($values['ngay_bat_dau'] ?? now());
            $values['ma'] = match ($values['loai_ky'] ?? 'THANG') {
                'NAM' => $date->format('Y'), 'QUY' => $date->format('Y').'-Q'.$date->quarter,
                default => $date->format('Y-m'),
            };
            if (DB::table($table)->where('ma', $values['ma'])->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['ngay_bat_dau' => 'Kỳ kế toán đã tồn tại.']);
            }
        }
        $columns = $this->schema->tableColumns($table);
        foreach (['ma', 'ma_lo', 'ma_loi', 'ma_gd'] as $codeColumn) {
            if (in_array($codeColumn, $columns, true) && empty($values[$codeColumn])) {
                $values[$codeColumn] = $this->nextAutoCode($table, $codeColumn);
            }
        }

        return $values;
    }

    protected function nextAutoCode(string $table, string $column): string
    {
        $overrides = [
            'lenh' => 'LX', 'lo_vat_tu' => 'LO', 'don_hang' => 'DH', 'yeu_cau' => 'YC',
            'nhan_vien' => 'NV', 'khach_hang' => 'KH', 'nha_cung_cap' => 'NCC',
            'san_pham' => 'SP', 'bien_the' => 'BT', 'phien_ban' => 'PB', 'loi_chat_luong' => 'L',
        ];
        $prefix = $overrides[$table] ?? strtoupper(substr(implode('', array_map(
            fn ($part) => mb_substr($part, 0, 1), explode('_', $table)
        )), 0, 4));

        $base = $prefix . '-' . now()->format('ymd') . '-';
        $n = DB::table($table)->where($column, 'like', $base . '%')->count() + 1;
        do {
            $code = $base . str_pad((string) $n, 3, '0', STR_PAD_LEFT);
            $n++;
        } while (DB::table($table)->where($column, $code)->exists());

        return $code;
    }

    protected function safeLogPayload(array $resource, array $values): array
    {
        return array_diff_key($values, array_flip(['mat_khau', 'token_hash', 'remember_token']));
    }

    protected function stripRow(array $row): array
    {
        foreach ($this->schema->hiddenColumns() as $column) {
            unset($row[$column]);
        }

        return $row;
    }

    public function options(string $columnOrTable, ?string $search = null): array
    {
        $ref = Lamoc::ref($columnOrTable);
        if (! $ref) {
            foreach (Lamoc::config('refs', []) as $candidate) {
                if ($candidate['table'] === $columnOrTable) {
                    $ref = $candidate;
                    break;
                }
            }
        }
        if (! $ref) {
            return [];
        }

        $columns = $this->schema->tableColumns($ref['table']);
        $label = in_array($ref['label'], $columns, true) ? $ref['label'] : 'id';
        $code = ! empty($ref['code']) && in_array($ref['code'], $columns, true) ? $ref['code'] : null;

        $query = DB::table($ref['table']);
        if (in_array('deleted', $columns, true)) {
            $query->where('deleted', 0);
        }
        if ($search !== null && trim($search) !== '') {
            $term = '%'.trim($search).'%';
            $query->where(function ($q) use ($label, $code, $term) {
                $q->where($label, 'like', $term);
                if ($code) {
                    $q->orWhere($code, 'like', $term);
                }
            });
        }
        $query->orderBy($label)->limit(500);

        return $query->get()->map(function ($row) use ($label, $code) {
            $row = (array) $row;

            return [
                'id' => $row['id'],
                'label' => $row[$label] ?? ('#'.$row['id']),
                'code' => $code ? ($row[$code] ?? null) : null,
            ];
        })->all();
    }

    public function export(array $resource, array $params): array
    {
        $params['per_page'] = 100;
        $params['page'] = 1;
        $rows = [];
        $page = 1;
        do {
            $params['page'] = $page;
            $result = $this->paginate($resource, $params);
            $rows = array_merge($rows, $result['rows']);
            $page++;
        } while ($page <= $result['last_page'] && $page <= 50);

        return $rows;
    }
}
