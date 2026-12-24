<?php

use App\Models\User;
use App\Modules\Core\Models\Brand;
use App\Modules\Core\Models\Department;
use App\Modules\Core\Models\Outlet;
use App\Modules\Core\Models\Tenant;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Models\UtensilItemOutletPrice;
use App\Modules\Inventory\Models\UtensilItemPriceHistory;
use Database\Seeders\MinimumMasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        MinimumMasterDataSeeder::class,
    ]);

    $this->tenant = Tenant::query()->where('code', 'MKO')->firstOrFail();
    $this->department = Department::query()->where('tenant_id', $this->tenant->id)->where('code', 'BAR')->firstOrFail();
    $this->unit = Unit::query()->where('tenant_id', $this->tenant->id)->where('code', 'PCS')->first()
        ?? Unit::query()->create(['tenant_id' => $this->tenant->id, 'code' => 'PCS', 'name' => 'Pieces', 'abbreviation' => 'pcs']);

    $this->brandA = Brand::query()->create([
        'tenant_id' => $this->tenant->id, 'code' => 'BRAND-A-TEST', 'name' => 'Brand A Tes', 'status' => 'ACTIVE',
    ]);
    $this->brandB = Brand::query()->create([
        'tenant_id' => $this->tenant->id, 'code' => 'BRAND-B-TEST', 'name' => 'Brand B Tes', 'status' => 'ACTIVE',
    ]);
    $this->outletA1 = Outlet::query()->create([
        'tenant_id' => $this->tenant->id, 'brand_id' => $this->brandA->id,
        'code' => 'OUT-A1-TEST', 'name' => 'Outlet A1 Tes', 'status' => 'ACTIVE',
    ]);
    $this->outletA2 = Outlet::query()->create([
        'tenant_id' => $this->tenant->id, 'brand_id' => $this->brandA->id,
        'code' => 'OUT-A2-TEST', 'name' => 'Outlet A2 Tes', 'status' => 'ACTIVE',
    ]);
    $this->outletB1 = Outlet::query()->create([
        'tenant_id' => $this->tenant->id, 'brand_id' => $this->brandB->id,
        'code' => 'OUT-B1-TEST', 'name' => 'Outlet B1 Tes', 'status' => 'ACTIVE',
    ]);

    // Admin tanpa batasan outlet (akses global) untuk mengelola master.
    $this->user = User::query()->where('email', 'admin@sifobi.test')->firstOrFail();
    $this->user->update(['outlet_id' => null, 'department_id' => $this->department->id]);
});

function payloadMasterUtensil(array $override = []): array
{
    return array_merge([
        'canonical_sku' => 'UTN-MASTER-001',
        'name' => 'Gelas Ukur Master',
        'description' => 'Plastik 500 ml',
        'brand_id' => test()->brandA->id,
        'unit_id' => test()->unit->id,
        'primary_department_id' => test()->department->id,
        'special_category' => null,
        'outlet_ids' => [test()->outletA1->id, test()->outletA2->id],
        'is_active' => 1,
    ], $override);
}

test('master utensil tersimpan per brand outlet tanpa konversi', function (): void {
    $this->actingAs($this->user)
        ->post(route('master-data.utensil-items.store'), payloadMasterUtensil())
        ->assertRedirect();

    $item = Item::query()->where('canonical_sku', 'UTN-MASTER-001')->firstOrFail();

    expect($item->brand_id)->toBe($this->brandA->id)
        ->and($item->item_source)->toBe('UTENSIL_MASTER')
        ->and($item->po_destinations)->toBe(['UTENSIL_PROJECT'])
        ->and($item->base_unit_id)->toBe($this->unit->id)
        ->and($item->inventory_unit_id)->toBe($this->unit->id)
        ->and($item->purchase_unit_id)->toBe($this->unit->id)
        ->and((float) $item->inventory_ratio)->toBe(1.0)
        ->and((float) $item->purchase_ratio)->toBe(1.0)
        ->and($item->conversions()->count())->toBe(0)
        ->and($item->outlets->pluck('id')->sort()->values()->all())
        ->toBe(collect([$this->outletA1->id, $this->outletA2->id])->sort()->values()->all());
});

test('outlet brand lain ditolak untuk barang utensil', function (): void {
    $this->actingAs($this->user)
        ->post(route('master-data.utensil-items.store'), payloadMasterUtensil([
            'outlet_ids' => [$this->outletB1->id],
        ]))
        ->assertSessionHasErrors('outlet_ids.0');

    expect(Item::query()->where('canonical_sku', 'UTN-MASTER-001')->exists())->toBeFalse();
});

