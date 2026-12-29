<?php

use App\Models\User;
use App\Modules\Core\Models\Outlet;
use App\Modules\Core\Models\Tenant;
use App\Modules\Inventory\Models\Item;
use App\Services\StockLedgerService;
use Database\Seeders\MinimumMasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        MinimumMasterDataSeeder::class,
    ]);

    $this->tenant = Tenant::query()->where('code', 'MKO')->firstOrFail();
    $this->outlet = Outlet::query()->where('tenant_id', $this->tenant->id)->where('code', 'MKO_OUTLET_1')->firstOrFail();
    $this->item = Item::query()->where('tenant_id', $this->tenant->id)->where('canonical_sku', 'MKO-AJINOMOTO-500GR')->firstOrFail();

    $this->user = User::factory()->create([
        'tenant_id' => $this->tenant->id,
        'outlet_id' => $this->outlet->id,
        'status'    => 'ACTIVE',
    ]);
    $this->user->assignRole('PIC_OUTLET');
});

test('halaman Kartu Stok Ringkasan terbuka tanpa error saat belum ada data mutasi sama sekali', function (): void {
    $response = $this->actingAs($this->user)->get(route('laporan.kartu-stok'));

    $response->assertOk();
    expect($response->viewData('rows'))->toBeEmpty();
});

test('Kartu Stok Ringkasan menghitung saldo awal, masuk, keluar, spoil, dan saldo akhir dengan benar', function (): void {
    $ledger = app(StockLedgerService::class);

    $ledger->receiveGoods([
        'tenant_id'    => $this->tenant->id,
        'outlet_id'    => $this->outlet->id,
        'item_id'      => $this->item->id,
        'unit_id'      => $this->item->inventory_unit_id,
        'qty'          => 100,
        'performed_at' => now()->subDays(5),
    ]);

    $ledger->spoilWaste([
        'tenant_id'    => $this->tenant->id,
        'outlet_id'    => $this->outlet->id,
        'item_id'      => $this->item->id,
        'unit_id'      => $this->item->inventory_unit_id,
        'qty'          => 10,
        'performed_at' => now()->subDay(),
    ]);

    $response = $this->actingAs($this->user)->get(route('laporan.kartu-stok', [
        'outlet_id' => $this->outlet->id,
        'date_from' => now()->subDays(2)->toDateString(),
        'date_to'   => now()->toDateString(),
    ]));

    $response->assertOk();

    $rows = $response->viewData('rows');
    $row = $rows->firstWhere('item_id', $this->item->id);

    expect($row)->not->toBeNull()
        ->and((float) $row->saldo_awal)->toBe(100.0)
        ->and((float) $row->total_masuk)->toBe(0.0)
        ->and((float) $row->total_spoil)->toBe(-10.0)
        ->and((float) $row->saldo_akhir)->toBe(90.0);

    // Grid harian: rentang 3 hari (H-2..H), spoil terjadi H-1 -- harus
    // nempel di sel tanggal H-1 saja, bukan nyebar/ketimpuk ke hari lain.
    expect($row->days)->toHaveCount(3);

    $dayMinus2 = $row->days[0];
    $dayMinus1 = $row->days[1];
    $dayToday  = $row->days[2];

    expect($dayMinus2['date'])->toBe(now()->subDays(2)->toDateString())
        ->and((float) $dayMinus2['spoil'])->toBe(0.0)
        ->and((float) $dayMinus2['bal'])->toBe(100.0)
        ->and($dayMinus1['date'])->toBe(now()->subDay()->toDateString())
        ->and((float) $dayMinus1['spoil'])->toBe(-10.0)
        ->and((float) $dayMinus1['bal'])->toBe(90.0)
        ->and($dayToday['date'])->toBe(now()->toDateString())
        ->and((float) $dayToday['spoil'])->toBe(0.0)
        ->and((float) $dayToday['bal'])->toBe(90.0);

    $detailResponse = $this->actingAs($this->user)->get(route('laporan.kartu-stok.detail', [
        'item'      => $this->item->id,
        'outlet_id' => $this->outlet->id,
        'date_from' => now()->subDays(2)->toDateString(),
        'date_to'   => now()->toDateString(),
    ]));

    $detailResponse->assertOk();
    expect((float) $detailResponse->viewData('saldo_akhir'))->toBe(90.0);
});

