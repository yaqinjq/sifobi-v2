<?php

use App\Modules\Core\Models\IntegrationProfile;
use App\Modules\Core\Models\Tenant;
use Database\Seeders\MinimumMasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
 * Regresi 26 Des 2026: profil NEXA dengan token 64 karakter gagal
 * disimpan (Data too long for column 'auth_token') karena nilai
 * terenkripsi melebihi varchar lama. Keempat kolom kredensial
 * terenkripsi harus menampung payload enkripsinya dan terbaca kembali.
 */
test('profil integrasi dengan token 64 karakter tersimpan dan terbaca kembali', function (): void {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        MinimumMasterDataSeeder::class,
    ]);

    $tenant = Tenant::query()->where('code', 'MKO')->firstOrFail();
    $token = str_repeat('a1', 32); // 64 karakter, seperti MASTER_API_KEY hex

    $profile = IntegrationProfile::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id,
        'code' => 'NEXA',
        'provider' => 'NEXA',
        'name' => 'NEXA Purchasing Project Tes',
        'base_url' => 'https://nexa.example.test',
        'auth_mode' => 'BEARER',
        'auth_type' => 'BEARER',
        'auth_token' => $token,
        'api_token' => $token,
        'auth_password' => $token,
        'password' => $token,
        'is_active' => true,
    ]);

    $raw = DB::table('integration_profiles')->where('id', $profile->id)->first();

    foreach (['auth_token', 'api_token', 'auth_password', 'password'] as $column) {
        expect(strlen($raw->{$column}))->toBeGreaterThan(255)
            ->and($profile->fresh()->{$column})->toBe($token);
    }
});
