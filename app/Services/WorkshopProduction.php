<?php

namespace App\Services;

use App\Models\WorkshopLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WorkshopProduction
{
    public const STEPS = ['cat' => 'Cắt', 'bao' => 'Bào', 'phay' => 'Phay', 'mong' => 'Làm mộng', 'lap' => 'Lắp ráp', 'nham' => 'Chà nhám', 'son' => 'Sơn', 'phu' => 'Phủ bảo vệ', 'phu_kien' => 'Lắp phụ kiện', 'dem' => 'Lắp đệm'];

    public const MATERIALS = ['wood' => 'boards', 'paint' => 'litres'];

    public function __construct(private WarehouseService $warehouse, private WoodEstimate $calculator) {}

    public static function code(string $prefix): string
    {
        return $prefix.'-'.now()->format('ymd').'-'.strtoupper(Str::random(7));
    }

    public static function check(bool $valid, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['xuong' => $message]);
        }
    }

    public function lots(): array
    {
        $out = [];
        foreach ($this->warehouse->lots(['limit' => 100000])['rows'] as $r) {
            if ($r['vat_tu_deleted'] || $r['vat_tu_status'] !== 'HOAT_DONG' || $r['don_gia'] <= 0) {
                continue;
            }
            $wood = $r['loai'] === 'GO' && in_array(mb_strtoupper($r['don_vi_tinh']), ['TẤM', 'CÁI', 'PHÔI']);
            if (! $wood && ! ($r['loai'] === 'SON' && in_array(mb_strtoupper($r['don_vi_tinh']), ['LÍT', 'L']))) {
                continue;
            }
            $lot = array_intersect_key($r, array_flip(['id', 'ma_lo', 'vat_tu_id', 'vat_tu_ten', 'quy_cach_id', 'don_gia', 'kha_dung']));
            $lot['type'] = $wood ? 'wood' : 'paint';
            if ($r['trang_thai'] !== 'KHADUNG') {
                $lot['kha_dung'] = 0;
            }
            if ($wood) {
                foreach (['dai', 'rong', 'day'] as $key) {
                    $lot[$key.'_mm'] = (float) ($r[$key.'_mm'] ?: $r['q_'.$key]);
                    if ($lot[$key.'_mm'] <= 0) {
                        continue 2;
                    }
                }
            }
            $out[$lot['id']] = $lot;
        }

        return $out;
    }

    public function estimate(array $sample, array $lots): array
    {
        $selected = [];
        foreach (self::MATERIALS as $type => $key) {
            $lot = $lots[$sample[$type] ?? 0] ?? null;
            self::check(empty($sample[$type]) || ($lot['type'] ?? '') === $type, 'Lô không đúng loại, thiếu quy cách hoặc đơn giá.');
            $selected[$type] = $lot;
        }

        return $this->calculator->calculate($sample, $selected['wood'], $selected['paint']);
    }

    public function warnings(array $estimate, array $lots, array &$required): array
    {
        $errors = $estimate['errors'];
        foreach (self::MATERIALS as $type => $key) {
            if (! $estimate[$key] || ! $estimate[$type]) {
                continue;
            }
            $id = $estimate[$type]['id'];
            $required[$id] = round(($required[$id] ?? 0) + $estimate[$key], 2);
            $missing = round($required[$id] - ($lots[$id]['kha_dung'] ?? 0), 2);
            if ($missing > 0) {
                $errors[] = $estimate[$type]['ma_lo'].' thiếu '.$missing.($type === 'wood' ? ' phôi' : ' lít');
            }
            if (($lots[$id]['don_gia'] ?? null) != $estimate[$type]['don_gia']) {
                $errors[] = 'Đơn giá lô thay đổi. Sale cần xác nhận lại.';
            }
        }

        return $errors;
    }

    public function approve(WorkshopLine $line, array $data, object $user): void
    {
        self::check(! $line->lenh_id && ! empty($line->mau['drawing']), 'Cần bản vẽ được duyệt và dòng chưa cấp lệnh.');
        $e = $line->du_toan;
        self::check(! $e['errors'], implode(' ', $e['errors']));
        DB::table('lo_vat_tu')->whereIn('id', [$e['wood']['id'], $e['paint']['id']])->orderBy('id')->lockForUpdate()->get();
        $current = $this->estimate($line->mau, $this->lots());
        foreach (self::MATERIALS as $type => $key) {
            $old = $e[$type];
            $new = $current[$type];
            unset($old['kha_dung'],$new['kha_dung']);
            self::check($old == $new, 'Thông tin lô đã đổi. Sale cần cập nhật lại dự toán.');
            self::check($current[$type]['kha_dung'] >= $e[$key], 'Lô '.$old['ma_lo'].' không còn đủ vật tư.');
        }
        $audit = ['created_date' => now(), 'created_user' => $user->id];
        $due = DB::table('don_hang')->where('id', $line->don_hang_id)->value('ngay_hen_giao');
        $job = DB::table('lenh')->insertGetId($audit + ['ma' => self::code('LX'), 'don_hang_id' => $line->don_hang_id, 'muc_dich' => $line->mau['name'], 'ngay_cam_ket' => $due, 'trang_thai' => 'CHO_VAT_TU']);
        $audit['lenh_id'] = $job;
        DB::table('lenh_nhu_cau')->insert($audit + ['don_hang_san_pham_id' => $line->dong_id, 'so_luong_phan_bo' => $line->mau['qty']]);
        foreach (self::MATERIALS as $type => $key) {
            $lot = $e[$type];
            $this->warehouse->hold(['lenh_id' => $job, 'lo_vat_tu_id' => $lot['id'], 'so_luong_giu' => $e[$key], 'ngay_can' => $due], $user);
            DB::table('lenh_nvl')->insert($audit + ['vat_tu_id' => $lot['vat_tu_id'], 'quy_cach_id' => $lot['quy_cach_id'], 'so_luong_can' => $e[$key], 'don_gia' => $lot['don_gia']]);
        }
        $tasks = [];
        foreach (self::STEPS as $key => $name) {
            $id = $data['workers'][$key] ?? null;
            if (! $id && in_array($key, ['phu_kien', 'dem'])) {
                continue;
            }
            $worker = DB::table('nhan_vien')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')->find($id);
            self::check($worker && isset($data['rates'][$worker->nhom_tho]), 'Cần chọn thợ có nhóm Chính, Phụ hoặc Sơn cho bước '.$name.'.');
            $tasks[$key] = ['id' => $id, 'name' => $worker->ten, 'group' => $worker->nhom_tho];
            DB::table('lenh_cong')->insert($audit + ['cong_doan' => $key, 'nhom_tho' => $worker->nhom_tho, 'don_gia_gio' => $data['rates'][$worker->nhom_tho]]);
        }
        $line->lenh_id = $job;
        $line->phan_cong = ['tasks' => $tasks, 'approved' => $user->id, 'at' => now()->toDateTimeString(), 'rates' => $data['rates']];
        DB::table('don_hang')->where('id', $line->don_hang_id)->update(['trang_thai' => 'DANG_SAN_XUAT', 'giai_doan' => 5]);
    }

    public function issue(WorkshopLine $line, object $user): void
    {
        $a = $line->phan_cong;
        self::check($a && empty($a['issued']), 'Kiểm tra tình trạng duyệt và xuất kho.');
        foreach (self::MATERIALS as $type => $key) {
            $lot = $line->du_toan[$type];
            $qty = $line->du_toan[$key];
            $hold = DB::table('giu_vat_tu')->where('lenh_id', $line->lenh_id)->where('lo_vat_tu_id', $lot['id'])->where('deleted', 0)->first();
            self::check($hold && $hold->trang_thai !== 'GIAI_PHONG' && $hold->so_luong_giu == $qty, 'Kiểm tra lượng giữ trong kho trước khi xuất.');
            $remaining = round($qty - $hold->so_luong_da_xuat, 2);
            if ($remaining > 0) {
                $this->warehouse->issue(['lo_vat_tu_id' => $lot['id'], 'giu_vat_tu_id' => $hold->id, 'so_luong' => $remaining, 'expected_price' => $lot['don_gia']], $user, true);
            }
            DB::table('lenh_nvl')->where('lenh_id', $line->lenh_id)->where('vat_tu_id', $lot['vat_tu_id'])->update(['so_luong_da_cap' => $qty]);
        }
        $line->phan_cong = $a + ['issued' => now()->toDateTimeString()];
        DB::table('lenh')->where('id', $line->lenh_id)->update(['trang_thai' => 'DANG_LAM', 'ngay_bat_dau' => today()]);
        DB::table('don_hang_san_pham')->where('id', $line->dong_id)->update(['trang_thai' => 'DANG_SAN_XUAT']);
    }

    public function shortfall(WorkshopLine $line, array $actual): array
    {
        $a = $line->phan_cong;
        if (empty($a['issued']) || ! empty($a['returned'])) {
            return [];
        }
        $needed = ['wood' => ceil($actual['go']), 'paint' => ceil($actual['son'] * 100 - 1e-8) / 100];
        foreach (self::MATERIALS as $type => $key) {
            $needed[$type] = max(0, round($needed[$type] - $line->du_toan[$key] - ($a['extra'][$type] ?? 0), 2));
        }

        return array_filter($needed);
    }

    public function supplement(WorkshopLine $line, object $user, array $confirmed): void
    {
        $history = DB::table('xuong_dot')->where('xuong_dong_id', $line->id)->get();
        $needed = $this->shortfall($line, $this->progress($line, $history)['actual']);
        self::check($needed && $confirmed == $needed, 'Số cần cấp đã thay đổi. Làm mới trước khi xuất bổ sung.');
        $a = $line->phan_cong;
        foreach ($needed as $type => $qty) {
            $lot = $line->du_toan[$type];
            $this->warehouse->issue(['lo_vat_tu_id' => $lot['id'], 'lenh_id' => $line->lenh_id, 'so_luong' => $qty,
                'expected_price' => $lot['don_gia'], 'ly_do' => 'Xuất bổ sung theo thực dùng'], $user, true);
            $a['extra'][$type] = round(($a['extra'][$type] ?? 0) + $qty, 2);
            DB::table('lenh_nvl')->where('lenh_id', $line->lenh_id)->where('vat_tu_id', $lot['vat_tu_id'])->increment('so_luong_da_cap', $qty);
        }
        $line->phan_cong = $a;
    }

    public function progress(WorkshopLine $line, $history): array
    {
        $a = $line->phan_cong;
        $tasks = $a['tasks'] ?? [];
        $actual = ['go' => round($history->sum('go'), 5), 'son' => round($history->sum('son'), 3), 'hours' => []];
        $received = empty($a['issued']) ? 0 : $line->mau['qty'];
        $steps = [];
        foreach ($tasks as $key => $task) {
            $batches = $history->where('buoc', $key);
            $done = $batches->sum('so_luong');
            if ($key === array_key_last($tasks)) {
                $done -= $history->where('buoc', 'tra')->sum('so_luong');
            }
            $group = $task['group'];
            $actual['hours'][$group] = round(($actual['hours'][$group] ?? 0) + $batches->sum('gio'), 2);
            $steps[$key] = $task + ['received' => $received, 'done' => $done, 'left' => $received - $done];
            $received = $done;
        }
        $qc = $received - $line->dat;

        return compact('steps', 'actual', 'qc');
    }

    public function report(WorkshopLine $line, array $d, object $user, bool $quality): void
    {
        $history = DB::table('xuong_dot')->where('xuong_dong_id', $line->id)->get();
        self::check(! isset($d['events']) || (int) $d['events'] === $history->count(), 'Đã có đợt mới. Làm mới tiến độ và đối chiếu lịch sử trước khi ghi tiếp.');
        $p = $this->progress($line, $history);
        $qty = (int) $d['qty'];
        $max = $line->mau['qty'];
        $audit = ['lenh_id' => $line->lenh_id, 'created_user' => $user->id, 'created_date' => now()];
        $record = ['xuong_dong_id' => $line->id, 'so_luong' => $qty, 'nguoi_ghi_id' => $user->id, 'ghi_chu' => $d['note'] ?? null, 'created_at' => now(), 'updated_at' => now()];
        self::check(! empty($line->phan_cong['issued']), 'Kho chưa xác nhận xuất vật tư.');
        if ($quality) {
            self::check($qty <= $p['qc'], 'Số kiểm vượt lượng chờ QC.');
            $ok = $d['result'] === 'DAT';
            $last = array_key_last($p['steps']);
            if (! $ok) {
                self::check(! empty($d['note']), 'Ghi rõ lý do trả sửa.');
                // Hoàn số lượng về bước cuối, giữ nguyên giờ và vật tư đã dùng.
                $record['buoc'] = 'tra';
                $record['nguoi_giao'] = 'QC';
                $record['nguoi_nhan'] = $p['steps'][$last]['name'];
            } else {
                $record += ['buoc' => 'qc', 'nguoi_giao' => 'QC', 'nguoi_nhan' => 'Kho thành phẩm'];
                $line->dat += $qty;
                DB::table('lenh_nhu_cau')->where('lenh_id', $line->lenh_id)->update(['so_luong_da_nhan' => $line->dat]);
            }
            DB::table('kiem_tra')->insert($audit + ['ma' => self::code('KT'), 'ngay_kiem' => today(), 'so_thu_tu' => $history->where('nguoi_giao', 'QC')->count() + 1, 'ket_qua' => $d['result'], 'so_luong_kiem' => $qty, 'so_luong_dat' => $ok ? $qty : 0, 'so_luong_loi' => $ok ? 0 : $qty, 'ghi_chu' => $record['ghi_chu']]);
            if ($line->dat == $max) {
                self::check($p['actual']['go'] > 0 && $p['actual']['son'] > 0, 'Cần ghi đủ vật tư thực dùng.');
                DB::table('lenh')->where('id', $line->lenh_id)->update(['trang_thai' => 'DONG']);
                DB::table('don_hang_san_pham')->where('id', $line->dong_id)->update(['ngay_hoan_thanh' => today()]);
            } elseif (! $ok) {
                DB::table('lenh_cong')->where('lenh_id', $line->lenh_id)->where('cong_doan', $last)->update(['trang_thai' => 'DANG_LAM']);
            }
        } else {
            $key = $d['step'];
            $task = $p['steps'][$key] ?? null;
            self::check($task && $qty <= $task['left'], 'Vượt số lượng đã nhận còn lại tại công đoạn.');
            $next = array_keys($p['steps'])[array_search($key, array_keys($p['steps'])) + 1] ?? null;
            $record += ['buoc' => $key, 'nguoi_giao' => $task['name'], 'nguoi_nhan' => $p['steps'][$next]['name'] ?? 'QC', 'gio' => $d['hours'], 'go' => $d['wood'], 'son' => $d['paint']];
            $done = $qty + $task['done'] == $max;
            if (! $next && $done) {
                self::check($p['actual']['go'] + $d['wood'] > 0 && $p['actual']['son'] + $d['paint'] > 0, 'Kiểm tra lại lượng gỗ và sơn đã dùng trước khi hoàn tất.');
            }
            DB::table('nhat_ky_cong')->insert($audit + ['nhan_vien_id' => $task['id'], 'nhom_tho' => $task['group'], 'ngay' => today(), 'cong_doan' => $key, 'loai_cong' => 'TRUC_TIEP', 'gio' => $d['hours']]);
            DB::table('lenh_cong')->where('lenh_id', $line->lenh_id)->where('cong_doan', $key)->increment('gio_thuc_te', $d['hours'], ['trang_thai' => $done ? 'DA_XONG' : 'DANG_LAM']);
            if ($key === 'son') {
                DB::table('don_hang')->where('id', $line->don_hang_id)->update(['giai_doan' => 6]);
            }
        }
        DB::table('xuong_dot')->insert($record + ['go' => 0, 'son' => 0, 'gio' => 0]);
    }
}
