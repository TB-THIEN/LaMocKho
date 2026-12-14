<?php

namespace App\Services;

use App\Support\Lamoc;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Module 17 — Điều độ sản xuất APS/MES (Nhóm 12 + 13).
 *
 * Nguyên tắc:
 * - Chất lượng, công suất, kỹ thuật là ràng buộc cứng; lịch chỉ hiệu lực khi được duyệt.
 * - Lịch dự kiến không tự cập nhật cam kết khách hàng; thay đổi cam kết cần duyệt và giữ mốc gốc.
 * - Công nhân không cần tài khoản; tách người thực hiện và người nhập liệu.
 * - Màn hình công nhân ẩn giá/lợi nhuận/lương.
 * - Sửa nhật ký đã xác nhận phải có lý do và lịch sử; sản lượng không vượt lượng hợp lệ.
 */
class ApsMesService
{
    public function stats(): array
    {
        return [
            'routing' => DB::table('aps_routing')->where('deleted', 0)->count(),
            'uu_tien' => DB::table('aps_uu_tien')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')->count(),
            'lich' => DB::table('aps_lich')->where('deleted', 0)->count(),
            'lich_cho_duyet' => DB::table('aps_lich')->where('deleted', 0)->where('trang_thai', 'CHO_DUYET')->count(),
            'lich_da_duyet' => DB::table('aps_lich')->where('deleted', 0)->where('trang_thai', 'DA_XAC_NHAN')->count(),
            'dong_lich' => DB::table('aps_lich_dong')->where('deleted', 0)->count(),
            'cam_ket' => DB::table('aps_cam_ket')->where('deleted', 0)->count(),
            'nhiem_vu' => DB::table('mes_nhiem_vu')->where('deleted', 0)->count(),
            'nhiem_vu_mo' => DB::table('mes_nhiem_vu')->where('deleted', 0)->whereIn('trang_thai', ['CHUA_LAM', 'DANG_LAM', 'CHO'])->count(),
            'nhat_ky_cho' => DB::table('mes_nhat_ky')->where('deleted', 0)->where('trang_thai', 'NHAP')->count(),
            'su_co_mo' => DB::table('mes_su_co')->where('deleted', 0)->where('trang_thai', 'MO')->count(),
            'san_luong_dat' => (float) DB::table('mes_nhiem_vu')->where('deleted', 0)->sum('so_luong_dat'),
            'san_luong_loi' => (float) DB::table('mes_nhiem_vu')->where('deleted', 0)->sum('so_luong_loi'),
        ];
    }