test('dua transaksi masuk di tanggal berbeda tampil di sel hari yang berbeda, tidak ketimpuk jadi satu', function (): void {
    $ledger = app(StockLedgerService::class);

    $ledger->receiveGoods([
        'tenant_id'    => $this->tenant->id,
        'outlet_id'    => $this->outlet->id,
        'item_id'      => $this->item->id,
        'unit_id'      => $this->item->inventory_unit_id,
        'qty'          => 30,
        'performed_at' => now()->subDays(3),
    ]);

    $ledger->receiveGoods([
        'tenant_id'    => $this->tenant->id,
        'outlet_id'    => $this->outlet->id,
        'item_id'      => $this->item->id,
        'unit_id'      => $this->item->inventory_unit_id,
        'qty'          => 50,
        'performed_at' => now()->subDay(),
    ]);

    $response = $this->actingAs($this->user)->get(route('laporan.kartu-stok', [
        'outlet_id' => $this->outlet->id,
        'date_from' => now()->subDays(3)->toDateString(),
        'date_to'   => now()->toDateString(),
    ]));

    $response->assertOk();

    $row = $response->viewData('rows')->firstWhere('item_id', $this->item->id);

    expect($row->days)->toHaveCount(4);

    $byDate = collect($row->days)->keyBy('date');

    expect((float) $byDate[now()->subDays(3)->toDateString()]['in'])->toBe(30.0)
        ->and((float) $byDate[now()->subDays(3)->toDateString()]['bal'])->toBe(30.0)
        ->and((float) $byDate[now()->subDays(2)->toDateString()]['in'])->toBe(0.0)
        ->and((float) $byDate[now()->subDays(2)->toDateString()]['bal'])->toBe(30.0)
        ->and((float) $byDate[now()->subDay()->toDateString()]['in'])->toBe(50.0)
        ->and((float) $byDate[now()->subDay()->toDateString()]['bal'])->toBe(80.0)
        ->and((float) $byDate[now()->toDateString()]['in'])->toBe(0.0)
        ->and((float) $byDate[now()->toDateString()]['bal'])->toBe(80.0);
});

test('pencarian nama item di Kartu Stok Ringkasan tidak error', function (): void {
    $response = $this->actingAs($this->user)->get(route('laporan.kartu-stok', [
        'outlet_id' => $this->outlet->id,
        'q'         => 'Ajinomoto',
    ]));

    $response->assertOk();
});

test('export Excel Kartu Stok Ringkasan menampilkan rincian IN/OUT/SPOIL/BAL per tanggal, bukan cuma total', function (): void {
    $ledger = app(StockLedgerService::class);

    $ledger->receiveGoods([
        'tenant_id'    => $this->tenant->id,
        'outlet_id'    => $this->outlet->id,
        'item_id'      => $this->item->id,
        'unit_id'      => $this->item->inventory_unit_id,
        'qty'          => 100,
        'performed_at' => now()->subDays(2),
    ]);

    $ledger->spoilWaste([
        'tenant_id'    => $this->tenant->id,
        'outlet_id'    => $this->outlet->id,
        'item_id'      => $this->item->id,
        'unit_id'      => $this->item->inventory_unit_id,
        'qty'          => 10,
        'performed_at' => now()->subDay(),
    ]);

    $downloadPath = storage_path('framework/testing/kartu-stok-ringkasan-export.xlsx');
    \Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($downloadPath));
    $content = $this->actingAs($this->user)->get(route('laporan.kartu-stok.export', [
        'outlet_id' => $this->outlet->id,
        'date_from' => now()->subDays(2)->toDateString(),
        'date_to'   => now()->toDateString(),
    ]))->streamedContent();
    file_put_contents($downloadPath, $content);

    $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($downloadPath);
    $sheet = $spreadsheet->getActiveSheet();

    // Header baris 4-5: SKU..Saldo Awal (A-E) lalu per tanggal 4 sub-kolom.
    expect($sheet->getCell('A4')->getValue())->toBe('SKU');
    expect($sheet->getCell('F4')->getValue())->not->toBeNull(); // label tanggal hari ke-1
    expect($sheet->getCell('F5')->getValue())->toBe('IN');
    expect($sheet->getCell('G5')->getValue())->toBe('OUT');
    expect($sheet->getCell('H5')->getValue())->toBe('SPOIL');
    expect($sheet->getCell('I5')->getValue())->toBe('BAL');

    $targetRow = null;
    for ($row = 6; $row <= $sheet->getHighestRow(); $row++) {
        if ($sheet->getCell('A'.$row)->getValue() === $this->item->canonical_sku) {
            $targetRow = $row;
            break;
        }
    }

    expect($targetRow)->not->toBeNull();

    // Rentang 3 hari (H-2..H): kolom F-I = H-2, J-M = H-1, N-Q = H.
    // Masuk 100 terjadi H-2, spoil 10 terjadi H-1 -- harus nempel di sel
    // tanggalnya masing-masing, bukan ketimpuk ke saldo awal/hari lain.
    expect((float) $sheet->getCell('F'.$targetRow)->getValue())->toBe(100.0); // IN H-2
    expect((float) $sheet->getCell('I'.$targetRow)->getValue())->toBe(100.0); // BAL H-2
    expect((float) $sheet->getCell('L'.$targetRow)->getValue())->toBe(-10.0); // SPOIL H-1
    expect((float) $sheet->getCell('M'.$targetRow)->getValue())->toBe(90.0); // BAL H-1
});

