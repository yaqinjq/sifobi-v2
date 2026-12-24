<?php

namespace App\Modules\Inventory\Models;

use App\Models\Scopes\TenantScope;
use App\Models\User;
use App\Modules\Core\Models\Outlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Riwayat pembaruan harga barang utensil per outlet: harga lama, harga
 * baru, supplier saat itu, siapa yang mengubah, dan kapan.
 */
class UtensilItemPriceHistory extends Model
{
    protected $fillable = [
        'tenant_id',
        'item_id',
        'outlet_id',
        'old_price',
        'new_price',
        'supplier_name',
        'changed_by',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope);
    }

    protected function casts(): array
    {
        return [
            'old_price' => 'decimal:4',
            'new_price' => 'decimal:4',
        ];
    }
}
