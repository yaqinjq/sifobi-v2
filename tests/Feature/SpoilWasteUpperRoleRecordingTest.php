<?php

use App\Models\User;
use App\Modules\Core\Models\Department;
use App\Modules\Core\Models\Outlet;
use App\Modules\Core\Models\Tenant;
use App\Modules\Inventory\Models\Item;
use App\Modules\Operations\Models\SpoilWaste;
use Database\Seeders\MinimumMasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Regresi bug 2026-11-28 (video user, versi mobile): akun role atas
 * multi-outlet TANPA departemen menekan "+ Catat" -> dilempar ke "Pilih
 * Outlet Aktif" -> pilih outlet -> kembali ke daftar -> "+ Catat" lagi ->
 * pilih outlet lagi... selamanya. Penyebab: create() mengarahkan ke
 * pemilih outlet setiap kali hasValidSpoilScope() gagal, padahal yang
 * kurang adalah DEPARTEMEN, bukan outlet. Keputusan user: role atas
 * (izin view_all_spoil) memilih departemen sendiri saat mencatat.
 */
beforeEach(function (): void {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        MinimumMasterDataSeeder::class,
    ]);

    $this->tenant = Tenant::query()->where('code', 'MKO')->firstOrFail();
    $this->outlet1 = Outlet::query()->where('tenant_id', $this->tenant->id)->where('code', 'MKO_OUTLET_1')->firstOrFail();
    $this->outlet2 = Outlet::query()->where('tenant_id', $this->tenant->id)->where('code', 'MKO_OUTLET_2')->firstOrFail();
    $this->bar = Department::query()->where('code', 'BAR')->firstOrFail();
    $this->kitchen = Department::query()->where('code', 'KITCHEN')->firstOrFail();
    $this->item = Item::query()->where('canonical_sku', 'MKO-AJINOMOTO-500GR')->firstOrFail();
    $this->item->update(['primary_department_id' => $this->kitchen->id]);

    $this->manager = User::factory()->create([
        'tenant_id' => $this->tenant->id,
        'department_id' => null,
        'status' => 'ACTIVE',
    ]);
    $this->manager->assignRole('MANAGER_AREA');
    $this->manager->outlets()->sync([$this->outlet1->id, $this->outlet2->id]);
});

test('role atas multi-outlet tanpa departemen: Catat -> pilih outlet -> langsung ke form, tidak berulang', function (): void {
    $this->actingAs($this->manager)
        ->get(route('operations.spoil-wastes.create'))
        ->assertRedirect(route('operations.spoil-wastes.select-outlet', ['next' => 'create']));

    $this->actingAs($this->manager)
        ->post(route('operations.spoil-wastes.set-outlet'), ['outlet_id' => $this->outlet1->id, 'next' => 'create'])
        ->assertRedirect(route('operations.spoil-wastes.create'));

    $response = $this->actingAs($this->manager)
        ->get(route('operations.spoil-wastes.create'))
        ->assertOk();

    // Bisa memilih departemen mana pun, outlet cuma outlet aktifnya.
    expect($response->viewData('departments')->pluck('id')->all())->toContain($this->bar->id, $this->kitchen->id)
        ->and($response->viewData('outlets')->pluck('id')->all())->toBe([$this->outlet1->id]);
});

test('role atas mencatat spoil utk departemen pilihannya; outlet tetap outlet aktif, bukan kiriman form', function (): void {
    $this->actingAs($this->manager)->post(route('operations.spoil-wastes.set-outlet'), ['outlet_id' => $this->outlet1->id]);

    $this->actingAs($this->manager)
        ->post(route('operations.spoil-wastes.store'), [
            'outlet_id' => $this->outlet2->id, // dimanipulasi -- harus diabaikan
            'department_id' => $this->kitchen->id,
            'recorded_date' => now()->toDateString(),
            'items' => [[
                'item_id' => $this->item->id,
                'qty_whole' => '0',
                'qty_loose' => '3',
                'reason_category' => SpoilWaste::REASON_RUSAK,
            ]],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $spoil = SpoilWaste::query()->firstOrFail();

    expect($spoil->outlet_id)->toBe($this->outlet1->id)
        ->and($spoil->department_id)->toBe($this->kitchen->id);
});

test('pencarian item role atas mengikuti departemen yang dipilih di form', function (): void {
    $this->actingAs($this->manager)->post(route('operations.spoil-wastes.set-outlet'), ['outlet_id' => $this->outlet1->id]);

    $kitchenResults = collect($this->actingAs($this->manager)
        ->getJson(route('operations.spoil-wastes.search-items', ['q' => 'ajinomoto', 'department_id' => $this->kitchen->id]))
        ->assertOk()->json())->where('type', 'item');

    $barResults = collect($this->actingAs($this->manager)
        ->getJson(route('operations.spoil-wastes.search-items', ['q' => 'ajinomoto', 'department_id' => $this->bar->id]))
        ->assertOk()->json())->where('type', 'item');

    expect($kitchenResults->pluck('id')->all())->toContain($this->item->id)
        ->and($barResults->pluck('id')->all())->not->toContain($this->item->id);
});

test('Isi Massal role atas: pilih outlet lalu kembali ke Isi Massal, bisa pilih departemen', function (): void {
    $this->actingAs($this->manager)
        ->get(route('operations.spoil-wastes.fill'))
        ->assertRedirect(route('operations.spoil-wastes.select-outlet', ['next' => 'fill']));

    $this->actingAs($this->manager)
        ->post(route('operations.spoil-wastes.set-outlet'), ['outlet_id' => $this->outlet1->id, 'next' => 'fill'])
        ->assertRedirect(route('operations.spoil-wastes.fill'));

    $this->actingAs($this->manager)
        ->get(route('operations.spoil-wastes.fill'))
        ->assertOk()
        ->assertSee('Pilih departemen');

    $this->actingAs($this->manager)
        ->get(route('operations.spoil-wastes.fill-template', ['department_id' => $this->kitchen->id]))
        ->assertOk();
});

test('staff multi-outlet tanpa departemen: pesan jelas, BUKAN berulang ke pemilih outlet', function (): void {
    $staff = User::factory()->create(['tenant_id' => $this->tenant->id, 'department_id' => null, 'status' => 'ACTIVE']);
    $staff->assignRole('STAFF_BAR');
    $staff->outlets()->sync([$this->outlet1->id, $this->outlet2->id]);

    $this->actingAs($staff)->post(route('operations.spoil-wastes.set-outlet'), ['outlet_id' => $this->outlet1->id]);

    $this->actingAs($staff)
        ->get(route('operations.spoil-wastes.create'))
        ->assertForbidden()
        ->assertSee('belum punya Departemen');
});

test('staff biasa tetap terkunci ke departemennya sendiri walau kirim department_id lain', function (): void {
    $staff = User::factory()->create([
        'tenant_id' => $this->tenant->id, 'outlet_id' => $this->outlet1->id,
        'department_id' => $this->kitchen->id, 'status' => 'ACTIVE',
    ]);
    $staff->assignRole('STAFF_KITCHEN');

    $this->actingAs($staff)->post(route('operations.spoil-wastes.store'), [
        'outlet_id' => $this->outlet1->id,
        'department_id' => $this->bar->id,
        'recorded_date' => now()->toDateString(),
        'items' => [['item_id' => $this->item->id, 'qty_loose' => '1', 'reason_category' => SpoilWaste::REASON_RUSAK]],
    ])->assertRedirect();

    expect(SpoilWaste::query()->firstOrFail()->department_id)->toBe($this->kitchen->id);
});
