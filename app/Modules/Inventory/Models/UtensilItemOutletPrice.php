<?php

namespace App\Modules\Inventory\Models;

use App\Models\Scopes\TenantScope;
use App\Models\User;
use App\Modules\Core\Models\Outlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Harga berlaku satu barang utensil untuk satu outlet. Harga outlet lain
 * untuk barang yang sama disimpan di barisnya sendiri dan tidak ikut
 * berubah saat harga outlet ini diperbarui.
 */
class UtensilItemOutletPrice extends Model
{
    protected $fillable = [
        'tenant_id',
        'item_id',
        'outlet_id',
        'price',
        'supplier_name',
        'updated_by',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope);
    }

    protected function casts(): array
    {
        return [
            'price' => 'decimal:4',
        ];
    }
}
