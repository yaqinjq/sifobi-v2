<?php

use App\Models\User;
use App\Modules\Core\Models\Department;
use App\Modules\Core\Models\Outlet;
use App\Modules\Core\Models\Tenant;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\ItemCategory;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderItem;
use App\Modules\Receiving\Models\Supplier;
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
    $this->outletLain = Outlet::query()->where('tenant_id', $this->tenant->id)->where('code', 'MKO_OUTLET_2')->firstOrFail();
    $this->department = Department::query()->where('tenant_id', $this->tenant->id)->where('code', 'BAR')->firstOrFail();

    $this->user = User::query()->where('email', 'admin@sifobi.test')->firstOrFail();
    $this->user->update([
        'outlet_id'     => $this->outlet->id,
        'department_id' => $this->department->id,
    ]);

    $this->category = ItemCategory::query()->create([
        'tenant_id' => $this->tenant->id,
        'code'      => 'CAT-UTENSIL-TEST',
        'name'      => 'Kategori Tes Utensil',
        'status'    => 'ACTIVE',
        'is_active' => true,
    ]);

    $this->unit = Unit::query()->where('tenant_id', $this->tenant->id)->where('code', 'PCS')->first()
        ?? Unit::query()->create(['tenant_id' => $this->tenant->id, 'code' => 'PCS', 'name' => 'Pieces', 'abbreviation' => 'pcs']);
});

function buatItemUtensil(array $override = []): Item
{
    $item = Item::query()->create(array_merge([
        'tenant_id'             => test()->tenant->id,
        'item_category_id'      => test()->category->id,
        'name'                  => 'Gelas Ukur Tes',
        'canonical_sku'         => 'UTN-TEST-001',
        'description'           => 'Plastik 500 ml',
        'item_type'             => 'UTENSIL',
        'inventory_unit_id'     => test()->unit->id,
        'purchase_unit_id'      => test()->unit->id,
        'base_unit_id'          => test()->unit->id,
        'primary_department_id' => test()->department->id,
        'po_destinations'       => ['UTENSIL_PROJECT'],
        'track_stock'           => false,
        'is_active'             => true,
        'brand_id'              => test()->outlet->brand_id,
        'item_source'           => 'UTENSIL_MASTER',
    ], $override));

    $item->outlets()->syncWithoutDetaching([
        test()->outlet->id => [
            'tenant_id' => test()->tenant->id,
            'status' => 'ACTIVE',
            'opname_frequency' => null,
        ],
    ]);

    return $item;
}

test('katalog utensil hanya berisi barang bertanda utensil dengan foto label departemen dan spesifikasi', function (): void {
    buatItemUtensil(['photo' => 'tenants/'.test()->tenant->id.'/items/gelas-ukur.jpg']);
    buatItemUtensil([
        'name'            => 'Bahan Biasa Tes',
        'canonical_sku'   => 'BAHAN-TEST-001',
        'po_destinations' => null,
    ]);

    $response = $this->actingAs($this->user)
        ->getJson(route('api.items.po-catalog', ['po_type' => 'UTENSIL_PROJECT', 'outlet_id' => $this->outlet->id]));

    $response->assertOk();
    $items = collect($response->json())->flatten(1)->keyBy('sku');

    expect($items)->toHaveKey('UTN-TEST-001')
        ->and($items)->not->toHaveKey('BAHAN-TEST-001')
        ->and($items['UTN-TEST-001']['department_label'])->toBe('Bar')
        ->and($items['UTN-TEST-001']['specification'])->toContain('Plastik 500 ml')
        ->and($items['UTN-TEST-001']['photo_url'])->toEndWith('/storage/tenants/'.$this->tenant->id.'/items/gelas-ukur.jpg');
});

test('order utensil tersimpan dengan sisa stok alasan snapshot dan nomor UP', function (): void {
    $item = buatItemUtensil();

    $response = $this->actingAs($this->user)
        ->postJson(route('procurement.purchase-orders.store-batch'), [
            'needed_at' => now()->toDateString(),
            'tabs'      => [
                'UTENSIL_PROJECT' => [[
                    'item_id'         => $item->id,
                    'unit_id'         => $this->unit->id,
                    'qty_ordered'     => 5,
                    'remaining_stock' => 2,
                    'reason_code'     => 'rusak',
                    'notes'           => 'Dua pecah',
                ]],
            ],
        ]);

    $response->assertOk();
    $po = PurchaseOrder::query()->where('po_type', 'UTENSIL_PROJECT')->firstOrFail();
    $poItem = $po->items()->firstOrFail();

    expect($po->po_number)->toStartWith('PO-UP-')
        ->and($po->brand_name_snapshot)->not->toBeNull()
        ->and($po->outlet_code_snapshot)->toBe('MKO_OUTLET_1')
        ->and((float) $poItem->remaining_stock)->toBe(2.0)
        ->and($poItem->reason_code)->toBe('rusak')
        ->and($poItem->item_name_snapshot)->toBe('Gelas Ukur Tes')
        ->and($poItem->department_label_snapshot)->toBe('Bar');
});

