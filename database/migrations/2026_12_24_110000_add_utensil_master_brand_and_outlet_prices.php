<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master barang Utensil/Project per brand/outlet (arahan Elliot 24 Des 2026).
 *
 * Barang utensil dikelola di FBI mirip master bahan baku, tetapi tanpa
 * konversi satuan: satu satuan order saja, yang diperbarui hanya harga
 * untuk masing-masing outlet. Kolom brand_id di items menandai brand
 * pemilik barang utensil (nullable, barang lama tidak berubah); cakupan
 * outlet memakai pivot item_outlets yang sudah ada. Harga berlaku per
 * outlet disimpan di utensil_item_outlet_prices dan setiap pembaruannya
 * dicatat di utensil_item_price_histories.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->foreignId('brand_id')->nullable()->after('tenant_id')
                ->constrained('brands')->nullOnDelete();
        });

        Schema::create('utensil_item_outlet_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained('outlets')->cascadeOnDelete();
            $table->decimal('price', 15, 4);
            $table->string('supplier_name')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['item_id', 'outlet_id'], 'utensil_price_item_outlet_unique');
            $table->index(['tenant_id', 'outlet_id'], 'utensil_price_tenant_outlet_idx');
        });

        Schema::create('utensil_item_price_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained('outlets')->cascadeOnDelete();
            $table->decimal('old_price', 15, 4)->nullable();
            $table->decimal('new_price', 15, 4);
            $table->string('supplier_name')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'item_id', 'outlet_id'], 'utensil_price_hist_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('utensil_item_price_histories');
        Schema::dropIfExists('utensil_item_outlet_prices');

        Schema::table('items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('brand_id');
        });
    }
};
