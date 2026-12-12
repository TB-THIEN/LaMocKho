<?php

namespace App\Services;

use App\Support\Lamoc;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PdmService
{
    /**
     * Danh sách phiên bản kỹ thuật kèm sản phẩm/biến thể và số dòng định mức.
     */
    public function versions(array $filters = []): array
    {
        $query = DB::table('phien_ban as pb')
            ->leftJoin('bien_the as bt', 'pb.bien_the_id', '=', 'bt.id')
            ->leftJoin('san_pham as sp', 'bt.san_pham_id', '=', 'sp.id')
            ->where('pb.deleted', 0)
            ->select('pb.*')
            ->addSelect([
                'bt.ma as bien_the_ma',
                'bt.ten as bien_the_ten',
                'bt.kich_thuoc',
                'bt.vat_lieu',
                'sp.ma as san_pham_ma',
                'sp.ten as san_pham_ten',
            ])
            ->selectSub(
                DB::table('cau_tao')->selectRaw('count(*)')->whereColumn('cau_tao.phien_ban_id', 'pb.id')->where('cau_tao.deleted', 0),
                'so_cau_tao'
            )
            ->selectSub(
                DB::table('dinh_muc_nvl')->selectRaw('count(*)')->whereColumn('dinh_muc_nvl.phien_ban_id', 'pb.id')->where('dinh_muc_nvl.deleted', 0),
                'so_bom'
            )
            ->selectSub(
                DB::table('dinh_muc_cong')->selectRaw('count(*)')->whereColumn('dinh_muc_cong.phien_ban_id', 'pb.id')->where('dinh_muc_cong.deleted', 0),
                'so_cong'
            );

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('pb.ma', 'like', '%'.$q.'%')
                    ->orWhere('pb.ten', 'like', '%'.$q.'%')
                    ->orWhere('bt.ma', 'like', '%'.$q.'%')
                    ->orWhere('bt.ten', 'like', '%'.$q.'%')
                    ->orWhere('sp.ma', 'like', '%'.$q.'%')
                    ->orWhere('sp.ten', 'like', '%'.$q.'%');
            });
        }
        if (! empty($filters['trang_thai'])) {
            $query->where('pb.trang_thai', $filters['trang_thai']);
        }
        if (! empty($filters['san_pham_id'])) {
            $query->where('bt.san_pham_id', (int) $filters['san_pham_id']);
        }
        if (! empty($filters['bien_the_id'])) {
            $query->where('pb.bien_the_id', (int) $filters['bien_the_id']);
        }
        if (! empty($filters['ids']) && is_array($filters['ids'])) {
            $query->whereIn('pb.id', array_map('intval', $filters['ids']));
        }

        $limit = min(200, max(1, (int) ($filters['limit'] ?? 100)));

        $rows = $query->orderByDesc('pb.updated_date')->orderByDesc('pb.id')->limit($limit)->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        return [
            'rows' => $rows,
            'total' => $query->count(),
        ];
    }

    public function stats(): array
    {
        $byStatus = DB::table('phien_ban')
            ->where('deleted', 0)
            ->selectRaw('trang_thai, count(*) as so_luong')
            ->groupBy('trang_thai')
            ->pluck('so_luong', 'trang_thai')
            ->all();

        return [
            'tong_phien_ban' => array_sum($byStatus),
            'theo_trang_thai' => $byStatus,
            'san_pham' => DB::table('san_pham')->where('deleted', 0)->count(),
            'bien_the' => DB::table('bien_the')->where('deleted', 0)->count(),
            'bom_dong' => DB::table('dinh_muc_nvl')->where('deleted', 0)->count(),
            'cong_dong' => DB::table('dinh_muc_cong')->where('deleted', 0)->count(),
        ];
    }

    /**
     * Toàn bộ không gian làm việc của một phiên bản.
     */
    public function workspace(int $id): array
    {
        $version = DB::table('phien_ban as pb')
            ->leftJoin('bien_the as bt', 'pb.bien_the_id', '=', 'bt.id')
            ->leftJoin('san_pham as sp', 'bt.san_pham_id', '=', 'sp.id')
            ->where('pb.id', $id)
            ->where('pb.deleted', 0)
            ->select('pb.*')
            ->addSelect([
                'bt.ma as bien_the_ma',
                'bt.ten as bien_the_ten',
                'bt.kich_thuoc',
                'bt.vat_lieu',
                'bt.mau_sac',
                'sp.ma as san_pham_ma',
                'sp.ten as san_pham_ten',
                'sp.nhom as san_pham_nhom',
            ])
            ->first();

        abort_if(! $version, 404, 'Không tìm thấy phiên bản kỹ thuật.');
        $version = (array) $version;

        $components = DB::table('cau_tao as c')
            ->leftJoin('quy_cach as q', 'c.quy_cach_id', '=', 'q.id')
            ->where('c.phien_ban_id', $id)
            ->where('c.deleted', 0)
            ->select('c.*', 'q.ma as quy_cach_ma', 'q.ten as quy_cach_ten')
            ->orderBy('c.so_thu_tu')
            ->orderBy('c.id')
            ->get()->map(fn ($r) => (array) $r)->all();

        $bom = DB::table('dinh_muc_nvl as d')
            ->leftJoin('vat_tu as v', 'd.vat_tu_id', '=', 'v.id')
            ->leftJoin('quy_cach as q', 'd.quy_cach_id', '=', 'q.id')
            ->where('d.phien_ban_id', $id)
            ->where('d.deleted', 0)
            ->select('d.*', 'v.ma as vat_tu_ma', 'v.ten as vat_tu_ten', 'v.don_vi_tinh as vat_tu_dvt', 'q.ma as quy_cach_ma', 'q.ten as quy_cach_ten')
            ->orderBy('d.id')
            ->get()->map(fn ($r) => (array) $r)->all();

        $labor = DB::table('dinh_muc_cong')
            ->where('phien_ban_id', $id)
            ->where('deleted', 0)
            ->orderBy('so_thu_tu')
            ->orderBy('id')
            ->get()->map(fn ($r) => (array) $r)->all();

        $cost = $this->cost($version, $bom, $labor);
        $history = DB::table('phien_ban as pb')
            ->where('pb.bien_the_id', $version['bien_the_id'])
            ->where('pb.deleted', 0)
            ->select('pb.id', 'pb.ma', 'pb.ten', 'pb.phien_ban_so', 'pb.trang_thai', 'pb.ngay_duyet', 'pb.updated_date')
            ->orderByDesc('pb.id')
            ->get()->map(fn ($r) => (array) $r)->all();

        $previousApproved = DB::table('phien_ban')
            ->where('bien_the_id', $version['bien_the_id'])
            ->where('trang_thai', 'DA_DUYET')
            ->where('deleted', 0)
            ->where('id', '<', $id)
            ->orderByDesc('id')
            ->first();

        $validation = $this->validationErrors($version, $components, $bom, $labor);
        $canEdit = $version['trang_thai'] !== 'DA_DUYET' && ! (int) $version['khoa_snapshot'];

        return [
            'version' => $version,
            'components' => $components,
            'bom' => $bom,
            'labor' => $labor,
            'cost' => $cost,
            'history' => $history,
            'previous_approved' => $previousApproved ? (array) $previousApproved : null,
            'validation_errors' => $validation,
            'can_edit' => $canEdit,
            'can_approve' => $validation === [] && $version['trang_thai'] !== 'DA_DUYET',
        ];
    }

    protected function cost(array $version, array $bom, array $labor): array
    {
        $batch = max(0.001, (float) ($version['so_luong_lo'] ?? 1));
        $materialUnit = 0.0;
        $materialBatch = 0.0;
        $missingMaterialPrice = 0;

        foreach ($bom as $line) {
            $loss = 1 + ((float) $line['hao_hut_pct'] / 100);
            $unitQty = (float) $line['so_luong_moi_chiec'] + ((float) $line['so_luong_moi_lo'] / $batch);
            $batchQty = ((float) $line['so_luong_moi_chiec'] * $batch) + (float) $line['so_luong_moi_lo'];
            $price = (float) $line['don_gia'];
            if ($price <= 0) {
                $missingMaterialPrice++;
            }
            $materialUnit += $unitQty * $loss * $price;
            $materialBatch += $batchQty * $loss * $price;
        }

        $laborUnit = 0.0;
        $laborBatch = 0.0;
        $missingLaborPrice = 0;
        $totalHoursUnit = 0.0;
        $totalHoursBatch = 0.0;

        foreach ($labor as $line) {
            $hoursUnit = (float) $line['gio_moi_chiec'] + ((float) $line['gio_moi_lo'] / $batch);
            $hoursBatch = ((float) $line['gio_moi_chiec'] * $batch) + (float) $line['gio_moi_lo'];
            $price = (float) $line['don_gia_gio'];
            if ($price <= 0) {
                $missingLaborPrice++;
            }
            $totalHoursUnit += $hoursUnit;
            $totalHoursBatch += $hoursBatch;
            $laborUnit += $hoursUnit * $price;
            $laborBatch += $hoursBatch * $price;
        }

        return [
            'so_luong_lo' => $batch,
            'chi_phi_nvl_don_vi' => round($materialUnit, 2),
            'chi_phi_nvl_lo' => round($materialBatch, 2),
            'chi_phi_cong_don_vi' => round($laborUnit, 2),
            'chi_phi_cong_lo' => round($laborBatch, 2),
            'tong_don_vi' => round($materialUnit + $laborUnit, 2),
            'tong_lo' => round($materialBatch + $laborBatch, 2),
            'gio_don_vi' => round($totalHoursUnit, 3),
            'gio_lo' => round($totalHoursBatch, 3),
            'thieu_gia_nvl' => $missingMaterialPrice,
            'thieu_gia_cong' => $missingLaborPrice,
        ];
    }

    protected function validationErrors(array $version, array $components, array $bom, array $labor): array
    {
        $errors = [];
        if ($components === []) {
            $errors[] = 'Chưa có cấu tạo/cấu kiện.';
        }
        if ($bom === []) {
            $errors[] = 'Chưa có định mức nguyên vật liệu (BOM).';
        }
        if ($labor === []) {
            $errors[] = 'Chưa có định mức công theo nhóm thợ.';
        }

        foreach ($bom as $line) {
            $batch = max(0.001, (float) ($version['so_luong_lo'] ?? 1));
            $qty = (float) $line['so_luong_moi_chiec'] + ((float) $line['so_luong_moi_lo'] / $batch);
            if (! $line['vat_tu_id']) {
                $errors[] = 'Có dòng BOM chưa chọn vật tư.';
            }
            if ($qty <= 0) {
                $errors[] = 'Có dòng BOM chưa có số lượng trên mỗi chiếc.';
            }
        }

        foreach ($labor as $line) {
            $batch = max(0.001, (float) ($version['so_luong_lo'] ?? 1));
            $hours = (float) $line['gio_moi_chiec'] + ((float) $line['gio_moi_lo'] / $batch);
            if ($hours <= 0) {
                $errors[] = 'Có dòng định mức công chưa có giờ trên mỗi chiếc.';
            }
        }

        return array_values(array_unique($errors));
    }

    public function create(array $data, object $user): array
    {
        $variantId = (int) ($data['bien_the_id'] ?? 0);
        $variant = DB::table('bien_the')->where('id', $variantId)->where('deleted', 0)->first();
        if (! $variant) {
            throw ValidationException::withMessages(['bien_the_id' => 'Biến thể không tồn tại.']);
        }

        $cloneId = ! empty($data['chep_tu_id']) ? (int) $data['chep_tu_id'] : null;
        $clone = null;
        if ($cloneId) {
            $clone = DB::table('phien_ban')->where('id', $cloneId)->where('deleted', 0)->first();
            if (! $clone) {
                throw ValidationException::withMessages(['chep_tu_id' => 'Phiên bản nguồn không tồn tại.']);
            }
            if ((int) $clone->bien_the_id !== $variantId) {
                throw ValidationException::withMessages(['chep_tu_id' => 'Chỉ có thể sao chép phiên bản của cùng biến thể.']);
            }
        }

        $existing = DB::table('phien_ban')->where('bien_the_id', $variantId)->pluck('ma')->all();
        $number = count($existing) + 1;
        do {
            $code = mb_substr($variant->ma, 0, 70).'-V'.$number;
            $number++;
        } while (in_array($code, $existing, true));

        $id = DB::table('phien_ban')->insertGetId([
            'bien_the_id' => $variantId,
            'ma' => $code,
            'ten' => trim((string) ($data['ten'] ?? '')) ?: ($variant->ten.' · '.$code),
            'phien_ban_so' => 'V'.(count($existing) + 1),
            'so_luong_lo' => max(0.001, (float) ($data['so_luong_lo'] ?? 1)),
            'trang_thai' => 'NHAP',
            'tieu_chuan_chat_luong' => $data['tieu_chuan_chat_luong'] ?? null,
            'dung_sai' => $data['dung_sai'] ?? null,
            'ban_ve' => $data['ban_ve'] ?? null,
            'ly_do_thay_doi' => $data['ly_do_thay_doi'] ?? ($clone ? 'Sao chép từ '.$clone->ma : null),
            'khoa_snapshot' => 0,
            'ghi_chu' => $data['ghi_chu'] ?? null,
            'deleted' => 0,
            'created_date' => now(),
            'created_user' => $user->id,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);

        if ($clone) {
            $this->copyLines((int) $clone->id, (int) $id, $user);
        }

        Lamoc::log($user, 'THEM', 'phien_ban', $id, ['ma' => $code, 'chep_tu' => $clone?->ma]);

        return $this->workspace((int) $id);
    }

    public function clone(int $id, object $user, ?string $reason = null): array
    {
        $source = DB::table('phien_ban')->where('id', $id)->where('deleted', 0)->first();
        abort_if(! $source, 404, 'Không tìm thấy phiên bản nguồn.');

        return $this->create([
            'bien_the_id' => $source->bien_the_id,
            'chep_tu_id' => $id,
            'so_luong_lo' => $source->so_luong_lo,
            'ten' => $source->ten,
            'tieu_chuan_chat_luong' => $source->tieu_chuan_chat_luong,
            'dung_sai' => $source->dung_sai,
            'ban_ve' => $source->ban_ve,
            'ly_do_thay_doi' => $reason ?: ('Sao chép từ '.$source->ma),
        ], $user);
    }

    protected function copyLines(int $from, int $to, object $user): void
    {
        $components = DB::table('cau_tao')->where('phien_ban_id', $from)->where('deleted', 0)->get();
        foreach ($components as $line) {
            DB::table('cau_tao')->insert([
                'phien_ban_id' => $to,
                'so_thu_tu' => $line->so_thu_tu ?? 0,
                'ten_chi_tiet' => $line->ten_chi_tiet,
                'so_luong' => $line->so_luong,
                'kich_thuoc' => $line->kich_thuoc,
                'dung_sai' => $line->dung_sai ?? null,
                'quy_cach_id' => $line->quy_cach_id,
                'cach_lien_ket' => $line->cach_lien_ket,
                'ghi_chu' => $line->ghi_chu,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
        }

        $bom = DB::table('dinh_muc_nvl')->where('phien_ban_id', $from)->where('deleted', 0)->get();
        foreach ($bom as $line) {
            DB::table('dinh_muc_nvl')->insert([
                'phien_ban_id' => $to,
                'vat_tu_id' => $line->vat_tu_id,
                'quy_cach_id' => $line->quy_cach_id,
                'don_vi_tinh' => $line->don_vi_tinh ?? null,
                'so_luong_moi_chiec' => $line->so_luong_moi_chiec,
                'so_luong_moi_lo' => $line->so_luong_moi_lo,
                'hao_hut_pct' => $line->hao_hut_pct,
                'don_gia' => $line->don_gia,
                'ghi_chu' => $line->ghi_chu,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
        }

        $labor = DB::table('dinh_muc_cong')->where('phien_ban_id', $from)->where('deleted', 0)->get();
        foreach ($labor as $line) {
            DB::table('dinh_muc_cong')->insert([
                'phien_ban_id' => $to,
                'so_thu_tu' => $line->so_thu_tu ?? 0,
                'nhom_tho' => $line->nhom_tho,
                'cong_doan' => $line->cong_doan,
                'gio_moi_chiec' => $line->gio_moi_chiec,
                'gio_moi_lo' => $line->gio_moi_lo,
                'thoi_gian_cho_phut' => $line->thoi_gian_cho_phut ?? 0,
                'don_gia_gio' => $line->don_gia_gio,
                'ghi_chu' => $line->ghi_chu,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);
        }
    }

    public function updateHeader(int $id, array $data, object $user): array
    {
        $version = DB::table('phien_ban')->where('id', $id)->where('deleted', 0)->first();
        abort_if(! $version, 404, 'Không tìm thấy phiên bản kỹ thuật.');

        if ($version->trang_thai === 'DA_DUYET' || (int) $version->khoa_snapshot === 1) {
            throw ValidationException::withMessages([
                'version' => 'Phiên bản đã duyệt là bất biến. Hãy tạo phiên bản mới để thay đổi định mức.',
            ]);
        }

        $values = [];
        foreach (['ten', 'tieu_chuan_chat_luong', 'dung_sai', 'ban_ve', 'ly_do_thay_doi', 'ghi_chu'] as $key) {
            if (array_key_exists($key, $data)) {
                $values[$key] = $data[$key] === '' ? null : $data[$key];
            }
        }
        if (array_key_exists('so_luong_lo', $data)) {
            $values['so_luong_lo'] = max(0.001, (float) $data['so_luong_lo']);
        }

        if ($values !== []) {
            $values['updated_date'] = now();
            $values['updated_user'] = $user->id;
            DB::table('phien_ban')->where('id', $id)->update($values);
            Lamoc::log($user, 'SUA', 'phien_ban', $id, $values);
        }

        return $this->workspace($id);
    }

    public function submit(int $id, object $user): array
    {
        $version = DB::table('phien_ban')->where('id', $id)->where('deleted', 0)->first();
        abort_if(! $version, 404, 'Không tìm thấy phiên bản kỹ thuật.');
        if ($version->trang_thai === 'DA_DUYET') {
            throw ValidationException::withMessages(['version' => 'Phiên bản đã duyệt không cần trình lại.']);
        }

        $workspace = $this->workspace($id);
        if ($workspace['validation_errors'] !== []) {
            throw ValidationException::withMessages(['version' => $workspace['validation_errors']]);
        }

        DB::table('phien_ban')->where('id', $id)->update([
            'trang_thai' => 'CHO_DUYET',
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'TRINH_DUYET', 'phien_ban', $id);

        return $this->workspace($id);
    }

    public function approve(int $id, object $user, ?string $note = null): array
    {
        $version = DB::table('phien_ban')->where('id', $id)->where('deleted', 0)->first();
        abort_if(! $version, 404, 'Không tìm thấy phiên bản kỹ thuật.');
        if ($version->trang_thai === 'DA_DUYET') {
            throw ValidationException::withMessages(['version' => 'Phiên bản này đã được duyệt.']);
        }

        $workspace = $this->workspace($id);
        if ($workspace['validation_errors'] !== []) {
            throw ValidationException::withMessages(['version' => $workspace['validation_errors']]);
        }
        if (trim((string) $version->tieu_chuan_chat_luong) === '') {
            throw ValidationException::withMessages([
                'tieu_chuan_chat_luong' => 'Cần ghi tiêu chuẩn chất lượng trước khi duyệt phiên bản.',
            ]);
        }

        DB::table('phien_ban')->where('id', $id)->update([
            'trang_thai' => 'DA_DUYET',
            'khoa_snapshot' => 1,
            'ngay_duyet' => now(),
            'nguoi_duyet_id' => $user->id,
            'ghi_chu' => $note ?: $version->ghi_chu,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'DUYET', 'phien_ban', $id, ['ghi_chu' => $note]);

        return $this->workspace($id);
    }

    public function reject(int $id, object $user, string $reason): array
    {
        $version = DB::table('phien_ban')->where('id', $id)->where('deleted', 0)->first();
        abort_if(! $version, 404, 'Không tìm thấy phiên bản kỹ thuật.');
        if ($version->trang_thai === 'DA_DUYET') {
            throw ValidationException::withMessages(['version' => 'Không thể từ chối phiên bản đã duyệt.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['ly_do' => 'Cần ghi lý do từ chối.']);
        }

        DB::table('phien_ban')->where('id', $id)->update([
            'trang_thai' => 'TU_CHOI',
            'khoa_snapshot' => 0,
            'ly_do_thay_doi' => $reason,
            'ghi_chu' => $reason,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'TU_CHOI', 'phien_ban', $id, ['ly_do' => $reason]);

        return $this->workspace($id);
    }

    public function compare(int $id, int $otherId): array
    {
        $left = $this->workspace($id);
        $right = $this->workspace($otherId);

        $leftBom = collect($left['bom'])->keyBy(fn ($row) => ($row['vat_tu_id'] ?? 0).'|'.($row['quy_cach_id'] ?? 0));
        $rightBom = collect($right['bom'])->keyBy(fn ($row) => ($row['vat_tu_id'] ?? 0).'|'.($row['quy_cach_id'] ?? 0));
        $bomKeys = $leftBom->keys()->merge($rightBom->keys())->unique()->values();

        $bomRows = $bomKeys->map(function ($key) use ($leftBom, $rightBom) {
            $a = $leftBom->get($key);
            $b = $rightBom->get($key);
            $name = $a['vat_tu_ten'] ?? $b['vat_tu_ten'] ?? null;
            $code = $a['vat_tu_ma'] ?? $b['vat_tu_ma'] ?? null;
            $qtyA = (float) ($a['so_luong_moi_chiec'] ?? 0);
            $qtyB = (float) ($b['so_luong_moi_chiec'] ?? 0);

            return [
                'vat_tu' => trim(($code ? $code.' · ' : '').($name ?: '—')),
                'quy_cach' => $a['quy_cach_ten'] ?? $b['quy_cach_ten'] ?? null,
                'so_luong_a' => $qtyA,
                'so_luong_b' => $qtyB,
                'chenh_lech' => round($qtyB - $qtyA, 4),
                'don_gia_a' => (float) ($a['don_gia'] ?? 0),
                'don_gia_b' => (float) ($b['don_gia'] ?? 0),
            ];
        })->values()->all();

        $leftLabor = collect($left['labor'])->keyBy(fn ($row) => $row['nhom_tho'].'|'.mb_strtolower((string) $row['cong_doan']));
        $rightLabor = collect($right['labor'])->keyBy(fn ($row) => $row['nhom_tho'].'|'.mb_strtolower((string) $row['cong_doan']));
        $laborKeys = $leftLabor->keys()->merge($rightLabor->keys())->unique()->values();
        $laborRows = $laborKeys->map(function ($key) use ($leftLabor, $rightLabor) {
            $a = $leftLabor->get($key);
            $b = $rightLabor->get($key);

            return [
                'nhom_tho' => $a['nhom_tho'] ?? $b['nhom_tho'] ?? null,
                'cong_doan' => $a['cong_doan'] ?? $b['cong_doan'] ?? null,
                'gio_a' => (float) ($a['gio_moi_chiec'] ?? 0),
                'gio_b' => (float) ($b['gio_moi_chiec'] ?? 0),
                'chenh_lech' => round((float) ($b['gio_moi_chiec'] ?? 0) - (float) ($a['gio_moi_chiec'] ?? 0), 4),
            ];
        })->values()->all();

        return [
            'left' => [
                'id' => $left['version']['id'],
                'ma' => $left['version']['ma'],
                'ten' => $left['version']['ten'],
                'trang_thai' => $left['version']['trang_thai'],
                'cost' => $left['cost'],
            ],
            'right' => [
                'id' => $right['version']['id'],
                'ma' => $right['version']['ma'],
                'ten' => $right['version']['ten'],
                'trang_thai' => $right['version']['trang_thai'],
                'cost' => $right['cost'],
            ],
            'bom' => $bomRows,
            'labor' => $laborRows,
        ];
    }
}
