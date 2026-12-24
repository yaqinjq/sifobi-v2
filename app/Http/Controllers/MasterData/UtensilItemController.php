<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\UtensilItemRequest;
use App\Modules\Core\Models\Brand;
use App\Modules\Core\Models\Department;
use App\Modules\Core\Models\Outlet;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\ItemCategory;
use App\Modules\Inventory\Models\ItemJenis;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Models\UtensilItemOutletPrice;
use App\Modules\Inventory\Models\UtensilItemPriceHistory;
use App\Services\UtensilQuickMasterService;
use App\Support\Decimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Master barang Utensil/Project per brand/outlet.
 *
 * Mengikuti pola master bahan baku (ItemController), tetapi barangnya
 * dimiliki satu brand, hanya tampil di outlet brand itu yang dipilih,
 * tanpa konversi satuan, dan yang diperbarui hanya harga per outlet
 * (tercatat riwayatnya). Katalog tab Utensil/Project membaca master ini.
 */
class UtensilItemController extends Controller
{
    public function index(Request $request): View
    {
        $tenantId = $this->tenantId($request);
        $search = $request->string('q')->toString();
        $brandFilter = $request->string('brand_id')->toString();
        $outletFilter = $request->string('outlet_id')->toString();
        $deptFilter = $request->string('dept_id')->toString();
        $specialFilter = $request->string('special_category')->toString();
        $statusFilter = $request->string('status')->toString();

        $query = Item::query()
            ->with(['brand', 'baseUnit', 'category', 'primaryDepartment', 'outlets', 'utensilOutletPrices'])
            ->where('tenant_id', $tenantId)
            ->where('item_source', 'UTENSIL_MASTER');

        // Akun outlet hanya melihat barang outletnya; akun global
        // (accessibleOutletIds kosong) melihat semua.
        $accessible = array_map('intval', $request->user()->accessibleOutletIds());
        if ($accessible !== []) {
            $query->whereHas('outlets', fn ($q) => $q->whereIn('outlets.id', $accessible));
        }

        if ($search !== '') {
            $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('canonical_sku', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%"));
        }
        if ($brandFilter !== '') {
            $query->where('brand_id', (int) $brandFilter);
        }
        if ($outletFilter !== '') {
            $query->whereHas('outlets', fn ($q) => $q->where('outlets.id', (int) $outletFilter));
        }
        if ($deptFilter !== '') {
            $query->where('primary_department_id', (int) $deptFilter);
        }
        if ($specialFilter !== '') {
            $query->where('special_category', $specialFilter);
        }
        if ($statusFilter === 'incomplete') {
            $query->where('master_status', 'INCOMPLETE');
        } elseif ($statusFilter !== '') {
            $query->where('is_active', $statusFilter === 'active');
        }

        return view('master-data.utensil-items.index', [
            'items' => $query->orderBy('name')->paginate(25)->withQueryString(),
            'brands' => $this->brands($tenantId),
            'outlets' => $this->outlets($request, $tenantId),
            'departments' => $this->departments($tenantId),
            'specialCategories' => UtensilItemRequest::SPECIAL_CATEGORIES,
            'search' => $search,
            'brandFilter' => $brandFilter,
            'outletFilter' => $outletFilter,
            'deptFilter' => $deptFilter,
            'specialFilter' => $specialFilter,
            'statusFilter' => $statusFilter,
        ]);
    }

    public function create(Request $request): View
    {
        return view('master-data.utensil-items.create', array_merge($this->formData($request), [
            'item' => new Item(['is_active' => true]),
        ]));
    }

    public function store(UtensilItemRequest $request): RedirectResponse
    {
        $this->resolveWrittenUnit($request);

        $item = DB::transaction(function () use ($request): Item {
            $data = $request->payload();
            $tenantId = (int) $request->user()->tenant_id;

            if ($request->hasFile('photo')) {
                $data['photo'] = $request->file('photo')->store("tenants/{$tenantId}/items", 'public');
            }

            $item = Item::query()->create($data);
            $this->syncOutlets($item, $request, $tenantId);
            $item->departments()->sync([$item->primary_department_id]);

            return $item;
        });

        return redirect()
            ->route('master-data.utensil-items.show', $item)
            ->with('success', "Barang utensil {$item->name} berhasil ditambahkan. Isi harga per outlet di bawah ini.");
    }

    public function show(Request $request, Item $item): View
    {
        $this->authorizeUtensil($request, $item);

        $item->load([
            'brand',
            'baseUnit',
            'category',
            'jenis',
            'primaryDepartment',
            'outlets',
            'utensilOutletPrices.outlet',
            'utensilOutletPrices.updatedBy',
            'utensilPriceHistories.outlet',
            'utensilPriceHistories.changedBy',
        ]);

        return view('master-data.utensil-items.show', [
            'item' => $item,
            'specialCategories' => UtensilItemRequest::SPECIAL_CATEGORIES,
        ]);
    }

    public function edit(Request $request, Item $item): View
    {
        $this->authorizeUtensil($request, $item);
        $item->load(['brand', 'baseUnit', 'category', 'jenis', 'primaryDepartment', 'outlets']);

        return view('master-data.utensil-items.edit', array_merge($this->formData($request), [
            'item' => $item,
        ]));
    }

    public function update(UtensilItemRequest $request, Item $item): RedirectResponse
    {
        $this->authorizeUtensil($request, $item);
        $this->resolveWrittenUnit($request);
        $wasIncomplete = $item->isMasterIncomplete();

        DB::transaction(function () use ($request, $item): void {
            $data = $request->payload();
            $tenantId = (int) $request->user()->tenant_id;

            if ($request->hasFile('photo')) {
                $data['photo'] = $request->file('photo')->store("tenants/{$tenantId}/items", 'public');
            }

            if ($wasIncomplete) {
                $data['master_completed_by'] = $request->user()->id;
                $data['master_completed_at'] = now();
            }
            $item->update($data);
            $this->syncOutlets($item, $request, $tenantId);
            $item->departments()->sync([$item->primary_department_id]);
        });

        return redirect()
            ->route('master-data.utensil-items.show', $item)
            ->with('success', $wasIncomplete
                ? 'Master barang utensil berhasil dilengkapi dan sekarang tampil normal di katalog.'
                : 'Barang utensil berhasil diperbarui.');
    }

    public function destroy(Request $request, Item $item): RedirectResponse
    {
        abort_unless($request->user()?->can('manage_items'), 403);
        $this->authorizeUtensil($request, $item);

        DB::transaction(fn () => $item->update(['is_active' => false]));

        return redirect()
            ->route('master-data.utensil-items.index')
            ->with('success', 'Barang utensil berhasil dinonaktifkan dan tidak tampil lagi di katalog.');
    }

    public function toggleStatus(Request $request, Item $item): RedirectResponse
    {
        abort_unless($request->user()?->can('manage_items'), 403);
        $this->authorizeUtensil($request, $item);
        $willBeActive = ! $item->is_active;

        DB::transaction(fn () => $item->update(['is_active' => $willBeActive]));

        return back()->with('success', $willBeActive ? 'Barang utensil diaktifkan.' : 'Barang utensil dinonaktifkan.');
    }

    /**
     * Perbarui harga barang ini untuk SATU outlet. Harga outlet lain
     * tidak berubah; perubahan dicatat di riwayat harga.
     */
    public function updatePrice(Request $request, Item $item): RedirectResponse
    {
        abort_unless($request->user()?->can('manage_items'), 403);
        $this->authorizeUtensil($request, $item);
        $tenantId = $this->tenantId($request);

        $validated = $request->validate([
            'outlet_id' => [
                'required',
                'integer',
                Rule::exists('item_outlets', 'outlet_id')
                    ->where('item_id', $item->id)
                    ->where('tenant_id', $tenantId),
            ],
            'price' => ['required', Decimal::validationRule(4)],
            'supplier_name' => ['nullable', 'string', 'max:255'],
        ]);

        $outletId = (int) $validated['outlet_id'];
        $accessible = array_map('intval', $request->user()->accessibleOutletIds());
        abort_unless($accessible === [] || in_array($outletId, $accessible, true), 403,
            'Outlet ini di luar akses akun Anda.');

        $newPrice = Decimal::toFixed($validated['price'], 4);
        abort_unless(bccomp($newPrice, '0', 4) >= 0, 422, 'Harga tidak boleh negatif.');

        DB::transaction(function () use ($request, $item, $tenantId, $outletId, $newPrice, $validated): void {
            $current = UtensilItemOutletPrice::query()
                ->where('tenant_id', $tenantId)
                ->where('item_id', $item->id)
                ->where('outlet_id', $outletId)
                ->lockForUpdate()
                ->first();

            UtensilItemOutletPrice::query()->updateOrCreate(
                ['item_id' => $item->id, 'outlet_id' => $outletId],
                [
                    'tenant_id' => $tenantId,
                    'price' => $newPrice,
                    'supplier_name' => $validated['supplier_name'] ?? $current?->supplier_name,
                    'updated_by' => $request->user()->id,
                ],
            );

            UtensilItemPriceHistory::query()->create([
                'tenant_id' => $tenantId,
                'item_id' => $item->id,
                'outlet_id' => $outletId,
                'old_price' => $current?->price,
                'new_price' => $newPrice,
                'supplier_name' => $validated['supplier_name'] ?? $current?->supplier_name,
                'changed_by' => $request->user()->id,
            ]);
        });

        return back()->with('success', 'Harga outlet berhasil diperbarui dan tercatat di riwayat.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Request $request): array
    {
        $tenantId = $this->tenantId($request);

        return [
            'brands' => $this->brands($tenantId),
            'outlets' => $this->outlets($request, $tenantId),
            'departments' => $this->departments($tenantId),
            'units' => Unit::query()->where('tenant_id', $tenantId)->orderBy('name')->get(),
            'categories' => ItemCategory::query()
                ->where('tenant_id', $tenantId)->where('is_active', true)
                ->orderBy('sort_order')->orderBy('name')->get(),
            'jenises' => ItemJenis::query()
                ->where('tenant_id', $tenantId)->where('is_active', true)
                ->orderBy('sort_order')->orderBy('name')->get(),
            'specialCategories' => UtensilItemRequest::SPECIAL_CATEGORIES,
        ];
    }

    private function brands(int $tenantId)
    {
        return Brand::query()
            ->where('tenant_id', $tenantId)->where('status', 'ACTIVE')
            ->orderBy('name')->get();
    }

    private function outlets(Request $request, int $tenantId)
    {
        $accessible = array_map('intval', $request->user()->accessibleOutletIds());

        return Outlet::query()
            ->with('brand')
            ->where('tenant_id', $tenantId)->where('status', 'ACTIVE')
            ->when($accessible !== [], fn ($q) => $q->whereIn('id', $accessible))
            ->orderBy('name')->get();
    }

    private function departments(int $tenantId)
    {
        return Department::query()
            ->where('tenant_id', $tenantId)->where('status', 'ACTIVE')
            ->orderBy('name')->get();
    }

    private function syncOutlets(Item $item, UtensilItemRequest $request, int $tenantId): void
    {
        $pivot = [];
        foreach ($request->input('outlet_ids', []) as $outletId) {
            $pivot[(int) $outletId] = [
                'tenant_id' => $tenantId,
                'status' => 'ACTIVE',
                'opname_frequency' => null,
            ];
        }

        $item->outlets()->sync($pivot);
    }

    /** Satuan tulisan bebas di form master otomatis masuk master satuan. */
    private function resolveWrittenUnit(UtensilItemRequest $request): void
    {
        if (! $request->filled('unit_id') && $request->filled('unit_name')) {
            $ensured = app(UtensilQuickMasterService::class)->ensureUnit(
                (int) $request->user()->tenant_id,
                (string) $request->input('unit_name'),
                $request->user(),
            );
            $request->merge(['unit_id' => $ensured['unit']->id]);
        }
    }

    private function tenantId(Request $request): int
    {
        $tenantId = $request->user()?->tenant_id;
        abort_unless($tenantId, 403, 'Tenant belum terpasang pada user.');

        return (int) $tenantId;
    }

    private function authorizeUtensil(Request $request, Item $item): void
    {
        abort_unless(
            $item->tenant_id === $this->tenantId($request) && $item->item_source === 'UTENSIL_MASTER',
            404,
        );

        $accessible = array_map('intval', $request->user()->accessibleOutletIds());
        if ($accessible !== []) {
            abort_unless(
                $item->outlets()->whereIn('outlets.id', $accessible)->exists(),
                404,
            );
        }
    }
}
