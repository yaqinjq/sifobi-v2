<?php

use App\Models\User;
use App\Modules\Core\Models\Tenant;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\ItemCategory;
use App\Modules\Inventory\Models\Unit;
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
    $this->user = User::query()->where('email', 'admin@sifobi.test')->firstOrFail();

    $this->category = ItemCategory::query()->create([
        'tenant_id' => $this->tenant->id,
        'code'      => 'CAT-PHOTO-TEST',
        'name'      => 'Kategori Tes Foto',
        'status'    => 'ACTIVE',
        'is_active' => true,
    ]);

    $this->unit = Unit::query()->where('tenant_id', $this->tenant->id)->where('code', 'KG')->first()
        ?? Unit::query()->create(['tenant_id' => $this->tenant->id, 'code' => 'KG', 'name' => 'KG', 'abbreviation' => 'kg']);
});

function buatItemFotoPo(array $override = []): Item
{
    return Item::query()->create(array_merge([
        'tenant_id'         => test()->tenant->id,
        'item_category_id'  => test()->category->id,
        'name'              => 'Item Foto PO Test',
        'canonical_sku'     => 'FOTO-PO-001',
        'item_type'         => 'BAHAN_BAKU',
        'inventory_unit_id' => test()->unit->id,
        'purchase_unit_id'  => test()->unit->id,
        'base_unit_id'      => test()->unit->id,
        'track_stock'       => true,
        'is_active'         => true,
    ], $override));
}

test('katalog PO membawa photo_url untuk item berfoto dan null untuk item tanpa foto', function (): void {
    buatItemFotoPo([
        'name'          => 'Item Wipro Berfoto',
        'canonical_sku' => 'FOTO-WIPRO-001',
        'item_source'   => 'WIPRO',
        'photo'         => 'tenants/'.$this->tenant->id.'/items/foto-wipro.jpg',
    ]);
    buatItemFotoPo([
        'name'          => 'Item Wipro Tanpa Foto',
        'canonical_sku' => 'FOTO-WIPRO-002',
        'item_source'   => 'WIPRO',
        'photo'         => null,
    ]);

    $response = $this->actingAs($this->user)
        ->getJson(route('api.items.po-catalog', ['po_type' => 'CENTRAL_KITCHEN']));

    $response->assertOk();
    $items = collect($response->json())->flatten(1)->keyBy('sku');

    expect($items['FOTO-WIPRO-001']['photo_url'])
        ->toEndWith('/storage/tenants/'.$this->tenant->id.'/items/foto-wipro.jpg')
        ->and($items['FOTO-WIPRO-002']['photo_url'])->toBeNull();
});

test('pencarian item PO membawa photo_url untuk item berfoto dan null untuk item tanpa foto', function (): void {
    buatItemFotoPo([
        'name'          => 'Gelas Foto Drygood',
        'canonical_sku' => 'FOTO-DRY-001',
        'photo'         => 'tenants/'.$this->tenant->id.'/items/gelas.jpg',
    ]);
    buatItemFotoPo([
        'name'          => 'Gelas Tanpa Foto Drygood',
        'canonical_sku' => 'FOTO-DRY-002',
        'photo'         => null,
    ]);

    $response = $this->actingAs($this->user)
        ->getJson(route('api.items.search-for-po', ['q' => 'Gelas', 'po_type' => 'DRYGOOD']));

    $response->assertOk();
    $items = collect($response->json())->keyBy('sku');

    expect($items['FOTO-DRY-001']['photo_url'])
        ->toEndWith('/storage/tenants/'.$this->tenant->id.'/items/gelas.jpg')
        ->and($items['FOTO-DRY-002']['photo_url'])->toBeNull();
});

test('foto item tenant lain tidak bocor ke katalog dan pencarian PO', function (): void {
    $tenantLain = Tenant::query()->create([
        'code' => 'LAIN',
        'name' => 'Tenant Lain',
    ]);

    $categoryLain = ItemCategory::query()->create([
        'tenant_id' => $tenantLain->id,
        'code'      => 'CAT-PHOTO-LAIN',
        'name'      => 'Kategori Tenant Lain',
        'status'    => 'ACTIVE',
        'is_active' => true,
    ]);

    $unitLain = Unit::query()->create([
        'tenant_id'    => $tenantLain->id,
        'code'         => 'KG',
        'name'         => 'KG',
        'abbreviation' => 'kg',
    ]);

    Item::query()->create([
        'tenant_id'         => $tenantLain->id,
        'item_category_id'  => $categoryLain->id,
        'name'              => 'Item Rahasia Tenant Lain',
        'canonical_sku'     => 'FOTO-LAIN-001',
        'item_source'       => 'WIPRO',
        'item_type'         => 'WIP_L1',
        'inventory_unit_id' => $unitLain->id,
        'purchase_unit_id'  => $unitLain->id,
        'base_unit_id'      => $unitLain->id,
        'photo'             => 'tenants/'.$tenantLain->id.'/items/rahasia.jpg',
        'track_stock'       => true,
        'is_active'         => true,
    ]);

    $katalog = $this->actingAs($this->user)
        ->getJson(route('api.items.po-catalog', ['po_type' => 'CENTRAL_KITCHEN']));
    $katalog->assertOk();
    expect(collect($katalog->json())->flatten(1)->pluck('sku'))
        ->not->toContain('FOTO-LAIN-001');

    $pencarian = $this->actingAs($this->user)
        ->getJson(route('api.items.search-for-po', ['q' => 'Rahasia', 'po_type' => 'CENTRAL_KITCHEN']));
    $pencarian->assertOk();
    expect(collect($pencarian->json())->pluck('sku'))
        ->not->toContain('FOTO-LAIN-001');
});

test('halaman create Purchase Order ter-render dan handler foto tidak bentrok direktif Blade @error', function (): void {
    // Regresi 500 24 Des 2026: handler Alpine ditulis @error="..." sehingga
    // ter-compile sebagai direktif validasi Blade tanpa @enderror dan compiled
    // view cacat. Handler yang benar adalah x-on:error="...".
    $blade = file_get_contents(resource_path('views/procurement/purchase-orders/create.blade.php'));

    expect($blade)
        ->not->toContain('@error=')
        ->toContain('x-on:error="item.photo_error = true"')
        ->toContain('x-on:error="result.photo_error = true"')
        ->toContain('x-on:error="row.photo_error = true"');

    $this->actingAs($this->user)
        ->get(route('procurement.purchase-orders.create'))
        ->assertOk()
        ->assertSee('x-on:error=', false)
        ->assertDontSee('@error=', false);
});
