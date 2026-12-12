<?php

namespace App\Services;

use App\Support\Lamoc;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HrService
{
    public function stats(?string $month = null): array
    {
        $month = $this->month($month);
        $start = $month.'-01';
        $end = Carbon::parse($start)->endOfMonth()->toDateString();

        $employees = DB::table('nhan_vien')->where('deleted', 0);
        $groups = (clone $employees)->where('trang_thai', 'HOAT_DONG')
            ->selectRaw('nhom_tho, count(*) as so_nguoi')->groupBy('nhom_tho')->pluck('so_nguoi', 'nhom_tho')->all();
        $hours = (float) DB::table('cham_cong')->where('deleted', 0)->whereBetween('ngay', [$start, $end])->sum('gio_thuc_te');
        $worklogs = (float) DB::table('nhat_ky_cong')->where('deleted', 0)->whereBetween('ngay', [$start, $end])->sum('gio');

        return [
            'nhan_vien' => (clone $employees)->where('trang_thai', 'HOAT_DONG')->count(),
            'tong_ho_so' => (clone $employees)->count(),
            'nhom' => $groups,
            'gio_cham' => round($hours, 2),
            'gio_nhat_ky' => round($worklogs, 2),
            'ky_nang' => DB::table('nhan_vien_ky_nang')->where('deleted', 0)->count(),
            'cham_cong_thang' => DB::table('cham_cong')->where('deleted', 0)->whereBetween('ngay', [$start, $end])->count(),
            'month' => $month,
        ];
    }

    public function employees(array $filters = []): array
    {
        $month = $this->month($filters['month'] ?? null);
        $start = $month.'-01';
        $end = Carbon::parse($start)->endOfMonth()->toDateString();

        $query = DB::table('nhan_vien as nv')
            ->where('nv.deleted', 0)
            ->select('nv.*')
            ->selectSub(
                DB::table('cham_cong')->selectRaw('coalesce(sum(gio_thuc_te), 0)')
                    ->whereColumn('cham_cong.nhan_vien_id', 'nv.id')->where('cham_cong.deleted', 0)
                    ->whereBetween('cham_cong.ngay', [$start, $end]),
                'gio_thang'
            )
            ->selectSub(
                DB::table('cham_cong')->selectRaw('count(*)')
                    ->whereColumn('cham_cong.nhan_vien_id', 'nv.id')->where('cham_cong.deleted', 0)
                    ->where('cham_cong.trang_thai', 'DU_MAT')
                    ->whereBetween('cham_cong.ngay', [$start, $end]),
                'ngay_cong'
            )
            ->selectSub(
                DB::table('nhan_vien_ky_nang')->selectRaw('count(*)')
                    ->whereColumn('nhan_vien_ky_nang.nhan_vien_id', 'nv.id')->where('nhan_vien_ky_nang.deleted', 0),
                'so_ky_nang'
            )
            ->orderByRaw("field(nv.nhom_tho, 'CHINH', 'PHU', 'SON')")->orderBy('nv.ten');

        if (! empty($filters['nhom_tho'])) {
            $query->where('nv.nhom_tho', $filters['nhom_tho']);
        }
        if (! empty($filters['trang_thai'])) {
            $query->where('nv.trang_thai', $filters['trang_thai']);
        }
        if (! empty($filters['q'])) {
            $q = '%'.trim($filters['q']).'%';
            $query->where(function ($sub) use ($q) {
                $sub->where('nv.ma', 'like', $q)->orWhere('nv.ten', 'like', $q)
                    ->orWhere('nv.chuc_vu', 'like', $q)->orWhere('nv.dien_thoai', 'like', $q);
            });
        }

        return ['rows' => $query->get()->map(fn ($r) => (array) $r)->all(), 'month' => $month];
    }

    public function employeeDetail(int $id): array
    {
        $employee = DB::table('nhan_vien')->where('id', $id)->where('deleted', 0)->first();
        if (! $employee) {
            throw ValidationException::withMessages(['id' => 'Nhân viên không tồn tại.']);
        }
        $skills = DB::table('nhan_vien_ky_nang')->where('nhan_vien_id', $id)->where('deleted', 0)
            ->orderByDesc('ngay_danh_gia')->orderByDesc('id')->get()->map(fn ($r) => (array) $r)->all();
        $attendance = DB::table('cham_cong')->where('nhan_vien_id', $id)->where('deleted', 0)
            ->orderByDesc('ngay')->limit(31)->get()->map(fn ($r) => (array) $r)->all();
        $month = now()->format('Y-m');
        $hours = (float) DB::table('cham_cong')->where('nhan_vien_id', $id)->where('deleted', 0)
            ->whereBetween('ngay', [$month.'-01', now()->endOfMonth()->toDateString()])->sum('gio_thuc_te');

        return [
            'employee' => (array) $employee,
            'skills' => $skills,
            'attendance' => $attendance,
            'gio_thang' => round($hours, 2),
            'luong_thang' => round($hours * (float) $employee->don_gia_gio, 2),
        ];
    }

    public function attendanceMonth(?string $month, ?string $group = null): array
    {
        $month = $this->month($month);
        $start = Carbon::parse($month.'-01');
        $end = $start->copy()->endOfMonth();
        $dates = $this->dates($start, $end);

        $employees = DB::table('nhan_vien')->where('deleted', 0)
            ->when($group, fn ($q) => $q->where('nhom_tho', $group))
            ->orderByRaw("field(nhom_tho, 'CHINH', 'PHU', 'SON')")->orderBy('ten')
            ->get(['id', 'ma', 'ten', 'nhom_tho', 'gio_chuan_ngay', 'don_gia_gio', 'trang_thai']);

        $rows = DB::table('cham_cong')->where('deleted', 0)
            ->whereBetween('ngay', [$start->toDateString(), $end->toDateString()])
            ->get(['id', 'nhan_vien_id', 'ngay', 'gio_vao', 'gio_ra', 'gio_thuc_te', 'trang_thai', 'ghi_chu']);

        $capacity = DB::table('lich_lam')->where('deleted', 0)->where('loai_ngay', 'LAM_VIEC')
            ->whereBetween('ngay', [$start->toDateString(), $end->toDateString()])
            ->selectRaw('nhan_vien_id, count(*) as so_ngay, sum(gio_kha_dung) as gio')
            ->groupBy('nhan_vien_id')->get()->keyBy('nhan_vien_id');

        $map = [];
        foreach ($rows as $row) {
            $map[$row->nhan_vien_id][substr((string) $row->ngay, 0, 10)] = (array) $row;
        }

        $list = [];
        foreach ($employees as $employee) {
            $cells = [];
            $present = 0;
            $absent = 0;
            $hours = 0.0;
            foreach ($dates as $date) {
                $cell = $map[$employee->id][$date['date']] ?? null;
                if ($cell) {
                    if ($cell['trang_thai'] === 'DU_MAT') {
                        $present++;
                    } else {
                        $absent++;
                    }
                    $hours += (float) $cell['gio_thuc_te'];
                }
                $cells[$date['date']] = $cell;
            }
            $standard = $capacity[$employee->id] ?? null;
            $list[] = [
                'id' => $employee->id,
                'ma' => $employee->ma,
                'ten' => $employee->ten,
                'nhom_tho' => $employee->nhom_tho,
                'don_gia_gio' => $employee->don_gia_gio,
                'gio_chuan_ngay' => $employee->gio_chuan_ngay,
                'trang_thai' => $employee->trang_thai,
                'so_ngay_chuan' => $standard ? (int) $standard->so_ngay : 0,
                'gio_chuan' => $standard ? round((float) $standard->gio, 2) : 0,
                'ngay_cong' => $present,
                'ngay_vang' => $absent,
                'gio_thuc_te' => round($hours, 2),
                'cells' => $cells,
            ];
        }

        return ['month' => $month, 'days' => $dates, 'employees' => $list];
    }

    public function attendanceDay(string $date, ?string $group = null): array
    {
        $date = Carbon::parse($date)->toDateString();
        $employees = DB::table('nhan_vien')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
            ->when($group, fn ($q) => $q->where('nhom_tho', $group))
            ->orderByRaw("field(nhom_tho, 'CHINH', 'PHU', 'SON')")->orderBy('ten')
            ->get(['id', 'ma', 'ten', 'nhom_tho', 'gio_chuan_ngay']);

        $existing = DB::table('cham_cong')->where('deleted', 0)->whereDate('ngay', $date)->get()->keyBy('nhan_vien_id');
        $schedule = DB::table('lich_lam')->where('deleted', 0)->whereDate('ngay', $date)->get()->keyBy('nhan_vien_id');

        $rows = [];
        foreach ($employees as $employee) {
            $row = $existing[$employee->id] ?? null;
            $shift = $schedule[$employee->id] ?? null;
            $rows[] = [
                'nhan_vien_id' => $employee->id,
                'ma' => $employee->ma,
                'ten' => $employee->ten,
                'nhom_tho' => $employee->nhom_tho,
                'gio_chuan_ngay' => $employee->gio_chuan_ngay,
                'gio_kha_dung' => $shift ? (float) $shift->gio_kha_dung : null,
                'id' => $row->id ?? null,
                'gio_vao' => $row->gio_vao ?? null,
                'gio_ra' => $row->gio_ra ?? null,
                'gio_thuc_te' => $row ? (float) $row->gio_thuc_te : 0,
                'trang_thai' => $row->trang_thai ?? 'DU_MAT',
                'ghi_chu' => $row->ghi_chu ?? null,
            ];
        }

        return ['date' => $date, 'rows' => $rows];
    }

    public function saveAttendance(array $rows, object $user): array
    {
        if (! is_array($rows) || $rows === []) {
            throw ValidationException::withMessages(['rows' => 'Cần ít nhất một dòng chấm công.']);
        }
        $saved = 0;
        $max = (float) Lamoc::config('hr.max_hours_day', 16);

        DB::transaction(function () use ($rows, $user, $max, &$saved) {
            foreach ($rows as $row) {
                $employeeId = (int) ($row['nhan_vien_id'] ?? 0);
                $date = $row['ngay'] ?? null;
                if (! $employeeId || ! $date) {
                    continue;
                }
                $employee = DB::table('nhan_vien')->where('id', $employeeId)->where('deleted', 0)->first();
                if (! $employee) {
                    throw ValidationException::withMessages(['rows' => 'Có dòng chấm công trỏ tới nhân viên không tồn tại.']);
                }
                $status = $row['trang_thai'] ?? 'DU_MAT';
                if (! in_array($status, ['DU_MAT', 'VANG_CO_PHEP', 'VANG_KHONG_PHEP'], true)) {
                    throw ValidationException::withMessages(['rows' => 'Trạng thái chấm công không hợp lệ.']);
                }
                $hours = (float) ($row['gio_thuc_te'] ?? 0);
                if ($status !== 'DU_MAT') {
                    $hours = 0;
                } elseif ($hours <= 0) {
                    $hours = (float) ($employee->gio_chuan_ngay ?? Lamoc::config('hr.default_hours', 8));
                }
                if ($hours > $max) {
                    throw ValidationException::withMessages(['rows' => 'Giờ công của '.$employee->ten.' vượt '.$max.' giờ/ngày.']);
                }

                $payload = [
                    'nhan_vien_id' => $employeeId,
                    'ngay' => Carbon::parse($date)->toDateString(),
                    'gio_vao' => $row['gio_vao'] ?? null,
                    'gio_ra' => $row['gio_ra'] ?? null,
                    'gio_thuc_te' => round($hours, 2),
                    'trang_thai' => $status,
                    'ghi_chu' => $row['ghi_chu'] ?? null,
                    'deleted' => 0,
                    'updated_date' => now(),
                    'updated_user' => $user->id,
                ];

                $existing = DB::table('cham_cong')->where('nhan_vien_id', $employeeId)
                    ->whereDate('ngay', $payload['ngay'])->first();
                if ($existing) {
                    DB::table('cham_cong')->where('id', $existing->id)->update($payload);
                } else {
                    DB::table('cham_cong')->insert($payload + [
                        'created_date' => now(),
                        'created_user' => $user->id,
                    ]);
                }
                $saved++;
            }
        });

        Lamoc::log($user, 'CHAM_CONG', 'cham_cong', null, ['so_dong' => $saved]);

        return ['message' => 'Đã lưu '.$saved.' dòng chấm công.', 'saved' => $saved];
    }

    public function generateAttendance(string $month, object $user, ?string $group = null): array
    {
        $month = $this->month($month);
        $start = Carbon::parse($month.'-01');
        $end = $start->copy()->endOfMonth();
        $employees = DB::table('nhan_vien')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
            ->when($group, fn ($q) => $q->where('nhom_tho', $group))->get(['id', 'gio_chuan_ngay', 'nhom_tho']);
        if ($employees->isEmpty()) {
            throw ValidationException::withMessages(['month' => 'Chưa có nhân viên đang hoạt động.']);
        }

        $created = 0;
        $existing = DB::table('cham_cong')->where('deleted', 0)
            ->whereBetween('ngay', [$start->toDateString(), $end->toDateString()])
            ->get(['nhan_vien_id', 'ngay'])->map(fn ($r) => $r->nhan_vien_id.'|'.substr((string) $r->ngay, 0, 10))->all();
        $shifts = DB::table('lich_lam')->where('deleted', 0)->where('loai_ngay', 'LAM_VIEC')
            ->whereBetween('ngay', [$start->toDateString(), $end->toDateString()])
            ->get()->keyBy(fn ($r) => $r->nhan_vien_id.'|'.substr((string) $r->ngay, 0, 10));

        DB::transaction(function () use ($employees, $start, $end, $user, &$created, $existing, $shifts) {
            $cursor = $start->copy();
            while ($cursor->lte($end)) {
                $date = $cursor->toDateString();
                $isSunday = $cursor->dayOfWeekIso === 7;
                foreach ($employees as $employee) {
                    $key = $employee->id.'|'.$date;
                    if (in_array($key, $existing, true)) {
                        continue;
                    }
                    $shift = $shifts[$key] ?? null;
                    if (! $shift && $isSunday) {
                        continue;
                    }
                    $hours = $shift ? (float) $shift->gio_kha_dung : (float) ($employee->gio_chuan_ngay ?? Lamoc::config('hr.default_hours', 8));
                    DB::table('cham_cong')->insert([
                        'nhan_vien_id' => $employee->id,
                        'ngay' => $date,
                        'gio_vao' => null,
                        'gio_ra' => null,
                        'gio_thuc_te' => $hours,
                        'trang_thai' => 'DU_MAT',
                        'ghi_chu' => 'Sinh từ lịch làm',
                        'deleted' => 0,
                        'created_date' => now(),
                        'created_user' => $user->id,
                        'updated_date' => now(),
                        'updated_user' => $user->id,
                    ]);
                    $created++;
                }
                $cursor->addDay();
            }
        });

        Lamoc::log($user, 'SINH_CHAM_CONG', 'cham_cong', null, ['month' => $month, 'tao' => $created]);

        return ['message' => "Đã sinh $created dòng chấm công từ lịch làm.", 'created' => $created];
    }

    public function payroll(?string $month, ?string $group = null): array
    {
        $month = $this->month($month);
        $start = $month.'-01';
        $end = Carbon::parse($start)->endOfMonth()->toDateString();

        $employees = DB::table('nhan_vien')->where('deleted', 0)
            ->when($group, fn ($q) => $q->where('nhom_tho', $group))
            ->orderByRaw("field(nhom_tho, 'CHINH', 'PHU', 'SON')")->orderBy('ten')
            ->get(['id', 'ma', 'ten', 'nhom_tho', 'don_gia_gio', 'gio_chuan_ngay', 'trang_thai']);
        $actual = DB::table('cham_cong')->where('deleted', 0)->whereBetween('ngay', [$start, $end])
            ->selectRaw("nhan_vien_id, sum(gio_thuc_te) as gio, sum(case when trang_thai = 'DU_MAT' then 1 else 0 end) as ngay_cong, sum(case when trang_thai <> 'DU_MAT' then 1 else 0 end) as ngay_vang")
            ->groupBy('nhan_vien_id')->get()->keyBy('nhan_vien_id');

        $rows = [];
        $total = 0;
        foreach ($employees as $employee) {
            $data = $actual[$employee->id] ?? null;
            $hours = $data ? (float) $data->gio : 0;
            $salary = round($hours * (float) $employee->don_gia_gio, 2);
            $total += $salary;
            $rows[] = [
                'nhan_vien_id' => $employee->id,
                'ma' => $employee->ma,
                'ten' => $employee->ten,
                'nhom_tho' => $employee->nhom_tho,
                'don_gia_gio' => (float) $employee->don_gia_gio,
                'ngay_cong' => $data ? (int) $data->ngay_cong : 0,
                'ngay_vang' => $data ? (int) $data->ngay_vang : 0,
                'gio_thuc_te' => round($hours, 2),
                'luong' => $salary,
            ];
        }

        return ['month' => $month, 'rows' => $rows, 'tong_luong' => round($total, 2)];
    }

    protected function month(?string $month): string
    {
        if ($month && preg_match('/^\d{4}-\d{2}$/', $month)) {
            return $month;
        }

        return now()->format('Y-m');
    }

    protected function dates(Carbon $start, Carbon $end): array
    {
        $dates = [];
        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            $dates[] = [
                'date' => $cursor->toDateString(),
                'day' => $cursor->day,
                'weekday' => $cursor->dayOfWeekIso,
                'label' => $cursor->isoFormat('dd'),
                'weekend' => $cursor->dayOfWeekIso === 7,
            ];
            $cursor->addDay();
        }

        return $dates;
    }
}
