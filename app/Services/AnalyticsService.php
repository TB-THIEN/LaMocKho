<?php

namespace App\Services;

use App\Support\Lamoc;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Nghiệp vụ báo cáo & hỗ trợ quyết định (Module 13 · Nhóm 19).
 *
 * Nguyên tắc:
 * - KPI bắt buộc không thể bị ẩn bởi cấu hình cá nhân.
 * - Drill-down và xuất dữ liệu kiểm quyền ở backend, áp phạm vi được cấp.
 * - Phân biệt THUC_TE / DU_BAO / TAM_TINH / THIEU_DU_LIEU và ngày làm mới dữ liệu.
 */
class AnalyticsService
{
    public const SCOPES = ['XUONG', 'NHOM', 'CONG_DOAN', 'LENH', 'NHAN_VIEN', 'DON_HANG'];

    public function stats(object $user): array
    {
        $month = now()->format('Y-m');
        $templates = DB::table('dashboard_template')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG');
        if (! $this->isManager($user)) {
            $templates->where(function ($q) use ($user) {
                $q->where('vai_tro', $user->vai_tro_chinh)->orWhere('vai_tro', 'ALL');
            });
        }

        $snapshots = DB::table('kpi_snapshot as s')
            ->join('kpi_definition as d', 'd.id', '=', 's.kpi_definition_id')
            ->where('s.deleted', 0)->where('s.ky', $month);
        if (! $this->financeViewer($user)) {
            $snapshots->where('d.nhay_cam', 0)->where(function ($w) {
                $w->whereNull('d.nhom_chi_so')->orWhere('d.nhom_chi_so', '<>', 'TAI_CHINH');
            });
        }
        $states = (clone $snapshots)->selectRaw('s.trang_thai_du_lieu, count(*) as so_luong')
            ->groupBy('s.trang_thai_du_lieu')->pluck('so_luong', 'trang_thai_du_lieu')->all();

        $alerts = $this->alerts(['trang_thai' => 'MO'], $user);

        return [
            'ky' => $month,
            'mau_dashboard' => (clone $templates)->count(),
            'widget' => DB::table('widget_definition')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')->count(),
            'cau_hinh' => DB::table('user_dashboard_config')->where('deleted', 0)->count(),
            'canh_bao_mo' => $alerts['total'],
            'canh_bao_nghiem_trong' => DB::table('alert')->where('deleted', 0)->where('trang_thai', 'MO')->where('muc_do', 'NGHIEM_TRONG')->count(),
            'thuc_te' => (int) ($states['THUC_TE'] ?? 0),
            'du_bao' => (int) ($states['DU_BAO'] ?? 0),
            'tam_tinh' => (int) ($states['TAM_TINH'] ?? 0),
            'thieu_du_lieu' => (int) ($states['THIEU_DU_LIEU'] ?? 0),
            'ngay_lam_moi' => DB::table('kpi_snapshot')->where('deleted', 0)->max('ngay_du_lieu'),
        ];
    }

    public function lookups(object $user): array
    {
        $templates = DB::table('dashboard_template')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
            ->when(! $this->isManager($user), function ($q) use ($user) {
                $q->where(function ($w) use ($user) {
                    $w->where('vai_tro', $user->vai_tro_chinh)->orWhere('vai_tro', 'ALL');
                });
            })
            ->orderByDesc('la_mac_dinh')->orderBy('ten')
            ->get(['id', 'ma', 'ten', 'vai_tro', 'la_mac_dinh'])->map(fn ($r) => (array) $r)->all();

        $definitions = DB::table('kpi_definition')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
            ->when(! $this->financeViewer($user), function ($q) {
                $q->where('nhay_cam', 0)->where(function ($w) {
                    $w->whereNull('nhom_chi_so')->orWhere('nhom_chi_so', '<>', 'TAI_CHINH');
                });
            })
            ->orderBy('ma')->get(['id', 'ma', 'ten', 'pham_vi', 'don_vi', 'huong', 'nguong_canh_bao', 'nhay_cam', 'bat_buoc'])
            ->map(fn ($r) => (array) $r)->all();

        $modules = [];
        foreach (Lamoc::config('modules', []) as $key => $module) {
            $modules[] = ['key' => $key, 'title' => $module['title'] ?? $key];
        }

        return [
            'templates' => $templates,
            'definitions' => $definitions,
            'roles' => Lamoc::config('option_sets.role_assign', []),
            'modules' => $modules,
            'widget_types' => Lamoc::config('option_sets.widget_type', []),
            'widget_sizes' => Lamoc::config('option_sets.widget_size', []),
            'kpi_scopes' => Lamoc::config('option_sets.kpi_scope', []),
            'data_states' => Lamoc::config('option_sets.kpi_data_state', []),
            'alert_states' => Lamoc::config('option_sets.alert_state', []),
            'alert_levels' => Lamoc::config('option_sets.alert_level', []),
            'periods' => collect(range(0, 11))->map(fn ($i) => now()->subMonths($i)->format('Y-m'))->all(),
            'users' => $this->isManager($user)
                ? DB::table('tai_khoan')->where('deleted', 0)->orderBy('ho_ten')->get(['id', 'ho_ten', 'ten_dang_nhap', 'vai_tro_chinh'])->map(fn ($r) => (array) $r)->all()
                : [],
        ];
    }

    public function templates(object $user): array
    {
        $query = DB::table('dashboard_template as t')->where('t.deleted', 0)
            ->when(! $this->isManager($user), function ($q) use ($user) {
                $q->where(function ($w) use ($user) {
                    $w->where('t.vai_tro', $user->vai_tro_chinh)->orWhere('t.vai_tro', 'ALL');
                });
            });

        $rows = $query->orderByDesc('t.la_mac_dinh')->orderBy('t.ten')->get()->map(function ($row) {
            $row = (array) $row;
            $row['so_widget'] = DB::table('widget_definition')->where('dashboard_template_id', $row['id'])->where('deleted', 0)->count();
            $row['so_bat_buoc'] = DB::table('widget_definition')->where('dashboard_template_id', $row['id'])->where('deleted', 0)->where('bat_buoc', 1)->count();
            $row['so_cau_hinh'] = DB::table('user_dashboard_config')->where('dashboard_template_id', $row['id'])->where('deleted', 0)->count();

            return $row;
        })->all();

        return ['rows' => $rows, 'total' => count($rows), 'can_manage' => $user->isAdmin(), 'can_add_widget' => $this->isManager($user)];
    }

