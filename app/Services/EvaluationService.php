<?php

namespace App\Services;

use App\Support\Lamoc;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Nghiệp vụ đánh giá hiệu quả & KPI (Module 12 · Nhóm 18).
 *
 * Nguyên tắc:
 * - Không tự xếp hạng, không kết luận sai phạm, không tính thưởng/phạt.
 * - Chỉ số cá nhân phải có dữ liệu thực tế riêng, không phân bổ từ dữ liệu nhóm.
 * - Dữ liệu thiếu phải trả về THIEU_DU_LIEU, tuyệt đối không thay bằng 0.
 */
class EvaluationService
{
    public const FORMULAS = [
        'NANG_SUAT_GIO', 'TY_LE_DAT', 'TY_LE_LOI', 'GIO_THUC_TE', 'GIO_DINH_MUC',
        'CHI_PHI', 'GIA_TRI_BAN_GIAO', 'DOANH_THU', 'TIEN_DO_LENH',
        'CHI_PHI_BAO_HANH', 'NHAP_TAY',
    ];

    public const SCOPES = ['XUONG', 'NHOM', 'CONG_DOAN', 'LENH', 'NHAN_VIEN', 'DON_HANG'];

    public function stats(?string $month = null, ?object $user = null): array
    {
        $month = $month ?: now()->format('Y-m');
        $definitions = DB::table('kpi_definition')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG');

        $snapshots = DB::table('kpi_snapshot as s')
            ->join('kpi_definition as d', 'd.id', '=', 's.kpi_definition_id')
            ->where('s.deleted', 0)
            ->where('s.ky', $month)
            ->when($user && ! $this->financeViewer($user), function ($q) {
                $q->where('d.nhay_cam', 0)->where(function ($w) {
                    $w->whereNull('d.nhom_chi_so')->orWhere('d.nhom_chi_so', '<>', 'TAI_CHINH');
                });
            });

        $byState = (clone $snapshots)->selectRaw('s.trang_thai_du_lieu, count(*) as so_luong')
            ->groupBy('s.trang_thai_du_lieu')->pluck('so_luong', 'trang_thai_du_lieu')->all();

        $evalRows = (clone $snapshots)->get(['s.gia_tri', 'd.nguong_canh_bao', 'd.huong']);
        $canCaiThien = 0;
        foreach ($evalRows as $row) {
            if ($this->evaluate($row->gia_tri, $row->nguong_canh_bao, $row->huong) === 'CAN_CAI_THIEN') {
                $canCaiThien++;
            }
        }

        $improvements = DB::table('improvement_action')->where('deleted', 0);
        $openImprovements = (clone $improvements)->whereIn('trang_thai', ['DE_XUAT', 'DANG_LAM', 'CHO_KET_QUA'])->count();

        return [
            'ky' => $month,
            'dinh_nghia' => $definitions->count(),
            'ky_chi_so' => (clone $snapshots)->count(),
            'thuc_te' => (int) ($byState['THUC_TE'] ?? 0),
            'du_bao' => (int) ($byState['DU_BAO'] ?? 0),
            'tam_tinh' => (int) ($byState['TAM_TINH'] ?? 0),
            'thieu_du_lieu' => (int) ($byState['THIEU_DU_LIEU'] ?? 0),
            'can_cai_thien' => $canCaiThien,
            'hanh_dong_mo' => $openImprovements,
            'bat_buoc' => (clone $definitions)->where('bat_buoc', 1)->count(),
            'nhay_cam' => (clone $definitions)->where('nhay_cam', 1)->count(),
            'khong_xep_hang' => true,
        ];
    }

    public function lookups(?object $user = null): array
    {
        $definitions = DB::table('kpi_definition')
            ->where('deleted', 0)
            ->where('trang_thai', 'HOAT_DONG')
            ->when($user && ! $this->financeViewer($user), function ($q) {
                $q->where('nhay_cam', 0)->where(function ($w) {
                    $w->whereNull('nhom_chi_so')->orWhere('nhom_chi_so', '<>', 'TAI_CHINH');
                });
            })
            ->orderBy('ma')
            ->get(['id', 'ma', 'ten', 'cong_thuc', 'pham_vi', 'don_vi', 'nguon_du_lieu', 'huong', 'nguong_canh_bao', 'nhom_chi_so', 'nhay_cam', 'bat_buoc'])
            ->map(fn ($row) => (array) $row)->all();

        $employees = DB::table('nhan_vien')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
            ->orderBy('ten')->get(['id', 'ma', 'ten', 'nhom_tho'])->map(fn ($r) => (array) $r)->all();

        $workOrders = DB::table('lenh as l')
            ->leftJoin('don_hang as d', 'd.id', '=', 'l.don_hang_id')
            ->leftJoin('khach_hang as k', 'k.id', '=', 'd.khach_hang_id')
            ->where('l.deleted', 0)->whereNotIn('l.trang_thai', ['HUY'])
            ->orderByDesc('l.id')->limit(300)
            ->get(['l.id', 'l.ma', 'l.muc_dich', 'l.trang_thai', 'l.ngay_bat_dau', 'l.ngay_cam_ket', 'd.ma as don_hang_ma', 'k.ten as khach_hang_ten'])
            ->map(fn ($r) => (array) $r)->all();

        $orders = DB::table('don_hang as d')
            ->leftJoin('khach_hang as k', 'k.id', '=', 'd.khach_hang_id')
            ->where('d.deleted', 0)->orderByDesc('d.id')->limit(300)
            ->get(['d.id', 'd.ma', 'd.ngay_dat', 'd.ngay_hen_giao', 'd.trang_thai', 'd.tong_tien', 'k.ten as khach_hang_ten'])
            ->map(fn ($r) => (array) $r)->all();

        $congDoan = DB::table('lenh_cong')->where('deleted', 0)->whereNotNull('cong_doan')
            ->distinct()->orderBy('cong_doan')->pluck('cong_doan')->all();

        $periods = [];
        for ($i = 0; $i < 12; $i++) {
            $periods[] = now()->subMonths($i)->format('Y-m');
        }

        return [
            'definitions' => $definitions,
            'employees' => $employees,
            'work_orders' => $workOrders,
            'orders' => $orders,
            'groups' => Lamoc::config('option_sets.work_group', []),
            'cong_doan' => $congDoan,
            'periods' => $periods,
            'users' => DB::table('tai_khoan')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
                ->orderBy('ho_ten')->get(['id', 'ho_ten', 'ten_dang_nhap', 'vai_tro_chinh'])->map(fn ($r) => (array) $r)->all(),
            'data_states' => Lamoc::config('option_sets.kpi_data_state', []),
            'formulas' => Lamoc::config('option_sets.kpi_formula', []),
        ];
    }

    public function definitions(array $filters, object $user): array
    {
        $query = DB::table('kpi_definition as d')
            ->where('d.deleted', 0)
            ->when($filters['q'] ?? null, function ($q, $value) {
                $value = trim((string) $value);
                $q->where(function ($w) use ($value) {
                    $w->where('d.ma', 'like', "%{$value}%")
                        ->orWhere('d.ten', 'like', "%{$value}%")
                        ->orWhere('d.cong_thuc', 'like', "%{$value}%");
                });
            })
            ->when($filters['pham_vi'] ?? null, fn ($q, $v) => $q->where('d.pham_vi', $v))
            ->when($filters['nguon_du_lieu'] ?? null, fn ($q, $v) => $q->where('d.nguon_du_lieu', $v))
            ->when($filters['nhom_chi_so'] ?? null, fn ($q, $v) => $q->where('d.nhom_chi_so', $v))
            ->when(isset($filters['bat_buoc']) && $filters['bat_buoc'] !== '', fn ($q) => $q->where('d.bat_buoc', (int) $filters['bat_buoc']))
            ->when($filters['trang_thai'] ?? null, fn ($q, $v) => $q->where('d.trang_thai', $v));

        if (! $this->financeViewer($user)) {
            $query->where('d.nhay_cam', 0)->where(function ($w) {
                $w->whereNull('d.nhom_chi_so')->orWhere('d.nhom_chi_so', '<>', 'TAI_CHINH');
            });
        }

        $rows = $query->orderBy('d.ma')->get()->map(function ($row) use ($user) {
            $row = (array) $row;
            $row['so_ky'] = DB::table('kpi_snapshot')->where('kpi_definition_id', $row['id'])->where('deleted', 0)->count();
            $row['ky_moi_nhat'] = DB::table('kpi_snapshot')->where('kpi_definition_id', $row['id'])->where('deleted', 0)
                ->orderByDesc('ky')->value('ky');
            $row['can_quan_ly'] = $this->isManager($user);

            return $row;
        })->all();

        return ['rows' => $rows, 'total' => count($rows), 'can_manage' => $this->isManager($user)];
    }

