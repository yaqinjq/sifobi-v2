<?php

use App\Models\User;
use App\Modules\Core\Models\Brand;
use App\Modules\Core\Models\Department;
use App\Modules\Core\Models\Outlet;
use App\Modules\Core\Models\Tenant;
use App\Modules\Inventory\Models\Item;
use App\Modules\Operations\Models\SpoilWaste;
use App\Modules\Production\Models\Menu;
use Database\Seeders\MinimumMasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

/*
 * Isi Massal Spoil bulanan (2026-12): template 1 outlet + 1 departemen +
 * 1 bulan, kolom per tanggal QTY|ALASAN|KET, bahan baku lalu MENU, upload
 * banyak file, upload ulang TIDAK membuat data dobel.
 *
 * Layout: A Jenis | B Kode | C Item | D Satuan | tgl 1 = E QTY, F ALASAN,
 * G KET | tgl 2 = H.. ; header baris 5-6, data mulai baris 7.
 */
beforeEach(function (): void {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        MinimumMasterDataSeeder::class,
    ]);

    $this->tenant = Tenant::query()->where('code', 'MKO')->firstOrFail();
    // Seeder: MKO_OUTLET_1 ber-brand MYKOPIO.
    $this->outlet = Outlet::query()->where('tenant_id', $this->tenant->id)->where('code', 'MKO_OUTLET_1')->firstOrFail();
    $this->bar = Department::query()->where('code', 'BAR')->firstOrFail();
    $this->kitchen = Department::query()->where('code', 'KITCHEN')->firstOrFail();
    $this->item = Item::query()->where('canonical_sku', 'MKO-AJINOMOTO-500GR')->firstOrFail();
    $this->item->update(['primary_department_id' => $this->bar->id]);

    $this->menu = Menu::withoutGlobalScopes()->create([
        'tenant_id' => $this->tenant->id,
        'brand_id' => Brand::query()->where('code', 'MYKOPIO')->value('id'),
        'code' => 'MK01',
        'name' => 'KOPI SUSU MYKOPIO',
        'is_active' => true,
    ]);

    $this->staff = User::factory()->create([
        'tenant_id' => $this->tenant->id,
        'outlet_id' => $this->outlet->id,
        'department_id' => $this->bar->id,
        'status' => 'ACTIVE',
    ]);
    $this->staff->assignRole('STAFF_BAR');

    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id, 'status' => 'ACTIVE']);
    $this->admin->assignRole('SUPER_ADMIN');
});

function spoilFillDownload(object $test, User $user, int $outletId, int $departmentId, string $month = '2026-12'): string
{
    $path = storage_path('framework/testing/spoil-fill-'.uniqid().'.xlsx');
    File::ensureDirectoryExists(dirname($path));

    $response = $test->actingAs($user)->get(route('operations.spoil-wastes.fill-template', [
        'outlet_id' => $outletId,
        'department_id' => $departmentId,
        'month' => $month,
    ]));
    $response->assertOk();
    file_put_contents($path, $response->streamedContent());

    return $path;
}

function spoilFillRowOf(Worksheet $sheet, string $code): int
{
    for ($row = 7; $row <= $sheet->getHighestRow(); $row++) {
        if ((string) $sheet->getCell('B'.$row)->getValue() === $code) {
            return $row;
        }
    }

    throw new RuntimeException("Kode {$code} tidak ada di template");
}

/**
 * @param  array<string, array<int, array{0: mixed, 1?: string, 2?: string}>>  $fills  kode => [hari => [qty, alasan, ket]]
 */
function spoilFillEdit(string $path, array $fills): string
{
    $spreadsheet = IOFactory::load($path);
    $sheet = $spreadsheet->getSheetByName('ISI_SPOIL');

    foreach ($fills as $code => $days) {
        $row = spoilFillRowOf($sheet, $code);

        foreach ($days as $day => $values) {
            $col = 5 + ($day - 1) * 3;
            $sheet->setCellValue([$col, $row], $values[0]);
            $sheet->setCellValue([$col + 1, $row], $values[1] ?? null);
            $sheet->setCellValue([$col + 2, $row], $values[2] ?? null);
        }
    }

    (new Xlsx($spreadsheet))->save($path);

    return $path;
}

