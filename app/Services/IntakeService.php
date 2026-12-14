<?php

namespace App\Services;

use App\Support\Lamoc;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Module 16 — Chính sách tiếp nhận đơn hàng (Nhóm 05).
 *
 * Nguyên tắc:
 * - Đơn dưới mục tiêu không bị tự động từ chối; chỉ cảnh báo và cần người có thẩm quyền quyết.
 * - Đơn lỗ có chủ đích phải được phê duyệt và ghi rõ lý do chiến lược.
 * - Thay đổi phạm vi/giá/ngày phải đánh giá lại, quyết định cũ vẫn tra cứu được.
 * - Không cam kết chính thức trước khi xác nhận khả thi kỹ thuật và công suất.
 */
class IntakeService
{
    public function stats(): array
    {
        $cases = DB::table('tiep_nhan_ho_so')->where('deleted', 0);
        $below = (clone $cases)->where('bien_loi_nhuan_pct', '<', 12)->count();
        $loss = (clone $cases)->where('loi_nhuan', '<', 0)->count();

        return [
            'chinh_sach' => DB::table('tiep_nhan_chinh_sach')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')->count(),
            'ho_so' => (clone $cases)->count(),
            'cho_duyet' => (clone $cases)->where('trang_thai', 'CHO_DUYET')->count(),
            'da_duyet' => (clone $cases)->where('trang_thai', 'DA_DUYET')->count(),
            'tu_choi' => (clone $cases)->where('trang_thai', 'TU_CHOI')->count(),
            'duoi_muc_tieu' => $below,
            'co_lo' => $loss,
            'cam_ket' => DB::table('tiep_nhan_cam_ket')->where('deleted', 0)->whereIn('trang_thai', ['DU_KIEN', 'DA_XAC_NHAN'])->count(),
            'phe_duyet' => DB::table('tiep_nhan_phe_duyet')->where('deleted', 0)->count(),
            'cho_kha_thi' => (clone $cases)->whereIn('trang_thai', ['NHAP', 'CHO_DUYET'])
                ->where(function ($q) {
                    $q->where('kha_thi_ky_thuat', 0)->orWhere('kha_thi_cong_suat', 0);
                })->count(),
        ];
    }

