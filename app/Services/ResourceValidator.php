<?php

namespace App\Services;

use App\Support\Lamoc;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ResourceValidator
{
    public function __construct(protected SchemaMeta $schema) {}

    /**
     * Kiểm tra dữ liệu theo schema thật của bảng. Chỉ trả về các cột được phép ghi.
     */
    public function validate(array $resource, array $data, ?int $id = null, bool $creating = true): array
    {
        $table = $resource['table'];
        $columns = $this->schema->columns($table);
        $uniques = $this->schema->uniqueColumns($table);
        $rules = [];
        $attributes = [];

        foreach ($this->schema->editableColumns($table, $resource) as $name) {
            $column = $columns[$name];
            $type = $this->schema->typeName($column);
            $default = $column['default'] ?? null;
            $isRequired = ! $column['nullable'] && $default === null && empty($column['auto_increment']);
            $rule = [];

            if ($name === 'mat_khau') {
                $rule[] = $creating ? 'required' : 'nullable';
                $rule[] = 'string';
                $rule[] = 'min:6';
                $rules[$name] = $rule;
                $attributes[$name] = $resource['labels'][$name] ?? Lamoc::label($name);

                continue;
            }

            if ($creating && $isRequired) {
                $rule[] = 'required';
            } else {
                $rule[] = 'nullable';
            }

            $rule = array_merge($rule, $this->typeRules($name, $type, $column));

            if (isset($uniques[$name]) && ! in_array($name, ['email'], true)) {
                $unique = Rule::unique($table, $name);
                if (! $creating && $id) {
                    $unique->ignore($id);
                }
                $rule[] = $unique;
            }

            if ($name === 'email') {
                $rule[] = 'email';
                $rule[] = 'max:150';
                $unique = Rule::unique($table, 'email');
                if (! $creating && $id) {
                    $unique->ignore($id);
                }
                $rule[] = $unique;
            }

            $ref = Lamoc::ref($name);
            if ($ref) {
                $rule[] = 'integer';
                $rule[] = 'exists:'.$ref['table'].',id';
            }

            $rules[$name] = array_values(array_unique($rule, SORT_REGULAR));
            $attributes[$name] = $resource['labels'][$name] ?? Lamoc::label($name);
        }

        $validated = Validator::make($data, $rules, $this->messages(), $attributes)->validate();
        if ($table === 'tai_khoan') {
            $current = $id ? (array) DB::table($table)->find($id, ['vai_tro_chinh', 'nhan_vien_id']) : [];
            $validated['nhan_vien_id'] = AdminService::workerLink($validated + $current);
        }

        if (isset($validated['mat_khau']) && $validated['mat_khau'] === '') {
            unset($validated['mat_khau']);
        }

        return $validated;
    }

    protected function typeRules(string $name, string $type, array $column): array
    {
        $length = $this->schema->length($column);

        return match (true) {
            in_array($type, ['tinyint', 'boolean', 'bit'], true) => ['boolean'],
            in_array($type, ['int', 'bigint', 'mediumint', 'smallint'], true) => ['integer'],
            in_array($type, ['decimal', 'float', 'double'], true) => ['numeric'],
            $type === 'date' => ['date'],
            in_array($type, ['datetime', 'timestamp'], true) => ['date'],
            $type === 'time' => ['date_format:H:i,H:i:s'],
            in_array($type, ['text', 'mediumtext', 'longtext'], true) => ['string'],
            $name === 'email' => ['string', 'max:150'],
            default => array_values(array_filter(['string', $length ? 'max:'.$length : null])),
        };
    }

    protected function messages(): array
    {
        return [
            'required' => ':attribute không được để trống.',
            'string' => ':attribute phải là chuỗi ký tự.',
            'integer' => ':attribute phải là số nguyên.',
            'numeric' => ':attribute phải là số.',
            'boolean' => ':attribute chỉ nhận giá trị bật/tắt.',
            'date' => ':attribute không phải ngày hợp lệ.',
            'date_format' => ':attribute không đúng định dạng giờ.',
            'email' => ':attribute không đúng định dạng email.',
            'max' => ':attribute không được vượt quá :max ký tự.',
            'min' => ':attribute phải có ít nhất :min ký tự.',
            'unique' => ':attribute đã tồn tại, vui lòng chọn giá trị khác.',
            'exists' => ':attribute được chọn không tồn tại.',
        ];
    }
}
