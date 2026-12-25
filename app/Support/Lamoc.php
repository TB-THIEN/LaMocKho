<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class Lamoc
{
    public static function config(?string $key = null, $default = null)
    {
        $config = config('lamoc');

        return $key === null ? $config : data_get($config, $key, $default);
    }

    public static function modulesFor(?object $user): array
    {
        $modules = [];
        foreach (self::config('modules', []) as $key => $module) {
            if (! self::canModule($user, $key)) {
                continue;
            }
            $module['key'] = $key;
            $module['resources'] = array_values(array_filter(
                $module['resources'] ?? [],
                fn ($r) => isset(self::config('resources')[$r]) && self::canResource($user, $r)
            ));
            $modules[$key] = $module;
        }

        return $modules;
    }

    public static function canModule(?object $user, string $moduleKey): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->vai_tro_chinh === 'XUONG') {
            return $moduleKey === 'dashboard';
        }
        if (($user->vai_tro_chinh ?? null) === 'ADMIN') {
            return true;
        }

        $module = self::config("modules.$moduleKey");
        if (! $module) {
            return false;
        }
        $roles = $module['roles'] ?? null;

        return ! $roles || in_array($user->vai_tro_chinh, $roles, true);
    }

    public static function canResource(?object $user, string $resourceKey): bool
    {
        $moduleKey = self::moduleOf($resourceKey);

        return $moduleKey ? self::canModule($user, $moduleKey) : false;
    }

    public static function moduleOf(string $resourceKey): ?string
    {
        foreach (self::config('modules', []) as $key => $module) {
            if (in_array($resourceKey, $module['resources'] ?? [], true)) {
                return $key;
            }
        }

        return null;
    }

    public static function module(string $moduleKey): ?array
    {
        $module = self::config("modules.$moduleKey");
        if (! $module) {
            return null;
        }
        $module['key'] = $moduleKey;

        return $module;
    }

    public static function resource(string $key): ?array
    {
        $resource = self::config("resources.$key");
        if (! $resource) {
            return null;
        }
        $resource['key'] = $key;
        $resource['module'] = self::moduleOf($key);

        return $resource;
    }

    public static function label(string $column): string
    {
        $label = self::config("labels.$column");
        if ($label) {
            return $label;
        }

        // Cột tham chiếu chưa có nhãn riêng: dùng nhãn của đối tượng gốc.
        if (str_ends_with($column, '_id')) {
            $base = substr($column, 0, -3);
            $baseLabel = self::config("labels.$base");
            if ($baseLabel) {
                return $baseLabel;
            }
        }

        return str($column)->replace('_', ' ')->title()->toString();
    }

    public static function optionsFor(array $resource, string $column): ?array
    {
        $set = $resource['options'][$column] ?? null;

        return $set ? (self::config("option_sets.$set") ?? null) : null;
    }

    public static function optionLabel(array $resource, string $column, $value): ?string
    {
        $options = self::optionsFor($resource, $column);

        return $options && isset($options[$value]) ? $options[$value] : null;
    }

    public static function ref(string $column): ?array
    {
        return self::config("refs.$column");
    }

    public static function groupTitle(string $groupKey): string
    {
        return self::config("groups.$groupKey") ?? $groupKey;
    }

    /**
     * Ghi nhật ký thao tác. Dùng DB trực tiếp để không phụ thuộc model.
     */
    public static function log(?object $user, string $event, string $object, $objectId = null, $payload = null): void
    {
        try {
            DB::table('nhat_ky')->insert([
                'tai_khoan_id' => $user->id ?? null,
                'ten_dang_nhap' => $user->ten_dang_nhap ?? 'system',
                'su_kien' => $event,
                'doi_tuong' => $object,
                'doi_tuong_id' => $objectId,
                'du_lieu' => is_string($payload) ? $payload : ($payload ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null),
                'ip' => request()->ip(),
                'thoi_diem' => now(),
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id ?? null,
                'updated_date' => now(),
                'updated_user' => $user->id ?? null,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public static function money($value): string
    {
        return number_format((float) $value, 0, ',', '.').' đ';
    }
}