test('pengajuan barang baru tersimpan tanpa item katalog', function (): void {
    $response = $this->actingAs($this->user)
        ->postJson(route('procurement.purchase-orders.store-batch'), [
            'needed_at' => now()->toDateString(),
            'tabs'      => [
                'UTENSIL_PROJECT' => [[
                    'item_id'          => null,
                    'item_name'        => 'Alat Baru Tes',
                    'specification'    => 'Ukuran contoh',
                    'department_label' => 'Kitchen',
                    'unit_id'          => $this->unit->id,
                    'qty_ordered'      => 1,
                    'remaining_stock'  => null,
                    'reason_code'      => 'barang_baru',
                ]],
            ],
        ]);

    $response->assertOk();
    $poItem = PurchaseOrderItem::query()->whereNull('item_id')->firstOrFail();

    expect($poItem->displayName())->toBe('Alat Baru Tes')
        ->and($poItem->department_label_snapshot)->toBe('Kitchen')
        ->and($poItem->special_category)->toBe('barang_baru');
});

test('order utensil tanpa sisa stok atau alasan ditolak server', function (): void {
    $item = buatItemUtensil();

    $this->actingAs($this->user)
        ->postJson(route('procurement.purchase-orders.store-batch'), [
            'needed_at' => now()->toDateString(),
            'tabs'      => [
                'UTENSIL_PROJECT' => [[
                    'item_id'     => $item->id,
                    'unit_id'     => $this->unit->id,
                    'qty_ordered' => 5,
                ]],
            ],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors([
            'tabs.UTENSIL_PROJECT.0.remaining_stock',
            'tabs.UTENSIL_PROJECT.0.reason_code',
        ]);

    expect(PurchaseOrder::query()->where('po_type', 'UTENSIL_PROJECT')->exists())->toBeFalse();
});

test('departemen tanpa hak tab utensil ditolak server', function (): void {
    $item = buatItemUtensil();
    $this->department->update(['allowed_po_types' => ['DRYGOOD']]);

    $this->actingAs($this->user)
        ->postJson(route('procurement.purchase-orders.store-batch'), [
            'needed_at' => now()->toDateString(),
            'tabs'      => [
                'UTENSIL_PROJECT' => [[
                    'item_id'         => $item->id,
                    'unit_id'         => $this->unit->id,
                    'qty_ordered'     => 1,
                    'remaining_stock' => 0,
                    'reason_code'     => 'kurang',
                ]],
            ],
        ])
        ->assertStatus(422);

    expect(PurchaseOrder::query()->where('po_type', 'UTENSIL_PROJECT')->exists())->toBeFalse();
});

test('pembelian terakhir memakai PO outlet yang sama dan berlabel sumber', function (): void {
    $item = buatItemUtensil();
    $supplier = Supplier::query()->create([
        'tenant_id' => $this->tenant->id,
        'code'      => 'SUP-UTENSIL-TEST',
        'name'      => 'Supplier Tes',
        'is_active' => true,
    ]);

    foreach ([[$this->outletLain, 'PO-UP-LAIN', 111], [$this->outlet, 'PO-UP-SAMA', 222]] as [$outlet, $number, $price]) {
        $po = PurchaseOrder::query()->create([
            'tenant_id'    => $this->tenant->id,
            'outlet_id'    => $outlet->id,
            'department_id' => $this->department->id,
            'po_number'    => $number,
            'po_type'      => 'UTENSIL_PROJECT',
            'status'       => PurchaseOrder::STATUS_SENT,
            'supplier_id'  => $supplier->id,
            'requested_by' => $this->user->id,
            'sent_at'      => now()->subDay(),
        ]);
        PurchaseOrderItem::query()->create([
            'tenant_id'         => $this->tenant->id,
            'purchase_order_id' => $po->id,
            'item_id'           => $item->id,
            'unit_id'           => $this->unit->id,
            'qty_ordered'       => 3,
            'unit_cost'         => $price,
        ]);
    }

    $this->actingAs($this->user)
        ->getJson(route('api.items.last-purchase', ['item_id' => $item->id, 'outlet_id' => $this->outlet->id]))
        ->assertOk()
        ->assertJsonPath('data.source_label', 'Pembelian terakhir (PO FBI)')
        ->assertJsonPath('data.po_number', 'PO-UP-SAMA')
        ->assertJsonPath('data.supplier_name', 'Supplier Tes')
        ->assertJsonPath('data.price', 222);
});

test('pembelian terakhir kosong jujur lalu jatuh ke harga master berlabel', function (): void {
    $item = buatItemUtensil();

    $this->actingAs($this->user)
        ->getJson(route('api.items.last-purchase', ['item_id' => $item->id, 'outlet_id' => $this->outlet->id]))
        ->assertOk()
        ->assertJsonPath('data', null);

    $item->update(['last_purchase_price' => 15000]);

    $this->actingAs($this->user)
        ->getJson(route('api.items.last-purchase', ['item_id' => $item->id, 'outlet_id' => $this->outlet->id]))
        ->assertOk()
        ->assertJsonPath('data.source_label', 'Harga master terakhir')
        ->assertJsonPath('data.price', 15000);
});
