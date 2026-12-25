<?php

namespace App\Services;

use App\Support\Lamoc;
use Illuminate\Support\Facades\Schema;

class SchemaMeta
{
    /**
     * Cột hệ thống không đưa vào form hoặc API.
     */
    protected array $systemColumns = [
        'id', 'deleted', 'created_date', 'created_user', 'updated_date', 'updated_user',
        'remember_token', 'created_at', 'updated_at',
    ];

    /**
     * Cột nhạy cảm không bao giờ trả ra API.
     */
    protected array $hiddenColumns = [
        'mat_khau', 'remember_token', 'token_hash',
    ];

    /**
     * Metadata cột của bảng, cache trong request.
     */
    public function columns(string $table): array
    {
        static $cache = [];
        if (isset($cache[$table])) {
            return $cache[$table];
        }

        $columns = [];
        foreach (Schema::getColumns($table) as $column) {
            $columns[$column['name']] = $column;
        }

        return $cache[$table] = $columns;
    }

    public function tableColumns(string $table): array
    {
        return array_keys($this->columns($table));
    }

    public function editableColumns(string $table, array $resource = []): array
    {
        $editable = [];

        foreach ($this->columns($table) as $name => $column) {
            if ($table === 'don_hang' && $name === 'phien_ban_quy_trinh') continue;
            if (in_array($name, $this->systemColumns, true) || in_array($name, ['token_hash', 'ma', 'ma_lo', 'ma_loi', 'ma_gd'], true)) {
                continue;
            }
            if (in_array($name, $resource['read_only_columns'] ?? [], true)) {
                continue;
            }
            $editable[] = $name;
        }

        return $editable;
    }

    /**
     * Sinh metadata cho form thêm/sửa dựa trên schema thật.
     */
    public function fields(string $table, array $resource): array
    {
        $fields = [];
        $columns = $this->columns($table);
        $uniques = $this->uniqueColumns($table);
        $sections = $this->sections($resource);
        $sectionOf = [];
        foreach ($sections as $section) {
            foreach ($section['fields'] as $name) {
                $sectionOf[$name] = $section['title'];
            }
        }

        foreach ($this->editableColumns($table, $resource) as $name) {
            $column = $columns[$name];
            $typeName = $this->typeName($column);
            $ref = Lamoc::ref($name);
            $options = Lamoc::optionsFor($resource, $name);
            $type = $this->inputType($name, $typeName, $ref, $options);
            $default = $column['default'] ?? null;

            $field = [
                'name' => $name,
                'label' => $resource['labels'][$name] ?? Lamoc::label($name),
                'type' => $type,
                'required' => ! $column['nullable'] && $default === null && empty($column['auto_increment']),
                'required_create' => ! $column['nullable'] && $default === null && empty($column['auto_increment']),
                'nullable' => (bool) $column['nullable'],
                'unique' => isset($uniques[$name]),
                'help' => null,
                'section' => $sectionOf[$name] ?? $this->defaultSection($name, $typeName),
            ];

            if ($ref) {
                $field['ref'] = $name;
                $field['ref_table'] = $ref['table'];
            }
            if ($options) {
                $field['options'] = $options;
            }
            if ($name === 'doi_tuong_id' && ! empty($resource['dependent_refs']['doi_tuong'])) {
                $field['type'] = 'select';
                $field['required'] = false;
                $field['required_create'] = false;
                $field['dependent_ref'] = [
                    'field' => 'doi_tuong',
                    'map' => $resource['dependent_refs']['doi_tuong'],
                ];
            }
            if ($name === 'mat_khau') {
                $field['help'] = 'Tối thiểu 6 ký tự. Để trống khi sửa nếu không đổi mật khẩu.';
                $field['required'] = false;
                $field['required_create'] = true;
            }
            if (in_array($type, ['decimal', 'number'], true)) {
                $field['step'] = $type === 'decimal' ? '0.001' : '1';
            }
            if (($length = $this->length($column)) !== null) {
                $field['maxlength'] = $length;
            }
            if ($name === 'email') {
                $field['type'] = 'email';
            }
            if (in_array($name, ['so_dien_thoai', 'dien_thoai'], true)) {
                $field['type'] = 'tel';
            }

            $fields[] = $field;
        }

        return $fields;
    }

    /**
     * Nhóm trường mặc định khi resource chưa khai báo form_sections.
     */
    protected function defaultSection(string $name, string $typeName): string
    {
        $notes = [
            'ghi_chu', 'mo_ta', 'ly_do', 'dien_giai', 'nguyen_nhan', 'phuong_an',
            'can_cu', 'cong_thuc', 'tieu_chi', 'du_lieu', 'cach_lien_ket', 'ket_qua',
        ];
        if (in_array($name, $notes, true) || in_array($typeName, ['text', 'mediumtext', 'longtext'], true)) {
            return 'Ghi chú & mô tả';
        }

        $timeNames = [
            'han_phan_hoi', 'thoi_diem', 'het_han', 'lan_su_dung_cuoi', 'lan_dang_nhap_cuoi',
            'gio_kha_dung', 'gio_bo_tri', 'gio_thuc_te', 'gio_dinh_muc', 'gio_vao', 'gio_ra',
        ];
        if (
            in_array($typeName, ['date', 'datetime', 'timestamp', 'time'], true)
            || str_starts_with($name, 'ngay_')
            || str_starts_with($name, 'gio_')
            || in_array($name, $timeNames, true)
        ) {
            return 'Thời gian';
        }

        return 'Thông tin chính';
    }