test('pembaruan harga per outlet tercatat dan tidak mengubah outlet lain', function (): void {
    $this->actingAs($this->user)
        ->post(route('master-data.utensil-items.store'), payloadMasterUtensil())
        ->assertRedirect();
    $item = Item::query()->where('canonical_sku', 'UTN-MASTER-001')->firstOrFail();

    $this->actingAs($this->user)->patch(route('master-data.utensil-items.prices.update', $item), [
        'outlet_id' => $this->outletA1->id, 'price' => 10000, 'supplier_name' => 'Supplier Satu',
    ])->assertRedirect();
    $this->actingAs($this->user)->patch(route('master-data.utensil-items.prices.update', $item), [
        'outlet_id' => $this->outletA2->id, 'price' => 12000,
    ])->assertRedirect();
    $this->actingAs($this->user)->patch(route('master-data.utensil-items.prices.update', $item), [
        'outlet_id' => $this->outletA1->id, 'price' => 11000,
    ])->assertRedirect();

    $priceA1 = UtensilItemOutletPrice::query()->where('item_id', $item->id)->where('outlet_id', $this->outletA1->id)->firstOrFail();
    $priceA2 = UtensilItemOutletPrice::query()->where('item_id', $item->id)->where('outlet_id', $this->outletA2->id)->firstOrFail();

    expect((float) $priceA1->price)->toBe(11000.0)
        ->and((float) $priceA2->price)->toBe(12000.0)
        ->and(UtensilItemPriceHistory::query()->where('item_id', $item->id)->count())->toBe(3);

    $last = UtensilItemPriceHistory::query()->where('item_id', $item->id)->latest('id')->firstOrFail();
    expect((float) $last->old_price)->toBe(10000.0)
        ->and((float) $last->new_price)->toBe(11000.0)
        ->and($last->outlet_id)->toBe($this->outletA1->id)
        ->and($last->changed_by)->toBe($this->user->id);
});

test('katalog utensil hanya barang outlet pemesan dengan harga outlet itu', function (): void {
    $this->actingAs($this->user)
        ->post(route('master-data.utensil-items.store'), payloadMasterUtensil([
            'outlet_ids' => [$this->outletA1->id],
        ]))->assertRedirect();
    $itemA = Item::query()->where('canonical_sku', 'UTN-MASTER-001')->firstOrFail();

    $this->actingAs($this->user)
        ->post(route('master-data.utensil-items.store'), payloadMasterUtensil([
            'canonical_sku' => 'UTN-MASTER-002',
            'name' => 'Gelas Ukur Outlet Lain',
            'outlet_ids' => [$this->outletA2->id],
        ]))->assertRedirect();

    $this->actingAs($this->user)->patch(route('master-data.utensil-items.prices.update', $itemA), [
        'outlet_id' => $this->outletA1->id, 'price' => 9000, 'supplier_name' => 'Supplier A1',
    ])->assertRedirect();

    // Admin global memilih outlet pemesan A1: hanya barang A1 yang tampil.
    $this->user->update(['outlet_id' => $this->outletA1->id]);
    $response = $this->actingAs($this->user)
        ->getJson(route('api.items.po-catalog', ['po_type' => 'UTENSIL_PROJECT', 'outlet_id' => $this->outletA1->id]))
        ->assertOk();

    $items = collect($response->json())->flatten(1)->keyBy('sku');
    expect($items)->toHaveKey('UTN-MASTER-001')
        ->and($items)->not->toHaveKey('UTN-MASTER-002')
        ->and($items['UTN-MASTER-001']['outlet_price'])->toBe(9000)
        ->and($items['UTN-MASTER-001']['outlet_price_label'])->toBe('Harga master outlet ini')
        ->and($items['UTN-MASTER-001']['conversion_hint'])->toBeNull();

    // Tanpa riwayat PO, pembelian terakhir jatuh ke harga master outlet.
    $this->actingAs($this->user)
        ->getJson(route('api.items.last-purchase', ['item_id' => $itemA->id, 'outlet_id' => $this->outletA1->id]))
        ->assertOk()
        ->assertJsonPath('data.source', 'master_outlet')
        ->assertJsonPath('data.source_label', 'Harga master outlet ini')
        ->assertJsonPath('data.price', 9000)
        ->assertJsonPath('data.supplier_name', 'Supplier A1');
});

test('tanpa permission master utensil tidak bisa dilihat atau diubah', function (): void {
    $tanpaAkses = User::query()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Tanpa Akses Tes',
        'email' => 'tanpa-akses-utensil@sifobi.test',
        'password' => Hash::make('password-tes'),
    ]);

    $this->actingAs($tanpaAkses)
        ->get(route('master-data.utensil-items.index'))
        ->assertForbidden();

    $this->actingAs($tanpaAkses)
        ->post(route('master-data.utensil-items.store'), payloadMasterUtensil())
        ->assertForbidden();
});

test('barang utensil nonaktif hilang dari katalog outlet', function (): void {
    $this->actingAs($this->user)
        ->post(route('master-data.utensil-items.store'), payloadMasterUtensil([
            'outlet_ids' => [$this->outletA1->id],
        ]))->assertRedirect();
    $item = Item::query()->where('canonical_sku', 'UTN-MASTER-001')->firstOrFail();

    $this->actingAs($this->user)
        ->delete(route('master-data.utensil-items.destroy', $item))
        ->assertRedirect(route('master-data.utensil-items.index'));

    expect($item->fresh()->is_active)->toBeFalse();

    $this->user->update(['outlet_id' => $this->outletA1->id]);
    $response = $this->actingAs($this->user)
        ->getJson(route('api.items.po-catalog', ['po_type' => 'UTENSIL_PROJECT', 'outlet_id' => $this->outletA1->id]))
        ->assertOk();

    expect(collect($response->json())->flatten(1)->pluck('sku'))->not->toContain('UTN-MASTER-001');
});
