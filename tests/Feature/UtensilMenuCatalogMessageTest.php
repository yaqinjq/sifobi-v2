<?php

use App\Models\User;
use App\Modules\Core\Models\Outlet;
use App\Modules\Core\Models\Tenant;
use Database\Seeders\MinimumMasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        MinimumMasterDataSeeder::class,
    ]);

    $this->tenant = Tenant::query()->where('code', 'MKO')->firstOrFail();
    $this->outlet = Outlet::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'MKO_OUTLET_1')
        ->firstOrFail();

    app(PermissionRegistrar::class)->setPermissionsTeamId($this->tenant->id);

    // Admin berhak view_master_data, tanpa departemen seperti akun uji
    // visual 24 Desember 2026.
    $this->admin = User::query()->where('email', 'admin@sifobi.test')->firstOrFail();
    $this->admin->update(['outlet_id' => $this->outlet->id, 'department_id' => null]);

    // PIC outlet tidak berhak membuka master data.
    $this->pic = User::query()->create([
        'tenant_id' => $this->tenant->id,
        'outlet_id' => $this->outlet->id,
        'department_id' => null,
        'name' => 'PIC Tes Menu',
        'email' => 'pic-menu@sifobi.test',
        'password' => Hash::make('password'),
        'status' => 'ACTIVE',
    ]);
    $this->pic->assignRole('PIC_OUTLET');
});

test('menu master barang utensil tampil untuk yang berhak dan route master ter-render', function (): void {
    expect($this->admin->can('view_master_data'))->toBeTrue();

    // Layout memuat sidebar desktop dan sheet Lainnya mobile; keduanya
    // harus menautkan Master Barang Utensil untuk yang berhak.
    $this->actingAs($this->admin)
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertSee('Master Barang Utensil')
        ->assertSee(route('master-data.utensil-items.index'), false);

    $this->actingAs($this->admin)
        ->get(route('master-data.utensil-items.index'))
        ->assertOk()
        ->assertSee('Master Barang Utensil');
});

test('menu master barang utensil tidak tampil untuk yang tidak berhak', function (): void {
    expect($this->pic->can('view_master_data'))->toBeFalse();

    $this->actingAs($this->pic)
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertDontSee('Master Barang Utensil');

    $this->actingAs($this->pic)
        ->get(route('master-data.utensil-items.index'))
        ->assertForbidden();
});

test('pesan katalog utensil kosong jujur dan dropdown departemen manual dijelaskan', function (): void {
    $this->actingAs($this->admin)
        ->get(route('procurement.purchase-orders.create'))
        ->assertOk()
        // Pesan kosong baru: master dikelola di FBI, bukan sinkron NEXA,
        // dan menyebut akun belum punya departemen.
        ->assertSee('Belum ada barang master utensil aktif untuk brand/outlet ini')
        ->assertSee('Akun Anda belum punya departemen')
        ->assertSee('Master Data → Master Barang Utensil')
        ->assertDontSee('tersinkron dari NEXA')
        // Penjelasan pilihan manual untuk akun tanpa departemen.
        ->assertSee('Departemen dipilih manual karena akun Anda belum punya departemen')
        // Dropdown departemen tidak meregang setinggi kolom satuan.
        ->assertSee('grid grid-cols-2 gap-2 items-start', false)
        ->assertSee('sf-input text-sm w-full self-start', false);
});