/**
 * Fixture filter brand: outlet 1 (brand MyKopio) + outlet baru brand
 * yang sama + outlet 2 (brand Quali), masing-masing menerima item yang
 * sama dengan qty berbeda jauh supaya asal agregatnya tidak ambigu.
 *
 * @return array{brandId: int, otherBrandId: int, sameBrandOutlet: Outlet, otherBrandOutlet: Outlet}
 */
function kartuStokBrandFixture(object $test): array
{
    $sameBrandOutlet = Outlet::query()->create([
        'tenant_id'       => $test->tenant->id,
        'brand_id'        => $test->outlet->brand_id,
        'legal_entity_id' => $test->outlet->legal_entity_id,
        'code'            => 'MKO_OUTLET_1B',
        'name'            => 'MKO Outlet 1B',
        'outlet_type'     => 'OUTLET',
        'timezone'        => 'Asia/Jakarta',
        'status'          => 'ACTIVE',
    ]);

    $otherBrandOutlet = Outlet::query()->where('tenant_id', $test->tenant->id)->where('code', 'MKO_OUTLET_2')->firstOrFail();

    $ledger = app(StockLedgerService::class);
    foreach ([[$test->outlet, 100], [$sameBrandOutlet, 50], [$otherBrandOutlet, 1000]] as [$outlet, $qty]) {
        $ledger->receiveGoods([
            'tenant_id'    => $test->tenant->id,
            'outlet_id'    => $outlet->id,
            'item_id'      => $test->item->id,
            'unit_id'      => $test->item->inventory_unit_id,
            'qty'          => $qty,
            'performed_at' => now()->subDays(5),
        ]);
    }

    // User ringkasan di beforeEach terikat 1 outlet; untuk skenario
    // gabungan satu brand ia perlu izin melihat semua laporan.
    $test->user->givePermissionTo('view_all_reports');

    return [
        'brandId'          => (int) $test->outlet->brand_id,
        'otherBrandId'     => (int) $otherBrandOutlet->brand_id,
        'sameBrandOutlet'  => $sameBrandOutlet,
        'otherBrandOutlet' => $otherBrandOutlet,
    ];
}

test('filter brand saja tanpa outlet menggabungkan kartu stok seluruh outlet brand itu', function (): void {
    $fixture = kartuStokBrandFixture($this);

    $response = $this->actingAs($this->user)->get(route('laporan.kartu-stok', [
        'brand_id'  => $fixture['brandId'],
        'date_from' => now()->subDays(2)->toDateString(),
        'date_to'   => now()->toDateString(),
    ]));

    $response->assertOk();
    $response->assertSee('Semua Brand');
    $response->assertSee('Semua outlet');

    // Outlet tidak dipilih: dropdown outlet hanya berisi outlet brand
    // terpilih, dan datanya gabungan 100 + 50, tanpa 1000 brand lain.
    expect($response->viewData('filters')['outlet_id'])->toBeNull()
        ->and($response->viewData('outlets')->pluck('id')->all())
            ->toContain($this->outlet->id, $fixture['sameBrandOutlet']->id)
        ->and($response->viewData('outlets')->pluck('id')->all())
            ->not->toContain($fixture['otherBrandOutlet']->id);

    $row = $response->viewData('rows')->firstWhere('item_id', $this->item->id);
    expect($row)->not->toBeNull()
        ->and((float) $row->saldo_awal)->toBe(150.0)
        ->and((float) $row->saldo_akhir)->toBe(150.0)
        ->and((int) $row->jumlah_transaksi)->toBe(0);

    // Detail item dengan filter yang sama ikut gabungan satu brand.
    $detail = $this->actingAs($this->user)->get(route('laporan.kartu-stok.detail', [
        'item'      => $this->item->id,
        'brand_id'  => $fixture['brandId'],
        'date_from' => now()->subDays(6)->toDateString(),
        'date_to'   => now()->toDateString(),
    ]));
    $detail->assertOk();
    expect((float) $detail->viewData('saldo_akhir'))->toBe(150.0)
        ->and($detail->viewData('mutations'))->toHaveCount(2)
        ->and($detail->viewData('mutations')->pluck('outlet_name')->all())
            ->toContain($this->outlet->name, $fixture['sameBrandOutlet']->name);
});