    public function saveTemplate(array $data, object $user, ?int $id = null): array
    {
        if (! $user->isAdmin()) {
            abort(403, 'Chỉ Giám đốc / quản trị viên được thiết lập mẫu dashboard.');
        }

        return DB::transaction(function () use ($data, $user, $id) {
            $ma = trim((string) ($data['ma'] ?? ''));
            $ten = trim((string) ($data['ten'] ?? ''));
            if ($ma === '' || $ten === '') {
                throw ValidationException::withMessages(['ma' => 'Cần nhập mã và tên mẫu dashboard.']);
            }
            $role = (string) ($data['vai_tro'] ?? 'ALL');
            if ($role !== 'ALL' && ! array_key_exists($role, Lamoc::config('option_sets.role_assign', []))) {
                throw ValidationException::withMessages(['vai_tro' => 'Vai trò không hợp lệ.']);
            }
            $duplicate = DB::table('dashboard_template')->where('ma', $ma)->where('deleted', 0)
                ->when($id, fn ($q) => $q->where('id', '<>', $id))->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['ma' => 'Mã mẫu dashboard đã tồn tại.']);
            }

            $default = (int) ($data['la_mac_dinh'] ?? 0) === 1;
            if ($default) {
                DB::table('dashboard_template')->where('vai_tro', $role)->where('deleted', 0)
                    ->when($id, fn ($q) => $q->where('id', '<>', $id))
                    ->update(['la_mac_dinh' => 0, 'updated_date' => now(), 'updated_user' => $user->id]);
            }

            $payload = [
                'ma' => $ma,
                'ten' => $ten,
                'vai_tro' => $role,
                'mo_ta' => $data['mo_ta'] ?? null,
                'la_mac_dinh' => $default,
                'trang_thai' => in_array($data['trang_thai'] ?? 'HOAT_DONG', ['HOAT_DONG', 'TAM_DUNG', 'KHOA'], true)
                    ? ($data['trang_thai'] ?? 'HOAT_DONG') : 'HOAT_DONG',
                'updated_date' => now(),
                'updated_user' => $user->id,
            ];

            if ($id) {
                DB::table('dashboard_template')->where('id', $id)->update($payload);
                Lamoc::log($user, 'CAP_NHAT_MAU_DASHBOARD', 'dashboard_template', $id, $payload);
            } else {
                $payload['deleted'] = 0;
                $payload['created_date'] = now();
                $payload['created_user'] = $user->id;
                $id = DB::table('dashboard_template')->insertGetId($payload);
                Lamoc::log($user, 'TAO_MAU_DASHBOARD', 'dashboard_template', $id, $payload);
            }

            return ['message' => 'Đã lưu mẫu dashboard.', 'data' => ['id' => $id]];
        });
    }

    public function deleteTemplate(int $id, object $user): array
    {
        if (! $user->isAdmin()) {
            abort(403, 'Chỉ quản trị viên được xóa mẫu dashboard.');
        }
        $used = DB::table('widget_definition')->where('dashboard_template_id', $id)->where('deleted', 0)->exists()
            || DB::table('user_dashboard_config')->where('dashboard_template_id', $id)->where('deleted', 0)->exists();
        if ($used) {
            DB::table('dashboard_template')->where('id', $id)->update([
                'trang_thai' => 'TAM_DUNG', 'updated_date' => now(), 'updated_user' => $user->id,
            ]);

            return ['message' => 'Mẫu đang được dùng nên đã chuyển sang tạm dừng.', 'data' => ['id' => $id, 'trang_thai' => 'TAM_DUNG']];
        }
        DB::table('dashboard_template')->where('id', $id)->update([
            'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XOA_MAU_DASHBOARD', 'dashboard_template', $id, null);

        return ['message' => 'Đã xóa mẫu dashboard.', 'data' => ['id' => $id]];
    }

    public function widgets(array $filters, object $user): array
    {
        $query = DB::table('widget_definition as w')
            ->leftJoin('dashboard_template as t', 't.id', '=', 'w.dashboard_template_id')
            ->leftJoin('kpi_definition as d', 'd.id', '=', 'w.kpi_definition_id')
            ->where('w.deleted', 0)
            ->when($filters['q'] ?? null, function ($q, $value) {
                $value = trim((string) $value);
                $q->where(function ($w) use ($value) {
                    $w->where('w.ma', 'like', "%{$value}%")->orWhere('w.ten', 'like', "%{$value}%");
                });
            })
            ->when($filters['dashboard_template_id'] ?? null, fn ($q, $v) => $q->where('w.dashboard_template_id', (int) $v))
            ->when($filters['loai'] ?? null, fn ($q, $v) => $q->where('w.loai', $v))
            ->when(isset($filters['bat_buoc']) && $filters['bat_buoc'] !== '', fn ($q) => $q->where('w.bat_buoc', (int) $filters['bat_buoc']))
            ->when($filters['trang_thai'] ?? null, fn ($q, $v) => $q->where('w.trang_thai', $v));

        if (! $this->financeViewer($user)) {
            $query->where('w.nhay_cam', 0)->where(function ($w) {
                $w->whereNull('d.nhay_cam')->orWhere('d.nhay_cam', 0);
            })->where(function ($w) {
                $w->whereNull('d.nhom_chi_so')->orWhere('d.nhom_chi_so', '<>', 'TAI_CHINH');
            });
        }

        $rows = $query->orderBy('w.thu_tu')->orderBy('w.id')
            ->get(['w.*', 't.ten as template_ten', 't.vai_tro as template_vai_tro', 'd.ma as kpi_ma', 'd.ten as kpi_ten', 'd.nhay_cam as kpi_nhay_cam', 'd.bat_buoc as kpi_bat_buoc'])
            ->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows, 'total' => count($rows), 'can_manage' => $this->isManager($user), 'can_add_widget' => $this->isManager($user)];
    }

    public function saveWidget(array $data, object $user, ?int $id = null): array
    {
        if (! $this->isManager($user)) {
            abort(403, 'Chỉ quản lý hoặc quản trị viên được cấu hình widget.');
        }

        return DB::transaction(function () use ($data, $user, $id) {
            $ma = trim((string) ($data['ma'] ?? ''));
            $ten = trim((string) ($data['ten'] ?? ''));
            if ($ma === '' || $ten === '') {
                throw ValidationException::withMessages(['ma' => 'Cần nhập mã và tên widget.']);
            }
            $templateId = ! empty($data['dashboard_template_id']) ? (int) $data['dashboard_template_id'] : null;
            if ($templateId && ! DB::table('dashboard_template')->where('id', $templateId)->where('deleted', 0)->exists()) {
                throw ValidationException::withMessages(['dashboard_template_id' => 'Mẫu dashboard không tồn tại.']);
            }
            $definition = null;
            if (! empty($data['kpi_definition_id'])) {
                $definition = DB::table('kpi_definition')->where('id', (int) $data['kpi_definition_id'])->where('deleted', 0)->first();
                if (! $definition) {
                    throw ValidationException::withMessages(['kpi_definition_id' => 'Chỉ số KPI không tồn tại.']);
                }
            }
            $required = (int) ($data['bat_buoc'] ?? 0) === 1;
            if ($required && ! $user->isAdmin()) {
                throw ValidationException::withMessages(['bat_buoc' => 'Chỉ Giám đốc / quản trị viên được đặt widget bắt buộc.']);
            }
            $sensitive = (int) ($data['nhay_cam'] ?? 0) === 1 || ($definition && ($definition->nhay_cam || $definition->nhom_chi_so === 'TAI_CHINH'));
            if ($sensitive && ! $this->financeViewer($user)) {
                throw ValidationException::withMessages(['nhay_cam' => 'Bạn không được tạo widget nhạy cảm.']);
            }
            $duplicate = DB::table('widget_definition')->where('ma', $ma)->where('deleted', 0)
                ->when($id, fn ($q) => $q->where('id', '<>', $id))->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['ma' => 'Mã widget đã tồn tại.']);
            }

            $table = $data['bang_drilldown'] ?? null;
            if ($table && ! in_array($table, ['lenh', 'nhat_ky_cong', 'kiem_tra', 'chi_phi', 'ban_giao', 'don_hang', 'ho_so_phat_sinh', 'lenh_nhu_cau'], true)) {
                throw ValidationException::withMessages(['bang_drilldown' => 'Bảng drill-down chưa được hỗ trợ.']);
            }

            $payload = [
                'dashboard_template_id' => $templateId,
                'ma' => $ma,
                'ten' => $ten,
                'loai' => in_array($data['loai'] ?? 'KPI', array_keys(Lamoc::config('option_sets.widget_type', [])), true) ? ($data['loai'] ?? 'KPI') : 'KPI',
                'kpi_definition_id' => $definition->id ?? null,
                'nguon' => $definition->nguon_du_lieu ?? ($data['nguon'] ?? null),
                'kich_thuoc' => in_array($data['kich_thuoc'] ?? 'NHO', ['NHO', 'VUA', 'RONG'], true) ? ($data['kich_thuoc'] ?? 'NHO') : 'NHO',
                'thu_tu' => (int) ($data['thu_tu'] ?? 0),
                'bat_buoc' => $required,
                'nhay_cam' => $sensitive,
                'bo_loc' => $data['bo_loc'] ?? null,
                'bang_drilldown' => $table,
                'quyen_drilldown' => $data['quyen_drilldown'] ?? null,
                'vai_tro_drilldown' => $data['vai_tro_drilldown'] ?? null,
                'trang_thai' => in_array($data['trang_thai'] ?? 'HOAT_DONG', ['HOAT_DONG', 'TAM_DUNG', 'KHOA'], true)
                    ? ($data['trang_thai'] ?? 'HOAT_DONG') : 'HOAT_DONG',
                'ghi_chu' => $data['ghi_chu'] ?? null,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ];

            if ($id) {
                DB::table('widget_definition')->where('id', $id)->update($payload);
                Lamoc::log($user, 'CAP_NHAT_WIDGET', 'widget_definition', $id, $payload);
            } else {
                $payload['deleted'] = 0;
                $payload['created_date'] = now();
                $payload['created_user'] = $user->id;
                $id = DB::table('widget_definition')->insertGetId($payload);
                Lamoc::log($user, 'TAO_WIDGET', 'widget_definition', $id, $payload);
            }

            $this->syncDrilldownReference($id, $payload, $definition, $user);

            return ['message' => 'Đã lưu widget dashboard.', 'data' => ['id' => $id]];
        });
    }

    public function deleteWidget(int $id, object $user): array
    {
        if (! $user->isAdmin()) {
            abort(403, 'Chỉ quản trị viên được xóa widget.');
        }
        $widget = DB::table('widget_definition')->where('id', $id)->where('deleted', 0)->first();
        if (! $widget) {
            throw ValidationException::withMessages(['id' => 'Widget không tồn tại.']);
        }
        if ((int) $widget->bat_buoc === 1) {
            throw ValidationException::withMessages(['bat_buoc' => 'Widget bắt buộc không được xóa.']);
        }
        DB::table('widget_definition')->where('id', $id)->update([
            'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        DB::table('drilldown_reference')->where('widget_definition_id', $id)->update([
            'deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XOA_WIDGET', 'widget_definition', $id, null);

        return ['message' => 'Đã xóa widget.', 'data' => ['id' => $id]];
    }

    public function dashboard(array $query, object $user): array
    {
        $template = $this->resolveTemplate($query['dashboard_template_id'] ?? null, $user);
        if (! $template) {
            return [
                'template' => null,
                'ky' => $query['ky'] ?? now()->format('Y-m'),
                'widgets' => [],
                'alerts' => [],
                'ngay_lam_moi' => null,
                'can_configure' => $this->isManager($user),
                'thong_diep' => 'Chưa có mẫu dashboard cho vai trò này. Giám đốc/quản trị viên cần thiết lập mẫu và widget.',
                'data_states' => Lamoc::config('option_sets.kpi_data_state', []),
            ];
        }

        $ky = (string) ($query['ky'] ?? now()->format('Y-m'));
        $widgets = DB::table('widget_definition as w')
            ->leftJoin('kpi_definition as d', 'd.id', '=', 'w.kpi_definition_id')
            ->where('w.deleted', 0)->where('w.trang_thai', 'HOAT_DONG')
            ->where(function ($q) use ($template) {
                $q->where('w.dashboard_template_id', $template->id)->orWhereNull('w.dashboard_template_id');
            })
            ->orderBy('w.thu_tu')->orderBy('w.id')
            ->get(['w.*', 'd.ma as kpi_ma', 'd.ten as kpi_ten', 'd.pham_vi as kpi_pham_vi', 'd.don_vi', 'd.huong', 'd.nguong_canh_bao', 'd.nhay_cam as kpi_nhay_cam', 'd.bat_buoc as kpi_bat_buoc'])
            ->map(fn ($r) => (array) $r)->all();

        // KPI bắt buộc do Giám đốc quy định luôn hiện, kể cả khi mẫu chưa có widget.
        $covered = array_filter(array_map(fn ($w) => (int) ($w['kpi_definition_id'] ?? 0), $widgets));
        $requiredDefinitions = DB::table('kpi_definition')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')->where('bat_buoc', 1)
            ->orderBy('ma')->get();
        foreach ($requiredDefinitions as $definition) {
            if (in_array((int) $definition->id, $covered, true)) {
                continue;
            }
            $widgets[] = [
                'id' => null, 'dashboard_template_id' => $template->id, 'ma' => 'REQ-'.$definition->ma,
                'ten' => $definition->ten, 'loai' => 'KPI', 'kpi_definition_id' => $definition->id,
                'nguon' => $definition->nguon_du_lieu, 'kich_thuoc' => 'NHO', 'thu_tu' => 0,
                'bat_buoc' => 1, 'nhay_cam' => $definition->nhay_cam, 'bo_loc' => null,
                'bang_drilldown' => null, 'quyen_drilldown' => null, 'vai_tro_drilldown' => null,
                'trang_thai' => 'HOAT_DONG', 'ghi_chu' => 'KPI bắt buộc theo quy định.',
                'kpi_ma' => $definition->ma, 'kpi_ten' => $definition->ten, 'kpi_pham_vi' => $definition->pham_vi,
                'don_vi' => $definition->don_vi, 'huong' => $definition->huong, 'nguong_canh_bao' => $definition->nguong_canh_bao,
                'kpi_nhay_cam' => $definition->nhay_cam, 'kpi_bat_buoc' => 1, 'la_bat_buoc_he_thong' => 1,
            ];
        }

        $config = DB::table('user_dashboard_config')->where('tai_khoan_id', $user->id)
            ->where('dashboard_template_id', $template->id)->where('deleted', 0)->first();
        $hidden = $this->decodeJson($config->an_widget ?? null);
        $layout = $this->decodeJson($config->bo_cuc ?? null);
        $filters = $this->decodeJson($config->bo_loc ?? null);

        $allowed = [];
        foreach ($widgets as $widget) {
            if ($this->widgetAllowed($widget, $user)) {
                $allowed[] = $widget;
            }
        }

        $requiredIds = [];
        foreach ($allowed as $widget) {
            if ((int) ($widget['bat_buoc'] ?? 0) === 1 || (int) ($widget['kpi_bat_buoc'] ?? 0) === 1) {
                $requiredIds[] = $widget['id'] ? (int) $widget['id'] : 'REQ-'.$widget['kpi_definition_id'];
            }
        }
        $hidden = array_values(array_filter($hidden, fn ($id) => ! in_array($id, $requiredIds, true) && ! in_array((int) $id, array_map('intval', array_filter($requiredIds, 'is_int')), true)));

        $orderMap = [];
        foreach ($layout as $index => $item) {
            if (is_array($item) && isset($item['id'])) {
                $orderMap[(string) $item['id']] = ['order' => (int) ($item['order'] ?? $index), 'size' => $item['size'] ?? null];
            } else {
                $orderMap[(string) $item] = ['order' => $index, 'size' => null];
            }
        }

        $computed = [];
        foreach ($allowed as $widget) {
            $key = $widget['id'] ? (string) $widget['id'] : 'REQ-'.$widget['kpi_definition_id'];
            if (in_array($key, array_map('strval', $hidden), true)) {
                continue;
            }
            $computed[] = $this->computeWidget($widget, $user, $ky, $filters, $orderMap[$key] ?? null);
        }
        usort($computed, fn ($a, $b) => ($a['thu_tu_hien_thi'] <=> $b['thu_tu_hien_thi']));

        $alerts = $this->alerts(['trang_thai' => 'MO', 'limit' => 8], $user)['rows'];
        $refreshDates = array_filter(array_map(fn ($w) => $w['ngay_lam_moi'] ?? null, $computed));

        return [
            'template' => (array) $template,
            'ky' => $ky,
            'widgets' => $computed,
            'alerts' => $alerts,
            'ngay_lam_moi' => $refreshDates ? max($refreshDates) : null,
            'config' => [
                'id' => $config->id ?? null, 'bo_cuc' => $layout, 'an_widget' => $hidden,
                'bo_loc' => $filters, 'phien_ban' => $config->phien_ban ?? 0,
            ],
            'can_configure' => $this->isManager($user),
            'allowed_scopes' => $this->allowedScopes($user),
            'data_states' => Lamoc::config('option_sets.kpi_data_state', []),
            'khong_hien_thi_thieu_nhu_khong' => true,
        ];
    }

    public function saveConfig(array $data, object $user): array
    {
        return DB::transaction(function () use ($data, $user) {
            $template = $this->resolveTemplate($data['dashboard_template_id'] ?? null, $user);
            if (! $template) {
                throw ValidationException::withMessages(['dashboard_template_id' => 'Không tìm thấy mẫu dashboard phù hợp vai trò.']);
            }

            $widgets = DB::table('widget_definition as w')
                ->leftJoin('kpi_definition as d', 'd.id', '=', 'w.kpi_definition_id')
                ->where('w.deleted', 0)->where('w.trang_thai', 'HOAT_DONG')
                ->where(function ($q) use ($template) {
                    $q->where('w.dashboard_template_id', $template->id)->orWhereNull('w.dashboard_template_id');
                })
                ->get(['w.*', 'd.bat_buoc as kpi_bat_buoc', 'd.nhay_cam as kpi_nhay_cam', 'd.nhom_chi_so'])
                ->keyBy('id');

            $layout = $this->decodeJson($data['bo_cuc'] ?? []);
            $hidden = array_map('strval', $this->decodeJson($data['an_widget'] ?? []));
            $requestedIds = [];
            foreach ($layout as $item) {
                $requestedIds[] = (string) (is_array($item) ? ($item['id'] ?? '') : $item);
            }
            $requestedIds = array_values(array_filter(array_unique(array_merge($requestedIds, $hidden))));

            $requiredIds = [];
            foreach ($widgets as $widget) {
                if ((int) $widget->bat_buoc === 1 || (int) ($widget->kpi_bat_buoc ?? 0) === 1) {
                    $requiredIds[] = (string) $widget->id;
                }
            }
            $hiddenRequired = array_intersect($hidden, $requiredIds);
            if ($hiddenRequired) {
                throw ValidationException::withMessages(['an_widget' => 'Không được ẩn KPI/widget bắt buộc do Giám đốc quy định.']);
            }

            foreach ($requestedIds as $widgetId) {
                if (! isset($widgets[$widgetId])) {
                    throw ValidationException::withMessages(['bo_cuc' => 'Widget '.$widgetId.' không thuộc mẫu dashboard này.']);
                }
                if (! $this->widgetAllowed((array) $widgets[$widgetId], $user)) {
                    throw ValidationException::withMessages(['bo_cuc' => 'Bạn không có quyền dùng widget '.$widgetId.'.']);
                }
            }

            $filters = (array) ($data['bo_loc'] ?? []);
            foreach (['tai_khoan_id', 'vai_tro', 'user_id'] as $key) {
                if (array_key_exists($key, $filters)) {
                    throw ValidationException::withMessages(['bo_loc' => 'Cấu hình cá nhân không được thay đổi tài khoản hoặc vai trò.']);
                }
            }
            if (! empty($filters['pham_vi']) && ! in_array($filters['pham_vi'], $this->allowedScopes($user), true)) {
                throw ValidationException::withMessages(['bo_loc' => 'Phạm vi lọc vượt quá quyền được cấp.']);
            }
            if ($user->vai_tro_chinh === 'SALE') {
                $filters['pham_vi'] = 'DON_HANG';
                $filters['nguoi_phu_trach_id'] = $user->id;
            } elseif (! $this->isManager($user) && $user->vai_tro_chinh === 'XUONG' && empty($filters['pham_vi'])) {
                $filters['pham_vi'] = 'NHOM';
            }

            $existing = DB::table('user_dashboard_config')->where('tai_khoan_id', $user->id)
                ->where('dashboard_template_id', $template->id)->where('deleted', 0)->first();
            $payload = [
                'tai_khoan_id' => $user->id,
                'dashboard_template_id' => $template->id,
                'bo_cuc' => json_encode($layout, JSON_UNESCAPED_UNICODE),
                'an_widget' => json_encode(array_values($hidden), JSON_UNESCAPED_UNICODE),
                'bo_loc' => json_encode($filters, JSON_UNESCAPED_UNICODE),
                'trang_thai' => 'HOAT_DONG',
                'updated_date' => now(),
                'updated_user' => $user->id,
            ];
            if ($existing) {
                $payload['phien_ban'] = (int) $existing->phien_ban + 1;
                DB::table('user_dashboard_config')->where('id', $existing->id)->update($payload);
                $id = $existing->id;
            } else {
                $payload['phien_ban'] = 1;
                $payload['deleted'] = 0;
                $payload['created_date'] = now();
                $payload['created_user'] = $user->id;
                $id = DB::table('user_dashboard_config')->insertGetId($payload);
            }
            Lamoc::log($user, 'LUU_CAU_HINH_DASHBOARD', 'user_dashboard_config', $id, $payload);

            return ['message' => 'Đã lưu cấu hình dashboard cá nhân.', 'data' => ['id' => $id, 'phien_ban' => $payload['phien_ban']]];
        });
    }

    public function alerts(array $filters, object $user): array
    {
        $query = DB::table('alert as a')
            ->leftJoin('kpi_definition as d', 'd.id', '=', 'a.kpi_definition_id')
            ->leftJoin('tai_khoan as u', 'u.id', '=', 'a.nguoi_xu_ly_id')
            ->where('a.deleted', 0)
            ->when($filters['q'] ?? null, function ($q, $value) {
                $value = trim((string) $value);
                $q->where(function ($w) use ($value) {
                    $w->where('a.ma', 'like', "%{$value}%")->orWhere('a.tieu_de', 'like', "%{$value}%")
                        ->orWhere('a.thong_diep', 'like', "%{$value}%");
                });
            })
            ->when($filters['trang_thai'] ?? null, fn ($q, $v) => $q->where('a.trang_thai', $v))
            ->when($filters['muc_do'] ?? null, fn ($q, $v) => $q->where('a.muc_do', $v))
            ->when($filters['ky'] ?? null, fn ($q, $v) => $q->where('a.ky', $v))
            ->when($filters['kpi_definition_id'] ?? null, fn ($q, $v) => $q->where('a.kpi_definition_id', (int) $v));

        if (! $this->financeViewer($user)) {
            $query->where(function ($w) {
                $w->whereNull('d.nhay_cam')->orWhere('d.nhay_cam', 0);
            })->where(function ($w) {
                $w->whereNull('d.nhom_chi_so')->orWhere('d.nhom_chi_so', '<>', 'TAI_CHINH');
            });
        }

        if ($user->vai_tro_chinh === 'SALE' && ! $user->isAdmin()) {
            $orderIds = DB::table('don_hang')->where('deleted', 0)->where('nguoi_phu_trach_id', $user->id)->pluck('id')->all();
            $query->where(function ($w) use ($orderIds) {
                $w->where(function ($q) {
                    $q->whereNull('a.doi_tuong')->orWhere('a.doi_tuong', '<>', 'DON_HANG');
                })->orWhere(function ($q) use ($orderIds) {
                    $q->where('a.doi_tuong', 'DON_HANG')->whereIn('a.doi_tuong_id', $orderIds ?: [0]);
                });
            });
        }

        $rows = $query->orderByDesc('a.id')->limit((int) ($filters['limit'] ?? 200))
            ->get(['a.*', 'd.ma as kpi_ma', 'd.ten as kpi_ten', 'd.don_vi', 'd.nhay_cam', 'u.ho_ten as nguoi_xu_ly_ten'])
            ->map(fn ($r) => (array) $r)->all();

        return ['rows' => $rows, 'total' => count($rows), 'can_resolve' => $this->isManager($user)];
    }

    public function computeAlerts(object $user): array
    {
        if (! $this->isManager($user)) {
            abort(403, 'Chỉ quản lý hoặc quản trị viên được tính cảnh báo.');
        }

        return DB::transaction(function () use ($user) {
            $ky = now()->format('Y-m');
            $snapshots = DB::table('kpi_snapshot as s')
                ->join('kpi_definition as d', 'd.id', '=', 's.kpi_definition_id')
                ->where('s.deleted', 0)->where('d.deleted', 0)->where('d.trang_thai', 'HOAT_DONG')
                ->where('s.ky', $ky)->whereNotNull('d.nguong_canh_bao')
                ->whereIn('s.trang_thai_du_lieu', ['THUC_TE', 'TAM_TINH'])
                ->whereNotNull('s.gia_tri')
                ->get(['s.*', 'd.ma as kpi_ma', 'd.ten as kpi_ten', 'd.huong', 'd.nguong_canh_bao', 'd.don_vi']);

            $created = 0;
            $updated = 0;
            $skipped = 0;
            foreach ($snapshots as $snapshot) {
                $value = (float) $snapshot->gia_tri;
                $threshold = (float) $snapshot->nguong_canh_bao;
                $breach = $snapshot->huong === 'CAO_XAU' ? $value > $threshold : $value < $threshold;
                if (! $breach) {
                    $skipped++;
                    continue;
                }
                $deviation = $threshold > 0 ? abs($value - $threshold) / $threshold * 100 : 100;
                $level = $deviation >= 20 ? 'NGHIEM_TRONG' : ($deviation >= 10 ? 'CAO' : ($deviation > 0 ? 'TRUNG_BINH' : 'THAP'));
                $existing = DB::table('alert')->where('deleted', 0)->where('ky', $ky)
                    ->where('kpi_definition_id', $snapshot->kpi_definition_id)
                    ->where('doi_tuong', $snapshot->doi_tuong)->where('doi_tuong_id', $snapshot->doi_tuong_id)
                    ->whereIn('trang_thai', ['MO', 'DA_XEM'])->first();
                $message = 'Giá trị '.$this->valueText($value, $snapshot->don_vi).' vượt ngưỡng '.$this->valueText($threshold, $snapshot->don_vi).' của kỳ '.$ky.'.';
                if ($existing) {
                    DB::table('alert')->where('id', $existing->id)->update([
                        'gia_tri' => $value, 'nguong' => $threshold, 'muc_do' => $level,
                        'thong_diep' => $message, 'du_lieu_nguon' => 'kpi_snapshot:'.$snapshot->id.';ky:'.$ky,
                        'updated_date' => now(), 'updated_user' => $user->id,
                    ]);
                    $updated++;
                } else {
                    $code = 'ALT-'.now()->format('Ym').'-'.str_pad((string) (DB::table('alert')->max('id') + 1), 4, '0', STR_PAD_LEFT);
                    DB::table('alert')->insert([
                        'ma' => $code,
                        'kpi_definition_id' => $snapshot->kpi_definition_id,
                        'tieu_de' => 'Vượt ngưỡng: '.$snapshot->kpi_ten,
                        'thong_diep' => $message,
                        'nguong' => $threshold,
                        'gia_tri' => $value,
                        'ky' => $ky,
                        'huong' => $snapshot->huong,
                        'doi_tuong' => $snapshot->doi_tuong,
                        'doi_tuong_id' => $snapshot->doi_tuong_id,
                        'muc_do' => $level,
                        'trang_thai' => 'MO',
                        'du_lieu_nguon' => 'kpi_snapshot:'.$snapshot->id.';ky:'.$ky,
                        'ngay_tao' => now(),
                        'deleted' => 0,
                        'created_date' => now(),
                        'created_user' => $user->id,
                        'updated_date' => now(),
                        'updated_user' => $user->id,
                    ]);
                    $created++;
                }
            }

            Lamoc::log($user, 'TINH_CANH_BAO', 'alert', null, ['ky' => $ky, 'tao' => $created, 'cap_nhat' => $updated]);

            return [
                'message' => 'Đã tính cảnh báo: '.$created.' mới, '.$updated.' cập nhật, '.$skipped.' trong ngưỡng.',
                'data' => ['ky' => $ky, 'tao' => $created, 'cap_nhat' => $updated, 'trong_nguong' => $skipped],
            ];
        });
    }

    public function ackAlert(int $id, object $user): array
    {
        $alert = $this->alertOrFail($id);
        DB::table('alert')->where('id', $id)->update([
            'trang_thai' => 'DA_XEM', 'nguoi_xu_ly_id' => $user->id,
            'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'DA_XEM_CANH_BAO', 'alert', $id, ['ma' => $alert->ma]);

        return ['message' => 'Đã đánh dấu cảnh báo đã xem.', 'data' => ['id' => $id, 'trang_thai' => 'DA_XEM']];
    }

    public function resolveAlert(int $id, array $data, object $user): array
    {
        $this->assertManager($user);
        $alert = $this->alertOrFail($id);
        DB::table('alert')->where('id', $id)->update([
            'trang_thai' => 'DA_XU_LY', 'nguoi_xu_ly_id' => $user->id,
            'ghi_chu' => $data['ghi_chu'] ?? $alert->ghi_chu,
            'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'XU_LY_CANH_BAO', 'alert', $id, ['ma' => $alert->ma, 'ghi_chu' => $data['ghi_chu'] ?? null]);

        return ['message' => 'Đã ghi nhận xử lý cảnh báo.', 'data' => ['id' => $id, 'trang_thai' => 'DA_XU_LY']];
    }

    public function dismissAlert(int $id, array $data, object $user): array
    {
        $this->assertManager($user);
        $alert = $this->alertOrFail($id);
        DB::table('alert')->where('id', $id)->update([
            'trang_thai' => 'BO_QUA', 'nguoi_xu_ly_id' => $user->id,
            'ghi_chu' => $data['ghi_chu'] ?? $alert->ghi_chu,
            'updated_date' => now(), 'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'BO_QUA_CANH_BAO', 'alert', $id, ['ma' => $alert->ma, 'ghi_chu' => $data['ghi_chu'] ?? null]);

        return ['message' => 'Đã bỏ qua cảnh báo.', 'data' => ['id' => $id, 'trang_thai' => 'BO_QUA']];
    }

    public function drilldown(int $snapshotId, object $user): array
    {
        $snapshot = DB::table('kpi_snapshot as s')
            ->join('kpi_definition as d', 'd.id', '=', 's.kpi_definition_id')
            ->where('s.id', $snapshotId)->where('s.deleted', 0)
            ->get(['s.*', 'd.ma as kpi_ma', 'd.ten as kpi_ten', 'd.cong_thuc', 'd.don_vi', 'd.nhay_cam', 'd.nhom_chi_so'])
            ->first();
        if (! $snapshot) {
            throw ValidationException::withMessages(['id' => 'Kỳ chỉ số không tồn tại.']);
        }

        $this->assertDrillAccess($snapshot, $user);
        $reference = DB::table('drilldown_reference')->where('deleted', 0)
            ->where(function ($q) use ($snapshot) {
                $q->where('kpi_snapshot_id', $snapshot->id);
            })->first();
        if (! $reference) {
            $reference = DB::table('drilldown_reference as r')
                ->join('widget_definition as w', 'w.id', '=', 'r.widget_definition_id')
                ->where('r.deleted', 0)->where('w.kpi_definition_id', $snapshot->kpi_definition_id)
                ->orderByDesc('r.id')->first(['r.*']);
        }
        if ($reference) {
            if (! empty($reference->quyen_module) && ! Lamoc::canModule($user, $reference->quyen_module)) {
                abort(403, 'Bạn không có quyền truy xuất chi tiết của chỉ số này.');
            }
            $roles = array_filter(array_map('trim', explode(',', (string) ($reference->vai_tro ?? ''))));
            if ($roles && ! $user->isAdmin() && ! in_array($user->vai_tro_chinh, $roles, true)) {
                abort(403, 'Vai trò của bạn không được xem chi tiết nguồn này.');
            }
        }

        $table = $reference->bang_nguon ?? $this->sourceTableForFormula($snapshot->cong_thuc);
        [$columns, $rows] = $this->drillRows($table, $snapshot, $user);

        return [
            'snapshot' => (array) $snapshot,
            'nguon' => $table,
            'columns' => $columns,
            'rows' => $rows,
            'total' => count($rows),
            'ngay_lam_moi' => $snapshot->ngay_du_lieu,
            'trang_thai_du_lieu' => $snapshot->trang_thai_du_lieu,
            'can_export' => true,
            'pham_vi' => $snapshot->doi_tuong,
        ];
    }

    public function forecast(array $filters, object $user): array
    {
        $months = [];
        $start = now()->startOfMonth()->subMonths(6);
        for ($i = 0; $i < 6; $i++) {
            $monthStart = (clone $start)->addMonths($i);
            $monthEnd = (clone $monthStart)->endOfMonth();
            $query = DB::table('don_hang')->where('deleted', 0)->where('trang_thai', '<>', 'HUY')
                ->whereBetween('ngay_dat', [$monthStart->toDateString(), $monthEnd->toDateString()]);
            if ($user->vai_tro_chinh === 'SALE' && ! $user->isAdmin()) {
                $query->where('nguoi_phu_trach_id', $user->id);
            }
            $row = $query->selectRaw('coalesce(sum(tong_tien), 0) as tong, count(*) as so_don, max(ngay_dat) as ngay')->first();
            $has = (int) ($row->so_don ?? 0) > 0;
            $months[] = [
                'ky' => $monthStart->format('Y-m'),
                'gia_tri' => $has ? (float) $row->tong : null,
                'so_don' => (int) ($row->so_don ?? 0),
                'trang_thai_du_lieu' => $has ? 'THUC_TE' : 'THIEU_DU_LIEU',
                'ngay_du_lieu' => $row->ngay ?? null,
            ];
        }

        $actual = array_values(array_filter($months, fn ($m) => $m['gia_tri'] !== null && $m['trang_thai_du_lieu'] === 'THUC_TE'));
        $last = array_slice($actual, -3);
        $enough = count($last) >= 3;
        $forecast = $enough ? round(array_sum(array_map(fn ($m) => $m['gia_tri'], $last)) / count($last), 2) : null;

        return [
            'phuong_phap' => 'Trung bình 3 tháng thực tế gần nhất',
            'du_bao' => $forecast,
            'trang_thai_du_lieu' => $forecast === null ? 'THIEU_DU_LIEU' : 'DU_BAO',
            'du_lieu_thieu' => ! $enough,
            'thong_diep' => $forecast === null
                ? 'Chưa đủ 3 tháng dữ liệu thực tế để dự báo; không hiển thị 0 thay cho dữ liệu thiếu.'
                : 'Giá trị dự báo, không phải số liệu đã xác nhận.',
            'do_tin_cay' => $enough ? min(100, (int) round(count($last) / 6 * 100)) : null,
            'co_so_du_lieu' => $months,
            'ngay_lam_moi' => $actual ? max(array_map(fn ($m) => $m['ngay_du_lieu'], $actual)) : null,
        ];
    }

    public function exportRows(int $snapshotId, object $user): array
    {
        return $this->drilldown($snapshotId, $user);
    }

    /* ------------------------------------------------------------------ */

    protected function resolveTemplate($id, object $user): ?object
    {
        if ($id) {
            $template = DB::table('dashboard_template')->where('id', (int) $id)->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')->first();
            if (! $template) {
                return null;
            }
            if (! $user->isAdmin() && ! in_array($template->vai_tro, [$user->vai_tro_chinh, 'ALL'], true)) {
                abort(403, 'Bạn không có quyền dùng mẫu dashboard này.');
            }

            return $template;
        }

        return DB::table('dashboard_template')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')
            ->where(function ($q) use ($user) {
                $q->where('vai_tro', $user->vai_tro_chinh)->orWhere('vai_tro', 'ALL');
            })
            ->orderByDesc('la_mac_dinh')->orderBy('id')->first();
    }

    protected function widgetAllowed(array $widget, object $user): bool
    {
        if ((int) ($widget['nhay_cam'] ?? 0) === 1 || (int) ($widget['kpi_nhay_cam'] ?? 0) === 1) {
            return $this->financeViewer($user);
        }
        if (($widget['nhom_chi_so'] ?? null) === 'TAI_CHINH' || ($widget['nhom_chi_so'] ?? null) === 'TAI_CHINH') {
            return $this->financeViewer($user);
        }

        return true;
    }

    protected function computeWidget(array $widget, object $user, string $ky, array $filters, ?array $layout): array
    {
        $definition = null;
        if (! empty($widget['kpi_definition_id'])) {
            $definition = (object) [
                'id' => $widget['kpi_definition_id'], 'ma' => $widget['kpi_ma'] ?? null, 'ten' => $widget['kpi_ten'] ?? null,
                'pham_vi' => $widget['kpi_pham_vi'] ?? null, 'don_vi' => $widget['don_vi'] ?? null,
                'huong' => $widget['huong'] ?? null, 'nguong_canh_bao' => $widget['nguong_canh_bao'] ?? null,
                'nhay_cam' => $widget['kpi_nhay_cam'] ?? 0, 'bat_buoc' => $widget['kpi_bat_buoc'] ?? 0,
            ];
        }
        $order = $layout['order'] ?? (int) ($widget['thu_tu'] ?? 0);
        $size = $layout['size'] ?? ($widget['kich_thuoc'] ?? 'NHO');
        $result = [
            'id' => $widget['id'] ?? null,
            'ma' => $widget['ma'],
            'ten' => $widget['ten'],
            'loai' => $widget['loai'] ?? 'KPI',
            'kich_thuoc' => $size,
            'bat_buoc' => ((int) ($widget['bat_buoc'] ?? 0) === 1 || (int) ($widget['kpi_bat_buoc'] ?? 0) === 1),
            'kpi_definition_id' => $widget['kpi_definition_id'] ?? null,
            'kpi_ma' => $definition->ma ?? null,
            'kpi_ten' => $definition->ten ?? null,
            'don_vi' => $definition->don_vi ?? null,
            'huong' => $definition->huong ?? null,
            'nguong_canh_bao' => $definition->nguong_canh_bao ?? null,
            'gia_tri' => null,
            'trang_thai_du_lieu' => 'THIEU_DU_LIEU',
            'ngay_lam_moi' => null,
            'drilldown_snapshot_id' => null,
            'can_drilldown' => false,
            'canh_bao' => false,
            'thu_tu_hien_thi' => $order,
            'thong_diep' => 'Chưa có dữ liệu cho kỳ '.$ky.'.',
            'series' => [],
        ];

        if (($widget['loai'] ?? 'KPI') === 'ALERT') {
            $alerts = $this->alerts(['trang_thai' => 'MO', 'limit' => 50, 'kpi_definition_id' => $widget['kpi_definition_id'] ?? null], $user);
            $result['gia_tri'] = $alerts['total'];
            $result['trang_thai_du_lieu'] = 'THUC_TE';
            $result['ngay_lam_moi'] = $alerts['rows'][0]['ngay_tao'] ?? null;
            $result['thong_diep'] = $alerts['total'].' cảnh báo đang mở.';

            return $result;
        }

        if (($widget['loai'] ?? 'KPI') === 'TABLE' || ($widget['loai'] ?? 'KPI') === 'CHART') {
            $series = $this->seriesForWidget($widget, $user, $ky, 6);
            $result['series'] = $series;
            if ($series) {
                $last = end($series);
                $result['gia_tri'] = $last['gia_tri'];
                $result['trang_thai_du_lieu'] = $last['trang_thai_du_lieu'];
                $result['ngay_lam_moi'] = $last['ngay_du_lieu'];
                $result['drilldown_snapshot_id'] = $last['snapshot_id'];
                $result['can_drilldown'] = $last['snapshot_id'] !== null;
                $result['thong_diep'] = $last['trang_thai_du_lieu'] === 'THIEU_DU_LIEU'
                    ? 'Kỳ gần nhất thiếu dữ liệu; không hiển thị 0 thay thế.'
                    : 'Chuỗi dữ liệu theo kỳ, phân biệt thực tế và dự báo.';
            }

            return $result;
        }

        $snapshot = $this->latestSnapshot($widget['kpi_definition_id'] ?? null, $user, $ky, $filters);
        if (! $snapshot) {
            return $result;
        }

        $result['gia_tri'] = $snapshot->gia_tri === null ? null : (float) $snapshot->gia_tri;
        $result['trang_thai_du_lieu'] = $snapshot->trang_thai_du_lieu;
        $result['ngay_lam_moi'] = $snapshot->ngay_du_lieu;
        $result['drilldown_snapshot_id'] = $snapshot->id;
        $result['can_drilldown'] = $this->canDrill($snapshot, $user);
        $result['thong_diep'] = $snapshot->trang_thai_du_lieu === 'THIEU_DU_LIEU'
            ? ($snapshot->ghi_chu ?: 'Thiếu dữ liệu nguồn cho kỳ này.')
            : null;
        if ($result['gia_tri'] !== null && $definition && $definition->nguong_canh_bao !== null) {
            $result['canh_bao'] = $this->breached($result['gia_tri'], $definition->nguong_canh_bao, $definition->huong);
        }

        return $result;
    }

    protected function latestSnapshot($definitionId, object $user, string $ky, array $filters): ?object
    {
        if (! $definitionId) {
            return null;
        }
        $query = DB::table('kpi_snapshot as s')
            ->join('kpi_definition as d', 'd.id', '=', 's.kpi_definition_id')
            ->where('s.deleted', 0)->where('s.kpi_definition_id', $definitionId)->where('s.ky', $ky)
            ->where('d.deleted', 0);

        if (! empty($filters['pham_vi'])) {
            $query->where('s.doi_tuong', $filters['pham_vi']);
        }
        if (! empty($filters['doi_tuong_id'])) {
            $query->where('s.doi_tuong_id', (int) $filters['doi_tuong_id']);
        }

        if ($user->vai_tro_chinh === 'SALE' && ! $user->isAdmin()) {
            $orderIds = DB::table('don_hang')->where('deleted', 0)->where('nguoi_phu_trach_id', $user->id)->pluck('id')->all();
            $lenhIds = DB::table('lenh')->where('deleted', 0)->whereIn('don_hang_id', $orderIds ?: [0])->pluck('id')->all();
            $query->where(function ($q) use ($orderIds, $lenhIds) {
                $q->where('s.doi_tuong', 'DON_HANG')->whereIn('s.doi_tuong_id', $orderIds ?: [0])
                    ->orWhere(function ($w) use ($lenhIds) {
                        $w->where('s.doi_tuong', 'LENH')->whereIn('s.doi_tuong_id', $lenhIds ?: [0]);
                    });
            });
        } elseif ($user->vai_tro_chinh === 'XUONG' && ! $user->isAdmin()) {
            $query->whereIn('s.doi_tuong', ['XUONG', 'NHOM', 'CONG_DOAN', 'LENH']);
        }

        $query->orderByDesc('s.phien_ban')->orderByDesc('s.id');

        return $query->first(['s.*', 'd.ma as kpi_ma', 'd.ten as kpi_ten', 'd.don_vi', 'd.huong', 'd.nguong_canh_bao', 'd.nhay_cam', 'd.nhom_chi_so', 'd.cong_thuc']);
    }

    protected function seriesForWidget(array $widget, object $user, string $ky, int $months): array
    {
        if (empty($widget['kpi_definition_id'])) {
            return [];
        }
        $rows = [];
        $cursor = Carbon::createFromFormat('Y-m', $ky)->startOfMonth();
        for ($i = $months - 1; $i >= 0; $i--) {
            $period = (clone $cursor)->subMonths($i)->format('Y-m');
            $snapshot = $this->latestSnapshot($widget['kpi_definition_id'], $user, $period, []);
            $rows[] = [
                'ky' => $period,
                'gia_tri' => $snapshot && $snapshot->gia_tri !== null ? (float) $snapshot->gia_tri : null,
                'trang_thai_du_lieu' => $snapshot->trang_thai_du_lieu ?? 'THIEU_DU_LIEU',
                'ngay_du_lieu' => $snapshot->ngay_du_lieu ?? null,
                'snapshot_id' => $snapshot->id ?? null,
            ];
        }

        return $rows;
    }

    protected function assertDrillAccess(object $snapshot, object $user): void
    {
        $sensitive = (int) $snapshot->nhay_cam === 1 || $snapshot->nhom_chi_so === 'TAI_CHINH';
        if ($sensitive && ! $this->financeViewer($user)) {
            throw new HttpException(403, 'Bạn không có quyền truy xuất dữ liệu nhạy cảm.');
        }
        if ($user->vai_tro_chinh === 'SALE' && ! $user->isAdmin()) {
            if (in_array($snapshot->doi_tuong, ['NHAN_VIEN', 'NHOM', 'CONG_DOAN'], true)) {
                throw new HttpException(403, 'Kinh doanh không được truy xuất dữ liệu lương/giờ công cá nhân hoặc nhóm.');
            }
            if ($snapshot->doi_tuong === 'DON_HANG') {
                $owned = DB::table('don_hang')->where('id', $snapshot->doi_tuong_id)->where('nguoi_phu_trach_id', $user->id)->exists();
                if (! $owned) {
                    throw new HttpException(403, 'Bạn chỉ được xem chi tiết đơn hàng do mình phụ trách.');
                }
            } elseif ($snapshot->doi_tuong === 'LENH') {
                $owned = DB::table('lenh as l')->join('don_hang as d', 'd.id', '=', 'l.don_hang_id')
                    ->where('l.id', $snapshot->doi_tuong_id)->where('d.nguoi_phu_trach_id', $user->id)->exists();
                if (! $owned) {
                    throw new HttpException(403, 'Bạn chỉ được xem chi tiết lệnh thuộc đơn hàng mình phụ trách.');
                }
            } elseif ($snapshot->doi_tuong === 'XUONG') {
                throw new HttpException(403, 'Kinh doanh không được xem chi tiết tổng hợp toàn xưởng.');
            }
        }
    }

    protected function canDrill(object $snapshot, object $user): bool
    {
        try {
            $this->assertDrillAccess($snapshot, $user);

            return true;
        } catch (HttpException $e) {
            return false;
        }
    }

    protected function sourceTableForFormula(?string $formula): string
    {
        return match ($formula) {
            'NANG_SUAT_GIO', 'GIO_THUC_TE', 'GIO_DINH_MUC' => 'nhat_ky_cong',
            'TY_LE_DAT', 'TY_LE_LOI' => 'kiem_tra',
            'CHI_PHI' => 'chi_phi',
            'GIA_TRI_BAN_GIAO' => 'ban_giao',
            'DOANH_THU' => 'don_hang',
            'TIEN_DO_LENH' => 'lenh_nhu_cau',
            'CHI_PHI_BAO_HANH' => 'ho_so_phat_sinh',
            default => 'lenh',
        };
    }

    protected function drillRows(string $table, object $snapshot, object $user): array
    {
        $start = Carbon::createFromFormat('Y-m', $snapshot->ky)->startOfMonth()->toDateString();
        $end = Carbon::createFromFormat('Y-m', $snapshot->ky)->endOfMonth()->toDateString();

        if ($table === 'nhat_ky_cong') {
            if ($snapshot->nhom_chi_so === 'TAI_CHINH' || (int) $snapshot->nhay_cam === 1) {
                if (! $this->financeViewer($user)) {
                    abort(403, 'Không được xem chi tiết giờ công nhạy cảm.');
                }
            }
            $query = DB::table('nhat_ky_cong as n')->join('lenh as l', 'l.id', '=', 'n.lenh_id')
                ->where('n.deleted', 0)->whereBetween('n.ngay', [$start, $end]);
            $this->applySnapshotScope($query, $snapshot, ['lenh' => 'n.lenh_id', 'don_hang' => 'l.don_hang_id', 'nhan_vien' => 'n.nhan_vien_id', 'nhom' => 'n.nhom_tho', 'cong_doan' => 'n.cong_doan']);
            $rows = $query->orderByDesc('n.ngay')->limit(200)
                ->get(['n.id', 'n.ngay', 'n.nhom_tho', 'n.cong_doan', 'n.gio', 'n.loai_cong', 'l.ma as lenh_ma'])
                ->map(fn ($r) => (array) $r)->all();

            return [['Ngày', 'Nhóm', 'Công đoạn', 'Giờ', 'Loại công', 'Lệnh'], $rows];
        }

        if ($table === 'kiem_tra') {
            $query = DB::table('kiem_tra as kt')->join('lenh as l', 'l.id', '=', 'kt.lenh_id')
                ->where('kt.deleted', 0)->whereBetween('kt.ngay_kiem', [$start, $end]);
            $this->applySnapshotScope($query, $snapshot, ['lenh' => 'kt.lenh_id', 'don_hang' => 'l.don_hang_id', 'nhan_vien' => 'kt.nguoi_kiem_id']);
            $rows = $query->orderByDesc('kt.ngay_kiem')->limit(200)
                ->get(['kt.id', 'kt.ma', 'kt.ngay_kiem', 'kt.so_luong_kiem', 'kt.so_luong_dat', 'kt.so_luong_loi', 'kt.ket_qua', 'l.ma as lenh_ma'])
                ->map(fn ($r) => (array) $r)->all();

            return [['Mã', 'Ngày kiểm', 'SL kiểm', 'SL đạt', 'SL lỗi', 'Kết quả', 'Lệnh'], $rows];
        }

        if ($table === 'chi_phi') {
            if (! $this->financeViewer($user)) {
                abort(403, 'Bạn không có quyền xem chi tiết chi phí.');
            }
            $query = DB::table('chi_phi as c')->where('c.deleted', 0)->where('c.trang_thai', 'DA_DUYET')
                ->where(function ($w) use ($start, $end, $snapshot) {
                    $w->where('c.ky', $snapshot->ky)->orWhereBetween('c.ngay_ghi_nhan', [$start, $end]);
                });
            if ($snapshot->doi_tuong === 'LENH') {
                $query->where('c.doi_tuong', 'LENH')->where('c.doi_tuong_id', $snapshot->doi_tuong_id);
            } elseif ($snapshot->doi_tuong === 'DON_HANG') {
                $query->where('c.doi_tuong', 'DON_HANG')->where('c.doi_tuong_id', $snapshot->doi_tuong_id);
            }
            $rows = $query->orderByDesc('c.id')->limit(200)
                ->get(['c.id', 'c.ma', 'c.loai_chi_phi', 'c.doi_tuong', 'c.so_tien', 'c.ky', 'c.trang_thai'])
                ->map(fn ($r) => (array) $r)->all();

            return [['Mã', 'Loại chi phí', 'Đối tượng', 'Số tiền', 'Kỳ', 'Trạng thái'], $rows];
        }

        if ($table === 'ban_giao') {
            $query = DB::table('ban_giao as b')->join('lenh as l', 'l.id', '=', 'b.lenh_id')
                ->where('b.deleted', 0)->whereBetween('b.ngay_ban_giao', [$start, $end]);
            $this->applySnapshotScope($query, $snapshot, ['lenh' => 'b.lenh_id', 'don_hang' => 'l.don_hang_id']);
            $rows = $query->orderByDesc('b.ngay_ban_giao')->limit(200)
                ->get(['b.id', 'b.ma', 'b.ngay_ban_giao', 'b.so_luong', 'b.gia_noi_bo', 'b.trang_thai', 'l.ma as lenh_ma'])
                ->map(fn ($r) => (array) $r)->all();

            return [['Mã', 'Ngày bàn giao', 'Số lượng', 'Giá nội bộ', 'Trạng thái', 'Lệnh'], $rows];
        }

        if ($table === 'don_hang') {
            $query = DB::table('don_hang')->where('deleted', 0)
                ->where(function ($q) use ($start, $end) {
                    $q->whereBetween('ngay_dat', [$start, $end])->orWhereBetween('ngay_hen_giao', [$start, $end]);
                });
            if ($snapshot->doi_tuong === 'DON_HANG') {
                $query->where('id', $snapshot->doi_tuong_id);
            }
            if ($user->vai_tro_chinh === 'SALE' && ! $user->isAdmin()) {
                $query->where('nguoi_phu_trach_id', $user->id);
            }
            $rows = $query->orderByDesc('ngay_dat')->limit(200)
                ->get(['id', 'ma', 'ngay_dat', 'ngay_hen_giao', 'tong_tien', 'trang_thai'])
                ->map(fn ($r) => (array) $r)->all();

            return [['Mã', 'Ngày đặt', 'Hẹn giao', 'Tổng tiền', 'Trạng thái'], $rows];
        }

        if ($table === 'ho_so_phat_sinh') {
            $query = DB::table('ho_so_phat_sinh as h')->leftJoin('lenh as l', 'l.id', '=', 'h.lenh_id')
                ->where('h.deleted', 0)->whereBetween('h.ngay_tiep_nhan', [$start, $end]);
            $this->applySnapshotScope($query, $snapshot, ['lenh' => 'h.lenh_id', 'don_hang' => 'l.don_hang_id', 'nhan_vien' => 'h.nguoi_phu_trach_id']);
            $rows = $query->orderByDesc('h.id')->limit(200)
                ->get(['h.id', 'h.ma', 'h.tieu_de', 'h.loai', 'h.ngay_tiep_nhan', 'h.chi_phi_thuc_te', 'h.trang_thai'])
                ->map(fn ($r) => (array) $r)->all();

            return [['Mã', 'Tiêu đề', 'Loại', 'Ngày tiếp nhận', 'Chi phí thực tế', 'Trạng thái'], $rows];
        }

        if ($table === 'lenh_nhu_cau') {
            $query = DB::table('lenh_nhu_cau as nc')->join('lenh as l', 'l.id', '=', 'nc.lenh_id')
                ->where('nc.deleted', 0)->whereBetween('l.ngay_bat_dau', [$start, $end]);
            if ($snapshot->doi_tuong === 'LENH') {
                $query->where('nc.lenh_id', $snapshot->doi_tuong_id);
            } elseif ($snapshot->doi_tuong === 'DON_HANG') {
                $query->where('l.don_hang_id', $snapshot->doi_tuong_id);
            }
            $rows = $query->orderByDesc('nc.id')->limit(200)
                ->get(['nc.id', 'l.ma as lenh_ma', 'nc.so_luong_phan_bo', 'nc.so_luong_da_nhan', 'nc.so_luong_da_giao'])
                ->map(fn ($r) => (array) $r)->all();

            return [['Lệnh', 'SL phân bổ', 'Đã nhận', 'Đã giao'], $rows];
        }

        $query = DB::table('lenh as l')->where('l.deleted', 0)->whereBetween('l.ngay_bat_dau', [$start, $end]);
        if ($snapshot->doi_tuong === 'LENH') {
            $query->where('l.id', $snapshot->doi_tuong_id);
        } elseif ($snapshot->doi_tuong === 'DON_HANG') {
            $query->where('l.don_hang_id', $snapshot->doi_tuong_id);
        }
        if ($user->vai_tro_chinh === 'SALE' && ! $user->isAdmin()) {
            $query->join('don_hang as d', 'd.id', '=', 'l.don_hang_id')->where('d.nguoi_phu_trach_id', $user->id);
        }
        $rows = $query->orderByDesc('l.id')->limit(200)
            ->get(['l.id', 'l.ma', 'l.muc_dich', 'l.ngay_bat_dau', 'l.ngay_cam_ket', 'l.trang_thai'])
            ->map(fn ($r) => (array) $r)->all();

        return [['Mã', 'Mục đích', 'Bắt đầu', 'Cam kết', 'Trạng thái'], $rows];
    }

    protected function applySnapshotScope($query, object $snapshot, array $columns): void
    {
        if ($snapshot->doi_tuong === 'LENH' && isset($columns['lenh'])) {
            $query->where($columns['lenh'], $snapshot->doi_tuong_id);
        } elseif ($snapshot->doi_tuong === 'DON_HANG' && isset($columns['don_hang'])) {
            $query->where($columns['don_hang'], $snapshot->doi_tuong_id);
        } elseif ($snapshot->doi_tuong === 'NHAN_VIEN' && isset($columns['nhan_vien'])) {
            $query->where($columns['nhan_vien'], $snapshot->doi_tuong_id);
        } elseif ($snapshot->doi_tuong === 'NHOM' && isset($columns['nhom'])) {
            $query->where($columns['nhom'], $snapshot->doi_tuong_ten);
        } elseif ($snapshot->doi_tuong === 'CONG_DOAN' && isset($columns['cong_doan'])) {
            $query->where($columns['cong_doan'], $snapshot->doi_tuong_ten);
        }
    }

    protected function allowedScopes(object $user): array
    {
        if ($user->isAdmin() || in_array($user->vai_tro_chinh, ['QUAN_LY', 'KE_TOAN'], true)) {
            return self::SCOPES;
        }

        return match ($user->vai_tro_chinh) {
            'SALE' => ['DON_HANG'],
            'XUONG' => ['NHOM', 'CONG_DOAN', 'LENH'],
            'KHO', 'THU_MUA' => ['XUONG', 'LENH'],
            default => ['XUONG', 'NHOM', 'CONG_DOAN', 'LENH'],
        };
    }

    protected function syncDrilldownReference(int $widgetId, array $payload, ?object $definition, object $user): void
    {
        DB::table('drilldown_reference')->where('widget_definition_id', $widgetId)->where('deleted', 0)
            ->update(['deleted' => 1, 'updated_date' => now(), 'updated_user' => $user->id]);

        if (! $payload['bang_drilldown']) {
            return;
        }

        DB::table('drilldown_reference')->insert([
            'widget_definition_id' => $widgetId,
            'kpi_snapshot_id' => null,
            'nhan' => $payload['ten'],
            'bang_nguon' => $payload['bang_drilldown'],
            'nguon_id' => null,
            'pham_vi' => $definition->pham_vi ?? null,
            'quyen_module' => $payload['quyen_drilldown'],
            'vai_tro' => $payload['vai_tro_drilldown'],
            'duong_dan' => '/phan-tich',
            'trang_thai' => 'HOAT_DONG',
            'deleted' => 0,
            'created_date' => now(),
            'created_user' => $user->id,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
    }

    protected function alertOrFail(int $id): object
    {
        $alert = DB::table('alert')->where('id', $id)->where('deleted', 0)->first();
        if (! $alert) {
            throw ValidationException::withMessages(['id' => 'Cảnh báo không tồn tại.']);
        }

        return $alert;
    }

    protected function breached($value, $threshold, ?string $direction): bool
    {
        if ($value === null || $threshold === null) {
            return false;
        }

        return $direction === 'CAO_XAU' ? (float) $value > (float) $threshold : (float) $value < (float) $threshold;
    }

    protected function valueText($value, ?string $unit): string
    {
        if ($value === null) {
            return 'Thiếu dữ liệu';
        }

        return rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',')
            .($unit ? ' '.$unit : '');
    }

    protected function decodeJson($value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value) && trim($value) !== '') {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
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
}
