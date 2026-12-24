<?php

use App\Models\User;
use App\Modules\Core\Models\Department;
use App\Modules\Core\Models\Outlet;
use App\Modules\Core\Models\Tenant;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Notifications\WorkflowNotification;
use Database\Seeders\MinimumMasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        MinimumMasterDataSeeder::class,
    ]);

    $this->tenant = Tenant::query()->where('code', 'MKO')->firstOrFail();
    $this->outlet = Outlet::query()->where('tenant_id', $this->tenant->id)->where('code', 'MKO_OUTLET_1')->firstOrFail();
    $this->bar = Department::query()->where('tenant_id', $this->tenant->id)->where('code', 'BAR')->firstOrFail();
    $this->kitchen = Department::query()->where('tenant_id', $this->tenant->id)->where('code', 'KITCHEN')->firstOrFail();
    $this->unit = Unit::query()->where('tenant_id', $this->tenant->id)->where('code', 'PCS')->firstOrFail();

    app(PermissionRegistrar::class)->setPermissionsTeamId($this->tenant->id);

    // PIC outlet departemen Bar: order utensil tanpa memilih departemen.
    $this->pic = User::query()->create([
        'tenant_id' => $this->tenant->id,
        'outlet_id' => $this->outlet->id,
        'department_id' => $this->bar->id,
        'name' => 'PIC Bar Tes',
        'email' => 'pic-bar@sifobi.test',
        'password' => Hash::make('password'),
        'status' => 'ACTIVE',
    ]);
    $this->pic->assignRole('PIC_OUTLET');

    // Role di atas PIC yang berhak melengkapi master (manage_items).
    $this->manager = User::query()->where('email', 'admin@sifobi.test')->firstOrFail();
    $this->manager->update(['outlet_id' => null, 'department_id' => null]);
});

function buatBarangUtensilCepat(Department $department, string $sku, array $override = []): Item
{
    $item = Item::query()->create(array_merge([
        'tenant_id' => test()->tenant->id,
        'brand_id' => test()->outlet->brand_id,
        'name' => 'Barang '.$sku,
        'canonical_sku' => $sku,
        'item_type' => 'NON_BAHAN_BAKU',
        'inventory_unit_id' => test()->unit->id,
        'purchase_unit_id' => test()->unit->id,
        'base_unit_id' => test()->unit->id,
        'primary_department_id' => $department->id,
        'po_destinations' => ['UTENSIL_PROJECT'],
        'item_source' => 'UTENSIL_MASTER',
        'track_stock' => false,
        'is_active' => true,
        'master_status' => 'COMPLETE',
    ], $override));
    $item->outlets()->syncWithoutDetaching([
        test()->outlet->id => ['tenant_id' => test()->tenant->id, 'status' => 'ACTIVE', 'opname_frequency' => null],
    ]);

    return $item;
}

function orderBarangBaruCepat(array $row = [])
{
    return test()->actingAs(test()->pic)
        ->postJson(route('procurement.purchase-orders.store-batch'), [
            'needed_at' => now()->toDateString(),
            'tabs' => [
                'UTENSIL_PROJECT' => [array_merge([
                    'item_id' => null,
                    'item_name' => 'Saringan Kopi Baru',
                    'specification' => 'Stainless',
                    'unit_name' => ' Roll ',
                    'qty_ordered' => 3,
                    'reason_code' => 'barang_baru',
                ], $row)],
            ],
        ]);
}

test('katalog utensil hanya departemen pengguna dan master belum lengkap tidak tampil', function (): void {
    buatBarangUtensilCepat($this->bar, 'UT-BAR-001');
    buatBarangUtensilCepat($this->kitchen, 'UT-KITCHEN-001');
    buatBarangUtensilCepat($this->bar, 'UT-DRAFT-TEST', ['master_status' => 'INCOMPLETE']);

    $response = $this->actingAs($this->pic)
        ->getJson(route('api.items.po-catalog', ['po_type' => 'UTENSIL_PROJECT', 'outlet_id' => $this->outlet->id]));

    $response->assertOk();
    $skus = collect($response->json())->flatten(1)->pluck('sku');
    expect($skus)->toContain('UT-BAR-001')
        ->and($skus)->not->toContain('UT-KITCHEN-001')
        ->and($skus)->not->toContain('UT-DRAFT-TEST');

    $this->actingAs($this->pic)
        ->get(route('procurement.purchase-orders.create'))
        ->assertOk()
        ->assertSee('Departemen Anda')
        ->assertSee('katalog khusus departemen ini');
});

test('departemen kiriman yang berbeda dari departemen pengguna ditolak', function (): void {
    orderBarangBaruCepat(['department_label' => 'Kitchen'])->assertStatus(422);

    $kitchenItem = buatBarangUtensilCepat($this->kitchen, 'UT-KITCHEN-002');
    $this->actingAs($this->pic)
        ->postJson(route('procurement.purchase-orders.store-batch'), [
            'needed_at' => now()->toDateString(),
            'tabs' => ['UTENSIL_PROJECT' => [[
                'item_id' => $kitchenItem->id,
                'unit_id' => $this->unit->id,
                'qty_ordered' => 1,
                'remaining_stock' => 0,
                'reason_code' => 'kurang',
            ]]],
        ])
        ->assertStatus(422);
});