    public function sections(array $resource): array
    {        $configured = $resource['form_sections'] ?? null;
        if (! $configured) {
            return [];
        }

        $sections = [];
        foreach ($configured as $section) {
            $sections[] = [
                'title' => $section[0] ?? 'Thông tin',
                'fields' => array_values($section[1] ?? []),
            ];
        }

        return $sections;
    }

    public function listColumns(array $resource): array
    {
        $columns = [];
        $tableColumns = $this->columns($resource['table']);

        foreach ($resource['list'] ?? [] as $name) {
            if (! isset($tableColumns[$name])) {
                continue;
            }
            $ref = Lamoc::ref($name);
            $options = Lamoc::optionsFor($resource, $name);

            $columns[] = [
                'name' => $name,
                'label' => $resource['labels'][$name] ?? Lamoc::label($name),
                'type' => $ref ? 'ref' : ($options ? 'option' : $this->displayType($tableColumns[$name])),
                'options' => $options,
                'ref' => $ref,
            ];
        }

        return $columns;
    }

    /**
     * Bộ lọc nhanh gợi ý: cột trạng thái/loại và cột tham chiếu.
     */
    public function filters(array $resource): array
    {
        $tableColumns = $this->columns($resource['table']);
        $candidates = $resource['filters'] ?? null;

        if (! $candidates) {
            $candidates = [];
            foreach ($resource['list'] ?? [] as $name) {
                if (! isset($tableColumns[$name])) {
                    continue;
                }
                if (Lamoc::optionsFor($resource, $name) || Lamoc::ref($name)) {
                    $candidates[] = $name;
                }
            }
            if (isset($tableColumns['trang_thai']) && ! in_array('trang_thai', $candidates, true)) {
                array_unshift($candidates, 'trang_thai');
            }
        }

        $filters = [];
        foreach (array_slice(array_unique($candidates), 0, 6) as $name) {
            if (! isset($tableColumns[$name])) {
                continue;
            }
            $options = Lamoc::optionsFor($resource, $name);
            $ref = Lamoc::ref($name);
            if (! $options && ! $ref) {
                continue;
            }
            $filters[] = [
                'name' => $name,
                'label' => $resource['labels'][$name] ?? Lamoc::label($name),
                'type' => $options ? 'option' : 'ref',
                'options' => $options,
                'ref' => $ref,
            ];
        }

        return $filters;
    }

    public function uniqueColumns(string $table): array
    {
        static $cache = [];
        if (isset($cache[$table])) {
            return $cache[$table];
        }

        $uniques = [];
        try {
            foreach (Schema::getIndexes($table) as $index) {
                if (($index['unique'] ?? false) && count($index['columns'] ?? []) === 1) {
                    $uniques[$index['columns'][0]] = true;
                }
            }
        } catch (\Throwable) {
            // Bỏ qua nếu driver không hỗ trợ đọc index.
        }

        return $cache[$table] = $uniques;
    }

    public function typeName(array $column): string
    {
        $type = strtolower((string) ($column['type_name'] ?? ''));
        if ($type === '') {
            $type = strtolower((string) ($column['type'] ?? ''));
        }

        return preg_replace('/\(.*$/', '', $type) ?: 'varchar';
    }

    public function length(array $column): ?int
    {
        $type = (string) ($column['type'] ?? '');
        if (preg_match('/\((\d+)\)/', $type, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }

    protected function inputType(string $name, string $typeName, ?array $ref, ?array $options): string
    {
        if ($name === 'mat_khau') {
            return 'password';
        }
        if ($ref || $options) {
            return 'select';
        }

        return match (true) {
            in_array($typeName, ['tinyint', 'boolean', 'bit'], true) && in_array($name, ['thu_hoi', 'uu_tien'], true) => 'checkbox',
            in_array($typeName, ['tinyint', 'smallint', 'boolean', 'bit'], true) => 'checkbox',
            in_array($typeName, ['int', 'bigint', 'mediumint'], true) => 'number',
            in_array($typeName, ['decimal', 'float', 'double'], true) => 'decimal',
            $typeName === 'date' => 'date',
            in_array($typeName, ['datetime', 'timestamp'], true) => 'datetime',
            $typeName === 'time' => 'time',
            in_array($typeName, ['text', 'mediumtext', 'longtext'], true) => 'textarea',
            default => 'text',
        };
    }

    protected function displayType(array $column): string
    {
        return match ($this->typeName($column)) {
            'date' => 'date',
            'datetime', 'timestamp' => 'datetime',
            'time' => 'time',
            'decimal', 'float', 'double' => 'decimal',
            'int', 'bigint', 'smallint', 'tinyint', 'mediumint' => 'number',
            'text', 'mediumtext', 'longtext' => 'textarea',
            'boolean', 'bit' => 'boolean',
            default => 'text',
        };
    }

    public function hiddenColumns(): array
    {
        return $this->hiddenColumns;
    }
}
