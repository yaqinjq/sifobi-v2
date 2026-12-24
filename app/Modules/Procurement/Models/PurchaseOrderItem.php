<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Core\Models\Department;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\Unit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderItem extends Model
{
    protected $guarded = [];

    public const REASON_LABELS = [
        'rusak'       => 'Rusak',
        'kurang'      => 'Kurang',
        'operasional' => 'Operasional',
        'barang_baru' => 'Barang baru',
        'lainnya'     => 'Lainnya',
    ];

    public const SPECIAL_CATEGORY_LABELS = [
        'lnb'         => 'L&B',
        'elektronik'  => 'Elektronik',
        'seragam'     => 'Seragam',
        'barang_baru' => 'Barang baru',
    ];

    protected function casts(): array
    {
        return [
            'qty_ordered' => 'decimal:6',
            'unit_cost'   => 'decimal:4',
            'remaining_stock' => 'decimal:2',
            'master_incomplete' => 'boolean',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function displayName(): string
    {
        return $this->item_name_snapshot ?: ($this->item?->name ?? '—');
    }

    public function reasonLabel(): ?string
    {
        return $this->reason_code ? (self::REASON_LABELS[$this->reason_code] ?? $this->reason_code) : null;
    }

    public function specialCategoryLabel(): ?string
    {
        return $this->special_category
            ? (self::SPECIAL_CATEGORY_LABELS[$this->special_category] ?? $this->special_category)
            : null;
    }

    public function subtotal(): string
    {
        if (! $this->unit_cost) {
            return '0';
        }

        return bcmul((string) $this->qty_ordered, (string) $this->unit_cost, 4);
    }
}