    public function lookups(): array
    {
        return [
            'policies' => DB::table('tiep_nhan_chinh_sach')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
                ->orderByDesc('id')->get()->map(fn ($r) => (array) $r)->all(),
            'customers' => DB::table('khach_hang')->where('deleted', 0)->orderBy('ten')
                ->get(['id', 'ma', 'ten'])->map(fn ($r) => (array) $r)->all(),
            'users' => DB::table('tai_khoan')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
                ->orderBy('ho_ten')->get(['id', 'ho_ten', 'ten_dang_nhap', 'vai_tro_chinh'])->map(fn ($r) => (array) $r)->all(),
            'states' => Lamoc::config('option_sets.intake_state', []),
            'commitment_states' => Lamoc::config('option_sets.commitment_state', []),
            'decisions' => Lamoc::config('option_sets.approval_decision', []),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Chính sách                                                          */
    /* ------------------------------------------------------------------ */

    public function policies(array $filters): array
    {
        $rows = DB::table('tiep_nhan_chinh_sach')->where('deleted', 0)
            ->when($filters['q'] ?? null, function ($q, $v) {
                $v = trim((string) $v);
                $q->where(function ($w) use ($v) {
                    $w->where('ma', 'like', "%{$v}%")->orWhere('ten', 'like', "%{$v}%");
                });
            })
            ->when($filters['trang_thai'] ?? null, fn ($q, $v) => $q->where('trang_thai', $v))
            ->orderByDesc('id')->limit(200)->get()->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function savePolicy(array $data, object $user, ?int $id = null): array
    {
        $this->assertManager($user);
        $min = round((float) ($data['muc_tieu_min'] ?? 12), 2);
        $max = round((float) ($data['muc_tieu_max'] ?? 15), 2);
        if ($min < 0 || $max > 100 || $min > $max) {
            throw ValidationException::withMessages(['muc_tieu_min' => 'Mục tiêu phải trong 0–100% và tối thiểu không lớn hơn tối đa.']);
        }
        $values = [
            'ten' => trim((string) ($data['ten'] ?? '')),
            'muc_tieu_min' => $min,
            'muc_tieu_max' => $max,
            'nguong_canh_bao' => round((float) ($data['nguong_canh_bao'] ?? $min), 2),
            'lo_toi_da' => round((float) ($data['lo_toi_da'] ?? 0), 2),
            'bat_buoc_phe_duyet' => (bool) ($data['bat_buoc_phe_duyet'] ?? true),
            'hieu_luc_tu' => $data['hieu_luc_tu'] ?? null,
            'hieu_luc_den' => $data['hieu_luc_den'] ?? null,
            'trang_thai' => (string) ($data['trang_thai'] ?? 'HOAT_DONG'),
            'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
            'updated_date' => now(),
            'updated_user' => $user->id,
        ];
        if ($values['ten'] === '') {
            throw ValidationException::withMessages(['ten' => 'Bắt buộc nhập tên chính sách.']);
        }
        if ($values['hieu_luc_tu'] && $values['hieu_luc_den'] && $values['hieu_luc_den'] < $values['hieu_luc_tu']) {
            throw ValidationException::withMessages(['hieu_luc_den' => 'Hiệu lực đến phải sau hiệu lực từ.']);
        }
        if ($id) {
            DB::table('tiep_nhan_chinh_sach')->where('id', $id)->update($values);
            Lamoc::log($user, 'SUA', 'tiep_nhan_chinh_sach', $id, $values);

            return ['id' => $id, 'message' => 'Đã cập nhật chính sách tiếp nhận.'];
        }
        $ma = trim((string) ($data['ma'] ?? '')) ?: $this->nextCode('TN-CS-', 'tiep_nhan_chinh_sach');
        if (DB::table('tiep_nhan_chinh_sach')->where('ma', $ma)->exists()) {
            throw ValidationException::withMessages(['ma' => 'Mã chính sách đã tồn tại.']);
        }
        $values += ['ma' => $ma, 'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id];
        $newId = DB::table('tiep_nhan_chinh_sach')->insertGetId($values);
        Lamoc::log($user, 'THEM', 'tiep_nhan_chinh_sach', $newId, $values);

        return ['id' => $newId, 'message' => 'Đã thêm chính sách tiếp nhận.'];
    }

    public function deletePolicy(int $id, object $user): array
    {
        $this->assertManager($user);
        DB::table('tiep_nhan_chinh_sach')->where('id', $id)->update([
            'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XOA', 'tiep_nhan_chinh_sach', $id);

        return ['message' => 'Đã xóa chính sách tiếp nhận.'];
    }

    /* ------------------------------------------------------------------ */
    /* Hồ sơ                                                               */
    /* ------------------------------------------------------------------ */

    public function cases(array $filters): array
    {
        $rows = DB::table('tiep_nhan_ho_so as h')
            ->leftJoin('khach_hang as k', 'k.id', '=', 'h.khach_hang_id')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'h.nguoi_de_xuat_id')
            ->where('h.deleted', 0)
            ->when($filters['q'] ?? null, function ($q, $v) {
                $v = trim((string) $v);
                $q->where(function ($w) use ($v) {
                    $w->where('h.ma', 'like', "%{$v}%")->orWhere('h.ten', 'like', "%{$v}%")
                        ->orWhere('k.ten', 'like', "%{$v}%");
                });
            })
            ->when($filters['trang_thai'] ?? null, fn ($q, $v) => $q->where('h.trang_thai', $v))
            ->when($filters['chi_lo'] ?? null, fn ($q) => $q->where('h.loi_nhuan', '<', 0))
            ->when($filters['duoi_muc_tieu'] ?? null, fn ($q) => $q->where('h.bien_loi_nhuan_pct', '<', (float) $filters['duoi_muc_tieu']))
            ->orderByDesc('h.id')->limit(400)
            ->get(['h.*', 'k.ma as khach_hang_ma', 'k.ten as khach_hang_ten', 'u.ho_ten as nguoi_de_xuat_ten'])
            ->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function caseDetail(int $id): array
    {
        $case = DB::table('tiep_nhan_ho_so as h')
            ->leftJoin('khach_hang as k', 'k.id', '=', 'h.khach_hang_id')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'h.nguoi_de_xuat_id')
            ->where('h.id', $id)->where('h.deleted', 0)
            ->first(['h.*', 'k.ten as khach_hang_ten', 'u.ho_ten as nguoi_de_xuat_ten']);
        abort_if(! $case, 404, 'Không tìm thấy hồ sơ tiếp nhận.');

        $approvals = DB::table('tiep_nhan_phe_duyet as p')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'p.nguoi_duyet_id')
            ->where('p.tiep_nhan_ho_so_id', $id)->where('p.deleted', 0)->orderBy('p.id')
            ->get(['p.*', 'u.ho_ten as nguoi_duyet_ten'])->map(fn ($r) => (array) $r)->all();

        $commitments = DB::table('tiep_nhan_cam_ket')->where('tiep_nhan_ho_so_id', $id)->where('deleted', 0)
            ->orderByDesc('id')->get()->map(fn ($r) => (array) $r)->all();

        return [
            'case' => (array) $case,
            'approvals' => $approvals,
            'commitments' => $commitments,
            'evaluation' => $this->evaluateRow($case),
        ];
    }

    public function saveCase(array $data, object $user, ?int $id = null): array
    {
        $this->assertIntake($user);
        $price = round((float) ($data['gia_ban_du_kien'] ?? 0), 2);
        $cost = round((float) ($data['chi_phi_du_kien'] ?? 0), 2);
        if ($price < 0 || $cost < 0) {
            throw ValidationException::withMessages(['gia_ban_du_kien' => 'Giá bán/chi phí không được âm.']);
        }
        if ($price <= 0) {
            throw ValidationException::withMessages(['gia_ban_du_kien' => 'Giá bán dự kiến phải lớn hơn 0.']);
        }
        $profit = round($price - $cost, 2);
        $margin = round($profit / $price * 100, 2);

        $values = [
            'yeu_cau_id' => $this->nullableId($data['yeu_cau_id'] ?? null),
            'khach_hang_id' => $this->nullableId($data['khach_hang_id'] ?? null),
            'ten' => trim((string) ($data['ten'] ?? '')),
            'gia_ban_du_kien' => $price,
            'chi_phi_du_kien' => $cost,
            'loi_nhuan' => $profit,
            'bien_loi_nhuan_pct' => $margin,
            'tac_dong_quy' => $this->clean($data['tac_dong_quy'] ?? null, 500),
            'tai_cong_suat' => $this->clean($data['tai_cong_suat'] ?? null, 500),
            'rui_ro' => $this->clean($data['rui_ro'] ?? null, 500),
            'ly_do_chien_luoc' => $this->clean($data['ly_do_chien_luoc'] ?? null, 500),
            'kha_thi_ky_thuat' => (bool) ($data['kha_thi_ky_thuat'] ?? false),
            'kha_thi_cong_suat' => (bool) ($data['kha_thi_cong_suat'] ?? false),
            'nguon_luc_canh_bao' => $this->clean($data['nguon_luc_canh_bao'] ?? null, 30),
            'ngay_can' => $data['ngay_can'] ?? null,
            'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
            'updated_date' => now(),
            'updated_user' => $user->id,
        ];
        if ($values['ten'] === '') {
            throw ValidationException::withMessages(['ten' => 'Bắt buộc nhập tên hồ sơ/cơ hội đơn hàng.']);
        }

        if ($id) {
            $case = $this->caseOrFail($id);
            if (in_array($case->trang_thai, ['CHO_DUYET', 'DA_DUYET'], true)) {
                throw ValidationException::withMessages([
                    'trang_thai' => 'Hồ sơ đang chờ duyệt/đã duyệt không sửa trực tiếp. Dùng chức năng đánh giá lại để giữ vết quyết định cũ.',
                ]);
            }
            DB::table('tiep_nhan_ho_so')->where('id', $id)->update($values);
            Lamoc::log($user, 'SUA', 'tiep_nhan_ho_so', $id, $values);

            return ['id' => $id, 'message' => 'Đã cập nhật hồ sơ tiếp nhận và tính lại biên lợi nhuận.'];
        }

        $ma = trim((string) ($data['ma'] ?? '')) ?: $this->nextCode('TN-HS-', 'tiep_nhan_ho_so');
        if (DB::table('tiep_nhan_ho_so')->where('ma', $ma)->exists()) {
            throw ValidationException::withMessages(['ma' => 'Mã hồ sơ đã tồn tại.']);
        }
        $values += [
            'ma' => $ma, 'nguoi_de_xuat_id' => $user->id, 'ngay_de_xuat' => now()->toDateString(),
            'trang_thai' => 'NHAP', 'phien_ban' => 1,
            'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id,
        ];
        $newId = DB::table('tiep_nhan_ho_so')->insertGetId($values);
        Lamoc::log($user, 'THEM', 'tiep_nhan_ho_so', $newId, $values);

        return ['id' => $newId, 'message' => 'Đã tạo hồ sơ tiếp nhận (nháp).'];
    }

    public function submitCase(int $id, object $user): array
    {
        $this->assertIntake($user);
        $case = $this->caseOrFail($id);
        if (! in_array($case->trang_thai, ['NHAP', 'TRA_SUA'], true)) {
            throw ValidationException::withMessages(['trang_thai' => 'Chỉ hồ sơ nháp/trả sửa mới được trình duyệt.']);
        }
        DB::table('tiep_nhan_ho_so')->where('id', $id)->update([
            'trang_thai' => 'CHO_DUYET', 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'TRINH_DUYET', 'tiep_nhan_ho_so', $id);

        return ['message' => 'Đã trình duyệt hồ sơ tiếp nhận.', 'evaluation' => $this->evaluateRow($case)];
    }

    /**
     * Đánh giá biên, tác động quý, công suất và lỗ — KHÔNG tự động từ chối.
     */
    public function evaluateCase(int $id): array
    {
        $case = $this->caseOrFail($id);

        return ['data' => $this->evaluateRow($case)];
    }

    public function approveCase(int $id, array $data, object $user): array
    {
        $this->assertManager($user);

        return DB::transaction(function () use ($id, $data, $user) {
            $case = $this->caseOrFail($id);
            if ($case->trang_thai !== 'CHO_DUYET') {
                throw ValidationException::withMessages(['trang_thai' => 'Chỉ hồ sơ đang chờ duyệt mới được phê duyệt.']);
            }
            if (! (bool) $case->kha_thi_ky_thuat || ! (bool) $case->kha_thi_cong_suat) {
                throw ValidationException::withMessages([
                    'kha_thi' => 'Chưa xác nhận khả thi kỹ thuật và công suất: không được phê duyệt/ cam kết chính thức.',
                ]);
            }
            $eval = $this->evaluateRow($case);
            $isLoss = (float) $case->loi_nhuan < 0;
            $reason = trim((string) ($data['ly_do'] ?? ''));
            if ($isLoss && $reason === '') {
                throw ValidationException::withMessages(['ly_do' => 'Đơn lỗ có chủ đích: bắt buộc nhập lý do phê duyệt ngoại lệ.']);
            }
            if ($isLoss && trim((string) $case->ly_do_chien_luoc) === '') {
                throw ValidationException::withMessages(['ly_do_chien_luoc' => 'Đơn lỗ phải ghi rõ lý do chiến lược trên hồ sơ.']);
            }
            if ($case->nguon_luc_canh_bao && $reason === '') {
                throw ValidationException::withMessages(['ly_do' => 'Có cảnh báo nguồn lực: cần ghi lý do/điều kiện phê duyệt.']);
            }

            DB::table('tiep_nhan_ho_so')->where('id', $id)->update([
                'trang_thai' => 'DA_DUYET', 'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            DB::table('tiep_nhan_phe_duyet')->insert([
                'tiep_nhan_ho_so_id' => $id,
                'phien_ban' => (int) $case->phien_ban,
                'quyet_dinh' => 'DUYET',
                'nguoi_duyet_id' => $user->id,
                'thoi_diem' => now(),
                'ly_do' => $reason ?: 'Đạt biên mục tiêu, đủ khả thi.',
                'dieu_kien' => $this->clean($data['dieu_kien'] ?? null, 500),
                'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
                'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id,
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'PHE_DUYET', 'tiep_nhan_ho_so', $id, ['bien' => $case->bien_loi_nhuan_pct, 'lo' => $isLoss]);

            return [
                'message' => $isLoss ? 'Đã phê duyệt đơn lỗ có ghi lý do ngoại lệ.' : 'Đã phê duyệt tiếp nhận đơn hàng.',
                'evaluation' => $eval,
            ];
        });
    }

    public function returnCase(int $id, array $data, object $user): array
    {
        return $this->decideCase($id, 'TRA_SUA', 'TRA_SUA', $data, $user);
    }

    public function rejectCase(int $id, array $data, object $user): array
    {
        return $this->decideCase($id, 'TU_CHOI', 'TU_CHOI', $data, $user);
    }

    protected function decideCase(int $id, string $status, string $decision, array $data, object $user): array
    {
        $this->assertManager($user);
        $reason = trim((string) ($data['ly_do'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['ly_do' => 'Bắt buộc nhập lý do.']);
        }

        return DB::transaction(function () use ($id, $status, $decision, $reason, $data, $user) {
            $case = $this->caseOrFail($id);
            if ($case->trang_thai !== 'CHO_DUYET') {
                throw ValidationException::withMessages(['trang_thai' => 'Chỉ hồ sơ đang chờ duyệt mới được trả sửa/từ chối.']);
            }
            DB::table('tiep_nhan_ho_so')->where('id', $id)->update([
                'trang_thai' => $status, 'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            DB::table('tiep_nhan_phe_duyet')->insert([
                'tiep_nhan_ho_so_id' => $id,
                'phien_ban' => (int) $case->phien_ban,
                'quyet_dinh' => $decision,
                'nguoi_duyet_id' => $user->id,
                'thoi_diem' => now(),
                'ly_do' => $reason,
                'dieu_kien' => $this->clean($data['dieu_kien'] ?? null, 500),
                'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id,
                'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, $decision, 'tiep_nhan_ho_so', $id, ['ly_do' => $reason]);

            return ['message' => $status === 'TU_CHOI' ? 'Đã từ chối hồ sơ.' : 'Đã trả hồ sơ để bổ sung/đánh giá lại.'];
        });
    }

    /**
     * Đánh giá lại khi thay đổi phạm vi/giá/ngày — giữ quyết định cũ.
     */
    public function reviseCase(int $id, array $data, object $user): array
    {
        $this->assertManager($user);
        $reason = trim((string) ($data['ly_do'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['ly_do' => 'Bắt buộc nhập lý do đánh giá lại.']);
        }

        return DB::transaction(function () use ($id, $reason, $data, $user) {
            $case = $this->caseOrFail($id);
            if ($case->trang_thai !== 'DA_DUYET') {
                throw ValidationException::withMessages(['trang_thai' => 'Chỉ hồ sơ đã duyệt mới cần đánh giá lại.']);
            }
            $values = [
                'trang_thai' => 'CHO_DUYET',
                'phien_ban' => (int) $case->phien_ban + 1,
                'ghi_chu' => $this->clean(trim(($case->ghi_chu ?? '').' | Đánh giá lại: '.$reason), 500),
                'updated_date' => now(),
                'updated_user' => $user->id,
            ];
            DB::table('tiep_nhan_ho_so')->where('id', $id)->update($values);
            Lamoc::log($user, 'DANH_GIA_LAI', 'tiep_nhan_ho_so', $id, ['ly_do' => $reason]);

            return ['message' => 'Đã mở đánh giá lại; quyết định cũ vẫn lưu trong lịch sử phê duyệt.'];
        });
    }

    public function deleteCase(int $id, object $user): array
    {
        $this->assertIntake($user);
        $case = $this->caseOrFail($id);
        if (in_array($case->trang_thai, ['CHO_DUYET', 'DA_DUYET'], true)) {
            throw ValidationException::withMessages(['trang_thai' => 'Không xóa hồ sơ đang chờ duyệt/đã duyệt.']);
        }
        DB::table('tiep_nhan_ho_so')->where('id', $id)->update([
            'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XOA', 'tiep_nhan_ho_so', $id);

        return ['message' => 'Đã xóa hồ sơ tiếp nhận.'];
    }

    /* ------------------------------------------------------------------ */
    /* Cam kết                                                             */
    /* ------------------------------------------------------------------ */

    public function commitments(array $filters): array
    {
        $rows = DB::table('tiep_nhan_cam_ket as c')
            ->leftJoin('tiep_nhan_ho_so as h', 'h.id', '=', 'c.tiep_nhan_ho_so_id')
            ->where('c.deleted', 0)
            ->when($filters['trang_thai'] ?? null, fn ($q, $v) => $q->where('c.trang_thai', $v))
            ->when($filters['q'] ?? null, function ($q, $v) {
                $v = trim((string) $v);
                $q->where(function ($w) use ($v) {
                    $w->where('c.ma', 'like', "%{$v}%")->orWhere('h.ma', 'like', "%{$v}%")->orWhere('h.ten', 'like', "%{$v}%");
                });
            })
            ->orderByDesc('c.id')->limit(400)
            ->get(['c.*', 'h.ma as ho_so_ma', 'h.ten as ho_so_ten', 'h.trang_thai as ho_so_trang_thai'])
            ->map(function ($r) {
                $row = (array) $r;
                $row['lich_su_thay_doi'] = json_decode($row['lich_su_thay_doi'] ?: '[]', true) ?: [];

                return $row;
            })->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function saveCommitment(array $data, object $user, ?int $id = null): array
    {
        $this->assertIntake($user);
        $caseId = (int) ($data['tiep_nhan_ho_so_id'] ?? 0);
        $case = $this->caseOrFail($caseId);
        if ($case->trang_thai !== 'DA_DUYET') {
            throw ValidationException::withMessages(['tiep_nhan_ho_so_id' => 'Chưa phê duyệt hồ sơ: không được cam kết chính thức với khách.']);
        }
        if (! (bool) $case->kha_thi_ky_thuat || ! (bool) $case->kha_thi_cong_suat) {
            throw ValidationException::withMessages(['tiep_nhan_ho_so_id' => 'Chưa xác nhận khả thi kỹ thuật và công suất: không được cam kết.']);
        }
        $requested = $data['ngay_yeu_cau'] ?? now()->toDateString();
        $promised = $data['ngay_cam_ket'] ?? null;
        if (! $promised) {
            throw ValidationException::withMessages(['ngay_cam_ket' => 'Bắt buộc nhập ngày cam kết.']);
        }
        if ($promised < $requested) {
            throw ValidationException::withMessages(['ngay_cam_ket' => 'Ngày cam kết không được sớm hơn ngày khách yêu cầu.']);
        }

        if ($id) {
            $current = DB::table('tiep_nhan_cam_ket')->where('id', $id)->where('deleted', 0)->first();
            abort_if(! $current, 404, 'Không tìm thấy cam kết.');
            $reason = trim((string) ($data['ly_do'] ?? ''));
            if ($reason === '') {
                throw ValidationException::withMessages(['ly_do' => 'Thay đổi ngày cam kết: bắt buộc nhập lý do.']);
            }
            $history = json_decode($current->lich_su_thay_doi ?: '[]', true) ?: [];
            $history[] = [
                'thoi_diem' => now()->toDateTimeString(),
                'nguoi_thay_doi_id' => $user->id,
                'tu_ngay' => $current->ngay_cam_ket,
                'den_ngay' => $promised,
                'ly_do' => $reason,
            ];
            DB::table('tiep_nhan_cam_ket')->where('id', $id)->update([
                'ngay_yeu_cau' => $requested,
                'ngay_cam_ket' => $promised,
                'trang_thai' => 'THAY_DOI',
                'dieu_kien_coc' => $this->clean($data['dieu_kien_coc'] ?? $current->dieu_kien_coc, 255),
                'lich_su_thay_doi' => json_encode($history, JSON_UNESCAPED_UNICODE),
                'ghi_chu' => $this->clean($data['ghi_chu'] ?? $current->ghi_chu, 500),
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            // Thay đổi ngày cam kết phải đánh giá lại, quyết định cũ vẫn tra cứu được.
            DB::table('tiep_nhan_ho_so')->where('id', $caseId)->update([
                'trang_thai' => 'CHO_DUYET',
                'phien_ban' => (int) $case->phien_ban + 1,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'THAY_DOI_CAM_KET', 'tiep_nhan_cam_ket', $id, ['ly_do' => $reason, 'den_ngay' => $promised]);

            return ['id' => $id, 'message' => 'Đã ghi nhận thay đổi cam kết và mở đánh giá lại hồ sơ.'];
        }

        $ma = trim((string) ($data['ma'] ?? '')) ?: $this->nextCode('TN-CK-', 'tiep_nhan_cam_ket');
        if (DB::table('tiep_nhan_cam_ket')->where('ma', $ma)->exists()) {
            throw ValidationException::withMessages(['ma' => 'Mã cam kết đã tồn tại.']);
        }
        $values = [
            'ma' => $ma,
            'tiep_nhan_ho_so_id' => $caseId,
            'ngay_yeu_cau' => $requested,
            'ngay_cam_ket' => $promised,
            'trang_thai' => 'DU_KIEN',
            'dieu_kien_coc' => $this->clean($data['dieu_kien_coc'] ?? null, 255),
            'lich_su_thay_doi' => json_encode([], JSON_UNESCAPED_UNICODE),
            'ghi_chu' => $this->clean($data['ghi_chu'] ?? null, 500),
            'deleted' => 0, 'created_date' => now(), 'created_user' => $user->id,
            'updated_date' => now(), 'updated_user' => $user->id,
        ];
        $newId = DB::table('tiep_nhan_cam_ket')->insertGetId($values);
        Lamoc::log($user, 'THEM', 'tiep_nhan_cam_ket', $newId, $values);

        return ['id' => $newId, 'message' => 'Đã ghi nhận cam kết dự kiến với khách hàng.'];
    }

    public function confirmCommitment(int $id, object $user): array
    {
        $this->assertIntake($user);
        $row = DB::table('tiep_nhan_cam_ket')->where('id', $id)->where('deleted', 0)->first();
        abort_if(! $row, 404, 'Không tìm thấy cam kết.');
        DB::table('tiep_nhan_cam_ket')->where('id', $id)->update([
            'trang_thai' => 'DA_XAC_NHAN', 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XAC_NHAN', 'tiep_nhan_cam_ket', $id);

        return ['message' => 'Đã xác nhận cam kết chính thức với khách hàng.'];
    }

    public function deleteCommitment(int $id, object $user): array
    {
        $this->assertIntake($user);
        DB::table('tiep_nhan_cam_ket')->where('id', $id)->update([
            'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XOA', 'tiep_nhan_cam_ket', $id);

        return ['message' => 'Đã xóa cam kết.'];
    }

    /* ------------------------------------------------------------------ */

    public function evaluateRow(object $case): array
    {
        $policy = DB::table('tiep_nhan_chinh_sach')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
            ->orderByDesc('id')->first();
        $min = $policy ? (float) $policy->muc_tieu_min : 12.0;
        $max = $policy ? (float) $policy->muc_tieu_max : 15.0;
        $warn = $policy ? (float) $policy->nguong_canh_bao : $min;
        $margin = (float) $case->bien_loi_nhuan_pct;
        $loss = (float) $case->loi_nhuan < 0;
        $feasible = (bool) $case->kha_thi_ky_thuat && (bool) $case->kha_thi_cong_suat;

        $warnings = [];
        if ($margin < $warn) {
            $warnings[] = 'Biên '.$margin.'% dưới ngưỡng cảnh báo '.$warn.'%: KHÔNG tự động từ chối, cần người có thẩm quyền quyết.';
        }
        if ($loss) {
            $warnings[] = 'Đơn lỗ: chỉ duyệt khi có lý do chiến lược và phê duyệt ngoại lệ.';
        }
        if (! (bool) $case->kha_thi_ky_thuat) {
            $warnings[] = 'Chưa xác nhận khả thi kỹ thuật.';
        }
        if (! (bool) $case->kha_thi_cong_suat) {
            $warnings[] = 'Chưa xác nhận khả thi công suất.';
        }
        if ($case->nguon_luc_canh_bao) {
            $warnings[] = 'Cảnh báo nguồn lực: '.$case->nguon_luc_canh_bao;
        }

        $level = 'TRONG_MUC_TIEU';
        if ($loss) {
            $level = 'LO';
        } elseif ($margin < $warn) {
            $level = 'DUOI_NGUONG';
        } elseif ($margin < $min) {
            $level = 'DUOI_MUC_TIEU';
        } elseif ($margin > $max) {
            $level = 'TREN_MUC_TIEU';
        }

        return [
            'bien_loi_nhuan_pct' => $margin,
            'loi_nhuan' => (float) $case->loi_nhuan,
            'muc_tieu_min' => $min,
            'muc_tieu_max' => $max,
            'nguong_canh_bao' => $warn,
            'muc_danh_gia' => $level,
            'co_lo' => $loss,
            'kha_thi' => $feasible,
            'duoc_cam_ket' => $feasible && $case->trang_thai === 'DA_DUYET',
            'can_phe_duyet_ngoai_le' => $loss || $margin < $warn,
            'canh_bao' => $warnings,
        ];
    }

    protected function caseOrFail(int $id): object
    {
        $row = DB::table('tiep_nhan_ho_so')->where('id', $id)->where('deleted', 0)->first();
        abort_if(! $row, 404, 'Không tìm thấy hồ sơ tiếp nhận.');

        return $row;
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

    protected function assertIntake(object $user): void
    {
        abort_unless(in_array($user->vai_tro_chinh, ['ADMIN', 'QUAN_LY', 'SALE', 'KE_TOAN'], true), 403, 'Bạn không có quyền xử lý tiếp nhận đơn hàng.');
    }

    protected function assertManager(object $user): void
    {
        abort_unless(in_array($user->vai_tro_chinh, ['ADMIN', 'QUAN_LY'], true), 403, 'Chỉ quản lý/quản trị được phê duyệt.');
    }
}