function spoilFillUpload(object $test, User $user, string $path)
{
    $file = new UploadedFile($path, basename($path), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    return $test->actingAs($user)->post(route('operations.spoil-wastes.fill-preview'), ['file' => $file], ['Accept' => 'application/json']);
}

test('template berisi info outlet/departemen/bulan, kolom per tanggal, bahan baku lalu menu', function (): void {
    $path = spoilFillDownload($this, $this->staff, $this->outlet->id, $this->bar->id);
    $spreadsheet = IOFactory::load($path);

    $meta = $spreadsheet->getSheetByName('META');
    expect($meta->getSheetState())->toBe(Worksheet::SHEETSTATE_VERYHIDDEN);

    $sheet = $spreadsheet->getSheetByName('ISI_SPOIL');
    expect((string) $sheet->getCell('A2')->getValue())->toContain($this->outlet->name)->toContain('BAR')->toContain('Desember 2026')
        ->and($sheet->getCell('E6')->getValue())->toBe('QTY')
        ->and($sheet->getCell('F6')->getValue())->toBe('ALASAN')
        ->and($sheet->getCell('G6')->getValue())->toBe('KET')
        // Desember = 31 hari -> QTY tgl 31 di kolom 5 + 30*3 = 95 (CQ).
        ->and($sheet->getCell('CQ6')->getValue())->toBe('QTY')
        ->and($sheet->getCell('CT6')->getValue())->toBeNull();

    $itemRow = spoilFillRowOf($sheet, 'MKO-AJINOMOTO-500GR');
    $menuRow = spoilFillRowOf($sheet, 'MK01');
    expect($sheet->getCell("A{$itemRow}")->getValue())->toBe('BAHAN')
        ->and($sheet->getCell("A{$menuRow}")->getValue())->toBe('MENU')
        ->and($sheet->getCell("D{$menuRow}")->getValue())->toBe('porsi')
        ->and($menuRow)->toBeGreaterThan($itemRow);

    @unlink($path);
});

test('staff upload: tercatat Menunggu Approve, upload ulang file yang sama TIDAK dobel', function (): void {
    $path = spoilFillEdit(spoilFillDownload($this, $this->staff, $this->outlet->id, $this->bar->id), [
        'MKO-AJINOMOTO-500GR' => [3 => [2, 'Rusak/Cacat', 'Bocor']],
        'MK01' => [5 => [1, 'Kesalahan Produksi']],
    ]);

    $preview = spoilFillUpload($this, $this->staff, $path)->assertOk()->json();
    expect($preview['counts'])->toMatchArray(['create' => 2, 'update' => 0, 'unchanged' => 0, 'error' => 0]);

    $result = $this->actingAs($this->staff)->postJson(route('operations.spoil-wastes.fill-apply'), ['token' => $preview['token']])
        ->assertOk()->json();
    expect($result['created'])->toBe(2)->and($result['auto_approved'])->toBeFalse();

    $itemSpoil = SpoilWaste::query()->where('item_id', $this->item->id)->sole();
    expect($itemSpoil->status)->toBe(SpoilWaste::STATUS_PENDING)
        ->and($itemSpoil->recorded_date->toDateString())->toBe('2026-12-03')
        ->and($itemSpoil->department_id)->toBe($this->bar->id)
        ->and($itemSpoil->reason_category)->toBe(SpoilWaste::REASON_RUSAK)
        ->and($itemSpoil->reason_detail)->toBe('Bocor');

    $menuSpoil = SpoilWaste::query()->where('menu_id', $this->menu->id)->sole();
    expect($menuSpoil->item_id)->toBeNull()
        ->and((float) $menuSpoil->qty_in_base_unit)->toBe(1.0)
        ->and($menuSpoil->recorded_date->toDateString())->toBe('2026-12-05');

    // Upload ulang file yang SAMA -> semua "Sama", tidak ada catatan baru.
    $again = spoilFillUpload($this, $this->staff, $path)->assertOk()->json();
    expect($again['counts'])->toMatchArray(['create' => 0, 'update' => 0, 'unchanged' => 2]);
    $this->actingAs($this->staff)->postJson(route('operations.spoil-wastes.fill-apply'), ['token' => $again['token']])->assertOk();
    expect(SpoilWaste::query()->count())->toBe(2);

    // Template yang didownload ulang sudah berisi angka yang tercatat.
    $redownload = IOFactory::load(spoilFillDownload($this, $this->staff, $this->outlet->id, $this->bar->id))->getSheetByName('ISI_SPOIL');
    $row = spoilFillRowOf($redownload, 'MKO-AJINOMOTO-500GR');
    expect((float) $redownload->getCell("K{$row}")->getValue())->toBe(2.0)
        ->and($redownload->getCell("L{$row}")->getValue())->toBe('Rusak/Cacat')
        ->and($redownload->getCell("M{$row}")->getValue())->toBe('Bocor');

    @unlink($path);
});

test('angka diubah memperbarui catatan lama; sel dikosongkan tidak menghapus; tanggal baru ditambah', function (): void {
    $path = spoilFillEdit(spoilFillDownload($this, $this->admin, $this->outlet->id, $this->bar->id), [
        'MKO-AJINOMOTO-500GR' => [3 => [2, 'Rusak/Cacat'], 4 => [1, 'Tumpah']],
    ]);
    $first = spoilFillUpload($this, $this->admin, $path)->json();
    $this->actingAs($this->admin)->postJson(route('operations.spoil-wastes.fill-apply'), ['token' => $first['token']])->assertOk();
    expect(SpoilWaste::query()->count())->toBe(2);

    // Download ulang (sudah terisi), ubah tgl 3, kosongkan tgl 4, tambah tgl 6.
    $path2 = spoilFillEdit(spoilFillDownload($this, $this->admin, $this->outlet->id, $this->bar->id), [
        'MKO-AJINOMOTO-500GR' => [3 => [5, 'Rusak/Cacat'], 4 => [null, null], 6 => [3, null]],
    ]);
    $second = spoilFillUpload($this, $this->admin, $path2)->json();
    expect($second['counts'])->toMatchArray(['create' => 1, 'update' => 1]);
    $this->actingAs($this->admin)->postJson(route('operations.spoil-wastes.fill-apply'), ['token' => $second['token']])->assertOk();

    $records = SpoilWaste::query()->where('item_id', $this->item->id)->orderBy('recorded_date')->get();
    expect($records)->toHaveCount(3)
        ->and((float) $records[0]->qty_in_base_unit)->toBe(5.0)
        ->and($records[1]->recorded_date->toDateString())->toBe('2026-12-04') // tetap ada
        ->and($records[2]->reason_category)->toBe(SpoilWaste::REASON_LAINNYA) // ALASAN kosong
        ->and($records->every(fn ($r) => $r->status === SpoilWaste::STATUS_APPROVED))->toBeTrue();

    @unlink($path);
    @unlink($path2);
});

test('staff tidak bisa download atau upload file departemen lain', function (): void {
    $this->actingAs($this->staff)
        ->get(route('operations.spoil-wastes.fill-template', ['outlet_id' => $this->outlet->id, 'department_id' => $this->kitchen->id, 'month' => '2026-12']))
        ->assertForbidden();

    $this->item->update(['primary_department_id' => $this->kitchen->id]);
    $path = spoilFillEdit(spoilFillDownload($this, $this->admin, $this->outlet->id, $this->kitchen->id), [
        'MKO-AJINOMOTO-500GR' => [1 => [1, 'Tumpah']],
    ]);

    spoilFillUpload($this, $this->staff, $path)->assertForbidden();
    expect(SpoilWaste::query()->count())->toBe(0);

    @unlink($path);
});

test('file yang bukan template Isi Massal baru ditolak dengan pesan jelas', function (): void {
    $path = storage_path('framework/testing/bukan-template.xlsx');
    File::ensureDirectoryExists(dirname($path));
    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $spreadsheet->getActiveSheet()->setCellValue('A1', 'halo');
    (new Xlsx($spreadsheet))->save($path);

    spoilFillUpload($this, $this->staff, $path)
        ->assertStatus(422)
        ->assertJsonPath('message', 'Bukan template Isi Massal Spoil versi bulanan. Download template baru dari halaman Isi Massal.');

    @unlink($path);
});

test('ZIP per brand untuk role atas, ditolak untuk staff', function (): void {
    $brandId = Brand::query()->where('code', 'MYKOPIO')->value('id');

    $response = $this->actingAs($this->admin)
        ->get(route('operations.spoil-wastes.fill-template-brand', ['brand_id' => $brandId, 'month' => '2026-12']))
        ->assertOk();

    $zipPath = $response->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive();
    $zip->open($zipPath);
    $names = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i));
    $zip->close();

    expect($names)->toContain('Spoil-'.trim(preg_replace('/[^A-Za-z0-9]+/', '-', $this->outlet->name), '-').'-BAR-2026-12.xlsx');

    $this->actingAs($this->staff)
        ->get(route('operations.spoil-wastes.fill-template-brand', ['brand_id' => $brandId, 'month' => '2026-12']))
        ->assertForbidden();
});

test('halaman Isi Massal terbuka untuk staff (outlet & departemen terkunci) tanpa lompatan Pilih Outlet', function (): void {
    $this->actingAs($this->staff)
        ->get(route('operations.spoil-wastes.fill'))
        ->assertOk()
        ->assertSee($this->outlet->name)
        ->assertSee('Menunggu Approve')
        ->assertDontSee('Download ZIP Brand');
});
