<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Integrasi FBI ke NEXA Purchasing Project: catatan status terakhir dari
 * callback (mis. alasan dikembalikan/ditolak) dan event_id callback
 * terakhir untuk idempotensi. Kolom nexa_* lain sudah disiapkan migration
 * tab Utensil/Project. Semua nullable, tab lama tidak berubah perilaku.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->string('nexa_status_note', 2000)->nullable()->after('nexa_status');
            $table->string('nexa_last_event_id', 120)->nullable()->after('nexa_last_event_at');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn(['nexa_status_note', 'nexa_last_event_id']);
        });
    }
};
