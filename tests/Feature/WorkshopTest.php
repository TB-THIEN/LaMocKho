<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkshopLine;
use App\Services\FinanceService;
use App\Services\WorkshopProduction;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkshopTest extends TestCase
{
    use DatabaseMigrations;

    protected function beforeRefreshingDatabase(): void
    {
        if (! in_array(DB::connection()->getDatabaseName(), [':memory:', 'lamoc_test_automated_2412'], true)) {
            throw new \RuntimeException('Chỉ chạy trên cơ sở dữ liệu kiểm thử riêng.');
        }
    }

    private User $admin;

    private array $sample;

    private array $approval;

    private function account(string $role): User
    {
        $id = DB::table('tai_khoan')->insertGetId(['ten_dang_nhap' => $role, 'mat_khau' => 'test', 'ho_ten' => $role, 'vai_tro_chinh' => $role]);

        return User::findOrFail($id);
    }

    protected function setUp(): void
    {
        parent::setUp();
        // SQLite and MariaDB runs must not clean each other's uploaded drawings.
        Storage::set('local', Storage::fake('workshop_'.DB::connection()->getDriverName()));
        $this->actingAs($this->admin = $this->account('ADMIN'));
        $worker = DB::table('nhan_vien')->insertGetId(['ma' => 'NV1', 'ten' => 'Thợ chính', 'nhom_tho' => 'CHINH']);
        $this->approval = ['confirm' => true, 'workers' => array_fill_keys(array_slice(array_keys(WorkshopProduction::STEPS), 0, 8), $worker), 'rates' => ['CHINH' => 10000, 'PHU' => 9000, 'SON' => 12000]];
        $this->postJson('/xuong/stock', ['type' => 'wood', 'name' => 'Phôi', 'qty' => 2, 'price' => 1000000, 'x' => 1000, 'y' => 500, 'z' => 40])->assertOk();
        $this->postJson('/xuong/stock', ['type' => 'paint', 'name' => 'Sơn', 'qty' => 1, 'price' => 50000])->assertOk();
        $this->sample = ['name' => 'Mẫu riêng', 'color' => 'NAU', 'x' => 600, 'y' => 500, 'z' => 40, 'qty' => 20, 'wood' => 1, 'paint' => 2, 'kerf' => 0, 'loss' => 5, 'coats' => 2, 'coverage' => 10,
            'pieces' => [['name' => 'Thanh', 'n' => 1, 'x' => 600, 'y' => 50, 'z' => 40]]];
    }

    private function order(int $count = 1): void
    {
        $lines = [];
        for ($i = 0; $i < $count; $i++) {
            $lines[] = $this->sample + ['image' => UploadedFile::fake()->createWithContent('anh.png', file_get_contents(public_path('assets/logo.png'))), 'drawing' => UploadedFile::fake()->create('ve.pdf', 1, 'application/pdf')];
        }
        $this->post('/xuong/orders', ['ma' => 'MANUAL', 'new_customer' => 'Khách', 'due' => '2027-01-05', 'lines' => $lines], ['Accept' => 'application/json'])->assertOk();
        $this->assertDatabaseMissing('don_hang', ['ma' => 'MANUAL']);
        $this->assertDatabaseHas('don_hang', ['tong_tien' => 0, 'tien_coc' => 0]);
    }

    public function test_catalog_reference_without_prices_can_be_saved_and_completed_later(): void
    {
        $sample = $this->sample + ['reference' => 'DCS-1-4'];
        unset($sample['wood'], $sample['paint']);
        $this->postJson('/xuong/orders', ['new_customer' => 'Khách', 'due' => '2027-01-05', 'lines' => [$sample]])->assertOk();
        $this->getJson('/xuong/board')->assertJsonPath('orders.0.lines.0.estimate.woodCost', null)
            ->assertJsonPath('orders.0.lines.0.estimate.paintCost', null)->assertJsonMissingPath('orders.0.lines.0.price');
        $this->postJson('/xuong/estimate', ['lines' => [$sample + ['wood' => 1]]])->assertJsonPath('0.estimate.woodCost', null);
        $this->postJson('/xuong/lines/1/approve', $this->approval)->assertUnprocessable();
        $this->assertDatabaseCount('giu_vat_tu', 0);
        $this->postJson('/xuong/lines/1/edit', ['lines' => [$sample + $this->sample]])->assertOk();
        $this->getJson('/xuong/board')->assertJsonPath('orders.0.lines.0.estimate.woodCost', 1800000);
        $this->assertDatabaseHas('don_hang', ['tong_tien' => 0]);
    }

    public function test_combined_shortage_and_multi_line_pricing_gate(): void
    {
        $this->order(2);
        $this->assertDatabaseCount('xuong_dong', 2);
        $this->assertDatabaseCount('giu_vat_tu', 0);
        $lines = $this->getJson('/xuong/board')->assertOk()->json('orders.0.lines');
        $this->assertSame(2, $lines[0]['estimate']['boards']);
        $this->assertSame(1.2, $lines[0]['estimate']['used']);
        $this->assertSame(1800000, $lines[0]['estimate']['woodCost']);
        $this->assertStringContainsString('thiếu 2 phôi', $lines[1]['warnings'][0]);
        $this->postJson('/xuong/lines/1/approve', $this->approval)->assertOk();
        $this->postJson('/xuong/lines/2/approve', $this->approval)->assertUnprocessable();
        $this->assertDatabaseCount('lenh', 1);
        $this->assertDatabaseCount('giu_vat_tu', 2);
        WorkshopLine::where('id', 1)->update(['dat' => 20]);
        $this->getJson('/xuong/board')->assertJsonMissingPath('orders.0.lines.0.price');
        $this->postJson('/xuong/orders/1/price', ['prices' => [1 => ['unit' => 100, 'other' => 0, 'transport' => 0]]])->assertUnprocessable();
    }

    public function test_partial_batches_rework_and_final_price(): void
    {
        $this->order();
        $this->postJson('/xuong/lines/1/approve', $this->approval)->assertOk();
        $this->postJson('/xuong/lines/1/issue')->assertOk();
        $this->postJson('/xuong/lines/1/issue')->assertUnprocessable();
        $this->actingAs($this->account('SALE'));
        $pass = fn ($step, $qty) => $this->postJson('/xuong/lines/1/pass', ['step' => $step, 'qty' => $qty, 'hours' => 1, 'wood' => $step === 'cat' ? 1.2 : 0, 'paint' => $step === 'son' ? 0.2 : 0]);
        $pass('cat', 20)->assertOk();
        $pass('bao', 14)->assertOk();
        $pass('phay', 15)->assertUnprocessable();
        $pass('phay', 14)->assertOk();
        $this->getJson('/xuong/board')->assertJsonPath('orders.0.lines.0.steps.bao.left', 6);
        $pass('bao', 6)->assertOk();
        $pass('phay', 6)->assertOk();
        foreach (['mong', 'lap', 'nham', 'son', 'phu'] as $step) {
            $pass($step, 20)->assertOk();
        }
        $this->postJson('/xuong/lines/1/qc', ['qty' => 1, 'result' => 'KHONG_DAT', 'note' => 'Sửa sơn'])->assertOk();
        $this->postJson('/xuong/lines/1/qc', ['qty' => 20, 'result' => 'DAT'])->assertUnprocessable();
        $pass('phu', 1)->assertOk();
        $this->postJson('/xuong/lines/1/qc', ['qty' => 20, 'result' => 'DAT'])->assertOk();
        $this->actingAs($this->account('KHO'));
        $offcut = ['qty' => 1, 'x' => 800, 'y' => 500, 'z' => 40];
        $this->postJson('/xuong/lines/1/return', ['note' => 'Vượt lượng dư', 'offcuts' => [$offcut, $offcut]])->assertUnprocessable();
        $this->assertDatabaseCount('lo_vat_tu', 2);
        $this->postJson('/xuong/lines/1/return', ['note' => 'Tái sử dụng', 'offcuts' => [$offcut]])->assertOk();
        $this->assertDatabaseHas('lo_vat_tu', ['dai_mm' => 800, 'don_gia' => 800000]);
        $this->assertDatabaseHas('lo_vat_tu', ['id' => 2, 'so_luong_con' => 0.8]);
        $this->actingAs(User::where('vai_tro_chinh', 'SALE')->firstOrFail());
        $this->postJson('/xuong/orders/1/price', ['prices' => [1 => ['unit' => 120000, 'other' => 1000, 'transport' => 90000]]])->assertOk();
        $this->getJson('/xuong/board')->assertJsonPath('orders.0.lines.0.price.total', 2011000);
        $this->assertDatabaseHas('don_hang', ['tong_tien' => 2400000]);
        $this->postJson('/xuong/orders/1/deliver', ['confirm' => true])->assertUnprocessable();
        $this->postJson('/xuong/orders/1/slip', ['method' => 'KHACH_TU_NHAN', 'recipient' => 'Khách', 'date' => '2027-01-01'])->assertOk();
        $this->postJson('/xuong/orders/1/deliver', ['confirm' => true])->assertOk();
        $this->postJson('/xuong/orders/1/deliver', ['confirm' => true])->assertUnprocessable();
        $this->assertDatabaseHas('don_hang_san_pham', ['so_luong_da_giao' => 20]);
        DB::table('kpi')->insert([
            ['ma' => 'KPI-001', 'ten' => 'Giá trị đã giao', 'cong_thuc' => 'DOANH_THU'],
            ['ma' => 'KPI-002', 'ten' => 'Giờ làm', 'cong_thuc' => 'GIO_THUC_TE'],
            ['ma' => 'TY_LE_LOI', 'ten' => 'Tỷ lệ lỗi cũ', 'cong_thuc' => null],
        ]);
        $indicators = collect(app(FinanceService::class)->kpiRows())->keyBy('ma');
        $this->assertEquals(2400000, $indicators['KPI-001']['gia_tri']);
        $this->assertEquals(11, $indicators['KPI-002']['gia_tri']);
        $this->assertEquals(4.76, $indicators['TY_LE_LOI']['gia_tri']);
        $this->assertSame('CAO_XAU', $indicators['TY_LE_LOI']['huong']);
    }

    public function test_supplement_only_issues_shortfall_once(): void
    {
        $this->order();
        $this->postJson('/xuong/lines/1/approve', $this->approval)->assertOk();
        $this->postJson('/xuong/lines/1/issue')->assertOk();
        $batch = ['events' => 0, 'step' => 'cat', 'qty' => 5, 'hours' => 1, 'wood' => 1, 'paint' => 0.611];
        $this->postJson('/xuong/lines/1/pass', $batch)->assertOk();
        $this->postJson('/xuong/lines/1/pass', $batch)->assertUnprocessable();
        $this->assertDatabaseCount('nhat_ky_cong', 1);
        $line = $this->getJson('/xuong/board')->assertOk()->json('orders.0.lines.0');
        $this->assertSame(round(0.62 - $line['estimate']['litres'], 2), $line['shortfall']['paint']);
        $url = '/xuong/lines/1/supplement';
        $data = ['extra' => $line['shortfall']];
        $this->postJson($url, ['extra' => ['paint' => 1]])->assertUnprocessable();
        $this->postJson($url, $data)->assertOk();
        $this->postJson($url, $data)->assertUnprocessable();
        $this->assertDatabaseHas('lo_vat_tu', ['id' => 2, 'so_luong_con' => 0.38]);
        $this->assertDatabaseHas('lenh_nvl', ['vat_tu_id' => 2, 'so_luong_da_cap' => 0.62]);
        $this->getJson('/xuong/board')->assertJsonPath('orders.0.lines.0.estimate.litres', $line['estimate']['litres']);
    }

    public function test_workshop_read_only_and_technical_approval(): void
    {
        $this->order();
        $this->actingAs($this->account('SALE'));
        $this->postJson('/xuong/lines/1/approve', $this->approval)->assertForbidden();
        $this->actingAs($this->admin);
        $this->approval['workers']['phu'] = DB::table('nhan_vien')->insertGetId(['ma' => 'NV2', 'ten' => 'Thợ sơn', 'nhom_tho' => 'SON']);
        $this->postJson('/xuong/lines/1/approve', $this->approval)->assertOk();
        $this->order();
        $this->actingAs($worker = $this->account('XUONG'));
        $this->getJson('/xuong/board')->assertJsonCount(0, 'orders');
        $this->get('/xuong/file/1/drawing')->assertForbidden();
        $worker->nhan_vien_id = 2;
        $worker->save();
        $this->getJson('/xuong/board')->assertJsonCount(1, 'orders')->assertJsonCount(1, 'orders.0.lines.0.steps')->assertJsonPath('orders.0.lines.0.steps.phu.id', 2);
        $this->get('/xuong/file/1/drawing')->assertOk();
        $this->get('/xuong/file/2/drawing')->assertForbidden();
        $this->get('/bao-cao')->assertForbidden();
        $this->getJson('/xuong/board')->assertOk()->assertJsonMissingPath('orders.0.total')->assertJsonMissingPath('orders.0.lines.0.estimate');
        $this->postJson('/xuong/lines/1/pass')->assertForbidden();
        $this->postJson('/xuong/orders/1/price')->assertForbidden();
        $this->postJson('/xuong/stock')->assertForbidden();
        DB::table('nhan_vien')->where('id', 2)->update(['deleted' => 1]);
        $this->getJson('/xuong/board')->assertJsonCount(0, 'orders');
        $this->get('/xuong/file/1/drawing')->assertForbidden();
    }
}