test('barang dan satuan baru otomatis masuk master belum lengkap dan notifikasi ke role di atas PIC', function (): void {
    Notification::fake();

    orderBarangBaruCepat()->assertOk();
    // Retry pengajuan yang sama tidak membuat master/satuan dobel.
    orderBarangBaruCepat(['unit_name' => 'ROLL'])->assertOk();

    $unit = Unit::query()->where('tenant_id', $this->tenant->id)->where('code', 'ROLL')->firstOrFail();
    expect($unit->needs_review)->toBeTrue()
        ->and(Unit::query()->where('tenant_id', $this->tenant->id)->whereRaw('LOWER(name) = ?', ['roll'])->count())->toBe(1);

    $items = Item::query()->where('tenant_id', $this->tenant->id)->where('name', 'Saringan Kopi Baru')->get();
    expect($items)->toHaveCount(1);
    $item = $items->first();
    expect($item->master_status)->toBe('INCOMPLETE')
        ->and($item->canonical_sku)->toStartWith('UT-DRAFT-')
        ->and($item->brand_id)->toBe($this->outlet->brand_id)
        ->and($item->primary_department_id)->toBe($this->bar->id)
        ->and($item->master_created_by)->toBe($this->pic->id)
        ->and($item->outlets->pluck('id'))->toContain($this->outlet->id);

    $po = PurchaseOrder::query()->where('po_type', 'UTENSIL_PROJECT')->latest('id')->firstOrFail();
    $line = $po->items()->firstOrFail();
    expect($line->item_id)->toBe($item->id)
        ->and($line->master_incomplete)->toBeTrue()
        ->and($line->department_label_snapshot)->toBe('Bar');

    Notification::assertSentTo($this->manager, WorkflowNotification::class);
    Notification::assertNotSentTo($this->pic, WorkflowNotification::class);
});

test('satuan tulisan yang sudah ada ternormalisasi tidak dobel', function (): void {
    orderBarangBaruCepat(['unit_name' => ' pcs '])->assertOk();

    expect(Unit::query()->where('tenant_id', $this->tenant->id)->where('code', 'PCS')->count())->toBe(1);
    $line = PurchaseOrder::query()->where('po_type', 'UTENSIL_PROJECT')->firstOrFail()->items()->firstOrFail();
    expect($line->unit_id)->toBe($this->unit->id);
});

test('melengkapi master mengubah status dan barang tampil di katalog', function (): void {
    Notification::fake();
    orderBarangBaruCepat()->assertOk();
    $item = Item::query()->where('name', 'Saringan Kopi Baru')->firstOrFail();

    $payload = [
        'canonical_sku' => $item->canonical_sku,
        'name' => $item->name,
        'brand_id' => $this->outlet->brand_id,
        'unit_id' => $item->base_unit_id,
        'primary_department_id' => $this->bar->id,
        'outlet_ids' => [$this->outlet->id],
        'is_active' => 1,
    ];

    // Kode sementara belum diganti: ditolak.
    $this->actingAs($this->manager)
        ->put(route('master-data.utensil-items.update', $item), $payload)
        ->assertSessionHasErrors('canonical_sku');

    $payload['canonical_sku'] = 'UT-SARINGAN-001';
    $this->actingAs($this->manager)
        ->put(route('master-data.utensil-items.update', $item), $payload)
        ->assertRedirect(route('master-data.utensil-items.show', $item));

    $item->refresh();
    expect($item->master_status)->toBe('COMPLETE')
        ->and($item->master_completed_by)->toBe($this->manager->id)
        ->and($item->master_completed_at)->not->toBeNull();

    $response = $this->actingAs($this->pic)
        ->getJson(route('api.items.po-catalog', ['po_type' => 'UTENSIL_PROJECT', 'outlet_id' => $this->outlet->id]));
    expect(collect($response->json())->flatten(1)->pluck('sku'))->toContain('UT-SARINGAN-001');
});

test('pengguna tanpa departemen tetap memilih label departemen', function (): void {
    $this->pic->update(['department_id' => null]);

    orderBarangBaruCepat()->assertStatus(422);
    orderBarangBaruCepat(['department_label' => 'Kitchen'])->assertOk();

    $item = Item::query()->where('name', 'Saringan Kopi Baru')->firstOrFail();
    expect($item->primary_department_id)->toBe($this->kitchen->id);
});

test('kegagalan notifikasi email tidak menggagalkan order', function (): void {
    Notification::shouldReceive('send')->andThrow(new RuntimeException('SMTP mati'));

    orderBarangBaruCepat()->assertOk();
    expect(PurchaseOrder::query()->where('po_type', 'UTENSIL_PROJECT')->exists())->toBeTrue();
});