    public function definitionDetail(int $id, object $user): array
    {
        $definition = $this->definitionOrFail($id);
        $this->assertCanSeeDefinition($definition, $user);

        $snapshots = DB::table('kpi_snapshot')
            ->where('kpi_definition_id', $id)->where('deleted', 0)
            ->orderByDesc('ky')->orderByDesc('phien_ban')->limit(60)
            ->get()->map(function ($row) use ($definition) {
                $row = (array) $row;
                $row['danh_gia'] = $this->evaluate($row['gia_tri'], $definition->nguong_canh_bao, $definition->huong);

                return $row;
            })->all();

        $notes = $this->notes(['kpi_definition_id' => $id], $user, 20);
        $improvements = DB::table('improvement_action as a')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'a.nguoi_phu_trach_id')
            ->where('a.kpi_definition_id', $id)->where('a.deleted', 0)
            ->orderByDesc('a.id')->limit(20)
            ->get(['a.*', 'u.ho_ten as nguoi_phu_trach_ten'])->map(fn ($r) => (array) $r)->all();

        return [
            'definition' => (array) $definition,
            'snapshots' => $snapshots,
            'notes' => $notes['rows'],
            'improvements' => $improvements,
            'can_manage' => $this->isManager($user),
            'can_set_required' => $user->isAdmin(),
        ];
    }

    public function saveDefinition(array $data, object $user, ?int $id = null): array
    {
        $this->assertManager($user);

        return DB::transaction(function () use ($data, $user, $id) {
            $ma = trim((string) ($data['ma'] ?? ''));
            $ten = trim((string) ($data['ten'] ?? ''));
            if ($ma === '') {
                throw ValidationException::withMessages(['ma' => 'Cần nhập mã chỉ số.']);
            }
            if ($ten === '') {
                throw ValidationException::withMessages(['ten' => 'Cần nhập tên chỉ số.']);
            }

            $formula = (string) ($data['cong_thuc'] ?? '');
            if (! in_array($formula, self::FORMULAS, true)) {
                throw ValidationException::withMessages(['cong_thuc' => 'Công thức chưa được hỗ trợ.']);
            }
            $scope = (string) ($data['pham_vi'] ?? '');
            if (! in_array($scope, self::SCOPES, true)) {
                throw ValidationException::withMessages(['pham_vi' => 'Phạm vi chỉ số không hợp lệ.']);
            }
            $source = (string) ($data['nguon_du_lieu'] ?? '');
            if (! array_key_exists($source, Lamoc::config('option_sets.kpi_source', []))) {
                throw ValidationException::withMessages(['nguon_du_lieu' => 'Nguồn dữ liệu không hợp lệ.']);
            }
            $direction = (string) ($data['huong'] ?? 'CAO_TOT');
            if (! in_array($direction, ['CAO_TOT', 'CAO_XAU'], true)) {
                throw ValidationException::withMessages(['huong' => 'Hướng đánh giá không hợp lệ.']);
            }

            $required = (int) ($data['bat_buoc'] ?? 0) === 1;
            if ($required && ! $user->isAdmin()) {
                throw ValidationException::withMessages(['bat_buoc' => 'Chỉ Giám đốc / quản trị viên được đặt KPI bắt buộc.']);
            }

            $duplicate = DB::table('kpi_definition')->where('ma', $ma)->where('deleted', 0)
                ->when($id, fn ($q) => $q->where('id', '<>', $id))->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['ma' => 'Mã chỉ số đã tồn tại.']);
            }

            $payload = [
                'ma' => $ma,
                'ten' => $ten,
                'cong_thuc' => $formula,
                'pham_vi' => $scope,
                'don_vi' => $data['don_vi'] ?? null,
                'nguon_du_lieu' => $source,
                'quy_tac_mau_so' => $data['quy_tac_mau_so'] ?? 'Mẫu số bằng 0 thì ghi Thiếu dữ liệu, không chia cho 0.',
                'huong' => $direction,
                'nguong_canh_bao' => $this->nullableNumber($data['nguong_canh_bao'] ?? null),
                'bat_buoc' => $required,
                'nhom_chi_so' => $data['nhom_chi_so'] ?? null,
                'nhay_cam' => (int) ($data['nhay_cam'] ?? 0) === 1,
                'trang_thai' => in_array($data['trang_thai'] ?? 'HOAT_DONG', ['HOAT_DONG', 'TAM_DUNG', 'KHOA'], true)
                    ? ($data['trang_thai'] ?? 'HOAT_DONG') : 'HOAT_DONG',
                'ghi_chu' => $data['ghi_chu'] ?? null,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ];

            if ($id) {
                $definition = $this->definitionOrFail($id);
                $this->assertCanSeeDefinition($definition, $user);
                DB::table('kpi_definition')->where('id', $id)->update($payload);
                Lamoc::log($user, 'CAP_NHAT_KPI_DINH_NGHIA', 'kpi_definition', $id, $payload);
                $saved = $this->definitionOrFail($id);
            } else {
                $payload['deleted'] = 0;
                $payload['created_date'] = now();
                $payload['created_user'] = $user->id;
                $id = DB::table('kpi_definition')->insertGetId($payload);
                Lamoc::log($user, 'TAO_KPI_DINH_NGHIA', 'kpi_definition', $id, $payload);
                $saved = $this->definitionOrFail($id);
            }

            return ['message' => 'Đã lưu định nghĩa KPI.', 'data' => (array) $saved];
        });
    }

    public function deleteDefinition(int $id, object $user): array
    {
        if (! $user->isAdmin()) {
            abort(403, 'Chỉ quản trị viên được xóa định nghĩa KPI.');
        }
        $definition = $this->definitionOrFail($id);
        $hasSnapshots = DB::table('kpi_snapshot')->where('kpi_definition_id', $id)->where('deleted', 0)->exists();

        if ($hasSnapshots) {
            DB::table('kpi_definition')->where('id', $id)->update([
                'trang_thai' => 'TAM_DUNG', 'updated_date' => now(), 'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'NGUNG_KPI_DINH_NGHIA', 'kpi_definition', $id, null);

            return ['message' => 'Chỉ số đã có dữ liệu kỳ nên được ngừng hoạt động thay vì xóa.', 'data' => ['id' => $id, 'trang_thai' => 'TAM_DUNG']];
        }

        DB::table('kpi_definition')->where('id', $id)->update([
            'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XOA_KPI_DINH_NGHIA', 'kpi_definition', $id, ['ma' => $definition->ma]);

        return ['message' => 'Đã xóa định nghĩa KPI.', 'data' => ['id' => $id]];
    }

    public function snapshots(array $filters, object $user): array
    {
        $query = DB::table('kpi_snapshot as s')
            ->join('kpi_definition as d', 'd.id', '=', 's.kpi_definition_id')
            ->where('s.deleted', 0)->where('d.deleted', 0)
            ->when($filters['q'] ?? null, function ($q, $value) {
                $value = trim((string) $value);
                $q->where(function ($w) use ($value) {
                    $w->where('d.ma', 'like', "%{$value}%")
                        ->orWhere('d.ten', 'like', "%{$value}%")
                        ->orWhere('s.doi_tuong_ten', 'like', "%{$value}%");
                });
            })
            ->when($filters['ky'] ?? null, fn ($q, $v) => $q->where('s.ky', $v))
            ->when($filters['kpi_definition_id'] ?? null, fn ($q, $v) => $q->where('s.kpi_definition_id', (int) $v))
            ->when($filters['doi_tuong'] ?? null, fn ($q, $v) => $q->where('s.doi_tuong', $v))
            ->when($filters['trang_thai_du_lieu'] ?? null, fn ($q, $v) => $q->where('s.trang_thai_du_lieu', $v))
            ->when(isset($filters['khoa']) && $filters['khoa'] !== '', fn ($q) => $q->where('s.khoa', (int) $filters['khoa']));

        if (! $this->financeViewer($user)) {
            $query->where('d.nhay_cam', 0)->where(function ($w) {
                $w->whereNull('d.nhom_chi_so')->orWhere('d.nhom_chi_so', '<>', 'TAI_CHINH');
            });
        }

        $rows = $query->orderByDesc('s.ky')->orderBy('d.ma')->orderBy('s.doi_tuong')
            ->limit(600)
            ->get([
                's.*', 'd.ma as kpi_ma', 'd.ten as kpi_ten', 'd.don_vi', 'd.huong',
                'd.nguong_canh_bao', 'd.nhay_cam', 'd.nhom_chi_so', 'd.bat_buoc',
            ])->map(function ($row) {
                $row = (array) $row;
                $row['danh_gia'] = $this->evaluate($row['gia_tri'], $row['nguong_canh_bao'], $row['huong']);
                $row['gia_tri_hien_thi'] = $row['gia_tri'] === null ? null : (float) $row['gia_tri'];

                return $row;
            })->all();

        return ['rows' => $rows, 'total' => count($rows), 'can_manage' => $this->isManager($user)];
    }

    public function computeSnapshots(array $data, object $user): array
    {
        $this->assertManager($user);

        return DB::transaction(function () use ($data, $user) {
            $definition = $this->definitionOrFail((int) ($data['kpi_definition_id'] ?? 0));
            if (! $this->managerCanSeeDefinition($definition, $user)) {
                abort(403, 'Bạn không có quyền tính chỉ số nhạy cảm này.');
            }

            $ky = (string) ($data['ky'] ?? now()->format('Y-m'));
            if (! preg_match('/^\d{4}-\d{2}$/', $ky)) {
                throw ValidationException::withMessages(['ky' => 'Kỳ phải có dạng YYYY-MM.']);
            }
            $scope = (string) ($data['doi_tuong'] ?? $definition->pham_vi);
            if (! in_array($scope, self::SCOPES, true) || $scope !== $definition->pham_vi) {
                throw ValidationException::withMessages(['doi_tuong' => 'Đối tượng phải khớp phạm vi của chỉ số.']);
            }

            $dataState = (string) ($data['trang_thai_du_lieu'] ?? 'THUC_TE');
            if (! in_array($dataState, ['THUC_TE', 'TAM_TINH'], true)) {
                throw ValidationException::withMessages(['trang_thai_du_lieu' => 'Chỉ được ghi nhận Thực tế hoặc Tạm tính; dự báo thuộc phân hệ quyết định.']);
            }

            $targetId = isset($data['doi_tuong_id']) && $data['doi_tuong_id'] !== '' ? (int) $data['doi_tuong_id'] : null;
            $targetText = trim((string) ($data['doi_tuong_ten'] ?? ''));

            if ($scope === 'XUONG') {
                $targetId = null;
                $targetText = 'Toàn xưởng';
                $targets = [['id' => null, 'ten' => 'Toàn xưởng']];
            } elseif ($targetId !== null || $targetText !== '') {
                $targets = [[
                    'id' => $targetId,
                    'ten' => $targetText !== '' ? $targetText : $this->targetName($scope, $targetId),
                ]];
            } else {
                $targets = $this->targetsFor($scope, $ky);
            }

            if (! $targets) {
                throw ValidationException::withMessages(['doi_tuong' => 'Chưa có đối tượng phát sinh dữ liệu trong kỳ.']);
            }

            $rows = [];
            $missing = 0;
            foreach ($targets as $target) {
                $row = $this->computeOne($definition, $ky, $scope, $target['id'], $target['ten'], $data, $dataState, $user);
                if ($row['trang_thai_du_lieu'] === 'THIEU_DU_LIEU') {
                    $missing++;
                }
                $rows[] = $this->persistSnapshot($row, $definition, $user);
            }

            Lamoc::log($user, 'TINH_KPI_KY', 'kpi_definition', $definition->id, [
                'ky' => $ky, 'so_luong' => count($rows), 'thieu_du_lieu' => $missing,
            ]);

            return [
                'message' => 'Đã tính '.count($rows).' kỳ chỉ số, '.$missing.' đối tượng thiếu dữ liệu.',
                'data' => ['rows' => $rows, 'so_luong' => count($rows), 'thieu_du_lieu' => $missing, 'ky' => $ky],
            ];
        });
    }

    protected function computeOne(object $definition, string $ky, string $scope, ?int $targetId, string $targetTen, array $data, string $dataState, object $user): array
    {
        $start = Carbon::createFromFormat('Y-m', $ky)->startOfMonth()->toDateString();
        $end = Carbon::createFromFormat('Y-m', $ky)->endOfMonth()->toDateString();

        $formula = $definition->cong_thuc;
        $value = null;
        $base = null;
        $note = null;
        $sourceDate = null;

        if ($formula === 'NHAP_TAY') {
            $raw = $data['gia_tri'] ?? null;
            if ($raw === null || $raw === '') {
                return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Chưa nhập giá trị có xác nhận.');
            }
            $value = (float) $raw;
            $base = $this->nullableNumber($data['mau_so'] ?? null);
            $sourceDate = $data['ngay_du_lieu'] ?? now()->toDateString();
            if ((int) ($data['xac_nhan'] ?? 0) !== 1) {
                $dataState = 'TAM_TINH';
                $note = 'Giá trị nhập tay chưa được xác nhận nên chỉ ghi nhận tạm tính.';
            }
            $this->assertIndividualActual($definition, $scope, $targetId, $value, $data);
        } elseif ($formula === 'NANG_SUAT_GIO') {
            if ($scope === 'NHAN_VIEN') {
                return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Chưa có giờ định mức riêng của cá nhân; không phân bổ từ dữ liệu nhóm.');
            }
            $query = $this->lenhCongQuery($scope, $targetId, $targetTen, $start, $end);
            $agg = $query->selectRaw('coalesce(sum(lc.gio_dinh_muc), 0) as tu_so, coalesce(sum(lc.gio_thuc_te), 0) as mau_so, count(*) as so_dong, max(l.ngay_bat_dau) as ngay')->first();
            if (! $agg || (int) $agg->so_dong === 0) {
                return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Không có dòng lệnh công trong kỳ.');
            }
            $base = (float) $agg->mau_so;
            $value = $base > 0 ? round((float) $agg->tu_so / $base * 100, 4) : null;
            $sourceDate = $agg->ngay;
            if ($value === null) {
                return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Giờ thực tế bằng 0, không chia cho 0.');
            }
        } elseif ($formula === 'TY_LE_DAT' || $formula === 'TY_LE_LOI') {
            if (in_array($scope, ['NHOM', 'CONG_DOAN'], true)) {
                return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Phiếu kiểm tra không gắn nhóm/công đoạn nên chưa đủ dữ liệu.');
            }
            $query = DB::table('kiem_tra as kt')->join('lenh as l', 'l.id', '=', 'kt.lenh_id')
                ->where('kt.deleted', 0)->where('l.deleted', 0)
                ->whereBetween('kt.ngay_kiem', [$start, $end]);
            $this->applyScopeFilter($query, $scope, $targetId, $targetTen, ['lenh' => 'kt.lenh_id', 'don_hang' => 'l.don_hang_id', 'nhan_vien' => 'kt.nguoi_kiem_id']);
            $agg = $query->selectRaw('coalesce(sum(kt.so_luong_kiem), 0) as mau_so, coalesce(sum(kt.so_luong_dat), 0) as dat, coalesce(sum(kt.so_luong_loi), 0) as loi, count(*) as so_dong, max(kt.ngay_kiem) as ngay')->first();
            if (! $agg || (int) $agg->so_dong === 0) {
                return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Không có phiếu kiểm tra trong kỳ.');
            }
            $base = (float) $agg->mau_so;
            $value = $base > 0 ? round((float) ($formula === 'TY_LE_DAT' ? $agg->dat : $agg->loi) / $base * 100, 4) : null;
            $sourceDate = $agg->ngay;
            if ($value === null) {
                return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Số lượng kiểm bằng 0, không chia cho 0.');
            }
        } elseif ($formula === 'GIO_THUC_TE') {
            $query = DB::table('nhat_ky_cong as n')->where('n.deleted', 0)->whereBetween('n.ngay', [$start, $end]);
            if ($scope === 'DON_HANG') {
                $query->join('lenh as l', 'l.id', '=', 'n.lenh_id')->where('l.don_hang_id', $targetId);
            } elseif ($scope === 'LENH') {
                $query->where('n.lenh_id', $targetId);
            } elseif ($scope === 'NHOM') {
                $query->where('n.nhom_tho', $targetTen);
            } elseif ($scope === 'CONG_DOAN') {
                $query->where('n.cong_doan', $targetTen);
            } elseif ($scope === 'NHAN_VIEN') {
                $query->where('n.nhan_vien_id', $targetId);
            }
            $agg = $query->selectRaw('coalesce(sum(n.gio), 0) as tong, count(*) as so_dong, max(n.ngay) as ngay')->first();
            if (! $agg || (int) $agg->so_dong === 0) {
                return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Không có nhật ký giờ công trong kỳ.');
            }
            $value = round((float) $agg->tong, 4);
            $base = (float) $agg->so_dong;
            $sourceDate = $agg->ngay;
        } elseif ($formula === 'GIO_DINH_MUC') {
            if ($scope === 'NHAN_VIEN') {
                return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Không có giờ định mức riêng của cá nhân; không suy từ nhóm.');
            }
            $query = $this->lenhCongQuery($scope, $targetId, $targetTen, $start, $end);
            $agg = $query->selectRaw('coalesce(sum(lc.gio_dinh_muc), 0) as tong, count(*) as so_dong, max(l.ngay_bat_dau) as ngay')->first();
            if (! $agg || (int) $agg->so_dong === 0) {
                return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Không có định mức công trong kỳ.');
            }
            $value = round((float) $agg->tong, 4);
            $base = (float) $agg->so_dong;
            $sourceDate = $agg->ngay;
        } elseif ($formula === 'CHI_PHI') {
            if (in_array($scope, ['NHOM', 'CONG_DOAN', 'NHAN_VIEN'], true)) {
                return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Chi phí không gắn nhóm/công đoạn/cá nhân nên chưa đủ dữ liệu.');
            }
            $query = DB::table('chi_phi as c')->where('c.deleted', 0)->where('c.trang_thai', 'DA_DUYET')
                ->where(function ($w) use ($start, $end, $ky) {
                    $w->where('c.ky', $ky)->orWhereBetween('c.ngay_ghi_nhan', [$start, $end]);
                });
            if ($scope === 'LENH') {
                $query->where('c.doi_tuong', 'LENH')->where('c.doi_tuong_id', $targetId);
            } elseif ($scope === 'DON_HANG') {
                $query->where('c.doi_tuong', 'DON_HANG')->where('c.doi_tuong_id', $targetId);
            }
            $agg = $query->selectRaw('coalesce(sum(c.so_tien), 0) as tong, count(*) as so_dong, max(c.ngay_ghi_nhan) as ngay')->first();
            $allocated = 0.0;
            if ($scope === 'LENH') {
                $allocated = (float) DB::table('phan_bo_chi_phi')->where('deleted', 0)->where('lenh_id', $targetId)->sum('so_tien');
            } elseif ($scope === 'DON_HANG') {
                $allocated = (float) DB::table('phan_bo_chi_phi as pb')
                    ->join('lenh as l', 'l.id', '=', 'pb.lenh_id')
                    ->where('pb.deleted', 0)->where('l.deleted', 0)->where('l.don_hang_id', $targetId)
                    ->sum('pb.so_tien');
            }
            if (! $agg || ((int) $agg->so_dong === 0 && $allocated <= 0)) {
                return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Chưa có chi phí đã duyệt hoặc phân bổ trong kỳ.');
            }
            $value = round((float) $agg->tong + $allocated, 4);
            $base = (float) $agg->so_dong;
            $sourceDate = $agg->ngay;
        } elseif ($formula === 'GIA_TRI_BAN_GIAO') {
            if (in_array($scope, ['NHAN_VIEN', 'NHOM', 'CONG_DOAN'], true)) {
                return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Bàn giao không gắn nhóm/công đoạn/cá nhân.');
            }
            $query = DB::table('ban_giao as b')->join('lenh as l', 'l.id', '=', 'b.lenh_id')
                ->where('b.deleted', 0)->where('l.deleted', 0)->whereBetween('b.ngay_ban_giao', [$start, $end]);
            if ($scope === 'LENH') {
                $query->where('b.lenh_id', $targetId);
            } elseif ($scope === 'DON_HANG') {
                $query->where('l.don_hang_id', $targetId);
            }
            $agg = $query->selectRaw('coalesce(sum(b.so_luong * b.gia_noi_bo), 0) as tong, count(*) as so_dong, max(b.ngay_ban_giao) as ngay')->first();
            if (! $agg || (int) $agg->so_dong === 0) {
                return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Không có bàn giao trong kỳ.');
            }
            $value = round((float) $agg->tong, 4);
            $base = (float) $agg->so_dong;
            $sourceDate = $agg->ngay;
        } elseif ($formula === 'DOANH_THU') {
            if (! in_array($scope, ['XUONG', 'DON_HANG'], true)) {
                return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Doanh thu chỉ tổng hợp theo xưởng hoặc đơn hàng.');
            }
            $query = DB::table('don_hang')->where('deleted', 0)->where('trang_thai', '<>', 'HUY')
                ->whereBetween('ngay_dat', [$start, $end]);
            if ($scope === 'DON_HANG') {
                $query->where('id', $targetId);
            }
            $agg = $query->selectRaw('coalesce(sum(tong_tien), 0) as tong, count(*) as so_dong, max(ngay_dat) as ngay')->first();
            if (! $agg || (int) $agg->so_dong === 0) {
                return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Không có đơn hàng trong kỳ.');
            }
            $value = round((float) $agg->tong, 4);
            $base = (float) $agg->so_dong;
            $sourceDate = $agg->ngay;
        } elseif ($formula === 'TIEN_DO_LENH') {
            if (! in_array($scope, ['XUONG', 'LENH', 'DON_HANG'], true)) {
                return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Tiến độ chỉ tổng hợp theo xưởng, lệnh hoặc đơn hàng.');
            }
            $query = DB::table('lenh_nhu_cau as nc')->join('lenh as l', 'l.id', '=', 'nc.lenh_id')
                ->where('nc.deleted', 0)->where('l.deleted', 0)
                ->whereBetween('l.ngay_bat_dau', [$start, $end]);
            if ($scope === 'LENH') {
                $query->where('nc.lenh_id', $targetId);
            } elseif ($scope === 'DON_HANG') {
                $query->where('l.don_hang_id', $targetId);
            }
            $agg = $query->selectRaw('coalesce(sum(nc.so_luong_phan_bo), 0) as mau_so, coalesce(sum(nc.so_luong_da_nhan), 0) as tu_so, count(*) as so_dong, max(l.ngay_bat_dau) as ngay')->first();
            if (! $agg || (int) $agg->so_dong === 0) {
                return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Không có nhu cầu lệnh trong kỳ.');
            }
            $base = (float) $agg->mau_so;
            $value = $base > 0 ? round((float) $agg->tu_so / $base * 100, 4) : null;
            $sourceDate = $agg->ngay;
            if ($value === null) {
                return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Số lượng phân bổ bằng 0, không chia cho 0.');
            }
        } elseif ($formula === 'CHI_PHI_BAO_HANH') {
            if (in_array($scope, ['NHOM', 'CONG_DOAN'], true)) {
                return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Hồ sơ bảo hành không gắn nhóm/công đoạn.');
            }
            $query = DB::table('ho_so_phat_sinh as h')->leftJoin('lenh as l', 'l.id', '=', 'h.lenh_id')
                ->where('h.deleted', 0)->whereBetween('h.ngay_tiep_nhan', [$start, $end]);
            if ($scope === 'LENH') {
                $query->where('h.lenh_id', $targetId);
            } elseif ($scope === 'DON_HANG') {
                $query->where('l.don_hang_id', $targetId);
            } elseif ($scope === 'NHAN_VIEN') {
                $query->where('h.nguoi_phu_trach_id', $targetId);
            }
            $agg = $query->selectRaw('coalesce(sum(h.chi_phi_thuc_te), 0) as tong, count(*) as so_dong, max(h.ngay_tiep_nhan) as ngay')->first();
            if (! $agg || (int) $agg->so_dong === 0) {
                return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Không có hồ sơ bảo hành trong kỳ.');
            }
            $value = round((float) $agg->tong, 4);
            $base = (float) $agg->so_dong;
            $sourceDate = $agg->ngay;
        } else {
            return $this->missingRow($definition, $ky, $scope, $targetId, $targetTen, 'Công thức chưa được hỗ trợ.');
        }

        return [
            'kpi_definition_id' => $definition->id,
            'ky' => $ky,
            'doi_tuong' => $scope,
            'doi_tuong_id' => $targetId,
            'doi_tuong_ten' => $targetTen,
            'gia_tri' => $value,
            'mau_so' => $base,
            'trang_thai_du_lieu' => $dataState,
            'nguon' => $definition->nguon_du_lieu,
            'ngay_du_lieu' => $sourceDate ?: now()->toDateString(),
            'khoa' => 0,
            'nguoi_tinh_id' => $user->id,
            'ghi_chu' => $note,
        ];
    }

    protected function persistSnapshot(array $row, object $definition, object $user): array
    {
        $existing = DB::table('kpi_snapshot')
            ->where('kpi_definition_id', $definition->id)
            ->where('ky', $row['ky'])
            ->where('doi_tuong', $row['doi_tuong'])
            ->where('doi_tuong_ten', $row['doi_tuong_ten'])
            ->where('deleted', 0)
            ->lockForUpdate()->first();

        if ($existing) {
            if ((int) $existing->khoa === 1) {
                throw ValidationException::withMessages(['ky' => 'Kỳ '.$row['ky'].' của '.$row['doi_tuong_ten'].' đã khóa, không thể tính lại.']);
            }
            $update = $row;
            unset($update['khoa']);
            $update['khoa'] = 0;
            $update['phien_ban'] = (int) $existing->phien_ban + 1;
            $update['updated_date'] = now();
            $update['updated_user'] = $user->id;
            DB::table('kpi_snapshot')->where('id', $existing->id)->update($update);
            $row['id'] = (int) $existing->id;
            $row['phien_ban'] = $update['phien_ban'];
        } else {
            $row['phien_ban'] = 1;
            $row['deleted'] = 0;
            $row['created_date'] = now();
            $row['created_user'] = $user->id;
            $row['updated_date'] = now();
            $row['updated_user'] = $user->id;
            $row['id'] = DB::table('kpi_snapshot')->insertGetId($row);
        }

        $row['danh_gia'] = $this->evaluate($row['gia_tri'], $definition->nguong_canh_bao, $definition->huong);

        return $row;
    }

    protected function missingRow(object $definition, string $ky, string $scope, ?int $targetId, string $targetTen, string $note): array
    {
        return [
            'kpi_definition_id' => $definition->id,
            'ky' => $ky,
            'doi_tuong' => $scope,
            'doi_tuong_id' => $targetId,
            'doi_tuong_ten' => $targetTen,
            'gia_tri' => null,
            'mau_so' => null,
            'trang_thai_du_lieu' => 'THIEU_DU_LIEU',
            'nguon' => $definition->nguon_du_lieu,
            'ngay_du_lieu' => null,
            'khoa' => 0,
            'ghi_chu' => $note,
        ];
    }

    protected function assertIndividualActual(object $definition, string $scope, ?int $targetId, $value, array $data): void
    {
        if ($scope !== 'NHAN_VIEN') {
            return;
        }
        if (! $targetId) {
            throw ValidationException::withMessages(['doi_tuong_id' => 'Chỉ số cá nhân phải chọn đúng nhân viên.']);
        }
        $exists = DB::table('nhan_vien')->where('id', $targetId)->where('deleted', 0)->exists();
        if (! $exists) {
            throw ValidationException::withMessages(['doi_tuong_id' => 'Nhân viên không tồn tại.']);
        }
        if (($data['nguon'] ?? 'RIENG') === 'TONG_HOP') {
            throw ValidationException::withMessages(['nguon' => 'Không được phân bổ dữ liệu nhóm để đánh giá cá nhân.']);
        }
    }

    public function snapshotDetail(int $id, object $user): array
    {
        $snapshot = DB::table('kpi_snapshot as s')
            ->join('kpi_definition as d', 'd.id', '=', 's.kpi_definition_id')
            ->where('s.id', $id)->where('s.deleted', 0)
            ->get(['s.*', 'd.ma as kpi_ma', 'd.ten as kpi_ten', 'd.cong_thuc', 'd.don_vi', 'd.huong', 'd.nguong_canh_bao', 'd.nhay_cam', 'd.nhom_chi_so', 'd.pham_vi as kpi_pham_vi', 'd.bat_buoc'])
            ->first();
        if (! $snapshot) {
            throw ValidationException::withMessages(['id' => 'Kỳ chỉ số không tồn tại.']);
        }
        if ($snapshot->nhay_cam && ! $this->financeViewer($user)) {
            abort(403, 'Bạn không có quyền xem dữ liệu nhạy cảm.');
        }
        if ($snapshot->nhom_chi_so === 'TAI_CHINH' && ! $this->financeViewer($user)) {
            abort(403, 'Bạn không có quyền xem chỉ số tài chính.');
        }

        $row = (array) $snapshot;
        $row['danh_gia'] = $this->evaluate($row['gia_tri'], $row['nguong_canh_bao'], $row['huong']);

        $improvements = DB::table('improvement_action as a')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'a.nguoi_phu_trach_id')
            ->where('a.deleted', 0)->where(function ($q) use ($id, $row) {
                $q->where('a.kpi_snapshot_id', $id)->orWhere('a.kpi_definition_id', $row['kpi_definition_id']);
            })
            ->orderByDesc('a.id')->limit(50)
            ->get(['a.*', 'u.ho_ten as nguoi_phu_trach_ten'])->map(fn ($r) => (array) $r)->all();

        $notes = $this->notes(['kpi_snapshot_id' => $id], $user, 50)['rows'];

        return [
            'snapshot' => $row,
            'definition' => [
                'id' => $row['kpi_definition_id'], 'ma' => $row['kpi_ma'], 'ten' => $row['kpi_ten'],
                'cong_thuc' => $row['cong_thuc'], 'don_vi' => $row['don_vi'], 'huong' => $row['huong'],
                'nguong_canh_bao' => $row['nguong_canh_bao'], 'pham_vi' => $row['kpi_pham_vi'],
                'nhay_cam' => $row['nhay_cam'], 'nhom_chi_so' => $row['nhom_chi_so'], 'bat_buoc' => $row['bat_buoc'],
            ],
            'source_rows' => $this->sourceRows($row),
            'improvements' => $improvements,
            'notes' => $notes,
            'can_manage' => $this->isManager($user),
            'can_unlock' => $user->isAdmin(),
        ];
    }

    protected function sourceRows(array $snapshot): array
    {
        $definition = DB::table('kpi_definition')->where('id', $snapshot['kpi_definition_id'])->first();
        if (! $definition) {
            return ['columns' => [], 'rows' => []];
        }
        $start = Carbon::createFromFormat('Y-m', $snapshot['ky'])->startOfMonth()->toDateString();
        $end = Carbon::createFromFormat('Y-m', $snapshot['ky'])->endOfMonth()->toDateString();

        if (in_array($definition->cong_thuc, ['NANG_SUAT_GIO', 'GIO_DINH_MUC', 'GIO_THUC_TE'], true)) {
            $query = DB::table('nhat_ky_cong as n')->join('lenh as l', 'l.id', '=', 'n.lenh_id')
                ->where('n.deleted', 0)->whereBetween('n.ngay', [$start, $end]);
            if ($snapshot['doi_tuong'] === 'LENH') {
                $query->where('n.lenh_id', $snapshot['doi_tuong_id']);
            } elseif ($snapshot['doi_tuong'] === 'NHAN_VIEN') {
                $query->where('n.nhan_vien_id', $snapshot['doi_tuong_id']);
            } elseif ($snapshot['doi_tuong'] === 'NHOM') {
                $query->where('n.nhom_tho', $snapshot['doi_tuong_ten']);
            } elseif ($snapshot['doi_tuong'] === 'CONG_DOAN') {
                $query->where('n.cong_doan', $snapshot['doi_tuong_ten']);
            } elseif ($snapshot['doi_tuong'] === 'DON_HANG') {
                $query->where('l.don_hang_id', $snapshot['doi_tuong_id']);
            }
            $rows = $query->orderByDesc('n.ngay')->limit(60)->get(['n.id', 'n.ngay', 'n.nhom_tho', 'n.cong_doan', 'n.gio', 'n.loai_cong', 'l.ma as lenh_ma'])->map(fn ($r) => (array) $r)->all();

            return ['columns' => ['Ngày', 'Nhóm', 'Công đoạn', 'Giờ', 'Loại công', 'Lệnh'], 'rows' => $rows];
        }

        if (in_array($definition->cong_thuc, ['TY_LE_DAT', 'TY_LE_LOI'], true)) {
            $query = DB::table('kiem_tra as kt')->join('lenh as l', 'l.id', '=', 'kt.lenh_id')
                ->where('kt.deleted', 0)->whereBetween('kt.ngay_kiem', [$start, $end]);
            if ($snapshot['doi_tuong'] === 'LENH') {
                $query->where('kt.lenh_id', $snapshot['doi_tuong_id']);
            } elseif ($snapshot['doi_tuong'] === 'NHAN_VIEN') {
                $query->where('kt.nguoi_kiem_id', $snapshot['doi_tuong_id']);
            } elseif ($snapshot['doi_tuong'] === 'DON_HANG') {
                $query->where('l.don_hang_id', $snapshot['doi_tuong_id']);
            }
            $rows = $query->orderByDesc('kt.ngay_kiem')->limit(60)->get(['kt.id', 'kt.ma', 'kt.ngay_kiem', 'kt.so_luong_kiem', 'kt.so_luong_dat', 'kt.so_luong_loi', 'kt.ket_qua', 'l.ma as lenh_ma'])->map(fn ($r) => (array) $r)->all();

            return ['columns' => ['Mã', 'Ngày kiểm', 'SL kiểm', 'SL đạt', 'SL lỗi', 'Kết quả', 'Lệnh'], 'rows' => $rows];
        }

        if ($definition->cong_thuc === 'CHI_PHI') {
            $query = DB::table('chi_phi as c')->where('c.deleted', 0)->where('c.trang_thai', 'DA_DUYET')
                ->where(function ($w) use ($start, $end, $snapshot) {
                    $w->where('c.ky', $snapshot['ky'])->orWhereBetween('c.ngay_ghi_nhan', [$start, $end]);
                });
            if ($snapshot['doi_tuong'] === 'LENH') {
                $query->where('c.doi_tuong', 'LENH')->where('c.doi_tuong_id', $snapshot['doi_tuong_id']);
            } elseif ($snapshot['doi_tuong'] === 'DON_HANG') {
                $query->where('c.doi_tuong', 'DON_HANG')->where('c.doi_tuong_id', $snapshot['doi_tuong_id']);
            }
            $rows = $query->orderByDesc('c.id')->limit(60)->get(['c.id', 'c.ma', 'c.loai_chi_phi', 'c.doi_tuong', 'c.so_tien', 'c.ky', 'c.trang_thai'])->map(fn ($r) => (array) $r)->all();

            return ['columns' => ['Mã', 'Loại chi phí', 'Đối tượng', 'Số tiền', 'Kỳ', 'Trạng thái'], 'rows' => $rows];
        }

        if ($definition->cong_thuc === 'GIA_TRI_BAN_GIAO') {
            $query = DB::table('ban_giao as b')->join('lenh as l', 'l.id', '=', 'b.lenh_id')
                ->where('b.deleted', 0)->whereBetween('b.ngay_ban_giao', [$start, $end]);
            if ($snapshot['doi_tuong'] === 'LENH') {
                $query->where('b.lenh_id', $snapshot['doi_tuong_id']);
            } elseif ($snapshot['doi_tuong'] === 'DON_HANG') {
                $query->where('l.don_hang_id', $snapshot['doi_tuong_id']);
            }
            $rows = $query->orderByDesc('b.ngay_ban_giao')->limit(60)->get(['b.id', 'b.ma', 'b.ngay_ban_giao', 'b.so_luong', 'b.gia_noi_bo', 'b.trang_thai'])->map(fn ($r) => (array) $r)->all();

            return ['columns' => ['Mã', 'Ngày bàn giao', 'Số lượng', 'Giá nội bộ', 'Trạng thái'], 'rows' => $rows];
        }

        if ($definition->cong_thuc === 'DOANH_THU') {
            $query = DB::table('don_hang')->where('deleted', 0)->whereBetween('ngay_dat', [$start, $end]);
            if ($snapshot['doi_tuong'] === 'DON_HANG') {
                $query->where('id', $snapshot['doi_tuong_id']);
            }
            $rows = $query->orderByDesc('ngay_dat')->limit(60)->get(['id', 'ma', 'ngay_dat', 'ngay_hen_giao', 'tong_tien', 'trang_thai'])->map(fn ($r) => (array) $r)->all();

            return ['columns' => ['Mã', 'Ngày đặt', 'Hẹn giao', 'Tổng tiền', 'Trạng thái'], 'rows' => $rows];
        }

        return ['columns' => [], 'rows' => []];
    }

    public function improvements(array $filters, object $user): array
    {
        $query = DB::table('improvement_action as a')
            ->leftJoin('kpi_definition as d', 'd.id', '=', 'a.kpi_definition_id')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'a.nguoi_phu_trach_id')
            ->where('a.deleted', 0)
            ->when($filters['q'] ?? null, function ($q, $value) {
                $value = trim((string) $value);
                $q->where(function ($w) use ($value) {
                    $w->where('a.ma', 'like', "%{$value}%")->orWhere('a.van_de', 'like', "%{$value}%")
                        ->orWhere('a.nguyen_nhan', 'like', "%{$value}%")->orWhere('a.phuong_an', 'like', "%{$value}%");
                });
            })
            ->when($filters['trang_thai'] ?? null, fn ($q, $v) => $q->where('a.trang_thai', $v))
            ->when($filters['kpi_definition_id'] ?? null, fn ($q, $v) => $q->where('a.kpi_definition_id', (int) $v));

        if (! $this->financeViewer($user)) {
            $query->where(function ($w) {
                $w->whereNull('d.nhay_cam')->orWhere('d.nhay_cam', 0);
            })->where(function ($w) {
                $w->whereNull('d.nhom_chi_so')->orWhere('d.nhom_chi_so', '<>', 'TAI_CHINH');
            });
        }

        $rows = $query->orderByDesc('a.id')->limit(400)
            ->get(['a.*', 'd.ma as kpi_ma', 'd.ten as kpi_ten', 'u.ho_ten as nguoi_phu_trach_ten'])
            ->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows, 'total' => count($rows), 'can_manage' => $this->isManager($user)];
    }

    public function addImprovement(array $data, object $user): array
    {
        $this->assertManager($user);

        return DB::transaction(function () use ($data, $user) {
            $vanDe = trim((string) ($data['van_de'] ?? ''));
            $phuongAn = trim((string) ($data['phuong_an'] ?? ''));
            if ($vanDe === '' || $phuongAn === '') {
                throw ValidationException::withMessages(['van_de' => 'Cần nêu vấn đề và phương án cải tiến.']);
            }

            $snapshot = null;
            if (! empty($data['kpi_snapshot_id'])) {
                $snapshot = DB::table('kpi_snapshot')->where('id', (int) $data['kpi_snapshot_id'])->where('deleted', 0)->first();
                if (! $snapshot) {
                    throw ValidationException::withMessages(['kpi_snapshot_id' => 'Kỳ chỉ số không tồn tại.']);
                }
            }
            $definitionId = $snapshot->kpi_definition_id ?? ($data['kpi_definition_id'] ?? null);
            if (! $definitionId) {
                throw ValidationException::withMessages(['kpi_definition_id' => 'Cần gắn hành động với chỉ số.']);
            }
            $definition = $this->definitionOrFail((int) $definitionId);
            $this->assertCanSeeDefinition($definition, $user);

            $ma = 'CT-'.now()->format('Ym').'-'.str_pad((string) (DB::table('improvement_action')->max('id') + 1), 4, '0', STR_PAD_LEFT);
            $id = DB::table('improvement_action')->insertGetId([
                'ma' => $ma,
                'kpi_snapshot_id' => $snapshot->id ?? null,
                'kpi_definition_id' => $definition->id,
                'van_de' => $vanDe,
                'nguyen_nhan' => $data['nguyen_nhan'] ?? null,
                'phuong_an' => $phuongAn,
                'nguoi_phu_trach_id' => $data['nguoi_phu_trach_id'] ?? $user->id,
                'han_xu_ly' => $data['han_xu_ly'] ?? null,
                'trang_thai' => 'DE_XUAT',
                'ket_qua_truoc' => $snapshot ? $this->valueText($snapshot->gia_tri, $definition->don_vi) : ($data['ket_qua_truoc'] ?? null),
                'ket_qua_sau' => null,
                'ngay_hoan_thanh' => null,
                'ghi_chu' => $data['ghi_chu'] ?? null,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'TAO_HANH_DONG_CAI_TIEN', 'improvement_action', $id, ['ma' => $ma, 'kpi_definition_id' => $definition->id]);

            return ['message' => 'Đã tạo hành động cải tiến '.$ma.'.', 'data' => ['id' => $id, 'ma' => $ma]];
        });
    }

    public function updateImprovement(int $id, array $data, object $user): array
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $action = DB::table('improvement_action')->where('id', $id)->where('deleted', 0)->lockForUpdate()->first();
            if (! $action) {
                throw ValidationException::withMessages(['id' => 'Hành động cải tiến không tồn tại.']);
            }
            $isOwner = (int) $action->nguoi_phu_trach_id === (int) $user->id;
            if (! $this->isManager($user) && ! $isOwner) {
                abort(403, 'Chỉ người phụ trách hoặc quản lý được cập nhật hành động.');
            }

            $next = (string) ($data['trang_thai'] ?? $action->trang_thai);
            $allowed = [
                'DE_XUAT' => ['DANG_LAM', 'HUY'],
                'DANG_LAM' => ['CHO_KET_QUA', 'HUY'],
                'CHO_KET_QUA' => ['HOAN_THANH', 'DANG_LAM'],
                'HOAN_THANH' => [],
                'HUY' => [],
            ];
            if ($next !== $action->trang_thai && ! in_array($next, $allowed[$action->trang_thai] ?? [], true)) {
                throw ValidationException::withMessages(['trang_thai' => 'Chuyển trạng thái hành động không hợp lệ.']);
            }

            $after = $data['ket_qua_sau'] ?? $action->ket_qua_sau;
            if ($next === 'HOAN_THANH' && trim((string) $after) === '') {
                throw ValidationException::withMessages(['ket_qua_sau' => 'Hoàn thành phải ghi kết quả sau cải tiến.']);
            }

            $update = [
                'van_de' => $data['van_de'] ?? $action->van_de,
                'nguyen_nhan' => $data['nguyen_nhan'] ?? $action->nguyen_nhan,
                'phuong_an' => $data['phuong_an'] ?? $action->phuong_an,
                'nguoi_phu_trach_id' => $data['nguoi_phu_trach_id'] ?? $action->nguoi_phu_trach_id,
                'han_xu_ly' => $data['han_xu_ly'] ?? $action->han_xu_ly,
                'trang_thai' => $next,
                'ket_qua_sau' => $after,
                'ngay_hoan_thanh' => $next === 'HOAN_THANH' ? ($data['ngay_hoan_thanh'] ?? now()->toDateString()) : $action->ngay_hoan_thanh,
                'ghi_chu' => $data['ghi_chu'] ?? $action->ghi_chu,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ];
            DB::table('improvement_action')->where('id', $id)->update($update);
            Lamoc::log($user, 'CAP_NHAT_HANH_DONG_CAI_TIEN', 'improvement_action', $id, $update);

            return ['message' => 'Đã cập nhật hành động cải tiến.', 'data' => ['id' => $id, 'trang_thai' => $next]];
        });
    }

    public function deleteImprovement(int $id, object $user): array
    {
        $action = DB::table('improvement_action')->where('id', $id)->where('deleted', 0)->first();
        if (! $action) {
            throw ValidationException::withMessages(['id' => 'Hành động cải tiến không tồn tại.']);
        }
        if (! $this->isManager($user) && (int) $action->created_user !== (int) $user->id) {
            abort(403, 'Chỉ người tạo hoặc quản lý được xóa hành động.');
        }
        if ($action->trang_thai !== 'DE_XUAT') {
            throw ValidationException::withMessages(['trang_thai' => 'Chỉ xóa hành động còn ở trạng thái đề xuất.']);
        }
        DB::table('improvement_action')->where('id', $id)->update([
            'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XOA_HANH_DONG_CAI_TIEN', 'improvement_action', $id, ['ma' => $action->ma]);

        return ['message' => 'Đã xóa hành động cải tiến.', 'data' => ['id' => $id]];
    }

    public function notes(array $filters, object $user, int $limit = 200): array
    {
        $this->assertNoIncentiveFields($filters);

        $query = DB::table('evaluation_note as n')
            ->leftJoin('kpi_definition as d', 'd.id', '=', 'n.kpi_definition_id')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'n.nguoi_danh_gia_id')
            ->where('n.deleted', 0)
            ->when($filters['q'] ?? null, function ($q, $value) {
                $value = trim((string) $value);
                $q->where(function ($w) use ($value) {
                    $w->where('n.nhan_xet', 'like', "%{$value}%")->orWhere('n.can_cu', 'like', "%{$value}%");
                });
            })
            ->when($filters['kpi_definition_id'] ?? null, fn ($q, $v) => $q->where('n.kpi_definition_id', (int) $v))
            ->when($filters['kpi_snapshot_id'] ?? null, fn ($q, $v) => $q->where('n.kpi_snapshot_id', (int) $v))
            ->when($filters['quyen_xem'] ?? null, fn ($q, $v) => $q->where('n.quyen_xem', $v));

        if (! $user->isAdmin()) {
            $query->where(function ($w) use ($user) {
                $w->where('n.quyen_xem', 'NOI_BO')
                    ->orWhere(function ($q) use ($user) {
                        $q->where('n.quyen_xem', 'QUAN_LY')->whereIn('n.nguoi_danh_gia_id', [$user->id]);
                    });
                if (in_array($user->vai_tro_chinh, ['QUAN_LY', 'KE_TOAN'], true)) {
                    $w->orWhere('n.quyen_xem', 'QUAN_LY');
                }
            });
        }

        $rows = $query->orderByDesc('n.id')->limit($limit)
            ->get(['n.*', 'd.ma as kpi_ma', 'd.ten as kpi_ten', 'u.ho_ten as nguoi_danh_gia_ten'])
            ->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows, 'total' => count($rows)];
    }

    public function addNote(array $data, object $user): array
    {
        $this->assertNoIncentiveFields($data);

        return DB::transaction(function () use ($data, $user) {
            $nhanXet = trim((string) ($data['nhan_xet'] ?? ''));
            $canCu = trim((string) ($data['can_cu'] ?? ''));
            if ($nhanXet === '' || $canCu === '') {
                throw ValidationException::withMessages(['nhan_xet' => 'Nhận xét phải có căn cứ, không kết luận suông.']);
            }
            $snapshot = null;
            if (! empty($data['kpi_snapshot_id'])) {
                $snapshot = DB::table('kpi_snapshot')->where('id', (int) $data['kpi_snapshot_id'])->where('deleted', 0)->first();
                if (! $snapshot) {
                    throw ValidationException::withMessages(['kpi_snapshot_id' => 'Kỳ chỉ số không tồn tại.']);
                }
            }
            $definitionId = $snapshot->kpi_definition_id ?? ($data['kpi_definition_id'] ?? null);
            if (! $definitionId) {
                throw ValidationException::withMessages(['kpi_definition_id' => 'Cần gắn nhận xét với chỉ số.']);
            }
            $definition = $this->definitionOrFail((int) $definitionId);
            $this->assertCanSeeDefinition($definition, $user);

            $visibility = (string) ($data['quyen_xem'] ?? 'NOI_BO');
            if (! array_key_exists($visibility, Lamoc::config('option_sets.note_visibility', []))) {
                throw ValidationException::withMessages(['quyen_xem' => 'Phạm vi xem không hợp lệ.']);
            }
            if ($visibility === 'ADMIN' && ! $user->isAdmin()) {
                throw ValidationException::withMessages(['quyen_xem' => 'Chỉ quản trị viên được đặt phạm vi Quản trị.']);
            }

            $id = DB::table('evaluation_note')->insertGetId([
                'kpi_snapshot_id' => $snapshot->id ?? null,
                'kpi_definition_id' => $definition->id,
                'doi_tuong' => $snapshot->doi_tuong ?? ($data['doi_tuong'] ?? null),
                'doi_tuong_id' => $snapshot->doi_tuong_id ?? ($data['doi_tuong_id'] ?? null),
                'nhan_xet' => $nhanXet,
                'can_cu' => $canCu,
                'thoi_diem' => now(),
                'nguoi_danh_gia_id' => $user->id,
                'quyen_xem' => $visibility,
                'ghi_chu' => $data['ghi_chu'] ?? null,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
            Lamoc::log($user, 'TAO_NHAN_XET_DANH_GIA', 'evaluation_note', $id, ['kpi_definition_id' => $definition->id, 'quyen_xem' => $visibility]);

            return ['message' => 'Đã ghi nhận xét có căn cứ.', 'data' => ['id' => $id]];
        });
    }

    public function deleteNote(int $id, object $user): array
    {
        $note = DB::table('evaluation_note')->where('id', $id)->where('deleted', 0)->first();
        if (! $note) {
            throw ValidationException::withMessages(['id' => 'Nhận xét không tồn tại.']);
        }
        if (! $user->isAdmin() && (int) $note->nguoi_danh_gia_id !== (int) $user->id) {
            abort(403, 'Chỉ người ghi nhận xét hoặc quản trị viên được xóa.');
        }
        DB::table('evaluation_note')->where('id', $id)->update([
            'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XOA_NHAN_XET_DANH_GIA', 'evaluation_note', $id, null);

        return ['message' => 'Đã xóa nhận xét.', 'data' => ['id' => $id]];
    }

    public function lockSnapshot(int $id, object $user): array
    {
        $this->assertManager($user);
        $snapshot = DB::table('kpi_snapshot')->where('id', $id)->where('deleted', 0)->first();
        if (! $snapshot) {
            throw ValidationException::withMessages(['id' => 'Kỳ chỉ số không tồn tại.']);
        }
        if ($snapshot->trang_thai_du_lieu === 'THIEU_DU_LIEU') {
            throw ValidationException::withMessages(['trang_thai_du_lieu' => 'Không khóa kỳ chỉ số thiếu dữ liệu.']);
        }
        if ((int) $snapshot->khoa === 1) {
            throw ValidationException::withMessages(['khoa' => 'Kỳ chỉ số đã khóa.']);
        }
        DB::table('kpi_snapshot')->where('id', $id)->update([
            'khoa' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'KHOA_KPI_KY', 'kpi_snapshot', $id, ['ky' => $snapshot->ky]);

        return ['message' => 'Đã khóa kỳ chỉ số.', 'data' => ['id' => $id, 'khoa' => 1]];
    }

    public function unlockSnapshot(int $id, object $user): array
    {
        if (! $user->isAdmin()) {
            abort(403, 'Chỉ quản trị viên được mở khóa kỳ chỉ số.');
        }
        DB::table('kpi_snapshot')->where('id', $id)->update([
            'khoa' => 0, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'MO_KHOA_KPI_KY', 'kpi_snapshot', $id, null);

        return ['message' => 'Đã mở khóa kỳ chỉ số.', 'data' => ['id' => $id, 'khoa' => 0]];
    }

    public function analysis(array $filters, object $user): array
    {
        $ky = $filters['ky'] ?? now()->format('Y-m');
        $query = DB::table('kpi_snapshot as s')
            ->join('kpi_definition as d', 'd.id', '=', 's.kpi_definition_id')
            ->where('s.deleted', 0)->where('d.deleted', 0)->where('s.ky', $ky);

        if (! $this->financeViewer($user)) {
            $query->where('d.nhay_cam', 0)->where(function ($w) {
                $w->whereNull('d.nhom_chi_so')->orWhere('d.nhom_chi_so', '<>', 'TAI_CHINH');
            });
        }

        $rows = $query->orderBy('d.ma')->orderBy('s.doi_tuong')
            ->get(['s.*', 'd.ma as kpi_ma', 'd.ten as kpi_ten', 'd.don_vi', 'd.huong', 'd.nguong_canh_bao', 'd.nhom_chi_so'])
            ->map(function ($row) {
                $row = (array) $row;
                $row['danh_gia'] = $this->evaluate($row['gia_tri'], $row['nguong_canh_bao'], $row['huong']);
                $row['chenh_lech'] = $row['gia_tri'] !== null && $row['nguong_canh_bao'] !== null
                    ? round((float) $row['gia_tri'] - (float) $row['nguong_canh_bao'], 4) : null;
                $row['so_hanh_dong'] = DB::table('improvement_action')->where('kpi_definition_id', $row['kpi_definition_id'])->where('deleted', 0)->count();
                $row['so_nhan_xet'] = DB::table('evaluation_note')->where('kpi_definition_id', $row['kpi_definition_id'])->where('deleted', 0)->count();

                return $row;
            })->all();

        $summary = [];
        foreach ($rows as $row) {
            $id = $row['kpi_definition_id'];
            $summary[$id] ??= [
                'kpi_ma' => $row['kpi_ma'], 'kpi_ten' => $row['kpi_ten'], 'don_vi' => $row['don_vi'],
                'so_ky' => 0, 'tot' => 0, 'trong_nguong' => 0, 'can_cai_thien' => 0,
                'chua_du_du_lieu' => 0, 'so_hanh_dong' => $row['so_hanh_dong'], 'so_nhan_xet' => $row['so_nhan_xet'],
            ];
            $summary[$id]['so_ky']++;
            $map = ['TOT' => 'tot', 'TRONG_NGUONG' => 'trong_nguong', 'CAN_CAI_THIEN' => 'can_cai_thien', 'CHUA_DU_DU_LIEU' => 'chua_du_du_lieu'];
            $summary[$id][$map[$row['danh_gia']] ?? 'chua_du_du_lieu']++;
        }

        return [
            'ky' => $ky,
            'rows' => $rows,
            'summary' => array_values($summary),
            'khong_xep_hang' => true,
            'ghi_chu' => 'Kết quả dùng để phân tích nguyên nhân và cải tiến; hệ thống không tự xếp hạng, không kết luận sai phạm và không tính thưởng/phạt.',
        ];
    }

    protected function lenhCongQuery(string $scope, ?int $targetId, string $targetTen, string $start, string $end)
    {
        $query = DB::table('lenh_cong as lc')->join('lenh as l', 'l.id', '=', 'lc.lenh_id')
            ->where('lc.deleted', 0)->where('l.deleted', 0)
            ->whereBetween('l.ngay_bat_dau', [$start, $end]);

        $this->applyScopeFilter($query, $scope, $targetId, $targetTen, [
            'lenh' => 'lc.lenh_id', 'don_hang' => 'l.don_hang_id', 'nhom' => 'lc.nhom_tho', 'cong_doan' => 'lc.cong_doan',
        ]);

        return $query;
    }

    protected function applyScopeFilter($query, string $scope, ?int $targetId, string $targetTen, array $columns): void
    {
        if ($scope === 'LENH' && isset($columns['lenh'])) {
            $query->where($columns['lenh'], $targetId);
        } elseif ($scope === 'DON_HANG' && isset($columns['don_hang'])) {
            $query->where($columns['don_hang'], $targetId);
        } elseif ($scope === 'NHOM' && isset($columns['nhom'])) {
            $query->where($columns['nhom'], $targetTen);
        } elseif ($scope === 'CONG_DOAN' && isset($columns['cong_doan'])) {
            $query->where($columns['cong_doan'], $targetTen);
        } elseif ($scope === 'NHAN_VIEN' && isset($columns['nhan_vien'])) {
            $query->where($columns['nhan_vien'], $targetId);
        }
    }

    protected function targetsFor(string $scope, string $ky): array
    {
        $start = Carbon::createFromFormat('Y-m', $ky)->startOfMonth()->toDateString();
        $end = Carbon::createFromFormat('Y-m', $ky)->endOfMonth()->toDateString();

        if ($scope === 'NHOM') {
            $groups = Lamoc::config('option_sets.work_group', []);

            return array_map(fn ($code) => ['id' => null, 'ten' => $groups[$code] ?? $code], array_keys($groups));
        }

        if ($scope === 'CONG_DOAN') {
            $rows = DB::table('lenh_cong')->where('deleted', 0)->whereNotNull('cong_doan')
                ->whereExists(function ($q) use ($start, $end) {
                    $q->select(DB::raw(1))->from('lenh')->whereColumn('lenh.id', 'lenh_cong.lenh_id')
                        ->where('lenh.deleted', 0)->whereBetween('lenh.ngay_bat_dau', [$start, $end]);
                })
                ->distinct()->orderBy('cong_doan')->pluck('cong_doan')->all();

            return array_map(fn ($name) => ['id' => null, 'ten' => $name], $rows);
        }

        if ($scope === 'LENH') {
            return DB::table('lenh')->where('deleted', 0)
                ->whereBetween('ngay_bat_dau', [$start, $end])
                ->orderByDesc('id')->limit(200)
                ->get(['id', 'ma', 'muc_dich'])->map(fn ($r) => ['id' => (int) $r->id, 'ten' => $this->joinCode($r->ma, $r->muc_dich)])->all();
        }

        if ($scope === 'NHAN_VIEN') {
            return DB::table('nhan_vien as n')->where('n.deleted', 0)
                ->whereExists(function ($q) use ($start, $end) {
                    $q->select(DB::raw(1))->from('nhat_ky_cong')->whereColumn('nhat_ky_cong.nhan_vien_id', 'n.id')
                        ->where('nhat_ky_cong.deleted', 0)->whereBetween('nhat_ky_cong.ngay', [$start, $end]);
                })
                ->orderBy('n.ten')->get(['n.id', 'n.ma', 'n.ten'])
                ->map(fn ($r) => ['id' => (int) $r->id, 'ten' => $this->joinCode($r->ma, $r->ten)])->all();
        }

        if ($scope === 'DON_HANG') {
            return DB::table('don_hang')->where('deleted', 0)
                ->where(function ($q) use ($start, $end) {
                    $q->whereBetween('ngay_dat', [$start, $end])->orWhereBetween('ngay_hen_giao', [$start, $end]);
                })
                ->orderByDesc('id')->limit(200)
                ->get(['id', 'ma'])->map(fn ($r) => ['id' => (int) $r->id, 'ten' => $r->ma])->all();
        }

        return [];
    }

    protected function targetName(string $scope, ?int $id): string
    {
        if (! $id) {
            return match ($scope) {
                'XUONG' => 'Toàn xưởng', default => 'Không xác định',
            };
        }

        return match ($scope) {
            'LENH' => (function () use ($id) {
                $row = DB::table('lenh')->where('id', $id)->first();

                return $row ? $this->joinCode($row->ma, $row->muc_dich) : ('Lệnh #'.$id);
            })(),
            'NHAN_VIEN' => (function () use ($id) {
                $row = DB::table('nhan_vien')->where('id', $id)->first();

                return $row ? $this->joinCode($row->ma, $row->ten) : ('Nhân viên #'.$id);
            })(),
            'DON_HANG' => (string) (DB::table('don_hang')->where('id', $id)->value('ma') ?: ('Đơn hàng #'.$id)),
            default => (string) $id,
        };
    }

    protected function joinCode(?string $code, ?string $name): string
    {
        return trim(($code ? $code.' · ' : '').($name ?: '')) ?: '—';
    }

    protected function valueText($value, ?string $unit): string
    {
        if ($value === null) {
            return 'Thiếu dữ liệu';
        }

        return rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',')
            .($unit ? ' '.$unit : '');
    }

    protected function evaluate($value, $threshold, ?string $direction): string
    {
        if ($value === null || $value === '') {
            return 'CHUA_DU_DU_LIEU';
        }
        if ($threshold === null || $threshold === '') {
            return 'TRONG_NGUONG';
        }
        $value = (float) $value;
        $threshold = (float) $threshold;
        if ($direction === 'CAO_XAU') {
            if ($value <= $threshold) {
                return 'TOT';
            }

            return $value <= $threshold * 1.1 ? 'TRONG_NGUONG' : 'CAN_CAI_THIEN';
        }

        if ($value >= $threshold) {
            return 'TOT';
        }

        return $value >= $threshold * 0.9 ? 'TRONG_NGUONG' : 'CAN_CAI_THIEN';
    }

    protected function assertNoIncentiveFields(array $data): void
    {
        foreach (['tien_thuong', 'thuong', 'phat', 'xep_hang', 'quy_thuong', 'bonus', 'penalty', 'rank'] as $key) {
            if (array_key_exists($key, $data)) {
                throw ValidationException::withMessages([$key => 'Phạm vi hiện tại không xét thưởng/phạt, xếp hạng hoặc quỹ thưởng.']);
            }
        }
    }

    protected function definitionOrFail(int $id): object
    {
        $definition = DB::table('kpi_definition')->where('id', $id)->where('deleted', 0)->first();
        if (! $definition) {
            throw ValidationException::withMessages(['kpi_definition_id' => 'Định nghĩa KPI không tồn tại.']);
        }

        return $definition;
    }

    protected function assertCanSeeDefinition(object $definition, object $user): void
    {
        if (($definition->nhay_cam || $definition->nhom_chi_so === 'TAI_CHINH') && ! $this->financeViewer($user)) {
            abort(403, 'Bạn không có quyền xem chỉ số nhạy cảm này.');
        }
    }

    protected function managerCanSeeDefinition(object $definition, object $user): bool
    {
        return $this->financeViewer($user) || (! $definition->nhay_cam && $definition->nhom_chi_so !== 'TAI_CHINH');
    }

    protected function isManager(object $user): bool
    {
        return $user->isAdmin() || in_array($user->vai_tro_chinh, ['QUAN_LY'], true);
    }

    protected function assertManager(object $user): void
    {
        if (! $this->isManager($user)) {
            abort(403, 'Chỉ quản lý xưởng hoặc quản trị viên được thực hiện thao tác này.');
        }
    }

    protected function financeViewer(object $user): bool
    {
        return $user->isAdmin() || in_array($user->vai_tro_chinh, ['QUAN_LY', 'KE_TOAN'], true);
    }

    protected function nullableNumber($value): ?float
    {
        return $value === null || $value === '' ? null : (float) $value;
    }
}