    public function lookups(): array
    {
        return [
            'work_orders' => DB::table('lenh as l')
                ->leftJoin('don_hang as d', 'd.id', '=', 'l.don_hang_id')
                ->leftJoin('khach_hang as k', 'k.id', '=', 'd.khach_hang_id')
                ->where('l.deleted', 0)->whereNotIn('l.trang_thai', ['HUY'])
                ->orderByDesc('l.uu_tien')->orderBy('l.ngay_cam_ket')->limit(400)
                ->get(['l.id', 'l.ma', 'l.muc_dich', 'l.trang_thai', 'l.uu_tien', 'l.ngay_bat_dau', 'l.ngay_cam_ket', 'l.don_hang_id', 'd.ma as don_hang_ma', 'k.ten as khach_hang_ten'])
                ->map(fn ($r) => (array) $r)->all(),
            'users' => DB::table('tai_khoan')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
                ->orderBy('ho_ten')->get(['id', 'ho_ten', 'ten_dang_nhap', 'vai_tro_chinh'])->map(fn ($r) => (array) $r)->all(),
            'priorities' => DB::table('aps_uu_tien')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
                ->orderByDesc('id')->get()->map(fn ($r) => (array) $r)->all(),
            'schedules' => DB::table('aps_lich')->where('deleted', 0)->orderByDesc('id')->limit(100)
                ->get(['id', 'ma', 'ten', 'tu_ngay', 'den_ngay', 'phien_ban', 'trang_thai'])->map(fn ($r) => (array) $r)->all(),
            'scale_lines' => DB::table('lenh as l')
                ->leftJoin('lenh_cong as c', 'c.lenh_id', '=', 'l.id')
                ->where('l.deleted', 0)->whereNotIn('l.trang_thai', ['HUY'])
                ->selectRaw('l.id, l.ma, count(c.id) as so_cong_doan')
                ->groupBy('l.id', 'l.ma')->orderByDesc('l.id')->limit(400)
                ->get()->map(fn ($r) => (array) $r)->all(),
            'work_groups' => Lamoc::config('option_sets.work_group', []),
            'schedule_states' => Lamoc::config('option_sets.aps_state', []),
            'task_states' => Lamoc::config('option_sets.aps_task_state', []),
            'mes_states' => Lamoc::config('option_sets.mes_state', []),
            'log_states' => Lamoc::config('option_sets.mes_log_state', []),
            'issue_types' => Lamoc::config('option_sets.issue_type', []),
            'issue_states' => Lamoc::config('option_sets.issue_state', []),
            'priority_scopes' => Lamoc::config('option_sets.priority_scope', []),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Ràng buộc công đoạn & ưu tiên                                       */
    /* ------------------------------------------------------------------ */

    public function routings(array $filters): array
    {
        $rows = DB::table('aps_routing')->where('deleted', 0)
            ->when($filters['q'] ?? null, function ($q, $v) {
                $v = trim((string) $v);
                $q->where(function ($w) use ($v) {
                    $w->where('ma', 'like', "%{$v}%")->orWhere('cong_doan_truoc', 'like', "%{$v}%")
                        ->orWhere('cong_doan_sau', 'like', "%{$v}%");
                });
            })
            ->when($filters['trang_thai'] ?? null, fn ($q, $v) => $q->where('trang_thai', $v))
            ->orderBy('ma')->get()->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function saveRouting(array $data, object $user, ?int $id = null): array
    {
        $this->assertPlanner($user);
        $before = trim((string) ($data['cong_doan_truoc'] ?? ''));
        $after = trim((string) ($data['cong_doan_sau'] ?? ''));
        if ($before === '' || $after === '') {
            throw ValidationException::withMessages(['cong_doan_truoc' => 'Bắt buộc nhập công đoạn trước và sau.']);
        }
        if ($before === $after) {
            throw ValidationException::withMessages(['cong_doan_sau' => 'Công đoạn trước và sau phải khác nhau.']);
        }
        $wait = (int) ($data['thoi_gian_cho_phut'] ?? 0);
        $minLot = round((float) ($data['lo_chuyen_tiep_toi_thieu'] ?? 0), 3);
        if ($wait < 0 || $minLot < 0) {
            throw ValidationException::withMessages(['thoi_gian_cho_phut' => 'Thời gian chờ và lô tối thiểu không được âm.']);
        }
        $values = [
            'phien_ban_id' => $this->nullableId($data['phien_ban_id'] ?? null),
            'cong_doan_truoc' => mb_substr($before, 0, 120),
            'cong_doan_sau' => mb_substr($after, 0, 120),
            'thoi_gian_cho_phut' => $wait,
            'lo_chuyen_tiep_toi_thieu' => $minLot,
            'trang_thai' => (string) ($data['trang_thai'] ?? 'HOAT_DONG'),
            'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
            'updated_date' => now(), 'updated_user' => $user->id,
        ];
        if ($id) {
            DB::table('aps_routing')->where('id', $id)->update($values);
            Lamoc::log($user, 'SUA', 'aps_routing', $id, $values);

            return ['id' => $id, 'message' => 'Đã cập nhật ràng buộc công đoạn.'];
        }
        $ma = trim((string) ($data['ma'] ?? '')) ?: $this->nextCode('APS-RT-', 'aps_routing');
        if (DB::table('aps_routing')->where('ma', $ma)->exists()) {
            throw ValidationException::withMessages(['ma' => 'Mã ràng buộc đã tồn tại.']);
        }
        $values += ['ma' => $ma, 'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id];
        $newId = DB::table('aps_routing')->insertGetId($values);
        Lamoc::log($user, 'THEM', 'aps_routing', $newId, $values);

        return ['id' => $newId, 'message' => 'Đã thêm ràng buộc công đoạn.'];
    }

    public function deleteRouting(int $id, object $user): array
    {
        $this->assertPlanner($user);
        DB::table('aps_routing')->where('id', $id)->update(['deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id]);
        Lamoc::log($user, 'XOA', 'aps_routing', $id);

        return ['message' => 'Đã xóa ràng buộc công đoạn.'];
    }

    public function priorities(array $filters): array
    {
        $rows = DB::table('aps_uu_tien as p')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'p.nguoi_thiet_lap_id')
            ->where('p.deleted', 0)
            ->when($filters['q'] ?? null, fn ($q, $v) => $q->where('p.ten', 'like', '%'.trim((string) $v).'%'))
            ->orderByDesc('p.id')->get(['p.*', 'u.ho_ten as nguoi_thiet_lap_ten'])->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function savePriority(array $data, object $user, ?int $id = null): array
    {
        $this->assertPlanner($user);
        $weights = [];
        foreach (['trong_so_tien_do', 'trong_so_chi_phi', 'trong_so_loi_nhuan', 'trong_so_tai'] as $field) {
            $weights[$field] = round((float) ($data[$field] ?? 0), 2);
            if ($weights[$field] < 0) {
                throw ValidationException::withMessages([$field => 'Trọng số không được âm.']);
            }
        }
        $sum = array_sum($weights);
        if (abs($sum - 100) > 0.01) {
            throw ValidationException::withMessages(['trong_so_tien_do' => 'Tổng trọng số phải bằng 100 (hiện '.$sum.').']);
        }
        $values = [
            'ten' => trim((string) ($data['ten'] ?? '')),
            'pham_vi' => (string) ($data['pham_vi'] ?? 'MAC_DINH'),
            'hieu_luc_tu' => $data['hieu_luc_tu'] ?? null,
            'hieu_luc_den' => $data['hieu_luc_den'] ?? null,
            'nguoi_thiet_lap_id' => $user->id,
            'trang_thai' => (string) ($data['trang_thai'] ?? 'HOAT_DONG'),
            'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
            'updated_date' => now(), 'updated_user' => $user->id,
        ] + $weights;
        if ($values['ten'] === '') {
            throw ValidationException::withMessages(['ten' => 'Bắt buộc nhập tên bộ ưu tiên.']);
        }
        if ($id) {
            DB::table('aps_uu_tien')->where('id', $id)->update($values);
            Lamoc::log($user, 'SUA', 'aps_uu_tien', $id, $values);

            return ['id' => $id, 'message' => 'Đã cập nhật bộ ưu tiên.'];
        }
        $ma = trim((string) ($data['ma'] ?? '')) ?: $this->nextCode('APS-UT-', 'aps_uu_tien');
        if (DB::table('aps_uu_tien')->where('ma', $ma)->exists()) {
            throw ValidationException::withMessages(['ma' => 'Mã bộ ưu tiên đã tồn tại.']);
        }
        $values += ['ma' => $ma, 'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id];
        $newId = DB::table('aps_uu_tien')->insertGetId($values);
        Lamoc::log($user, 'THEM', 'aps_uu_tien', $newId, $values);

        return ['id' => $newId, 'message' => 'Đã thêm bộ ưu tiên.'];
    }

    public function deletePriority(int $id, object $user): array
    {
        $this->assertPlanner($user);
        DB::table('aps_uu_tien')->where('id', $id)->update(['deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id]);
        Lamoc::log($user, 'XOA', 'aps_uu_tien', $id);

        return ['message' => 'Đã xóa bộ ưu tiên.'];
    }

    /* ------------------------------------------------------------------ */
    /* Lịch sản xuất                                                       */
    /* ------------------------------------------------------------------ */

    public function schedules(array $filters): array
    {
        $rows = DB::table('aps_lich as s')
            ->leftJoin('aps_uu_tien as p', 'p.id', '=', 's.uu_tien_id')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 's.nguoi_duyet_id')
            ->where('s.deleted', 0)
            ->when($filters['q'] ?? null, fn ($q, $v) => $q->where('s.ten', 'like', '%'.trim((string) $v).'%'))
            ->when($filters['trang_thai'] ?? null, fn ($q, $v) => $q->where('s.trang_thai', $v))
            ->when($filters['tu_ngay'] ?? null, fn ($q, $v) => $q->whereDate('s.den_ngay', '>=', $v))
            ->when($filters['den_ngay'] ?? null, fn ($q, $v) => $q->whereDate('s.tu_ngay', '<=', $v))
            ->orderByDesc('s.id')->limit(100)
            ->get(['s.*', 'p.ten as uu_tien_ten', 'u.ho_ten as nguoi_duyet_ten'])
            ->map(function ($r) {
                $r = (array) $r;
                $r['so_dong'] = DB::table('aps_lich_dong')->where('lich_id', $r['id'])->where('deleted', 0)->count();
                $r['so_lenh'] = DB::table('aps_lich_dong')->where('lich_id', $r['id'])->where('deleted', 0)
                    ->distinct()->count('lenh_id');

                return $r;
            })->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function scheduleDetail(int $id): array
    {
        $schedule = DB::table('aps_lich as s')
            ->leftJoin('aps_uu_tien as p', 'p.id', '=', 's.uu_tien_id')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 's.nguoi_duyet_id')
            ->where('s.id', $id)->where('s.deleted', 0)
            ->first(['s.*', 'p.ten as uu_tien_ten', 'u.ho_ten as nguoi_duyet_ten']);
        abort_if(! $schedule, 404, 'Không tìm thấy lịch sản xuất.');

        $lines = DB::table('aps_lich_dong as d')
            ->leftJoin('lenh as l', 'l.id', '=', 'd.lenh_id')
            ->where('d.lich_id', $id)->where('d.deleted', 0)
            ->orderBy('d.ngay_bat_dau')->orderBy('d.thu_tu')->orderBy('d.id')
            ->get(['d.*', 'l.ma as lenh_ma', 'l.ngay_cam_ket'])
            ->map(fn ($r) => (array) $r)->all();

        $commitments = DB::table('aps_cam_ket as c')
            ->leftJoin('lenh as l', 'l.id', '=', 'c.lenh_id')
            ->where('c.lich_id', $id)->where('c.deleted', 0)
            ->orderByDesc('c.id')->get(['c.*', 'l.ma as lenh_ma'])->map(fn ($r) => (array) $r)->all();

        return [
            'schedule' => (array) $schedule,
            'lines' => $lines,
            'commitments' => $commitments,
            'snapshot' => json_decode($schedule->snapshot ?: '{}', true) ?: [],
        ];
    }

    public function generateSchedule(array $data, object $user): array
    {
        $this->assertPlanner($user);
        $from = $data['tu_ngay'] ?? now()->toDateString();
        $to = $data['den_ngay'] ?? now()->addDays(14)->toDateString();
        if ($to < $from) {
            throw ValidationException::withMessages(['den_ngay' => 'Ngày kết thúc phải sau ngày bắt đầu.']);
        }
        $priority = null;
        if (! empty($data['uu_tien_id'])) {
            $priority = DB::table('aps_uu_tien')->where('id', (int) $data['uu_tien_id'])->where('deleted', 0)->first();
        }

        $query = DB::table('lenh as l')->where('l.deleted', 0)->whereNotIn('l.trang_thai', ['HUY', 'DONG'])
            ->where(function ($q) use ($to) {
                $q->whereNull('l.ngay_bat_dau')->orWhereDate('l.ngay_bat_dau', '<=', $to);
            });
        if (! empty($data['lenh_ids']) && is_array($data['lenh_ids'])) {
            $query->whereIn('l.id', array_map('intval', $data['lenh_ids']));
        }
        $orders = $query->orderByDesc('l.uu_tien')->orderBy('l.ngay_cam_ket')->orderBy('l.id')->limit(120)->get();

        $hard = [];
        $soft = [];
        $routings = DB::table('aps_routing')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')->get();
        $routingMap = [];
        foreach ($routings as $r) {
            $routingMap[$r->cong_doan_truoc.'|'.$r->cong_doan_sau] = (int) $r->thoi_gian_cho_phut;
        }

        $rows = [];
        $cursor = [];
        $groupId = 1;
        foreach ($orders as $lenh) {
            $stages = DB::table('lenh_cong')->where('lenh_id', $lenh->id)->where('deleted', 0)->orderBy('id')->get();
            if ($stages->isEmpty()) {
                $hard[] = "Lệnh {$lenh->ma}: thiếu công đoạn kỹ thuật (ràng buộc kỹ thuật) — không đưa vào lịch.";
                continue;
            }
            $prevStage = null;
            $orderStart = Carbon::parse($lenh->ngay_bat_dau ?: $from)->max(Carbon::parse($from));
            foreach ($stages as $stage) {
                $group = $stage->nhom_tho ?: 'CHINH';
                $remaining = max(0.0, (float) $stage->gio_dinh_muc - (float) $stage->gio_thuc_te);
                if ($remaining <= 0) {
                    continue;
                }
                $waitMinutes = ($prevStage && isset($routingMap[$prevStage.'|'.$stage->cong_doan])) ? $routingMap[$prevStage.'|'.$stage->cong_doan] : 0;
                $start = $cursor[$group] ?? $orderStart->copy();
                if ($prevStage === null) {
                    $start = $start->max($orderStart->copy());
                }
                if ($waitMinutes > 0) {
                    $start = $start->copy()->addDays((int) ceil($waitMinutes / (8 * 60)));
                }
                $days = max(1, (int) ceil($remaining / 8));
                $end = $start->copy()->addDays($days - 1);
                if ($end->gt(Carbon::parse($to))) {
                    $soft[] = "Lệnh {$lenh->ma} công đoạn {$stage->cong_doan}: dự kiến vượt khung lịch {$to}.";
                }
                $rows[] = [
                    'lenh_id' => $lenh->id,
                    'lenh_cong_id' => $stage->id,
                    'cong_doan' => $stage->cong_doan,
                    'nhom_tho' => $group,
                    'ngay_bat_dau' => $start->toDateString(),
                    'ngay_ket_thuc' => $end->toDateString(),
                    'so_luong' => 0,
                    'gio_du_kien' => round($remaining, 3),
                    'nguon_luc' => $group,
                    'trang_thai' => 'DU_KIEN',
                    'thu_tu' => $groupId++,
                    'ghi_chu' => 'Sinh tự động từ lệnh '.$lenh->ma,
                ];
                $cursor[$group] = $end->copy()->addDay();
                $prevStage = $stage->cong_doan;
            }
        }

        if (! $rows) {
            throw ValidationException::withMessages(['lenh_ids' => 'Không có lệnh hợp lệ để lập lịch. Kiểm tra công đoạn kỹ thuật và trạng thái lệnh.']);
        }

        // Ràng buộc công suất: giờ yêu cầu theo nhóm trong khung lịch <= giờ khả dụng.
        $required = [];
        foreach ($rows as $row) {
            $required[$row['nhom_tho']] = ($required[$row['nhom_tho']] ?? 0) + (float) $row['gio_du_kien'];
        }
        $available = DB::table('lich_lam')->where('deleted', 0)
            ->whereDate('ngay', '>=', $from)->whereDate('ngay', '<=', $to)
            ->selectRaw('nhom_tho, coalesce(sum(gio_kha_dung), 0) as gio')
            ->groupBy('nhom_tho')->pluck('gio', 'nhom_tho')->all();
        $capacity = [];
        foreach ($required as $group => $hours) {
            $cap = (float) ($available[$group] ?? 0);
            if ($cap > 0 && $hours > $cap + 0.001) {
                $hard[] = "Nhóm {$group}: cần ".round($hours, 2)." giờ nhưng chỉ có ".round($cap, 2).' giờ khả dụng (ràng buộc công suất).';
            } elseif ($cap <= 0) {
                $soft[] = "Nhóm {$group}: chưa có lịch làm việc/giờ khả dụng trong khung — cần bổ sung trước khi duyệt.";
            }
            $capacity[$group] = ['can' => round($hours, 2), 'co' => round($cap, 2)];
        }

        $ma = trim((string) ($data['ma'] ?? '')) ?: $this->nextCode('APS-L-', 'aps_lich');
        if (DB::table('aps_lich')->where('ma', $ma)->exists()) {
            throw ValidationException::withMessages(['ma' => 'Mã lịch đã tồn tại.']);
        }
        $snapshot = ['hard' => $hard, 'soft' => $soft, 'capacity' => $capacity, 'generated_at' => now()->toDateTimeString(), 'generated_by' => $user->id];

        return DB::transaction(function () use ($data, $user, $ma, $rows, $from, $to, $priority, $snapshot) {
            $lichId = DB::table('aps_lich')->insertGetId([
                'ma' => $ma,
                'ten' => trim((string) ($data['ten'] ?? '')) ?: 'Lịch '.$from.' → '.$to,
                'tu_ngay' => $from,
                'den_ngay' => $to,
                'phien_ban' => 1,
                'trang_thai' => 'DU_KIEN',
                'uu_tien_id' => $priority->id ?? null,
                'nguoi_tao_id' => $user->id,
                'ly_do' => $this->clean($data['ly_do'] ?? null, 500),
                'snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
                'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
                'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id,
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            foreach ($rows as $row) {
                DB::table('aps_lich_dong')->insert($row + [
                    'lich_id' => $lichId, 'deleted' => 0,
                    'created_date' => now(), 'created_user' => $user->id,
                    'updated_date' => now(), 'updated_user' => $user->id,
                ]);
            }
            Lamoc::log($user, 'LAP_LICH', 'aps_lich', $lichId, ['rows' => count($rows), 'hard' => $snapshot['hard']]);

            return [
                'id' => $lichId,
                'message' => 'Đã lập lịch dự kiến. Lịch chưa hiệu lực cho tới khi được duyệt.',
                'hard' => $snapshot['hard'],
                'soft' => $snapshot['soft'],
                'capacity' => $snapshot['capacity'],
                'so_dong' => count($rows),
            ];
        });
    }

    public function approveSchedule(int $id, array $data, object $user): array
    {
        $this->assertManager($user);

        return DB::transaction(function () use ($id, $data, $user) {
            $schedule = DB::table('aps_lich')->where('id', $id)->where('deleted', 0)->first();
            abort_if(! $schedule, 404, 'Không tìm thấy lịch.');
            if (! in_array($schedule->trang_thai, ['DU_KIEN', 'CHO_DUYET'], true)) {
                throw ValidationException::withMessages(['trang_thai' => 'Chỉ lịch dự kiến/chờ duyệt mới được phê duyệt.']);
            }
            $snapshot = json_decode($schedule->snapshot ?: '{}', true) ?: [];
            $hard = $snapshot['hard'] ?? [];
            $reason = trim((string) ($data['ly_do'] ?? ''));
            if ($hard && $reason === '') {
                throw ValidationException::withMessages([
                    'ly_do' => 'Vi phạm ràng buộc cứng (chất lượng/công suất/kỹ thuật): cần lý do phê duyệt ngoại lệ có thẩm quyền.',
                ]);
            }
            $before = $snapshot;
            DB::table('aps_lich')->where('id', $id)->update([
                'trang_thai' => 'DA_XAC_NHAN',
                'nguoi_duyet_id' => $user->id,
                'ngay_duyet' => now(),
                'ly_do' => $reason ?: null,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'PHE_DUYET_LICH', 'aps_lich', $id, ['ly_do' => $reason, 'hard' => $hard]);

            return [
                'message' => 'Đã phê duyệt lịch; lịch chính thức có hiệu lực. Cam kết khách hàng KHÔNG tự thay đổi.',
                'before' => $before,
                'after' => ['trang_thai' => 'DA_XAC_NHAN', 'ngay_duyet' => now()->toDateTimeString()],
            ];
        });
    }

    public function submitSchedule(int $id, object $user): array
    {
        $this->assertPlanner($user);
        $schedule = DB::table('aps_lich')->where('id', $id)->where('deleted', 0)->first();
        abort_if(! $schedule, 404, 'Không tìm thấy lịch.');
        if ($schedule->trang_thai !== 'DU_KIEN') {
            throw ValidationException::withMessages(['trang_thai' => 'Chỉ lịch dự kiến mới được trình duyệt.']);
        }
        DB::table('aps_lich')->where('id', $id)->update([
            'trang_thai' => 'CHO_DUYET', 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'TRINH_DUYET_LICH', 'aps_lich', $id);

        return ['message' => 'Đã trình duyệt lịch sản xuất.'];
    }

    public function reviseSchedule(int $id, array $data, object $user): array
    {
        $this->assertPlanner($user);
        $reason = trim((string) ($data['ly_do'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['ly_do' => 'Bắt buộc nhập lý do thay đổi lịch.']);
        }
        $schedule = DB::table('aps_lich')->where('id', $id)->where('deleted', 0)->first();
        abort_if(! $schedule, 404, 'Không tìm thấy lịch.');

        return DB::transaction(function () use ($schedule, $reason, $user) {
            $lines = DB::table('aps_lich_dong')->where('lich_id', $schedule->id)->where('deleted', 0)->get();
            $newId = DB::table('aps_lich')->insertGetId([
                'ma' => $this->nextCode('APS-L-', 'aps_lich'),
                'ten' => $schedule->ten.' (điều chỉnh)',
                'tu_ngay' => $schedule->tu_ngay,
                'den_ngay' => $schedule->den_ngay,
                'phien_ban' => (int) $schedule->phien_ban + 1,
                'trang_thai' => 'DU_KIEN',
                'uu_tien_id' => $schedule->uu_tien_id,
                'nguoi_tao_id' => $user->id,
                'ly_do' => $reason,
                'snapshot' => $schedule->snapshot,
                'ghi_chu' => $this->clean('Điều chỉnh từ '.$schedule->ma.': '.$reason, 500),
                'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id,
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            foreach ($lines as $line) {
                $values = (array) $line;
                unset($values['id'], $values['created_date'], $values['updated_date']);
                $values['lich_id'] = $newId;
                $values['created_date'] = now();
                $values['created_user'] = $user->id;
                $values['updated_date'] = now();
                $values['updated_user'] = $user->id;
                DB::table('aps_lich_dong')->insert($values);
            }
            Lamoc::log($user, 'DIEU_CHINH_LICH', 'aps_lich', $newId, ['tu' => $schedule->id, 'ly_do' => $reason]);

            return ['id' => $newId, 'message' => 'Đã tạo phiên bản lịch mới; lịch cũ vẫn giữ để đối chiếu.'];
        });
    }

    public function deleteSchedule(int $id, object $user): array
    {
        $this->assertPlanner($user);
        $schedule = DB::table('aps_lich')->where('id', $id)->where('deleted', 0)->first();
        abort_if(! $schedule, 404, 'Không tìm thấy lịch.');
        if ($schedule->trang_thai === 'DA_XAC_NHAN') {
            throw ValidationException::withMessages(['trang_thai' => 'Không xóa lịch đã duyệt.']);
        }
        DB::table('aps_lich')->where('id', $id)->update(['deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id]);
        DB::table('aps_lich_dong')->where('lich_id', $id)->update(['deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id]);
        Lamoc::log($user, 'XOA', 'aps_lich', $id);

        return ['message' => 'Đã xóa lịch dự kiến.'];
    }

    /* ------------------------------------------------------------------ */
    /* Cam kết                                                             */
    /* ------------------------------------------------------------------ */

    public function commitments(array $filters): array
    {
        $rows = DB::table('aps_cam_ket as c')
            ->leftJoin('lenh as l', 'l.id', '=', 'c.lenh_id')
            ->leftJoin('don_hang as d', 'd.id', '=', 'c.don_hang_id')
            ->where('c.deleted', 0)
            ->when($filters['trang_thai'] ?? null, fn ($q, $v) => $q->where('c.trang_thai', $v))
            ->when($filters['q'] ?? null, function ($q, $v) {
                $v = trim((string) $v);
                $q->where(function ($w) use ($v) {
                    $w->where('c.ma', 'like', "%{$v}%")->orWhere('l.ma', 'like', "%{$v}%")->orWhere('d.ma', 'like', "%{$v}%");
                });
            })
            ->orderByDesc('c.id')->limit(400)
            ->get(['c.*', 'l.ma as lenh_ma', 'd.ma as don_hang_ma'])
            ->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function saveCommitment(array $data, object $user, ?int $id = null): array
    {
        $this->assertPlanner($user);
        $lenhId = (int) ($data['lenh_id'] ?? 0);
        $lenh = DB::table('lenh')->where('id', $lenhId)->where('deleted', 0)->first();
        abort_if(! $lenh, 404, 'Không tìm thấy lệnh sản xuất.');
        $original = $data['moc_cam_ket_goc'] ?? $lenh->ngay_cam_ket;
        $newDate = $data['moc_du_kien_moi'] ?? $original;
        if (! $original || ! $newDate) {
            throw ValidationException::withMessages(['moc_cam_ket_goc' => 'Bắt buộc có mốc cam kết gốc và mốc dự kiến.']);
        }

        if ($id) {
            $current = DB::table('aps_cam_ket')->where('id', $id)->where('deleted', 0)->first();
            abort_if(! $current, 404, 'Không tìm thấy cam kết.');
            $reason = trim((string) ($data['ly_do'] ?? ''));
            if ((string) $newDate !== (string) $current->moc_du_kien_moi && $reason === '') {
                throw ValidationException::withMessages(['ly_do' => 'Thay đổi mốc cam kết phải có lý do và ảnh hưởng trước/sau.']);
            }
            DB::table('aps_cam_ket')->where('id', $id)->update([
                'moc_du_kien_moi' => $newDate,
                'ly_do' => $reason ?: $current->ly_do,
                'trang_thai' => 'DU_KIEN',
                'nguoi_xac_nhan_id' => null,
                'thoi_diem' => now(),
                'ghi_chu' => $this->clean($data['ghi_chu'] ?? $current->ghi_chu, 500),
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'DE_XUAT_DOI_CAM_KET', 'aps_cam_ket', $id, ['tu' => $current->moc_du_kien_moi, 'den' => $newDate, 'ly_do' => $reason]);

            return ['id' => $id, 'message' => 'Đã đề xuất mốc cam kết mới; cần phê duyệt mới có hiệu lực.'];
        }

        $ma = trim((string) ($data['ma'] ?? '')) ?: $this->nextCode('APS-CK-', 'aps_cam_ket');
        if (DB::table('aps_cam_ket')->where('ma', $ma)->exists()) {
            throw ValidationException::withMessages(['ma' => 'Mã cam kết đã tồn tại.']);
        }
        $values = [
            'ma' => $ma, 'lich_id' => $this->nullableId($data['lich_id'] ?? null),
            'lenh_id' => $lenhId, 'don_hang_id' => $lenh->don_hang_id,
            'moc_cam_ket_goc' => $original, 'moc_du_kien_moi' => $newDate,
            'ly_do' => $this->clean($data['ly_do'] ?? null, 500),
            'trang_thai' => 'DU_KIEN',
            'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
            'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id,
            'updated_date' => now(), 'updated_user' => $user->id,
        ];
        $newId = DB::table('aps_cam_ket')->insertGetId($values);
        Lamoc::log($user, 'THEM', 'aps_cam_ket', $newId, $values);

        return ['id' => $newId, 'message' => 'Đã ghi nhận cam kết dự kiến (chưa áp dụng chính thức).'];
    }

    public function approveCommitment(int $id, array $data, object $user): array
    {
        $this->assertManager($user);
        $row = DB::table('aps_cam_ket')->where('id', $id)->where('deleted', 0)->first();
        abort_if(! $row, 404, 'Không tìm thấy cam kết.');
        if ($row->trang_thai === 'DA_XAC_NHAN') {
            return ['message' => 'Cam kết đã được xác nhận.'];
        }
        if ((string) $row->moc_du_kien_moi !== (string) $row->moc_cam_ket_goc && trim((string) $row->ly_do) === '') {
            throw ValidationException::withMessages(['ly_do' => 'Cam kết thay đổi phải có lý do trước khi duyệt.']);
        }
        DB::table('aps_cam_ket')->where('id', $id)->update([
            'trang_thai' => 'DA_XAC_NHAN', 'nguoi_xac_nhan_id' => $user->id, 'thoi_diem' => now(),
            'ghi_chu' => $this->clean($data['ghi_chu'] ?? $row->ghi_chu, 500),
            'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XAC_NHAN_CAM_KET', 'aps_cam_ket', $id, ['moc_goc' => $row->moc_cam_ket_goc, 'moc_moi' => $row->moc_du_kien_moi]);

        return ['message' => 'Đã duyệt cam kết mới; mốc gốc vẫn được lưu để đối chiếu.'];
    }

    /* ------------------------------------------------------------------ */
    /* MES — nhiệm vụ, nhật ký, sự cố                                      */
    /* ------------------------------------------------------------------ */

    public function tasks(array $filters): array
    {
        $rows = DB::table('mes_nhiem_vu as t')
            ->leftJoin('lenh as l', 'l.id', '=', 't.lenh_id')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 't.nguoi_thuc_hien_id')
            ->leftJoin('tai_khoan as n', 'n.id', '=', 't.nguoi_nhap_id')
            ->where('t.deleted', 0)
            ->when($filters['q'] ?? null, function ($q, $v) {
                $v = trim((string) $v);
                $q->where(function ($w) use ($v) {
                    $w->where('t.ma', 'like', "%{$v}%")->orWhere('t.cong_doan', 'like', "%{$v}%")
                        ->orWhere('t.nguoi_thuc_hien_ten', 'like', "%{$v}%")->orWhere('l.ma', 'like', "%{$v}%");
                });
            })
            ->when($filters['trang_thai'] ?? null, fn ($q, $v) => $q->where('t.trang_thai', $v))
            ->when($filters['nhom_tho'] ?? null, fn ($q, $v) => $q->where('t.nhom_tho', $v))
            ->when($filters['lenh_id'] ?? null, fn ($q, $v) => $q->where('t.lenh_id', $v))
            ->orderByDesc('t.id')->limit(400)
            ->get(['t.*', 'l.ma as lenh_ma', 'u.ho_ten as nguoi_thuc_hien_ho_ten', 'n.ho_ten as nguoi_nhap_ten'])
            ->map(function ($r) {
                $r = (array) $r;
                $r['con_lai'] = max(0, round((float) $r['so_luong_giao'] - (float) $r['so_luong_dat'], 3));
                $r['ty_le_dat'] = (float) $r['so_luong_giao'] > 0 ? round((float) $r['so_luong_dat'] / (float) $r['so_luong_giao'] * 100, 2) : null;

                return $r;
            })->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function saveTask(array $data, object $user, ?int $id = null): array
    {
        $this->assertPlanner($user);
        $lenhId = (int) ($data['lenh_id'] ?? 0);
        $lenh = DB::table('lenh')->where('id', $lenhId)->where('deleted', 0)->first();
        abort_if(! $lenh, 404, 'Không tìm thấy lệnh.');
        $qty = round((float) ($data['so_luong_giao'] ?? 0), 3);
        if ($qty <= 0) {
            throw ValidationException::withMessages(['so_luong_giao' => 'Số lượng giao phải lớn hơn 0.']);
        }
        $performerName = $this->clean($data['nguoi_thuc_hien_ten'] ?? null, 120);
        $performerId = $this->nullableId($data['nguoi_thuc_hien_id'] ?? null);
        if ($performerId && ! $performerName) {
            $performerName = DB::table('tai_khoan')->where('id', $performerId)->value('ho_ten');
        }
        $values = [
            'lich_dong_id' => $this->nullableId($data['lich_dong_id'] ?? null),
            'lenh_id' => $lenhId,
            'lenh_cong_id' => $this->nullableId($data['lenh_cong_id'] ?? null),
            'cong_doan' => mb_substr(trim((string) ($data['cong_doan'] ?? '')), 0, 120),
            'nhom_tho' => (string) ($data['nhom_tho'] ?? 'CHINH'),
            'nguoi_thuc_hien_id' => $performerId,
            'nguoi_thuc_hien_ten' => $performerName,
            'nguoi_nhap_id' => $user->id,
            'so_luong_giao' => $qty,
            'ngay_bat_dau' => $data['ngay_bat_dau'] ?? now()->toDateString(),
            'han_hoan_thanh' => $data['han_hoan_thanh'] ?? null,
            'trang_thai' => (string) ($data['trang_thai'] ?? 'CHUA_LAM'),
            'phien_ban_ky_thuat' => $this->clean($data['phien_ban_ky_thuat'] ?? null, 60),
            'anh_ban_ve' => $this->clean($data['anh_ban_ve'] ?? null, 500),
            'tieu_chuan' => $this->clean($data['tieu_chuan'] ?? null, 500),
            'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
            'updated_date' => now(), 'updated_user' => $user->id,
        ];
        if ($values['cong_doan'] === '') {
            throw ValidationException::withMessages(['cong_doan' => 'Bắt buộc nhập công đoạn.']);
        }
        if ($id) {
            $task = DB::table('mes_nhiem_vu')->where('id', $id)->where('deleted', 0)->first();
            abort_if(! $task, 404, 'Không tìm thấy nhiệm vụ.');
            if ((float) $values['so_luong_giao'] + 0.001 < (float) $task->so_luong_dat) {
                throw ValidationException::withMessages(['so_luong_giao' => 'Không giảm số lượng giao thấp hơn sản lượng đã đạt.']);
            }
            DB::table('mes_nhiem_vu')->where('id', $id)->update($values);
            Lamoc::log($user, 'SUA', 'mes_nhiem_vu', $id, $values);

            return ['id' => $id, 'message' => 'Đã cập nhật nhiệm vụ.'];
        }
        $ma = trim((string) ($data['ma'] ?? '')) ?: $this->nextCode('MES-NV-', 'mes_nhiem_vu');
        if (DB::table('mes_nhiem_vu')->where('ma', $ma)->exists()) {
            throw ValidationException::withMessages(['ma' => 'Mã nhiệm vụ đã tồn tại.']);
        }
        $values += ['ma' => $ma, 'so_luong_dat' => 0, 'so_luong_loi' => 0, 'deleted' => 0,
            'created_date' => now(), 'created_user' => $user->id];
        $newId = DB::table('mes_nhiem_vu')->insertGetId($values);
        Lamoc::log($user, 'THEM', 'mes_nhiem_vu', $newId, $values);

        return ['id' => $newId, 'message' => 'Đã giao nhiệm vụ sản xuất.'];
    }

    public function logs(array $filters): array
    {
        $rows = DB::table('mes_nhat_ky as g')
            ->leftJoin('mes_nhiem_vu as t', 't.id', '=', 'g.nhiem_vu_id')
            ->leftJoin('lenh as l', 'l.id', '=', 't.lenh_id')
            ->where('g.deleted', 0)
            ->when($filters['nhiem_vu_id'] ?? null, fn ($q, $v) => $q->where('g.nhiem_vu_id', $v))
            ->when($filters['trang_thai'] ?? null, fn ($q, $v) => $q->where('g.trang_thai', $v))
            ->when($filters['q'] ?? null, function ($q, $v) {
                $v = trim((string) $v);
                $q->where(function ($w) use ($v) {
                    $w->where('t.ma', 'like', "%{$v}%")->orWhere('t.cong_doan', 'like', "%{$v}%")
                        ->orWhere('l.ma', 'like', "%{$v}%")->orWhere('g.nguoi_thuc_hien_ten', 'like', "%{$v}%");
                });
            })
            ->orderByDesc('g.id')->limit(400)
            ->get(['g.*', 't.ma as nhiem_vu_ma', 't.cong_doan', 't.nhom_tho', 't.so_luong_giao', 'l.ma as lenh_ma'])
            ->map(function ($r) {
                $row = (array) $r;
                $row['lich_su'] = json_decode($row['lich_su'] ?: '[]', true) ?: [];

                return $row;
            })->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function addLog(array $data, object $user): array
    {
        $this->assertPlanner($user);
        $taskId = (int) ($data['nhiem_vu_id'] ?? 0);
        $task = DB::table('mes_nhiem_vu')->where('id', $taskId)->where('deleted', 0)->first();
        abort_if(! $task, 404, 'Không tìm thấy nhiệm vụ.');
        $completed = round((float) ($data['so_luong_hoan_thanh'] ?? 0), 3);
        $good = round((float) ($data['so_luong_dat'] ?? 0), 3);
        $bad = round((float) ($data['so_luong_loi'] ?? 0), 3);
        $hours = round((float) ($data['gio_thuc_te'] ?? 0), 3);
        if ($completed < 0 || $good < 0 || $bad < 0 || $hours < 0) {
            throw ValidationException::withMessages(['so_luong_hoan_thanh' => 'Số lượng/giờ không được âm.']);
        }
        if ($good + $bad > $completed + 0.0001) {
            throw ValidationException::withMessages(['so_luong_dat' => 'Số lượng đạt + lỗi không được vượt số lượng hoàn thành.']);
        }
        $this->assertWithinValidQuantity($task, $good);
        $performerName = $this->clean($data['nguoi_thuc_hien_ten'] ?? null, 120) ?: $task->nguoi_thuc_hien_ten;
        $values = [
            'nhiem_vu_id' => $taskId,
            'thoi_diem' => now(),
            'so_luong_hoan_thanh' => $completed,
            'so_luong_dat' => $good,
            'so_luong_loi' => $bad,
            'gio_thuc_te' => $hours,
            'nguoi_thuc_hien_id' => $this->nullableId($data['nguoi_thuc_hien_id'] ?? null) ?: $task->nguoi_thuc_hien_id,
            'nguoi_thuc_hien_ten' => $performerName,
            'nguoi_nhap_id' => $user->id,
            'trang_thai' => 'NHAP',
            'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
            'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id,
            'updated_date' => now(), 'updated_user' => $user->id,
        ];
        $id = DB::table('mes_nhat_ky')->insertGetId($values);
        Lamoc::log($user, 'GHI_NHAT_KY', 'mes_nhat_ky', $id, $values);

        return ['id' => $id, 'message' => 'Đã ghi nhật ký sản xuất (chờ xác nhận).'];
    }

    public function confirmLog(int $id, object $user): array
    {
        $this->assertPlanner($user);

        return DB::transaction(function () use ($id, $user) {
            $log = DB::table('mes_nhat_ky')->where('id', $id)->where('deleted', 0)->first();
            abort_if(! $log, 404, 'Không tìm thấy nhật ký.');
            if ($log->trang_thai === 'DA_XAC_NHAN') {
                return ['message' => 'Nhật ký đã được xác nhận.'];
            }
            $task = DB::table('mes_nhiem_vu')->where('id', $log->nhiem_vu_id)->first();
            abort_if(! $task, 404, 'Không tìm thấy nhiệm vụ.');
            $this->assertWithinValidQuantity($task, (float) $log->so_luong_dat, (int) $log->id);
            DB::table('mes_nhat_ky')->where('id', $id)->update([
                'trang_thai' => 'DA_XAC_NHAN', 'nguoi_xac_nhan_id' => $user->id,
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            $this->recalculateTask((int) $task->id, $user);
            Lamoc::log($user, 'XAC_NHAN_NHAT_KY', 'mes_nhat_ky', $id);

            return ['message' => 'Đã xác nhận nhật ký; tiến độ nhiệm vụ được cập nhật theo lượng đạt.'];
        });
    }

    public function reviseLog(int $id, array $data, object $user): array
    {
        $this->assertPlanner($user);
        $reason = trim((string) ($data['ly_do_sua'] ?? $data['ly_do'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['ly_do_sua' => 'Sửa nhật ký đã xác nhận phải nhập lý do.']);
        }

        return DB::transaction(function () use ($id, $reason, $data, $user) {
            $log = DB::table('mes_nhat_ky')->where('id', $id)->where('deleted', 0)->first();
            abort_if(! $log, 404, 'Không tìm thấy nhật ký.');
            $task = DB::table('mes_nhiem_vu')->where('id', $log->nhiem_vu_id)->first();
            abort_if(! $task, 404, 'Không tìm thấy nhiệm vụ.');
            $history = json_decode($log->lich_su ?: '[]', true) ?: [];
            $history[] = [
                'thoi_diem' => now()->toDateTimeString(),
                'nguoi_sua_id' => $user->id,
                'ly_do' => $reason,
                'truoc' => ['dat' => (float) $log->so_luong_dat, 'loi' => (float) $log->so_luong_loi, 'hoan_thanh' => (float) $log->so_luong_hoan_thanh],
            ];
            $completed = round((float) ($data['so_luong_hoan_thanh'] ?? $log->so_luong_hoan_thanh), 3);
            $good = round((float) ($data['so_luong_dat'] ?? $log->so_luong_dat), 3);
            $bad = round((float) ($data['so_luong_loi'] ?? $log->so_luong_loi), 3);
            if ($completed < 0 || $good < 0 || $bad < 0 || $good + $bad > $completed + 0.0001) {
                throw ValidationException::withMessages(['so_luong_dat' => 'Số liệu sửa không hợp lệ.']);
            }
            $this->assertWithinValidQuantity($task, $good, (int) $id);
            $history[count($history) - 1]['sau'] = ['dat' => $good, 'loi' => $bad, 'hoan_thanh' => $completed];
            DB::table('mes_nhat_ky')->where('id', $id)->update([
                'so_luong_hoan_thanh' => $completed,
                'so_luong_dat' => $good,
                'so_luong_loi' => $bad,
                'gio_thuc_te' => round((float) ($data['gio_thuc_te'] ?? $log->gio_thuc_te), 3),
                'trang_thai' => 'TRA_SUA',
                'ly_do_sua' => $reason,
                'lich_su' => json_encode($history, JSON_UNESCAPED_UNICODE),
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            $this->recalculateTask((int) $task->id, $user);
            Lamoc::log($user, 'SUA_NHAT_KY', 'mes_nhat_ky', $id, ['ly_do' => $reason]);

            return ['message' => 'Đã sửa nhật ký kèm lý do; lịch sử trước/sau được lưu và chờ xác nhận lại.'];
        });
    }

    public function issues(array $filters): array
    {
        $rows = DB::table('mes_su_co as s')
            ->leftJoin('mes_nhiem_vu as t', 't.id', '=', 's.nhiem_vu_id')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 's.nguoi_xu_ly_id')
            ->where('s.deleted', 0)
            ->when($filters['trang_thai'] ?? null, fn ($q, $v) => $q->where('s.trang_thai', $v))
            ->when($filters['loai'] ?? null, fn ($q, $v) => $q->where('s.loai', $v))
            ->when($filters['q'] ?? null, function ($q, $v) {
                $v = trim((string) $v);
                $q->where(function ($w) use ($v) {
                    $w->where('s.mo_ta', 'like', "%{$v}%")->orWhere('t.ma', 'like', "%{$v}%");
                });
            })
            ->orderByDesc('s.id')->limit(300)
            ->get(['s.*', 't.ma as nhiem_vu_ma', 't.cong_doan', 'u.ho_ten as nguoi_xu_ly_ten'])
            ->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function addIssue(array $data, object $user): array
    {
        $this->assertPlanner($user);
        $taskId = (int) ($data['nhiem_vu_id'] ?? 0);
        abort_if(! DB::table('mes_nhiem_vu')->where('id', $taskId)->where('deleted', 0)->exists(), 404, 'Không tìm thấy nhiệm vụ.');
        $desc = trim((string) ($data['mo_ta'] ?? ''));
        if ($desc === '') {
            throw ValidationException::withMessages(['mo_ta' => 'Bắt buộc mô tả sự cố.']);
        }
        $values = [
            'nhiem_vu_id' => $taskId,
            'loai' => (string) ($data['loai'] ?? 'KHAC'),
            'mo_ta' => mb_substr($desc, 0, 500),
            'anh' => $this->clean($data['anh'] ?? null, 500),
            'anh_huong' => $this->clean($data['anh_huong'] ?? null, 500),
            'nguoi_xu_ly_id' => $this->nullableId($data['nguoi_xu_ly_id'] ?? null),
            'trang_thai' => 'MO',
            'thoi_diem' => now(),
            'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
            'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id,
            'updated_date' => now(), 'updated_user' => $user->id,
        ];
        $id = DB::table('mes_su_co')->insertGetId($values);
        Lamoc::log($user, 'BAO_SU_CO', 'mes_su_co', $id, $values);

        return ['id' => $id, 'message' => 'Đã ghi nhận sự cố sản xuất.'];
    }

    public function resolveIssue(int $id, object $user): array
    {
        $this->assertPlanner($user);
        DB::table('mes_su_co')->where('id', $id)->update([
            'trang_thai' => 'DA_XU_LY', 'nguoi_xu_ly_id' => $user->id,
            'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XU_LY_SU_CO', 'mes_su_co', $id);

        return ['message' => 'Đã đánh dấu xử lý sự cố.'];
    }

    /**
     * Màn hình công nhân: không cần tài khoản, ẩn giá/lợi nhuận/lương.
     */
    public function workerView(array $filters): array
    {
        $rows = DB::table('mes_nhiem_vu as t')
            ->leftJoin('lenh as l', 'l.id', '=', 't.lenh_id')
            ->where('t.deleted', 0)
            ->when($filters['nhom_tho'] ?? null, fn ($q, $v) => $q->where('t.nhom_tho', $v))
            ->when($filters['trang_thai'] ?? null, fn ($q, $v) => $q->where('t.trang_thai', $v))
            ->orderBy('t.han_hoan_thanh')->orderBy('t.id')->limit(200)
            ->get(['t.ma', 't.cong_doan', 't.nhom_tho', 't.nguoi_thuc_hien_ten', 't.so_luong_giao', 't.so_luong_dat', 't.so_luong_loi', 't.ngay_bat_dau', 't.han_hoan_thanh', 't.trang_thai', 't.phien_ban_ky_thuat', 't.anh_ban_ve', 't.tieu_chuan', 't.ghi_chu', 'l.ma as lenh_ma'])
            ->map(function ($r) {
                $r = (array) $r;
                $r['con_lai'] = max(0, round((float) $r['so_luong_giao'] - (float) $r['so_luong_dat'], 3));

                return $r;
            })->all();

        return [
            'rows' => $rows,
            'total' => count($rows),
            'an_gia' => true,
            'an_loi_nhuan' => true,
            'an_luong' => true,
            'ghi_chu' => 'Màn hình công nhân chỉ hiển thị công việc và sản lượng; ẩn giá, lợi nhuận và lương.',
        ];
    }

    /* ------------------------------------------------------------------ */

    protected function assertWithinValidQuantity(object $task, float $good, ?int $excludeLogId = null): void
    {
        $query = DB::table('mes_nhat_ky')->where('nhiem_vu_id', $task->id)->where('deleted', 0);
        if ($excludeLogId) {
            $query->where('id', '!=', $excludeLogId);
        }
        $confirmed = (float) (clone $query)->where('trang_thai', 'DA_XAC_NHAN')->sum('so_luong_dat');
        $pending = (float) (clone $query)->whereIn('trang_thai', ['NHAP', 'TRA_SUA'])->sum('so_luong_dat');
        $sum = $confirmed + $pending + $good;
        if ((float) $task->so_luong_giao > 0 && $sum > (float) $task->so_luong_giao + 0.0001) {
            $remaining = max(0, round((float) $task->so_luong_giao - $confirmed - $pending, 3));
            throw ValidationException::withMessages([
                'so_luong_dat' => 'Tổng sản lượng đạt vượt số lượng giao (còn tối đa '.$remaining.'). Kiểm tra nhật ký đã ghi.',
            ]);
        }
    }

    protected function recalculateTask(int $taskId, object $user): void
    {
        $task = DB::table('mes_nhiem_vu')->where('id', $taskId)->first();
        if (! $task) {
            return;
        }
        $sums = DB::table('mes_nhat_ky')->where('nhiem_vu_id', $taskId)->where('deleted', 0)->where('trang_thai', 'DA_XAC_NHAN')
            ->selectRaw('coalesce(sum(so_luong_dat), 0) as dat, coalesce(sum(so_luong_loi), 0) as loi')->first();
        $dat = (float) ($sums->dat ?? 0);
        $loi = (float) ($sums->loi ?? 0);
        $status = $task->trang_thai;
        if (in_array($status, ['CHUA_LAM', 'DANG_LAM', 'CHO'], true)) {
            if ($dat > 0 && $dat + 0.0001 >= (float) $task->so_luong_giao) {
                $status = 'DA_XONG';
            } elseif ($dat > 0) {
                $status = 'DANG_LAM';
            }
        }
        DB::table('mes_nhiem_vu')->where('id', $taskId)->update([
            'so_luong_dat' => round($dat, 3),
            'so_luong_loi' => round($loi, 3),
            'trang_thai' => $status,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
    }

    protected function nextCode(string $prefix, string $table): string
    {
        $base = $prefix.now()->format('Ymd').'-';
        $n = DB::table($table)->where('ma', 'like', $base.'%')->count() + 1;
        do {
            $code = $base.str_pad((string) $n, 3, '0', STR_PAD_LEFT);
            $n++;
        } while (DB::table($table)->where('ma', $code)->exists());

        return $code;
    }

    protected function nullableId($value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    protected function clean($value, int $max): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    protected function assertPlanner(object $user): void
    {
        abort_unless(in_array($user->vai_tro_chinh, ['ADMIN', 'QUAN_LY', 'XUONG'], true), 403, 'Bạn không có quyền điều độ/giao việc.');
    }

    protected function assertManager(object $user): void
    {
        abort_unless(in_array($user->vai_tro_chinh, ['ADMIN', 'QUAN_LY'], true), 403, 'Chỉ quản lý/quản trị được phê duyệt.');
    }
}
