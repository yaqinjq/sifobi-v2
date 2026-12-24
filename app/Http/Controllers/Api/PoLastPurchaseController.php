<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\UtensilItemOutletPrice;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pembelian terakhir satu item untuk outlet yang sama, ditampilkan saat
 * outlet memilih item di tab Utensil/Project.
 *
 * Sumber berurutan sesuai rancangan: PO FBI lama outlet yang sama yang
 * sudah terkirim/selesai, lalu harga master item sebagai pembanding.
 * Riwayat resmi NEXA menyusul di PR integrasi; bentuk respons dan label
 * sumbernya tidak berubah. Harga di sini bahan pertimbangan, bukan janji
 * harga -- harga final hasil konfirmasi staff Purchasing Project.
 */
class PoLastPurchaseController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $tenantId = (int) $request->user()?->tenant_id;

        abort_unless($tenantId, 403);

        $validated = $request->validate([
            'item_id'   => ['required', 'integer'],
            'outlet_id' => ['nullable', 'integer'],
        ]);

        $accessibleOutletIds = $request->user()->accessibleOutletIds();
        $outletId = isset($validated['outlet_id'])
            ? (int) $validated['outlet_id']
            : (count($accessibleOutletIds) === 1 ? (int) $accessibleOutletIds[0] : null);

        if (! $outletId || ! in_array($outletId, array_map('intval', $accessibleOutletIds), true)) {
            return response()->json(['message' => 'Outlet tidak valid untuk akun Anda.'], 422);
        }

        $item = Item::query()
            ->where('tenant_id', $tenantId)
            ->find((int) $validated['item_id']);

        if (! $item) {
            return response()->json(['message' => 'Item tidak ditemukan.'], 404);
        }

        $last = PurchaseOrderItem::query()
            ->where('purchase_order_items.tenant_id', $tenantId)
            ->where('purchase_order_items.item_id', $item->id)
            ->whereHas('purchaseOrder', function ($q) use ($tenantId, $outletId) {
                $q->where('tenant_id', $tenantId)
                    ->where('outlet_id', $outletId)
                    ->whereIn('status', [
                        PurchaseOrder::STATUS_SENT,
                        PurchaseOrder::STATUS_SHIPPED,
                        PurchaseOrder::STATUS_CLOSED,
                    ]);
            })
            ->with(['purchaseOrder.supplier', 'unit'])
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->orderByRaw('COALESCE(purchase_orders.sent_at, purchase_orders.closed_at, purchase_orders.created_at) DESC')
            ->orderByDesc('purchase_order_items.id')
            ->select('purchase_order_items.*')
            ->first();

        if ($last) {
            $po = $last->purchaseOrder;
            $date = $po->sent_at ?? $po->closed_at ?? $po->created_at;

            return response()->json([
                'data' => [
                    'source'        => 'po_fbi',
                    'source_label'  => 'Pembelian terakhir (PO FBI)',
                    'purchased_at'  => $date?->toDateString(),
                    'qty'           => $last->qty_ordered !== null ? (float) $last->qty_ordered : null,
                    'unit_code'     => $last->unit?->code ?? $last->unit_name_snapshot,
                    'price'         => $last->unit_cost !== null ? (float) $last->unit_cost : null,
                    'supplier_name' => $po->supplier?->name,
                    'po_number'     => $po->po_number,
                ],
            ]);
        }

        $outletPrice = UtensilItemOutletPrice::query()
            ->where('tenant_id', $tenantId)
            ->where('item_id', $item->id)
            ->where('outlet_id', $outletId)
            ->first();

        if ($outletPrice) {
            return response()->json([
                'data' => [
                    'source'        => 'master_outlet',
                    'source_label'  => 'Harga master outlet ini',
                    'purchased_at'  => $outletPrice->updated_at?->toDateString(),
                    'qty'           => null,
                    'unit_code'     => $item->baseUnit?->code,
                    'price'         => (float) $outletPrice->price,
                    'supplier_name' => $outletPrice->supplier_name,
                    'po_number'     => null,
                ],
            ]);
        }

        if ($item->last_purchase_price !== null && (float) $item->last_purchase_price > 0) {
            return response()->json([
                'data' => [
                    'source'        => 'master',
                    'source_label'  => 'Harga master terakhir',
                    'purchased_at'  => null,
                    'qty'           => null,
                    'unit_code'     => null,
                    'price'         => (float) $item->last_purchase_price,
                    'supplier_name' => null,
                    'po_number'     => null,
                ],
            ]);
        }

        return response()->json(['data' => null]);
    }
}
