<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Order Utensil/Project cepat (arahan Elliot 24 Des 2026): PIC/staff bisa
 * order dulu walau satuan/barang belum ada di master. Satuan tulisan bebas
 * otomatis masuk master satuan bertanda perlu diverifikasi; barang baru
 * otomatis jadi master barang utensil berstatus INCOMPLETE berkode
 * sementara, dilengkapi kemudian di Master Barang Utensil. Semua kolom
 * nullable/berdefault aman untuk data lama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->boolean('needs_review')->default(false)->after('status');
            $table->foreignId('created_by')->nullable()->after('needs_review')
                ->constrained('users')->nullOnDelete();
        });

        Schema::table('items', function (Blueprint $table) {
            // COMPLETE = master lengkap; INCOMPLETE = dibuat cepat dari
            // order, detailnya dilengkapi kemudian. Null = barang lama.
            $table->string('master_status', 20)->nullable()->after('special_category');
            $table->string('quick_master_key', 64)->nullable()->after('master_status');
            $table->foreignId('master_created_by')->nullable()->after('quick_master_key')
                ->constrained('users')->nullOnDelete();
            $table->foreignId('master_completed_by')->nullable()->after('master_created_by')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('master_completed_at')->nullable()->after('master_completed_by');

            // Anti-dobel pengajuan yang sama/retry dalam satu tenant.
            $table->unique(['tenant_id', 'quick_master_key'], 'items_quick_master_unique');
        });

        Schema::table('purchase_order_items', function (Blueprint $table) {
            // Snapshot saat order dibuat: master barangnya belum lengkap,
            // ikut terkirim ke NEXA sebagai tanda is_new_item.
            $table->boolean('master_incomplete')->default(false)->after('special_category');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropColumn('master_incomplete');
        });

        Schema::table('items', function (Blueprint $table) {
            $table->dropUnique('items_quick_master_unique');
            $table->dropConstrainedForeignId('master_completed_by');
            $table->dropConstrainedForeignId('master_created_by');
            $table->dropColumn(['master_status', 'quick_master_key', 'master_completed_at']);
        });

        Schema::table('units', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('needs_review');
        });
    }
};
