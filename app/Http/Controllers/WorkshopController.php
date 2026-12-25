<?php

namespace App\Http\Controllers;

use App\Models\WorkshopLine;
use App\Services\WarehouseService;
use App\Services\WoodEstimate;
use App\Services\WorkshopProduction as Production;
use App\Services\WorkshopSettlement;
use App\Support\Lamoc;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class WorkshopController extends Controller
{
    private const SALE = ['SALE', 'QUAN_LY', 'ADMIN'];

    private const STOCK = ['KHO', 'QUAN_LY', 'ADMIN'];

    private const READ = ['SALE', 'QUAN_LY', 'ADMIN', 'XUONG', 'KHO', 'KE_TOAN'];

    public function __construct(private Production $production, private WarehouseService $warehouse) {}

    private function actor(array $roles = self::READ): object
    {
        $user = auth()->user();
        abort_unless(in_array($user->vai_tro_chinh, $roles, true), 403, 'Bạn không có quyền thực hiện thao tác này.');

        return $user;
    }

    private function employee(): ?int
    {
        $id = auth()->user()->nhan_vien_id;

        return $id && DB::table('nhan_vien')->where('id', $id)->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')->exists() ? (int) $id : null;
    }

    private function assigned(WorkshopLine $line, ?int $employee): bool
    {
        return $employee && collect($line->phan_cong['tasks'] ?? [])->contains('id', $employee);
    }

    public function board(WoodEstimate $calculator): array
    {
        $role = $this->actor()->vai_tro_chinh;
        $worker = $role === 'XUONG';
        $employee = $worker ? $this->employee() : null;
        $lots = $worker ? [] : $this->production->lots();
        $orders = DB::table('don_hang as d')->join('khach_hang as k', 'd.khach_hang_id', '=', 'k.id')
            ->where('d.deleted', 0)->where('d.phien_ban_quy_trinh', 'XUONG')->orderBy('d.ngay_hen_giao')->orderByDesc('d.id')
            ->get(['d.id', 'd.ma', 'd.ngay_hen_giao as due', 'd.trang_thai as status', 'k.ten as customer', 'k.id as customer_id', 'd.tong_tien as total']);
        $lines = WorkshopLine::whereIn('don_hang_id', $orders->pluck('id'))->orderBy('id')->get();
        if ($worker) {
            $lines = $lines->filter(fn ($line) => $this->assigned($line, $employee));
            $orders = $orders->whereIn('id', $lines->pluck('don_hang_id'))->values();
        }
        $history = DB::table('xuong_dot as x')->whereIn('xuong_dong_id', $lines->pluck('id'))->leftJoin('tai_khoan as t', 't.id', '=', 'x.nguoi_ghi_id')->orderBy('x.id')->get(['x.*', 't.ho_ten as recorder'])->groupBy('xuong_dong_id');
        $jobs = DB::table('lenh')->whereIn('id', $lines->pluck('lenh_id'))->pluck('ma', 'id');
        $slips = DB::table('giao_hang_don_hang')->whereIn('don_hang_id', $orders->pluck('id'))->where('deleted', 0)->get()->keyBy('don_hang_id');
        $byOrder = $lines->groupBy('don_hang_id');
        foreach ($orders as $order) {
            $required = [];
            $order->lines = [];
            if ($worker) {
                unset($order->total, $order->customer_id, $order->customer);
            } else {
                $order->slip = $slips->get($order->id);
            }
            $items = $byOrder->get($order->id, collect());
            $canPrice = ! $worker && $role !== 'KHO' && $items->every(fn ($l) => $l->dat == $l->mau['qty']);
            foreach ($items as $line) {
                $events = $history->get($line->id, collect());
                $p = $this->production->progress($line, $events);
                $m = $line->mau;
                $m['image'] = ! empty($m['image']) ? url("xuong/file/$line->id/image") : (! empty($m['photo']) ? asset('assets/mau/'.basename($m['photo'])) : null);
                $m['drawing'] = ! empty($m['drawing']) ? url("xuong/file/$line->id/drawing") : null;
                $a = $line->phan_cong;
                $e = $line->du_toan;
                $row = ['id' => $line->id, 'm' => $m, 'job' => $jobs->get($line->lenh_id), 'issued' => $a['issued'] ?? null, 'dat' => $line->dat,
                    'warnings' => $a ? [] : $this->production->warnings($e, $lots, $required), 'steps' => $p['steps'], 'qc' => $p['qc']];
                if ($worker) {
                    $row['m'] = Arr::only($m, ['image', 'drawing', 'pieces', 'name', 'qty', 'x', 'y', 'z', 'color', 'shade']);
                    $row['steps'] = collect($p['steps'])->where('id', $employee)->all();
                } else {
                    $row += ['history' => $events, 'actual' => $p['actual'], 'estimate' => $e, 'returned' => $a['returned'] ?? null];
                    $row['extra'] = $a['extra'] ?? [];
                    $row['shortfall'] = $this->production->shortfall($line, $p['actual']);
                    if ($row['shortfall']) {
                        $row['warnings'][] = 'Cần kho xuất bổ sung theo thực dùng.';
                    }
                    if ($canPrice) {
                        $row['rates'] = $a['rates'];
                        $row['price'] = $line->gia ?? $calculator->price($e, $p['actual'], $a + ['transport' => 0, 'other' => 0], $m['qty']);
                    }
                }
                $order->lines[] = $row;
            }
        }

        return ['orders' => $orders, 'role' => $role, 'linked' => (bool) $employee, 'steps' => Production::STEPS, 'today' => today()->toDateString(),
            'workers' => $worker ? [] : DB::table('nhan_vien')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')->get(['id', 'ten', 'nhom_tho']),
            'methods' => config('order_flow.delivery_methods'), 'colors' => config('lamoc.option_sets.color'), 'lots' => $worker ? [] : array_values($lots)];
    }

    public function catalog(): array
    {
        $this->actor(self::SALE);
        $meta = json_decode(file_get_contents(resource_path('catalog.json')), true);
        $photos = array_flip($meta['photos']);
        $templates = [];
        foreach (WorkshopLine::whereNotNull('lenh_id')->latest('id')->get(['mau']) as $row) {
            $s = $row->mau;
            if (! empty($s['product'])) {
                $templates[$s['product']] ??= Arr::only($s, ['x', 'y', 'z', 'pieces', 'kerf', 'coats', 'loss', 'coverage']);
            }
        }
        $products = DB::table('san_pham')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')->orderBy('id')->get(['id', 'ma', 'ten', 'nhom']);
        foreach ($products as $p) {
            $p->mm = $meta['mm'][$p->ma] ?? null;
            $p->photo = isset($photos[$p->ma]) ? asset("assets/mau/$p->ma.webp") : null;
            $p->template = $templates[$p->id] ?? null;
        }

        return ['products' => $products, 'customers' => DB::table('khach_hang')->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')->orderBy('ten')->get(['id', 'ten', 'dien_thoai']),
            'references' => array_values($this->references()),
            'suppliers' => DB::table('gia_von_ncc')->where('deleted', 0)->get(['id', 'ma_hang', 'ten_hang', 'ten_ncc', 'quy_cach', 'chat_lieu', 'gia_von', 'nguon_file'])];
    }

    private function references(): array
    {
        return json_decode(file_get_contents(resource_path('supplier-samples.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    public function file(WorkshopLine $line, string $type)
    {
        if ($this->actor()->vai_tro_chinh === 'XUONG') {
            abort_unless($this->assigned($line, $this->employee()), 403);
        }
        $path = $line->mau[$type] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function stock(Request $request): array
    {
        $u = $this->actor(self::STOCK);
        $d = $request->validate(['name' => 'required|string|max:150', 'type' => 'required|in:wood,paint', 'price' => 'required|integer|min:1|max:10000000000',
            'qty' => $request->type === 'wood' ? 'required|integer|min:1|max:1000000' : 'required|numeric|decimal:0,2|min:0.01|max:1000000',
            'x' => 'required_if:type,wood|nullable|integer|between:1,100000', 'y' => 'required_if:type,wood|nullable|integer|between:1,100000', 'z' => 'required_if:type,wood|nullable|integer|between:1,100000']);

        return DB::transaction(function () use ($d, $u) {
            $wood = $d['type'] === 'wood';
            $attr = ['ten' => $d['name'], 'loai' => $wood ? 'GO' : 'SON', 'don_vi_tinh' => $wood ? 'TẤM' : 'LÍT'];
            $id = DB::table('vat_tu')->where($attr)->where('deleted', 0)->where('trang_thai', 'HOAT_DONG')->value('id');
            if (! $id) {
                $id = DB::table('vat_tu')->insertGetId($attr + ['ma' => Production::code('VT'), 'created_user' => $u->id, 'created_date' => now()]);
            }
            $dims = $wood ? ['dai_mm' => $d['x'], 'rong_mm' => $d['y'], 'day_mm' => $d['z']] : [];

            return $this->warehouse->receive($dims + ['vat_tu_id' => $id, 'so_luong' => $d['qty'], 'don_gia' => $d['price']], $u);
        });
    }

    private function samples(Request $request): array
    {
        $references = $this->references();
        $rules = ['lines' => 'required|array|list|min:1|max:30', 'lines.*.name' => 'required|string|max:150', 'lines.*.qty' => 'required|integer|between:1,5000',
            'lines.*.color' => ['required', Rule::in(array_keys(config('lamoc.option_sets.color')))], 'lines.*.shade' => 'nullable|string|max:100',
            'lines.*.product' => 'nullable|integer|exists:san_pham,id,deleted,0', 'lines.*.supplier' => 'nullable|integer|exists:gia_von_ncc,id,deleted,0',
            'lines.*.reference' => ['nullable', 'string', Rule::in(array_keys($references))],
            'lines.*.wood' => 'nullable|integer', 'lines.*.paint' => 'nullable|integer', 'lines.*.kerf' => 'nullable|numeric|between:0,100',
            'lines.*.coats' => 'nullable|integer|between:1,50', 'lines.*.coverage' => 'nullable|numeric|between:0.01,10000', 'lines.*.loss' => 'nullable|numeric|between:0,100',
            'lines.*.image' => 'nullable|image|mimes:jpg,png,webp|max:5120', 'lines.*.drawing' => 'nullable|file|mimes:jpg,png,webp,pdf|max:10240',
            'lines.*.pieces' => 'nullable|array|max:100', 'lines.*.pieces.*.name' => 'required|string|max:120', 'lines.*.pieces.*.n' => 'required|integer|between:1,5000'];
        foreach (['x', 'y', 'z'] as $axis) {
            $rules['lines.*.'.$axis] = 'required|integer|between:1,100000';
            $rules['lines.*.pieces.*.'.$axis] = 'required|numeric|between:0.1,100000';
        }
        $lines = $request->validate($rules)['lines'];
        $lots = $this->production->lots();
        $required = [];
        $out = [];
        foreach ($lines as $m) {
            if (! empty($m['reference'])) {
                $source = $references[$m['reference']];
                $m['source'] = $source['ten_ncc'].' · '.$source['ma_hang'];
            } elseif (! empty($m['supplier'])) {
                $source = DB::table('gia_von_ncc')->find($m['supplier']);
                $m['source'] = $source->ten_ncc.' · '.$source->ma_hang.' · '.$source->nguon_file;
            }
            $m['qty'] = (int) $m['qty'];
            $m['pieces'] = array_values($m['pieces'] ?? []);
            $e = $this->production->estimate($m, $lots);
            $out[] = ['m' => $m, 'estimate' => $e, 'warnings' => $this->production->warnings($e, $lots, $required)];
        }

        return $out;
    }

    public function estimate(Request $request): array
    {
        $this->actor(self::SALE);

        return array_map(fn ($r) => Arr::except($r, 'm'), $this->samples($request));
    }

    private function saveSample(array $row, int $order, ?WorkshopLine $line = null): void
    {
        $m = $row['m'];
        $meta = json_decode(file_get_contents(resource_path('catalog.json')), true);
        $code = DB::table('san_pham')->where('id', $m['product'] ?? 0)->value('ma');
        $m['photo'] = in_array($code, $meta['photos'], true) ? "$code.webp" : null;
        foreach (['image', 'drawing'] as $key) {
            $m[$key] = ! empty($m[$key]) ? $m[$key]->store('xuong', 'local') : ($line->mau[$key] ?? null);
            Production::check($m[$key] !== false, 'Không lưu được tệp.');
        }
        Production::check(! empty($m['image']) || ! empty($m['product']) || ! empty($m['source']), 'Cần ảnh cho mẫu khách gửi.');
        $fields = ['san_pham_id' => $m['product'] ?? null, 'so_luong' => $m['qty'], 'ghi_chu' => $m['name'], 'trang_thai' => 'CHO', 'phuong_an_cung_ung' => 'MAKE'];
        if ($line) {
            DB::table('don_hang_san_pham')->where('id', $line->dong_id)->update($fields);
        } else {
            $id = DB::table('don_hang_san_pham')->insertGetId($fields + ['don_hang_id' => $order, 'created_date' => now(), 'created_user' => auth()->id()]);
            $line = new WorkshopLine(['dong_id' => $id, 'don_hang_id' => $order]);
        }
        $line->fill(['mau' => $m, 'du_toan' => $row['estimate']])->save();
    }

    public function store(Request $request): array
    {
        $user = $this->actor(self::SALE);
        $data = $request->validate(['customer' => 'nullable|integer|exists:khach_hang,id,deleted,0', 'new_customer' => 'required_without:customer|nullable|string|max:150', 'phone' => 'nullable|string|max:30', 'due' => 'required|date_format:Y-m-d']);
        $samples = $this->samples($request);

        return DB::transaction(function () use ($user, $data, $samples) {
            $audit = ['created_user' => $user->id, 'created_date' => now()];
            $customer = $data['customer'] ?? DB::table('khach_hang')->insertGetId($audit + ['ten' => $data['new_customer'], 'dien_thoai' => $data['phone'] ?? null, 'ma' => Production::code('KH')]);
            $order = DB::table('don_hang')->insertGetId($audit + ['ma' => Production::code('DH'), 'khach_hang_id' => $customer, 'ngay_dat' => today(), 'ngay_hen_giao' => $data['due'], 'phien_ban_quy_trinh' => 'XUONG']);
            foreach ($samples as $row) {
                $this->saveSample($row, $order);
            }
            Lamoc::log($user, 'TAO_DON_XUONG', 'don_hang', $order);

            return ['id' => $order];
        });
    }

    public function process(Request $request, int $line, string $action, WorkshopSettlement $settlement): array
    {
        $user = $this->actor(match ($action) {
            'issue','return','supplement' => self::STOCK,'approve' => ['ADMIN', 'QUAN_LY'],default => self::SALE
        });

        $order = WorkshopLine::findOrFail($line)->don_hang_id;

        return DB::transaction(function () use ($request, $line, $order, $action, $user, $settlement) {
            abort_unless(DB::table('don_hang')->where('deleted', 0)->where('phien_ban_quy_trinh', 'XUONG')->lockForUpdate()->find($order), 404);
            $item = WorkshopLine::lockForUpdate()->findOrFail($line);
            $qty = ['qty' => 'required|integer|min:1', 'note' => 'nullable|string|max:255', 'events' => 'sometimes|integer|min:0'];
            switch ($action) {
                case 'edit':
                    Production::check(! $item->lenh_id, 'Dòng đã được duyệt.');
                    $this->saveSample($this->samples($request)[0], $item->don_hang_id, $item);
                    break;
                case 'approve':
                    $rules = ['workers' => 'required|array', 'workers.*' => 'nullable|integer', 'rates' => 'required|array:CHINH,PHU,SON', 'confirm' => 'accepted'];
                    foreach (['CHINH', 'PHU', 'SON'] as $group) {
                        $rules['rates.'.$group] = 'required|integer|min:1|max:100000000';
                    }
                    $this->production->approve($item, $request->validate($rules), $user);
                    break;
                case 'issue': $this->production->issue($item, $user);
                    break;
                case 'supplement':
                    $data = $request->validate(['extra' => 'required|array:wood,paint', 'extra.*' => 'required|numeric|min:0.01']);
                    $this->production->supplement($item, $user, $data['extra']);
                    break;
                case 'pass':
                    $data = $request->validate($qty + ['step' => 'required|string', 'hours' => 'required|numeric|decimal:0,2|between:0.01,9999', 'wood' => 'required|numeric|decimal:0,5|between:0,100000', 'paint' => 'required|numeric|decimal:0,3|between:0,100000']);
                    $this->production->report($item, $data, $user, false);
                    break;
                case 'qc': $this->production->report($item, $request->validate($qty + ['result' => 'required|in:DAT,KHONG_DAT']), $user, true);
                    break;
                case 'return': $settlement->reconcile($item, $request, $user);
                    break;
            }
            $item->save();
            Lamoc::log($user, 'XUONG_'.strtoupper($action), 'xuong_dong', $line);

            return ['id' => $item->don_hang_id];
        });
    }

    public function finish(Request $request, int $order, string $action, WorkshopSettlement $settlement): array
    {
        $user = $this->actor(self::SALE);

        return DB::transaction(function () use ($request, $order, $action, $user, $settlement) {
            $record = DB::table('don_hang')->where('phien_ban_quy_trinh', 'XUONG')->where('deleted', 0)->lockForUpdate()->find($order);
            abort_unless($record, 404);
            $lines = WorkshopLine::where('don_hang_id', $order)->lockForUpdate()->get();
            Production::check($lines->isNotEmpty() && $lines->every(fn ($l) => $l->dat == $l->mau['qty']), 'Cần hoàn tất và đạt QC tất cả dòng.');
            $settlement->finish($record, $lines, $request, $action, $user);
            Lamoc::log($user, 'XUONG_'.strtoupper($action), 'don_hang', $order);

            return ['id' => $order];
        });
    }
}
