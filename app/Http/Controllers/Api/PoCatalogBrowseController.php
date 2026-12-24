<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Item;
use App\Modules\Procurement\Models\PurchaseOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Returns all catalog items for a given PO type, grouped by category.
 * Used for marketplace-style browse on tabs backed by a catalog
 * (CK = Wipro items, OCIA Roastery = OCIA items, Utensil/Project = barang
 * bertanda UTENSIL_PROJECT / hasil sinkronisasi NEXA nanti).
 * Other PO types have no catalog source and get an empty collection --
 * they stay on the plain search box.
 */
class PoCatalogBrowseController extends Controller
{
    private const ITEM_SOURCE_BY_PO_TYPE = [
        'CENTRAL_KITCHEN' => 'WIPRO',
        'OCIA_ROASTERY'   => 'OCIA',
    ];

    public function __invoke(Request $request): JsonResponse
    {
        $tenantId = (int) $request->user()?->tenant_id;

        abort_unless($tenantId, 403);

        $poType = (string) $request->string('po_type');
        $isUtensil = $poType === PurchaseOrder::TYPE_UTENSIL_PROJECT;
        $itemSource = self::ITEM_SOURCE_BY_PO_TYPE[$poType] ?? null;

        if (! $itemSource && ! $isUtensil) {
            return response()->json([]);
        }

        $items = Item::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->when(
                $isUtensil,
                fn ($q) => $q->forUtensilProject(),
                fn ($q) => $q->where('item_source', $itemSource),
            )
            ->with(['purchaseUnit', 'inventoryUnit', 'baseUnit', 'category', 'primaryDepartment', 'departments'])
            ->orderBy('name')
            ->get([
                'id', 'name', 'canonical_sku', 'photo', 'description', 'keterangan_pembeda',
                'purchase_unit_id', 'inventory_unit_id', 'base_unit_id', 'purchase_ratio',
                'item_category_id', 'item_source', 'primary_department_id', 'special_category',
            ])
            ->map(function (Item $item) use ($isUtensil) {
                // Order-nya pakai purchase_unit (mis. PACK), bukan inventory_unit —
                // kalau purchase_unit beda dari base_unit (ada data konversi dari
                // tim WIP), tampilkan hint "1 PACK = N KG" di gray subtitle.
                // Utensil boleh hanya punya inventory_unit, jadi jatuh ke sana.
                $unit = $item->purchaseUnit ?? $item->inventoryUnit;
                $hasConversion = $item->purchase_unit_id && $item->base_unit_id
                    && $item->purchase_unit_id !== $item->base_unit_id;

                return [
                    'id'                => $item->id,
                    'name'              => $item->name,
                    'sku'               => $item->canonical_sku,
                    'photo_url'         => $item->photo_url,
                    'specification'     => $item->specification,
                    'department_label'  => $item->department_label,
                    'department_id'     => $item->primary_department_id,
                    'special_category'  => $item->special_category,
                    'unit_id'           => $unit?->id,
                    'unit_code'         => $unit?->code ?? '',
                    'unit_name'         => $unit?->name ?? '',
                    'conversion_hint'   => $hasConversion
                        ? '1 '.$item->purchaseUnit?->code.' = '.rtrim(rtrim((string) $item->purchase_ratio, '0'), '.').' '.$item->baseUnit?->code
                        : null,
                    'category'          => $isUtensil
                        ? ($item->department_label ?? $item->category?->name ?? 'Lainnya')
                        : ($item->category?->name ?? 'Lainnya'),
                    'category_raw'      => $item->category?->code ?? 'LAINNYA',
                    'item_source'       => $item->item_source,
                ];
            })
            // Barang utensil tanpa satuan tidak bisa diorder; jangan tampilkan
            // kartu yang pasti gagal disimpan.
            ->filter(fn (array $item) => ! $isUtensil || $item['unit_id']);

        // Group by category
        $grouped = $items->groupBy('category')->map(fn ($group) => $group->values())->sortKeys();

        return response()->json($grouped);
    }
}
