<?php

namespace App\Services;

use App\Support\Lamoc;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlanningService
{
    public function stats(): array
    {
        $today = now()->toDateString();
        $weekStart = now()->startOfWeek(Carbon::MONDAY)->toDateString();
        $weekEnd = now()->endOfWeek(Carbon::SUNDAY)->toDateString();
        $month = now()->format('Y-m');

        $employees = DB::table('nhan_vien')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG');
        $groups = (clone $employees)
            ->selectRaw('nhom_tho, count(*) as so_nguoi')
            ->groupBy('nhom_tho')
            ->pluck('so_nguoi', 'nhom_tho')
            ->all();

        $plannedWeek = (float) DB::table('lich_san_xuat')
            ->where('deleted', 0)
            ->whereBetween('ngay', [$weekStart, $weekEnd])
            ->sum('gio_bo_tri');

        $capacityWeek = $this->capacityTotal($weekStart, $weekEnd);
        $actualMonth = (float) DB::table('nhat_ky_cong')
            ->where('deleted', 0)
            ->whereBetween('ngay', [$month.'-01', now()->endOfMonth()->toDateString()])
            ->sum('gio');

        return [
            'nhan_vien' => (clone $employees)->count(),
            'nhom' => $groups,
            'lich_tuan' => round($plannedWeek, 2),
            'quy_tuan' => round($capacityWeek, 2),
            'tai_tuan' => $capacityWeek > 0 ? round($plannedWeek / $capacityWeek * 100, 1) : 0,
            'gio_thang' => round($actualMonth, 2),
            'lenh_dang_lam' => DB::table('lenh')->where('deleted', 0)->where('trang_thai', 'DANG_LAM')->count(),
            'lenh_cho_vat_tu' => DB::table('lenh')->where('deleted', 0)->where('trang_thai', 'CHO_VAT_TU')->count(),
            'lich_hom_nay' => DB::table('lich_san_xuat')->where('deleted', 0)->whereDate('ngay', $today)->count(),
        ];
    }

    public function board(string $from, string $to, ?string $group = null): array
    {
        [$from, $to] = $this->range($from, $to, 62);
        $groups = $group ? [$group] : array_values(Lamoc::config('planning.group_order', ['CHINH', 'PHU', 'SON']));
        $dates = $this->dates($from, $to);

        $capacity = $this->capacityMap($from, $to);
        $planned = $this->plannedMap($from, $to);
        $actual = $this->actualMap($from, $to);
        $entries = $this->scheduleRows($from, $to, $group);

        $byDate = [];
        foreach ($entries as $row) {
            $byDate[$row['ngay']][$row['nhom_tho']][] = $row;
        }

        $days = [];
        foreach ($dates as $date) {
            $cells = [];
            foreach ($groups as $g) {
                $cap = round($capacity[$date][$g] ?? $this->fallbackCapacity($g), 2);
                $load = round($planned[$date][$g] ?? 0, 2);
                $done = round($actual[$date][$g] ?? 0, 2);
                $cells[$g] = [
                    'nhom_tho' => $g,
                    'quy_gio' => $cap,
                    'da_xep' => $load,
                    'thuc_te' => $done,
                    'con_lai' => round($cap - $load, 2),
                    'tai' => $cap > 0 ? round($load / $cap * 100, 1) : ($load > 0 ? 100 : 0),
                    'qua_tai' => $load > $cap + 0.0001,
                    'entries' => $byDate[$date][$g] ?? [],
                ];
            }
            $days[] = ['ngay' => $date, 'thu' => Carbon::parse($date)->isoFormat('dddd'), 'groups' => $cells];
        }

        return ['from' => $from, 'to' => $to, 'groups' => $groups, 'days' => $days];
    }

    public function scheduleRows(string $from, string $to, ?string $group = null): array
    {
        $query = DB::table('lich_san_xuat as s')
            ->leftJoin('lenh as l', 'l.id', '=', 's.lenh_id')
            ->leftJoin('nhan_vien as nv', 'nv.id', '=', 's.nhan_vien_id')
            ->where('s.deleted', 0)
            ->whereBetween('s.ngay', [$from, $to])
            ->select(
                's.*',
                'l.ma as lenh_ma',
                'l.muc_dich as lenh_muc_dich',
                'l.trang_thai as lenh_trang_thai',
                'nv.ma as nhan_vien_ma',
                'nv.ten as nhan_vien_ten'
            )
            ->orderBy('s.ngay')->orderByRaw("field(s.nhom_tho, 'CHINH', 'PHU', 'SON')")->orderBy('s.id');

        if ($group) {
            $query->where('s.nhom_tho', $group);
        }

        return $query->get()->map(fn ($r) => (array) $r)->all();
    }

    public function createSchedule(array $data, object $user): array
    {
        $payload = $this->validateSchedule($data);
        $payload['deleted'] = 0;
        $payload['created_date'] = now();
        $payload['created_user'] = $user->id;
        $payload['updated_date'] = now();
        $payload['updated_user'] = $user->id;

        $id = DB::table('lich_san_xuat')->insertGetId($payload);
        Lamoc::log($user, 'XEP_LICH', 'lich_san_xuat', $id, $payload);

        return ['row' => $this->scheduleRow($id), 'warning' => $this->overloadWarning($payload)];
    }

    public function updateSchedule(int $id, array $data, object $user): array
    {
        $row = DB::table('lich_san_xuat')->where('id', $id)->where('deleted', 0)->first();
        if (! $row) {
            throw ValidationException::withMessages(['id' => 'Không tìm thấy dòng lịch.']);
        }
        $payload = $this->validateSchedule($data, $row);
        $payload['updated_date'] = now();
        $payload['updated_user'] = $user->id;
        DB::table('lich_san_xuat')->where('id', $id)->update($payload);
        Lamoc::log($user, 'SUA_LICH', 'lich_san_xuat', $id, $payload);

        return ['row' => $this->scheduleRow($id), 'warning' => $this->overloadWarning(array_merge((array) $row, $payload), $id)];
    }

    public function deleteSchedule(int $id, object $user): array
    {
        $row = DB::table('lich_san_xuat')->where('id', $id)->where('deleted', 0)->first();
        if (! $row) {
            throw ValidationException::withMessages(['id' => 'Không tìm thấy dòng lịch.']);
        }
        DB::table('lich_san_xuat')->where('id', $id)->update([
            'deleted' => 1,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XOA_LICH', 'lich_san_xuat', $id);

        return ['message' => 'Đã xóa dòng lịch.'];
    }

    public function bulkCapacity(array $data, object $user): array
    {
        [$from, $to] = $this->range($data['from'] ?? null, $data['to'] ?? null, 62);
        $hours = (float) ($data['gio_kha_dung'] ?? Lamoc::config('planning.default_hours', 8));
        $workDays = $data['work_days'] ?? Lamoc::config('planning.work_days', [1, 2, 3, 4, 5, 6]);

        $employees = DB::table('nhan_vien')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG');
        if (! empty($data['nhan_vien_ids']) && is_array($data['nhan_vien_ids'])) {
            $employees->whereIn('id', $data['nhan_vien_ids']);
        }
        $rows = $employees->get(['id', 'nhom_tho']);
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['nhan_vien_ids' => 'Chưa có nhân viên đang hoạt động để tạo quỹ giờ.']);
        }

        $created = 0;
        $updated = 0;
        foreach ($this->dates($from, $to) as $date) {
            $weekday = (int) Carbon::parse($date)->dayOfWeekIso;
            if (! in_array($weekday, array_map('intval', $workDays), true)) {
                continue;
            }
            foreach ($rows as $employee) {
                $existing = DB::table('lich_lam')
                    ->where('nhan_vien_id', $employee->id)
                    ->whereDate('ngay', $date)
                    ->where('deleted', 0)
                    ->first();
                if ($existing) {
                    DB::table('lich_lam')->where('id', $existing->id)->update([
                        'nhom_tho' => $employee->nhom_tho,
                        'gio_kha_dung' => $hours,
                        'loai_ngay' => 'LAM_VIEC',
                        'updated_date' => now(),
                        'updated_user' => $user->id,
                    ]);
                    $updated++;
                } else {
                    DB::table('lich_lam')->insert([
                        'nhan_vien_id' => $employee->id,
                        'ngay' => $date,
                        'nhom_tho' => $employee->nhom_tho,
                        'gio_kha_dung' => $hours,
                        'loai_ngay' => 'LAM_VIEC',
                        'deleted' => 0,
                        'created_date' => now(),
                        'created_user' => $user->id,
                        'updated_date' => now(),
                        'updated_user' => $user->id,
                    ]);
                    $created++;
                }
            }
        }

        Lamoc::log($user, 'TAO_QUY_GIO', 'lich_lam', null, ['from' => $from, 'to' => $to, 'tao' => $created, 'cap_nhat' => $updated, 'gio' => $hours]);

        return ['message' => "Đã tạo $created và cập nhật $updated dòng quỹ giờ.", 'created' => $created, 'updated' => $updated];
    }

    public function worklogs(array $filters = []): array
    {
        [$from, $to] = $this->range($filters['from'] ?? null, $filters['to'] ?? null, 92);
        $query = DB::table('nhat_ky_cong as w')
            ->leftJoin('lenh as l', 'l.id', '=', 'w.lenh_id')
            ->leftJoin('nhan_vien as nv', 'nv.id', '=', 'w.nhan_vien_id')
            ->where('w.deleted', 0)
            ->whereBetween('w.ngay', [$from, $to])
            ->select('w.*', 'l.ma as lenh_ma', 'l.muc_dich as lenh_muc_dich', 'nv.ma as nhan_vien_ma', 'nv.ten as nhan_vien_ten')
            ->orderByDesc('w.ngay')->orderByDesc('w.id');

        foreach (['nhom_tho', 'loai_cong', 'lenh_id', 'nhan_vien_id'] as $field) {
            if (! empty($filters[$field])) {
                $query->where('w.'.$field, $filters[$field]);
            }
        }
        if (! empty($filters['q'])) {
            $q = '%'.trim($filters['q']).'%';
            $query->where(function ($sub) use ($q) {
                $sub->where('w.cong_doan', 'like', $q)->orWhere('w.ghi_chu', 'like', $q)
                    ->orWhere('l.ma', 'like', $q)->orWhere('nv.ten', 'like', $q);
            });
        }

        $rows = $query->limit(500)->get()->map(fn ($r) => (array) $r)->all();
        $total = array_sum(array_column($rows, 'gio'));

        return ['rows' => $rows, 'total' => round($total, 2), 'from' => $from, 'to' => $to];
    }

    public function createWorklog(array $data, object $user): array
    {
        $payload = $this->validateWorklog($data);
        $this->guardBatchHours($payload['lenh_id'] ?? null);
        $payload['deleted'] = 0;
        $payload['created_date'] = now();
        $payload['created_user'] = $user->id;
        $payload['updated_date'] = now();
        $payload['updated_user'] = $user->id;
        $id = DB::table('nhat_ky_cong')->insertGetId($payload);
        Lamoc::log($user, 'GHI_CONG', 'nhat_ky_cong', $id, $payload);

        return ['row' => $this->worklogRow($id), 'message' => 'Đã ghi nhật ký công.'];
    }

    public function updateWorklog(int $id, array $data, object $user): array
    {
        $row = DB::table('nhat_ky_cong')->where('id', $id)->where('deleted', 0)->first();
        if (! $row) {
            throw ValidationException::withMessages(['id' => 'Không tìm thấy dòng nhật ký công.']);
        }
        $payload = $this->validateWorklog($data, $row);
        $this->guardBatchHours($row->lenh_id, $payload['lenh_id'] ?? null);
        $payload['updated_date'] = now();
        $payload['updated_user'] = $user->id;
        DB::table('nhat_ky_cong')->where('id', $id)->update($payload);
        Lamoc::log($user, 'SUA_CONG', 'nhat_ky_cong', $id, $payload);

        return ['row' => $this->worklogRow($id), 'message' => 'Đã cập nhật nhật ký công.'];
    }

    public function deleteWorklog(int $id, object $user): array
    {
        $this->guardBatchHours(DB::table('nhat_ky_cong')->where('id', $id)->value('lenh_id'));
        DB::table('nhat_ky_cong')->where('id', $id)->update([
            'deleted' => 1,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XOA_CONG', 'nhat_ky_cong', $id);

        return ['message' => 'Đã xóa dòng nhật ký công.'];
    }

    private function guardBatchHours(...$jobs): void
    {
        if (DB::table('xuong_dong')->whereIn('lenh_id', $jobs)->exists()) {
            throw ValidationException::withMessages(['lenh_id' => 'Giờ thực làm của lệnh xưởng được ghi theo đợt bàn giao.']);
        }
    }

    public function lookups(): array
    {
        return [
            'employees' => DB::table('nhan_vien')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
                ->orderBy('ten')->get(['id', 'ma', 'ten', 'nhom_tho', 'gio_chuan_ngay'])
                ->map(fn ($r) => (array) $r)->all(),
            'work_orders' => DB::table('lenh')->where('deleted', 0)->whereNotIn('trang_thai', ['DONG', 'HUY'])
                ->orderByDesc('id')->get(['id', 'ma', 'muc_dich', 'trang_thai', 'ngay_bat_dau', 'ngay_cam_ket'])
                ->map(fn ($r) => (array) $r)->all(),
        ];
    }

    /**
     * Xếp lịch tự động cho một lệnh: Chính → Phụ → Sơn, tôn trọng quỹ giờ còn lại.
     */
    public function planLenh(int $lenhId, object $user, bool $save = true): array
    {
        $lenh = DB::table('lenh')->where('id', $lenhId)->where('deleted', 0)->first();
        if (! $lenh) {
            throw ValidationException::withMessages(['lenh_id' => 'Lệnh sản xuất không tồn tại.']);
        }

        $requirements = DB::table('lenh_cong')->where('lenh_id', $lenhId)->where('deleted', 0)
            ->selectRaw('nhom_tho, sum(greatest(gio_dinh_muc - gio_thuc_te, 0)) as gio')
            ->groupBy('nhom_tho')->pluck('gio', 'nhom_tho')->all();
        if (! $requirements) {
            return ['rows' => [], 'warning' => 'Lệnh chưa có nhu cầu công để xếp lịch.', 'ngay_du_kien' => null];
        }

        $groups = array_values(array_filter(
            Lamoc::config('planning.group_order', ['CHINH', 'PHU', 'SON']),
            fn ($g) => ($requirements[$g] ?? 0) > 0.0001
        ));
        $drying = (int) Lamoc::config('planning.drying_days', 1);
        $defaultHours = (float) Lamoc::config('planning.default_hours', 8);

        $start = Carbon::parse($lenh->ngay_bat_dau ?: now())->startOfDay();
        if ($start->isPast()) {
            $start = now()->startOfDay();
        }

        $plan = [];
        $warnings = [];
        $previousEnd = null;

        foreach ($groups as $index => $group) {
            $remaining = round((float) $requirements[$group], 3);
            $cursor = $start->copy();
            if ($previousEnd) {
                $cursor = $previousEnd->copy()->addDay();
                if ($group === 'SON' && $drying > 0) {
                    $cursor->addDays($drying);
                }
            }
            $firstDate = null;
            $lastDate = null;
            $guard = 0;

            while ($remaining > 0.0001 && $guard < 180) {
                $guard++;
                if (! $this->isWorkDay($cursor)) {
                    $cursor->addDay();
                    continue;
                }
                $capacity = $this->availableFor($cursor->toDateString(), $group, $lenhId);
                if ($capacity <= 0.0001) {
                    $cursor->addDay();
                    continue;
                }
                $chunk = min($remaining, $capacity);
                $plan[] = [
                    'lenh_id' => $lenhId,
                    'nhan_vien_id' => null,
                    'ngay' => $cursor->toDateString(),
                    'nhom_tho' => $group,
                    'gio_bo_tri' => round($chunk, 2),
                    'trang_thai' => 'DU_KIEN',
                    'ghi_chu' => 'Xếp lịch tự động',
                ];
                $firstDate ??= $cursor->toDateString();
                $lastDate = $cursor->toDateString();
                $remaining = round($remaining - $chunk, 3);
                $cursor->addDay();
            }

            if ($remaining > 0.0001) {
                $warnings[] = 'Nhóm '.$this->groupLabel($group).' còn thiếu '.round($remaining, 2).' giờ quỹ.';
            }
            $previousEnd = $lastDate ? Carbon::parse($lastDate) : $previousEnd;
            $plan[] = ['meta' => true, 'nhom_tho' => $group, 'bat_dau' => $firstDate, 'ket_thuc' => $lastDate];
        }

        if ($save) {
            DB::transaction(function () use ($lenhId, $plan, $user) {
                DB::table('lich_san_xuat')
                    ->where('lenh_id', $lenhId)
                    ->where('trang_thai', 'DU_KIEN')
                    ->where('deleted', 0)
                    ->update(['deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id]);

                foreach ($plan as $row) {
                    if (! empty($row['meta'])) {
                        continue;
                    }
                    DB::table('lich_san_xuat')->insert($row + [
                        'deleted' => 0,
                        'created_date' => now(),
                        'created_user' => $user->id,
                        'updated_date' => now(),
                        'updated_user' => $user->id,
                    ]);
                }
            });
            Lamoc::log($user, 'XEP_LICH_LENH', 'lenh', $lenhId, ['so_dong' => count(array_filter($plan, fn ($r) => empty($r['meta'])))]);
        }

        $dates = array_values(array_filter(array_column($plan, 'ket_thuc')));
        $rows = array_values(array_filter($plan, fn ($r) => empty($r['meta'])));

        return [
            'rows' => $rows,
            'meta' => array_values(array_filter($plan, fn ($r) => ! empty($r['meta']))),
            'ngay_du_kien' => $dates ? max($dates) : null,
            'ngay_bat_dau' => $rows[0]['ngay'] ?? null,
            'warning' => $warnings ? implode(' ', $warnings) : null,
            'default_hours' => $defaultHours,
        ];
    }

    public function capacityTotal(string $from, string $to): float
    {
        $map = $this->capacityMap($from, $to);
        $total = 0;
        foreach ($this->dates($from, $to) as $date) {
            foreach (Lamoc::config('planning.group_order', ['CHINH', 'PHU', 'SON']) as $group) {
                $total += $map[$date][$group] ?? $this->fallbackCapacity($group);
            }
        }

        return $total;
    }

    protected function validateSchedule(array $data, ?object $existing = null): array
    {
        $lenhId = (int) ($data['lenh_id'] ?? $existing->lenh_id ?? 0);
        $lenh = DB::table('lenh')->where('id', $lenhId)->where('deleted', 0)->first();
        if (! $lenh) {
            throw ValidationException::withMessages(['lenh_id' => 'Lệnh sản xuất không tồn tại.']);
        }
        $group = $data['nhom_tho'] ?? $existing->nhom_tho ?? null;
        if (! in_array($group, ['CHINH', 'PHU', 'SON'], true)) {
            throw ValidationException::withMessages(['nhom_tho' => 'Nhóm thợ không hợp lệ.']);
        }
        $hours = (float) ($data['gio_bo_tri'] ?? $existing->gio_bo_tri ?? 0);
        if ($hours <= 0) {
            throw ValidationException::withMessages(['gio_bo_tri' => 'Giờ bố trí phải lớn hơn 0.']);
        }
        $date = $data['ngay'] ?? $existing->ngay ?? now()->toDateString();
        if (! $date) {
            throw ValidationException::withMessages(['ngay' => 'Cần chọn ngày xếp lịch.']);
        }
        $employeeId = $data['nhan_vien_id'] ?? $existing->nhan_vien_id ?? null;
        if ($employeeId) {
            $employee = DB::table('nhan_vien')->where('id', (int) $employeeId)->where('deleted', 0)->first();
            if (! $employee) {
                throw ValidationException::withMessages(['nhan_vien_id' => 'Nhân viên không tồn tại.']);
            }
            $already = (float) DB::table('lich_san_xuat')
                ->where('nhan_vien_id', (int) $employeeId)
                ->whereDate('ngay', $date)
                ->where('deleted', 0)
                ->when($existing, fn ($q) => $q->where('id', '<>', $existing->id))
                ->sum('gio_bo_tri');
            $limit = (float) ($employee->gio_chuan_ngay ?? Lamoc::config('planning.default_hours', 8));
            if ($already + $hours > $limit + 0.0001) {
                throw ValidationException::withMessages([
                    'gio_bo_tri' => 'Nhân viên '.$employee->ten.' đã được xếp '.$already.' giờ trong ngày, vượt giờ chuẩn '.$limit.' giờ.',
                ]);
            }
        }

        return [
            'lenh_id' => $lenhId,
            'nhan_vien_id' => $employeeId ?: null,
            'ngay' => $date,
            'nhom_tho' => $group,
            'gio_bo_tri' => round($hours, 2),
            'trang_thai' => $data['trang_thai'] ?? $existing->trang_thai ?? 'DU_KIEN',
            'ghi_chu' => array_key_exists('ghi_chu', $data) ? ($data['ghi_chu'] ?: null) : ($existing->ghi_chu ?? null),
        ];
    }

    protected function validateWorklog(array $data, ?object $existing = null): array
    {
        $employeeId = (int) ($data['nhan_vien_id'] ?? $existing->nhan_vien_id ?? 0);
        $employee = $employeeId ? DB::table('nhan_vien')->where('id', $employeeId)->where('deleted', 0)->first() : null;
        if (! $employee) {
            throw ValidationException::withMessages(['nhan_vien_id' => 'Cần chọn nhân viên.']);
        }
        $lenhId = $data['lenh_id'] ?? $existing->lenh_id ?? null;
        if ($lenhId) {
            $exists = DB::table('lenh')->where('id', (int) $lenhId)->where('deleted', 0)->exists();
            if (! $exists) {
                throw ValidationException::withMessages(['lenh_id' => 'Lệnh sản xuất không tồn tại.']);
            }
        }
        $hours = (float) ($data['gio'] ?? $existing->gio ?? 0);
        $max = (float) Lamoc::config('hr.max_hours_day', 16);
        if ($hours <= 0 || $hours > $max) {
            throw ValidationException::withMessages(['gio' => 'Giờ công phải lớn hơn 0 và không vượt '.$max.' giờ.']);
        }

        return [
            'lenh_id' => $lenhId ? (int) $lenhId : null,
            'nhan_vien_id' => $employeeId,
            'nhom_tho' => $data['nhom_tho'] ?? $existing->nhom_tho ?? $employee->nhom_tho,
            'ngay' => $data['ngay'] ?? $existing->ngay ?? now()->toDateString(),
            'loai_cong' => $data['loai_cong'] ?? $existing->loai_cong ?? 'TRUC_TIEP',
            'cong_doan' => $data['cong_doan'] ?? $existing->cong_doan ?? null,
            'gio' => round($hours, 2),
            'ghi_chu' => array_key_exists('ghi_chu', $data) ? ($data['ghi_chu'] ?: null) : ($existing->ghi_chu ?? null),
        ];
    }

    protected function overloadWarning(array $payload, ?int $excludeId = null): ?string
    {
        $date = $payload['ngay'];
        $group = $payload['nhom_tho'];
        $capacity = $this->capacityMap($date, $date)[$date][$group] ?? $this->fallbackCapacity($group);
        $planned = (float) DB::table('lich_san_xuat')
            ->whereDate('ngay', $date)
            ->where('nhom_tho', $group)
            ->where('deleted', 0)
            ->when($excludeId, fn ($q) => $q->where('id', '<>', $excludeId))
            ->sum('gio_bo_tri');
        if ($excludeId) {
            $planned += (float) $payload['gio_bo_tri'];
        }
        if ($planned > $capacity + 0.0001) {
            return 'Nhóm '.$this->groupLabel($group).' ngày '.Carbon::parse($date)->format('d/m').' đã vượt quỹ '.round($planned - $capacity, 2).' giờ.';
        }

        return null;
    }

    protected function scheduleRow(int $id): ?array
    {
        $row = DB::table('lich_san_xuat as s')
            ->leftJoin('lenh as l', 'l.id', '=', 's.lenh_id')
            ->leftJoin('nhan_vien as nv', 'nv.id', '=', 's.nhan_vien_id')
            ->where('s.id', $id)
            ->select('s.*', 'l.ma as lenh_ma', 'l.muc_dich as lenh_muc_dich', 'nv.ma as nhan_vien_ma', 'nv.ten as nhan_vien_ten')
            ->first();

        return $row ? (array) $row : null;
    }

    protected function worklogRow(int $id): ?array
    {
        $row = DB::table('nhat_ky_cong as w')
            ->leftJoin('lenh as l', 'l.id', '=', 'w.lenh_id')
            ->leftJoin('nhan_vien as nv', 'nv.id', '=', 'w.nhan_vien_id')
            ->where('w.id', $id)
            ->select('w.*', 'l.ma as lenh_ma', 'l.muc_dich as lenh_muc_dich', 'nv.ma as nhan_vien_ma', 'nv.ten as nhan_vien_ten')
            ->first();

        return $row ? (array) $row : null;
    }

    protected function capacityMap(string $from, string $to): array
    {
        $rows = DB::table('lich_lam')
            ->where('deleted', 0)
            ->where('loai_ngay', 'LAM_VIEC')
            ->whereBetween('ngay', [$from, $to])
            ->selectRaw('ngay, nhom_tho, sum(gio_kha_dung) as gio')
            ->groupBy('ngay', 'nhom_tho')->get();

        $map = [];
        foreach ($rows as $row) {
            $date = substr((string) $row->ngay, 0, 10);
            $map[$date][$row->nhom_tho] = (float) $row->gio;
        }

        return $map;
    }

    protected function plannedMap(string $from, string $to): array
    {
        $rows = DB::table('lich_san_xuat')
            ->where('deleted', 0)
            ->whereBetween('ngay', [$from, $to])
            ->selectRaw('ngay, nhom_tho, sum(gio_bo_tri) as gio')
            ->groupBy('ngay', 'nhom_tho')->get();
        $map = [];
        foreach ($rows as $row) {
            $map[substr((string) $row->ngay, 0, 10)][$row->nhom_tho] = (float) $row->gio;
        }

        return $map;
    }

    protected function actualMap(string $from, string $to): array
    {
        $rows = DB::table('nhat_ky_cong')
            ->where('deleted', 0)
            ->whereBetween('ngay', [$from, $to])
            ->selectRaw('ngay, nhom_tho, sum(gio) as gio')
            ->groupBy('ngay', 'nhom_tho')->get();
        $map = [];
        foreach ($rows as $row) {
            $map[substr((string) $row->ngay, 0, 10)][$row->nhom_tho] = (float) $row->gio;
        }

        return $map;
    }

    protected function fallbackCapacity(string $group): float
    {
        $count = DB::table('nhan_vien')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')->where('nhom_tho', $group)->count();

        return $count * (float) Lamoc::config('planning.default_hours', 8);
    }

    protected function availableFor(string $date, string $group, ?int $excludeLenhId = null): float
    {
        $map = $this->capacityMap($date, $date);
        $capacity = $map[$date][$group] ?? $this->fallbackCapacity($group);
        $planned = (float) DB::table('lich_san_xuat')
            ->whereDate('ngay', $date)
            ->where('nhom_tho', $group)
            ->where('deleted', 0)
            ->when($excludeLenhId, fn ($q) => $q->where('lenh_id', '<>', $excludeLenhId))
            ->sum('gio_bo_tri');

        return max(0, round($capacity - $planned, 3));
    }

    protected function isWorkDay(Carbon $date): bool
    {
        $workDays = array_map('intval', Lamoc::config('planning.work_days', [1, 2, 3, 4, 5, 6]));
        if (in_array($date->dayOfWeekIso, $workDays, true)) {
            return true;
        }
        $exists = DB::table('lich_lam')->whereDate('ngay', $date->toDateString())->where('deleted', 0)
            ->where('loai_ngay', 'LAM_VIEC')->exists();

        return $exists;
    }

    protected function range(?string $from, ?string $to, int $maxDays): array
    {
        $from = $from ?: now()->startOfWeek(Carbon::MONDAY)->toDateString();
        $to = $to ?: now()->endOfWeek(Carbon::SUNDAY)->toDateString();
        $start = Carbon::parse($from);
        $end = Carbon::parse($to);
        if ($end->lt($start)) {
            [$start, $end] = [$end, $start];
        }
        if ($start->diffInDays($end) > $maxDays) {
            $end = $start->copy()->addDays($maxDays);
        }

        return [$start->toDateString(), $end->toDateString()];
    }

    protected function dates(string $from, string $to): array
    {
        $dates = [];
        $cursor = Carbon::parse($from);
        $end = Carbon::parse($to);
        while ($cursor->lte($end)) {
            $dates[] = $cursor->toDateString();
            $cursor->addDay();
        }

        return $dates;
    }

    protected function groupLabel(string $group): string
    {
        return Lamoc::config('option_sets.work_group.'.$group, $group);
    }
}
