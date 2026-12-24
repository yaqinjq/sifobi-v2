<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Item;
use App\Modules\Procurement\Models\PurchaseOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PoItemSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $tenantId = (int) $request->user()?->tenant_id;

        abort_unless($tenantId, 403);

        $q      = (string) $request->string('q');
        $poType = (string) $request->string('po_type');

        if (mb_strlen($q) < 1) {
            return response()->json([]);
        }

        $items = Item::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->when(
                $poType === 'CENTRAL_KITCHEN',
                fn ($q) => $q->where('item_source', 'WIPRO'),
                fn ($q) => $poType === 'OCIA_ROASTERY'
                    ? $q->where('item_source', 'OCIA')
                    : ($poType === PurchaseOrder::TYPE_UTENSIL_PROJECT
                        ? $q->forUtensilProject()
                        : $q->where('track_stock', true)->forPoType($poType)),
            )
            ->where(function ($query) use ($q) {
                $query->where('name', 'like', '%'.$q.'%')
                      ->orWhere('canonical_sku', 'like', '%'.$q.'%');
            })
            ->with(['inventoryUnit', 'purchaseUnit', 'primaryDepartment', 'departments'])
            ->orderBy('name')
            ->limit(25)
            ->get(['id', 'name', 'canonical_sku', 'photo', 'description', 'keterangan_pembeda', 'inventory_unit_id', 'purchase_unit_id', 'primary_department_id', 'special_category'])
            ->map(function (Item $item) use ($poType) {
                $unit = $poType === PurchaseOrder::TYPE_UTENSIL_PROJECT
                    ? ($item->purchaseUnit ?? $item->inventoryUnit)
                    : $item->inventoryUnit;

                return [
                    'id'               => $item->id,
                    'name'             => $item->name,
                    'sku'              => $item->canonical_sku,
                    'photo_url'        => $item->photo_url,
                    'specification'    => $item->specification,
                    'department_label' => $item->department_label,
                    'department_id'    => $item->primary_department_id,
                    'special_category' => $item->special_category,
                    'unit_id'          => $unit?->id,
                    'unit_code'        => $unit?->code ?? '',
                    'unit_name'        => $unit?->name ?? '',
                ];
            });

        return response()->json($items);
    }
}
