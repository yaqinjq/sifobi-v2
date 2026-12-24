<?php

namespace App\Modules\Inventory\Models;

use App\Models\Scopes\TenantScope;
use App\Modules\Core\Models\Brand;
use App\Modules\Core\Models\Department;
use App\Modules\Core\Models\Outlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Item extends Model
{
    use LogsActivity;

    protected $fillable = [
        'tenant_id',
        'brand_id',
        'item_category_id',
        'inventory_unit_id',
        'purchase_unit_id',
        'base_unit_id',
        'inventory_ratio',
        'purchase_ratio',
        'yield_pct',
        'last_purchase_price',
        'canonical_sku',
        'wipro_product_code',
        'ocia_product_id',
        'name',
        'description',
        'photo',
        'keterangan_pembeda',
        'item_type',
        'item_jenis_id',
        'opname_frequency',
        'primary_department_id',
        'track_expiry',
        'barcode',
        'standard_cost',
        'min_stock',
        'track_stock',
        'is_active',
        'po_destinations',
        'item_source',
        'special_category',
        'master_status',
        'quick_master_key',
        'master_created_by',
        'master_completed_by',
        'master_completed_at',
    ];

    /**
     * Filter items available for a given PO type.
     * Items with no po_destinations appear in all tabs (catch-all).
     */
    public function scopeForPoType(\Illuminate\Database\Eloquent\Builder $query, string $poType): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where(function ($q) use ($poType) {
            $q->whereNull('po_destinations')
              ->orWhereJsonContains('po_destinations', $poType);
        });
    }

    /**
     * URL foto barang untuk ditampilkan, mengikuti pola master data item
     * (asset('storage/...')). Null bila barang belum punya foto, supaya
     * frontend menampilkan placeholder, bukan gambar rusak.
     */
    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo ? asset('storage/'.$this->photo) : null;
    }

    /**
     * Katalog Utensil/Project hanya berisi barang yang memang ditandai untuk
     * tab ini (master utensil per brand/outlet memberi tanda ini). Barang lama
     * dengan po_destinations null TIDAK ikut masuk, supaya katalog utensil
     * tidak tercampur seluruh master bahan dan tampil kosong rapi sebelum
     * master utensil diisi.
     */
    public function scopeForUtensilProject(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where(function ($q) {
            $q->whereJsonContains('po_destinations', 'UTENSIL_PROJECT')
              ->orWhere('item_source', 'NEXA_PP');
        });
    }

    /** Master dibuat cepat dari order dan detailnya belum dilengkapi. */
    public function isMasterIncomplete(): bool
    {
        return $this->master_status === 'INCOMPLETE';
    }

    public function getSpecificationAttribute(): ?string
    {
        $parts = array_filter([
            trim((string) $this->description),
            trim((string) $this->keterangan_pembeda),
        ]);

        return $parts ? implode(' · ', array_unique($parts)) : null;
    }

    public function getDepartmentLabelAttribute(): ?string
    {
        $department = $this->primaryDepartment;
        if (! $department) {
            $department = $this->relationLoaded('departments') ? $this->departments->first() : null;
        }
        if (! $department) {
            return null;
        }

        return match (strtoupper(trim((string) ($department->code ?: $department->name)))) {
            'BAR' => 'Bar',
            'KITCHEN' => 'Kitchen',
            'SERVICE' => 'Service',
            default => $department->name ?: $department->code,
        };
    }

    /** Brand pemilik barang utensil; null untuk barang lama/bahan baku. */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** Harga berlaku barang utensil per outlet. */
    public function utensilOutletPrices(): HasMany
    {
        return $this->hasMany(UtensilItemOutletPrice::class)->orderBy('outlet_id');
    }

    /** Riwayat pembaruan harga barang utensil per outlet, terbaru dulu. */
    public function utensilPriceHistories(): HasMany
    {
        return $this->hasMany(UtensilItemPriceHistory::class)->latest('id');
    }

    public function inventoryUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'inventory_unit_id');
    }

    public function purchaseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'purchase_unit_id');
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'item_category_id');
    }

    public function departmentCategories(): HasMany
    {
        return $this->hasMany(ItemDepartmentCategory::class);
    }

    public function departmentSortOrders(): HasMany
    {
        return $this->hasMany(ItemDepartmentSortOrder::class);
    }

    /**
     * Kategori efektif untuk item ini KHUSUS departemen tertentu -- kalau
     * ada override di item_department_categories, pakai itu; kalau tidak,
     * fallback ke kategori global (item_category_id). Dipakai supaya item
     * yang dipakai lintas departemen (mis. Tepung Maizena: "Other" di BAR,
     * "Rice & Flour" di PASTRY) bisa tampil beda tergantung sesi Opname
     * departemen mana yang sedang dilihat -- lihat
     * OpnameController::formSortKey()/categoryOptionsForSession().
     */
    public function categoryForDepartment(?int $departmentId): ?ItemCategory
    {
        if ($departmentId) {
            $override = $this->relationLoaded('departmentCategories')
                ? $this->departmentCategories->firstWhere('department_id', $departmentId)
                : $this->departmentCategories()->where('department_id', $departmentId)->first();

            if ($override) {
                return $override->relationLoaded('category') ? $override->category : $override->category()->first();
            }
        }

        return $this->category;
    }

    /**
     * Urutan item ini DI DALAM sub kategorinya untuk departemen tertentu --
     * opsional/sparse (lihat item_department_sort_orders), diisi lewat
     * Settings > Urutan Item per Departemen. null kalau belum di-mapping,
     * dipakai formSortKey() untuk menaruh item yang belum di-mapping di
     * BELAKANG item yang sudah (bukan tercampur alfabetis di antaranya).
     */
    public function sortOrderForDepartment(?int $departmentId): ?int
    {
        if (! $departmentId) {
            return null;
        }

        $row = $this->relationLoaded('departmentSortOrders')
            ? $this->departmentSortOrders->firstWhere('department_id', $departmentId)
            : $this->departmentSortOrders()->where('department_id', $departmentId)->first();

        return $row?->sort_order;
    }

    /**
     * Kunci urutan "Sesuai Form" untuk item ini di departemen tertentu:
     * kategori utama (sort_order+nama) lalu sub kategori (sort_order),
     * lalu urutan item (kalau sudah di-mapping, lihat
     * sortOrderForDepartment()) lalu nama item -- sumber tunggal dipakai
     * oleh OpnameController::formSortKey() (tampilan Opname harian) DAN
     * OpnameMonthlyImportTemplate (template import bulanan), supaya
     * keduanya konsisten. Item yang belum punya urutan eksplisit jatuh ke
     * belakang item yang sudah di-mapping di sub kategori yang sama,
     * diurutkan alfabetis di antara sesamanya.
     */
    public function formSortKey(?int $departmentId): string
    {
        $leaf = $this->categoryForDepartment($departmentId);
        $parent = $leaf?->parent ?? $leaf;
        $childOrder = ($leaf && $leaf->parent_id) ? $leaf->sort_order : 0;
        $itemOrder = $this->sortOrderForDepartment($departmentId);

        return sprintf(
            '%05d|%s|%05d|%05d|%s',
            $parent?->sort_order ?? 0,
            $parent?->name ?? '',
            $childOrder,
            $itemOrder ?? 99999,
            $this->name ?? ''
        );
    }

    public function primaryDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'primary_department_id');
    }

    public function jenis(): BelongsTo
    {
        return $this->belongsTo(ItemJenis::class, 'item_jenis_id');
    }

    public function itemJenis(): BelongsTo
    {
        return $this->jenis();
    }

    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(
            Department::class,
            'item_departments',
            'item_id',
            'department_id'
        )->withTimestamps();
    }

    public function outlets(): BelongsToMany
    {
        return $this->belongsToMany(
            Outlet::class,
            'item_outlets',
            'item_id',
            'outlet_id'
        )->withPivot('tenant_id', 'status', 'opname_frequency')
            ->withTimestamps();
    }

    public function conversions(): HasMany
    {
        return $this->hasMany(UnitConversion::class);
    }

    public function brandAliases(): HasMany
    {
        return $this->hasMany(ItemBrandAlias::class, 'item_id');
    }

    public function stockConfigs(): HasMany
    {
        return $this->hasMany(ItemStockConfig::class, 'item_id');
    }

    public function stockConfigForOutlet(int $outletId): ?ItemStockConfig
    {
        return $this->stockConfigs->firstWhere('outlet_id', $outletId);
    }

    public function aliasByBrand(int $brandId): ?ItemBrandAlias
    {
        return $this->brandAliases->firstWhere('brand_id', $brandId);
    }

    public function masterUnitId(): ?int
    {
        return $this->base_unit_id ?: $this->inventory_unit_id;
    }

    /**
     * Dipakai Inventory Simple (InventoryCountService::resolveLineConfig(),
     * InventoryCountTemplateItem::configIssues()) -- SATU sumber kebenaran
     * utk "apakah item ini punya pasangan unit+rasio yang valid utk
     * konversi Utuh/Ecer", supaya logika blokir submit dan badge Master
     * Data tidak pernah divergen.
     */
    public function hasValidInventoryRatio(): bool
    {
        return $this->inventory_unit_id
            && $this->base_unit_id
            && (int) $this->inventory_unit_id !== (int) $this->base_unit_id
            && $this->inventory_ratio
            && bccomp((string) $this->inventory_ratio, '0', 6) > 0;
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('master-data')
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    protected function casts(): array
    {
        return [
            'standard_cost'      => 'decimal:4',
            'min_stock'          => 'decimal:6',
            'inventory_ratio'    => 'decimal:6',
            'purchase_ratio'     => 'decimal:6',
            'yield_pct'          => 'decimal:2',
            'last_purchase_price' => 'decimal:4',
            'track_expiry'       => 'boolean',
            'track_stock'        => 'boolean',
            'is_active'          => 'boolean',
            'po_destinations'    => 'array',
            'item_source'        => 'string',
            'master_completed_at' => 'datetime',
        ];
    }
}