test('filter brand plus outlet di dalam brand hanya menampilkan outlet itu, outlet luar brand direset ke gabungan brand', function (): void {
    $fixture = kartuStokBrandFixture($this);

    $oneOutlet = $this->actingAs($this->user)->get(route('laporan.kartu-stok', [
        'brand_id'  => $fixture['brandId'],
        'outlet_id' => $fixture['sameBrandOutlet']->id,
        'date_from' => now()->subDays(2)->toDateString(),
        'date_to'   => now()->toDateString(),
        'q'         => 'Ajinomoto',
    ]));
    $oneOutlet->assertOk();
    $row = $oneOutlet->viewData('rows')->firstWhere('item_id', $this->item->id);
    expect((float) $row->saldo_akhir)->toBe(50.0);

    $outsideOutlet = $this->actingAs($this->user)->get(route('laporan.kartu-stok', [
        'brand_id'  => $fixture['brandId'],
        'outlet_id' => $fixture['otherBrandOutlet']->id,
        'date_from' => now()->subDays(2)->toDateString(),
        'date_to'   => now()->toDateString(),
    ]));
    $outsideOutlet->assertOk();
    expect($outsideOutlet->viewData('filters')['outlet_id'])->toBeNull();
    $row = $outsideOutlet->viewData('rows')->firstWhere('item_id', $this->item->id);
    expect((float) $row->saldo_akhir)->toBe(150.0);
});

test('tanpa filter brand perilaku lama tetap outlet pertama, dan brand di luar akses user tidak membocorkan data', function (): void {
    $fixture = kartuStokBrandFixture($this);

    $noFilter = $this->actingAs($this->user)->get(route('laporan.kartu-stok', [
        'date_from' => now()->subDays(2)->toDateString(),
        'date_to'   => now()->toDateString(),
    ]));
    $noFilter->assertOk();
    expect($noFilter->viewData('filters')['outlet_id'])->toBe($this->outlet->id);
    $row = $noFilter->viewData('rows')->firstWhere('item_id', $this->item->id);
    expect((float) $row->saldo_akhir)->toBe(100.0);

    // User baru terikat outlet 1 saja (brand MyKopio) meminta brand
    // Quali: brand direset, yang tampil tetap outletnya sendiri.
    $restricted = User::factory()->create([
        'tenant_id' => $this->tenant->id,
        'outlet_id' => $this->outlet->id,
        'status'    => 'ACTIVE',
    ]);
    $restricted->assignRole('PIC_OUTLET');

    $response = $this->actingAs($restricted)->get(route('laporan.kartu-stok', [
        'brand_id'  => $fixture['otherBrandId'],
        'date_from' => now()->subDays(2)->toDateString(),
        'date_to'   => now()->toDateString(),
    ]));
    $response->assertOk();
    expect($response->viewData('filters')['brand_id'] ?? null)->toBeNull()
        ->and($response->viewData('filters')['outlet_id'])->toBe($this->outlet->id)
        ->and($response->viewData('brands')->pluck('id')->all())->not->toContain($fixture['otherBrandId']);
    $row = $response->viewData('rows')->firstWhere('item_id', $this->item->id);
    expect((float) $row->saldo_akhir)->toBe(100.0);
});

test('export Kartu Stok Ringkasan mengikuti filter brand saja sebagai gabungan satu brand', function (): void {
    $fixture = kartuStokBrandFixture($this);

    $downloadPath = storage_path('framework/testing/kartu-stok-brand-export.xlsx');
    \Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($downloadPath));
    $content = $this->actingAs($this->user)->get(route('laporan.kartu-stok.export', [
        'brand_id'  => $fixture['brandId'],
        'date_from' => now()->subDays(2)->toDateString(),
        'date_to'   => now()->toDateString(),
    ]))->streamedContent();
    file_put_contents($downloadPath, $content);

    $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($downloadPath)->getActiveSheet();
    $targetRow = null;
    for ($row = 6; $row <= $sheet->getHighestRow(); $row++) {
        if ($sheet->getCell('A'.$row)->getValue() === $this->item->canonical_sku) {
            $targetRow = $row;
            break;
        }
    }

    expect($targetRow)->not->toBeNull()
        // Kolom E = Saldo Awal gabungan 100 + 50, tanpa brand lain.
        ->and((float) $sheet->getCell('E'.$targetRow)->getValue())->toBe(150.0);
});

test('regresi 500: halaman Kartu Stok ter-render 200 tanpa filter dan dengan filter brand', function (): void {
    // ParseError docblock terpotong di ReportController (29 Des 2026)
    // membuat halaman ini 500 sesudah deploy filter brand. Test ini
    // memastikan controller ter-parse dan halaman ter-render pada
    // kedua keadaan filter.
    $this->actingAs($this->user)
        ->get(route('laporan.kartu-stok'))
        ->assertOk()
        ->assertViewHas('brands');

    $this->actingAs($this->user)
        ->get(route('laporan.kartu-stok', ['brand_id' => $this->outlet->brand_id]))
        ->assertOk()
        ->assertViewHas('brands');
});
