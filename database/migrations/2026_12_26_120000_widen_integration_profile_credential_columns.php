<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hotfix 26 Des 2026: simpan profil integrasi NEXA gagal 500
 * (SQLSTATE[22001] 1406 Data too long for column 'auth_token').
 * Token 64 karakter yang dienkripsi model IntegrationProfile menjadi
 * payload jauh lebih panjang dari varchar lama. Keempat kolom kredensial
 * terenkripsi (auth_token, api_token, auth_password, password)
 * dilebarkan menjadi text; data profil OCIA/WIPRO yang ada tidak diubah.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $columns = ['auth_token', 'api_token', 'auth_password', 'password'];

    public function up(): void
    {
        foreach ($this->columns as $column) {
            if (Schema::hasColumn('integration_profiles', $column)) {
                Schema::table('integration_profiles', function (Blueprint $table) use ($column) {
                    $table->text($column)->nullable()->change();
                });
            }
        }
    }

    public function down(): void
    {
        // Kembali ke varchar(255) hanya aman bila belum ada nilai
        // terenkripsi yang lebih panjang; data yang sudah terlanjur
        // panjang akan terpotong, jadi down ini untuk rollback darurat.
        foreach ($this->columns as $column) {
            if (Schema::hasColumn('integration_profiles', $column)) {
                Schema::table('integration_profiles', function (Blueprint $table) use ($column) {
                    $table->string($column)->nullable()->change();
                });
            }
        }
    }
};
