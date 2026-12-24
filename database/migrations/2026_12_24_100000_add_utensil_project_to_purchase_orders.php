<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tab Utensil/Project (PR kedua rancangan FBI–NEXA).
 *
 * Semua kolom baru nullable dan bersifat menambah: tab lama tidak berubah
 * perilakunya. item_id dibuat nullable khusus baris pengajuan barang baru
 * yang belum ada di katalog; validasi aplikasi mewajibkan snapshot nama,
 * satuan, departemen, dan alasan barang_baru untuk baris seperti itu.
 * Kolom nexa_* disiapkan untuk PR integrasi berikutnya, belum diisi PR ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->string('special_category', 30)->nullable()->after('item_source');
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreignId('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities')->nullOnDelete();
            $table->string('brand_name_snapshot')->nullable();
            $table->string('outlet_code_snapshot', 60)->nullable();
            $table->string('legal_entity_name_snapshot')->nullable();
            $table->unsignedBigInteger('nexa_order_id')->nullable();
            $table->string('nexa_status', 40)->nullable();
            $table->string('nexa_po_number')->nullable();
            $table->json('nexa_waiting_for')->nullable();
            $table->timestamp('nexa_last_event_at')->nullable();
            $table->string('idempotency_key')->nullable();
            $table->unique(['tenant_id', 'idempotency_key'], 'po_tenant_idempotency_unique');
        });

        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('item_id')->nullable()->change();
            $table->decimal('remaining_stock', 14, 2)->nullable();
            $table->string('reason_code', 30)->nullable();
            $table->string('special_category', 30)->nullable();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('department_label_snapshot', 60)->nullable();
            $table->string('item_code_snapshot', 60)->nullable();
            $table->string('item_name_snapshot')->nullable();
            $table->text('specification_snapshot')->nullable();
            $table->string('photo_snapshot_url')->nullable();
            $table->string('unit_name_snapshot', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
            $table->dropColumn([
                'remaining_stock',
                'reason_code',
                'special_category',
                'department_label_snapshot',
                'item_code_snapshot',
                'item_name_snapshot',
                'specification_snapshot',
                'photo_snapshot_url',
                'unit_name_snapshot',
            ]);
            // item_id sengaja tidak dikembalikan wajib: baris pengajuan
            // barang baru yang sudah tersimpan tidak punya item_id.
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropUnique('po_tenant_idempotency_unique');
            $table->dropConstrainedForeignId('brand_id');
            $table->dropConstrainedForeignId('legal_entity_id');
            $table->dropColumn([
                'brand_name_snapshot',
                'outlet_code_snapshot',
                'legal_entity_name_snapshot',
                'nexa_order_id',
                'nexa_status',
                'nexa_po_number',
                'nexa_waiting_for',
                'nexa_last_event_at',
                'idempotency_key',
            ]);
        });

        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn('special_category');
        });
    }
};
