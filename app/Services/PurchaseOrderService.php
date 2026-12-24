<?php

namespace App\Services;

use App\Models\User;
use App\Modules\Core\Models\Department;
use App\Modules\Core\Models\Outlet;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderApprovalEvent;
use App\Modules\Procurement\Models\PurchaseOrderItem;
use App\Modules\Procurement\Models\PurchaseOrderShipment;
use App\Notifications\WorkflowNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Throwable;

class PurchaseOrderService
{
    public function __construct(
        private readonly WiproIntegrationService $wipro = new WiproIntegrationService(),
        private readonly OciaIntegrationService $ocia = new OciaIntegrationService(),
        private readonly NexaIntegrationService $nexa = new NexaIntegrationService(),
        private readonly NotificationRecipientResolver $recipients = new NotificationRecipientResolver(),
    ) {}

    /**
     * Create multiple POs in one batch (one per active PO type tab that has items).
     *
     * @param  array<string, mixed>  $data  Must include: tenant_id, outlet_id, department_id, needed_at, tabs
     * @return PurchaseOrder[]
     */
    public function createBatch(array $data, int $userId): array
    {
        // Satu batch satu transaksi: bila satu tab/item gagal validasi di
        // service, tidak ada PO setengah jadi yang tertinggal.
        return DB::transaction(fn (): array => $this->createBatchInTransaction($data, $userId));
    }

    private function createBatchInTransaction(array $data, int $userId): array
    {
        $pos = [];
        $neededAt = Carbon::parse($data['needed_at']);
        $isPlanned = $neededAt->startOfDay()->isAfter(now()->startOfDay());

        foreach ($data['tabs'] as $poType => $items) {
            if (empty($items)) {
                continue;
            }

            if (! array_key_exists($poType, PurchaseOrder::TYPE_LABELS_ACTIVE)) {
                continue;
            }

            $po = $this->create([
                'tenant_id'         => $data['tenant_id'],
                'outlet_id'         => $data['outlet_id'],
                'department_id'     => $data['department_id'] ?? null,
                'po_type'           => $poType,
                'needed_at'         => $data['needed_at'],
                'planned_submit_at' => $isPlanned ? $neededAt->startOfDay() : null,
                'notes'             => $data['notes'] ?? null,
                'supplier_id'       => $poType === PurchaseOrder::TYPE_DRYGOOD ? ($data['supplier_id'] ?? null) : null,
            ], $userId);

            foreach ($items as $item) {
                $this->addItem($po, (int) $data['tenant_id'], $item);
            }

            $pos[] = $po->fresh(['items.item', 'items.unit', 'outlet']);
        }

        return $pos;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, int $userId): PurchaseOrder
    {
        return DB::transaction(function () use ($data, $userId): PurchaseOrder {
            $tenantId = (int) $data['tenant_id'];

            $poNumber = $this->generatePoNumber($tenantId, $data['po_type']);

            // Snapshot identitas brand/outlet/legal entity saat order dibuat,
            // supaya kop dan pemetaan ke NEXA nanti tidak berubah walau
            // master outlet diubah setelah order terbit.
            $outlet = Outlet::query()
                ->where('tenant_id', $tenantId)
                ->with(['brand', 'legalEntity'])
                ->find($data['outlet_id']);

            $po = PurchaseOrder::query()->create([
                'tenant_id'         => $tenantId,
                'outlet_id'         => $data['outlet_id'],
                'department_id'     => $data['department_id'] ?? null,
                'po_number'         => $poNumber,
                'po_type'           => $data['po_type'],
                'needed_at'         => $data['needed_at'] ?? null,
                'planned_submit_at' => $data['planned_submit_at'] ?? null,
                'status'            => PurchaseOrder::STATUS_DRAFT,
                'notes'             => $data['notes'] ?? null,
                'requested_by'      => $userId,
                'supplier_id'       => $data['supplier_id'] ?? null,
                'brand_id'          => $outlet?->brand_id,
                'legal_entity_id'   => $outlet?->legal_entity_id,
                'brand_name_snapshot' => $outlet?->brand?->name,
                'outlet_code_snapshot' => $outlet?->code,
                'legal_entity_name_snapshot' => $outlet?->legalEntity?->name,
            ]);

            return $po;
        });
    }

    public function addItem(PurchaseOrder $po, int $tenantId, array $data, ?User $user = null): PurchaseOrderItem
    {
        if (! $po->canEdit($user)) {
            throw ValidationException::withMessages(['status' => 'Anda tidak berwenang menambah item pada PO ini di status saat ini.']);
        }

        $isUtensil = $po->po_type === PurchaseOrder::TYPE_UTENSIL_PROJECT;
        $item = ! empty($data['item_id'])
            ? Item::query()->where('tenant_id', $tenantId)
                ->with(['primaryDepartment', 'departments'])
                ->find((int) $data['item_id'])
            : null;
        $unit = Unit::query()->where('tenant_id', $tenantId)->find((int) $data['unit_id']);

        $departmentId = $data['department_id'] ?? $item?->primary_department_id;
        $departmentLabel = $data['department_label'] ?? $item?->department_label;
        if ($isUtensil && ! $departmentId && $departmentLabel) {
            $departmentId = Department::query()
                ->where('tenant_id', $tenantId)
                ->whereRaw('UPPER(code) = ?', [strtoupper(trim((string) $departmentLabel))])
                ->value('id');
        }

        return PurchaseOrderItem::query()->create([
            'tenant_id'         => $tenantId,
            'purchase_order_id' => $po->id,
            'item_id'           => $item?->id,
            'unit_id'           => $data['unit_id'],
            'qty_ordered'       => $data['qty_ordered'],
            'unit_cost'         => $data['unit_cost'] ?? null,
            'notes'             => $data['notes'] ?? null,
            'remaining_stock'   => $isUtensil ? ($data['remaining_stock'] ?? null) : null,
            'reason_code'       => $isUtensil ? ($data['reason_code'] ?? null) : null,
            'special_category'  => $isUtensil
                ? ($data['special_category'] ?? $item?->special_category ?? (empty($data['item_id']) ? 'barang_baru' : null))
                : null,
            'department_id'     => $isUtensil ? $departmentId : null,
            'department_label_snapshot' => $isUtensil ? $departmentLabel : null,
            'item_code_snapshot' => $isUtensil ? ($item?->canonical_sku) : null,
            'item_name_snapshot' => $isUtensil ? ($data['item_name'] ?? $item?->name) : null,
            'specification_snapshot' => $isUtensil ? ($data['specification'] ?? $item?->specification) : null,
            'photo_snapshot_url' => $isUtensil ? ($item?->photo_url) : null,
            'unit_name_snapshot' => $isUtensil ? ($unit?->code ?? $unit?->name) : null,
        ]);
    }

    public function removeItem(PurchaseOrder $po, PurchaseOrderItem $item, ?User $user = null): void
    {
        if (! $po->canEdit($user)) {
            throw ValidationException::withMessages(['status' => 'Anda tidak berwenang menghapus item pada PO ini di status saat ini.']);
        }

        $item->delete();
    }

    public function submit(PurchaseOrder $po, int $userId): PurchaseOrder
    {
        $po = DB::transaction(function () use ($po, $userId): PurchaseOrder {
            $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($po->id);

            if (! $po->canSubmit()) {
                throw ValidationException::withMessages(['status' => 'Hanya PO draft yang bisa diajukan.']);
            }

            if (! $po->items()->exists()) {
                throw ValidationException::withMessages(['items' => 'PO harus memiliki minimal 1 item sebelum diajukan.']);
            }

            $oldStatus = $po->status;

            $po->update([
                'status'       => PurchaseOrder::STATUS_SUBMITTED,
                'submitted_by' => $userId,
                'submitted_at' => now(),
            ]);

            $this->logEvent($po, $userId, PurchaseOrderApprovalEvent::EVENT_SUBMIT, $oldStatus, PurchaseOrder::STATUS_SUBMITTED);

            return $po->refresh();
        });

        $approvers = $this->recipients->usersForApproval((int) $po->tenant_id, 'approve_po', $po->department_id, $po->outlet_id);
        Notification::send($approvers, new WorkflowNotification(
            "PO {$po->po_number} perlu persetujuan",
            "PO {$po->po_number} dari {$po->outlet?->name} diajukan dan menunggu persetujuan Anda.",
            route('procurement.purchase-orders.show', $po),
            'procurement',
        ));

        return $po;
    }

    public function approve(PurchaseOrder $po, int $userId): PurchaseOrder
    {
        $po = DB::transaction(function () use ($po, $userId): PurchaseOrder {
            $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($po->id);

            if (! $po->canApprove()) {
                throw ValidationException::withMessages(['status' => 'Hanya PO yang diajukan yang bisa disetujui.']);
            }

            $oldStatus = $po->status;

            $po->update([
                'status'      => PurchaseOrder::STATUS_APPROVED,
                'approved_by' => $userId,
                'approved_at' => now(),
            ]);

            $this->logEvent($po, $userId, PurchaseOrderApprovalEvent::EVENT_APPROVE, $oldStatus, PurchaseOrder::STATUS_APPROVED);

            return $po->refresh();
        });

        $po->requestedBy?->notify(new WorkflowNotification(
            "PO {$po->po_number} disetujui",
            "PO {$po->po_number} yang Anda ajukan sudah disetujui.",
            route('procurement.purchase-orders.show', $po),
            'procurement',
        ));

        return $po;
    }

    public function reject(PurchaseOrder $po, int $userId, string $notes): PurchaseOrder
    {
        $po = DB::transaction(function () use ($po, $userId, $notes): PurchaseOrder {
            $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($po->id);

            if (! $po->canReject()) {
                throw ValidationException::withMessages(['status' => 'PO ini tidak bisa ditolak pada status saat ini.']);
            }

            $oldStatus = $po->status;

            $po->update([
                'status'           => PurchaseOrder::STATUS_REJECTED,
                'rejected_by'      => $userId,
                'rejected_at'      => now(),
                'rejection_notes'  => $notes,
            ]);

            $this->logEvent($po, $userId, PurchaseOrderApprovalEvent::EVENT_REJECT, $oldStatus, PurchaseOrder::STATUS_REJECTED, $notes);

            return $po->refresh();
        });

        $po->requestedBy?->notify(new WorkflowNotification(
            "PO {$po->po_number} ditolak",
            "PO {$po->po_number} yang Anda ajukan ditolak. Alasan: {$notes}",
            route('procurement.purchase-orders.show', $po),
            'procurement',
        ));

        return $po;
    }

    public function send(PurchaseOrder $po, int $userId): PurchaseOrder
    {
        $po = DB::transaction(function () use ($po, $userId): PurchaseOrder {
            $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($po->id);

            if (! $po->canSend()) {
                throw ValidationException::withMessages(['status' => 'Hanya PO yang disetujui yang bisa dikirim.']);
            }

            $oldStatus = $po->status;

            $po->update([
                'status'  => PurchaseOrder::STATUS_SENT,
                'sent_by' => $userId,
                'sent_at' => now(),
            ]);

            $this->logEvent($po, $userId, PurchaseOrderApprovalEvent::EVENT_SEND, $oldStatus, PurchaseOrder::STATUS_SENT);

            return $po->refresh();
        });

        if ($po->po_type === PurchaseOrder::TYPE_CENTRAL_KITCHEN) {
            $this->syncToWipro($po);
        } elseif ($po->po_type === PurchaseOrder::TYPE_OCIA_ROASTERY) {
            $this->syncToOcia($po);
        } elseif ($po->po_type === PurchaseOrder::TYPE_UTENSIL_PROJECT) {
            $this->syncToNexa($po);
        }

        return $po->refresh();
    }

    /**
     * Manually retry pushing a SENT PO to its integration target after a prior sync failure.
     */
    public function resend(PurchaseOrder $po): PurchaseOrder
    {
        if (! $po->canResend()) {
            throw ValidationException::withMessages(['status' => 'Hanya PO yang pernah terkirim yang bisa dikirim ulang.']);
        }

        if ($po->po_type === PurchaseOrder::TYPE_CENTRAL_KITCHEN) {
            $this->syncToWipro($po);
        } elseif ($po->po_type === PurchaseOrder::TYPE_OCIA_ROASTERY) {
            $this->syncToOcia($po);
        } elseif ($po->po_type === PurchaseOrder::TYPE_UTENSIL_PROJECT) {
            $this->syncToNexa($po);
        } else {
            throw ValidationException::withMessages(['status' => 'Tipe PO ini tidak mendukung kirim ulang ke sistem eksternal.']);
        }

        return $po->refresh();
    }

    /**
     * Queue a SENT Utensil/Project PO to the NEXA Purchasing Project queue.
     * Kegagalan kirim tidak membatalkan status SENT; error tercatat di PO
     * dan bisa dikirim ulang manual dengan idempotency_key yang sama.
     */
    private function syncToNexa(PurchaseOrder $po): void
    {
        $this->nexa->idempotencyKey($po);

        $po->forceFill([
            'external_sync_error' => null,
        ])->save();

        \App\Jobs\PushOrderToNexaJob::dispatch($po->id);
    }

    /**
     * Polling cadangan status NEXA bila callback pernah gagal. Dipanggil
     * manual dari detail PO; tidak ada scheduler baru.
     */
    public function pollNexaStatus(PurchaseOrder $po): PurchaseOrder
    {
        if ($po->po_type !== PurchaseOrder::TYPE_UTENSIL_PROJECT) {
            throw ValidationException::withMessages(['status' => 'Polling status NEXA hanya untuk PO Utensil/Project.']);
        }

        try {
            $this->nexa->pullStatus($po);
        } catch (NexaIntegrationException $exception) {
            throw ValidationException::withMessages(['status' => 'Gagal mengambil status dari NEXA: '.$exception->getMessage()]);
        }

        return $po->refresh();
    }

    /**
     * Queue a SENT Central Kitchen PO to be pushed to Wipro; the queue worker
     * records the outcome on the PO row once it runs (see PushOrderToWiproJob —
     * pushing synchronously from a web request never reaches Wipro, see its
     * docblock). Sync failures never block or reverse the SENT status.
     */
    private function syncToWipro(PurchaseOrder $po): void
    {
        $po->forceFill([
            'external_sync_error' => null,
            'external_synced_at'  => null,
        ])->save();

        \App\Jobs\PushOrderToWiproJob::dispatch($po->id);
    }

    /**
     * Push a SENT OCIA Roastery PO to the OCIA system and record the outcome.
     * Sync failures never block or reverse the SENT status.
     */
    private function syncToOcia(PurchaseOrder $po): void
    {
        try {
            $result = $this->ocia->pushOrder($po);

            $po->forceFill([
                'external_reference'  => $result['ocia_order_number'] ?? $result['ocia_order_id'],
                'external_synced_at'  => now(),
                'external_sync_error' => null,
            ])->save();
        } catch (Throwable $exception) {
            $po->forceFill([
                'external_sync_error' => $exception->getMessage(),
            ])->save();
        }
    }

    public function close(PurchaseOrder $po, int $userId): PurchaseOrder
    {
        return DB::transaction(function () use ($po, $userId): PurchaseOrder {
            $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($po->id);

            if (! $po->canClose()) {
                throw ValidationException::withMessages(['status' => 'Hanya PO terkirim yang bisa diselesaikan.']);
            }

            $oldStatus = $po->status;

            $po->update([
                'status'    => PurchaseOrder::STATUS_CLOSED,
                'closed_by' => $userId,
                'closed_at' => now(),
            ]);

            $this->logEvent($po, $userId, PurchaseOrderApprovalEvent::EVENT_CLOSE, $oldStatus, PurchaseOrder::STATUS_CLOSED);

            return $po->refresh();
        });
    }

    /**
     * Manually record a shipment/DO for a DRYGOOD PO (internal MKO
     * purchasing or a physical external supplier) -- the manual-web
     * equivalent of what WiproWebhookController::dispatchNotification()
     * does automatically for Wipro. A PO can receive multiple shipments
     * (1 per box/DO), exactly like Wipro; only the first call flips the
     * status to SHIPPED.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordShipment(PurchaseOrder $po, int $userId, array $data): PurchaseOrderShipment
    {
        return DB::transaction(function () use ($po, $userId, $data): PurchaseOrderShipment {
            $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($po->id);

            if ($po->po_type !== PurchaseOrder::TYPE_DRYGOOD) {
                throw ValidationException::withMessages(['status' => 'Pencatatan pengiriman manual hanya untuk PO tipe Drygood / Purchasing.']);
            }

            if (! in_array($po->status, [PurchaseOrder::STATUS_SENT, PurchaseOrder::STATUS_SHIPPED], true)) {
                throw ValidationException::withMessages(['status' => 'PO harus berstatus Terkirim ke Vendor sebelum pengiriman bisa dicatat.']);
            }

            $shippedAt = filled($data['shipped_at'] ?? null) ? now()->parse($data['shipped_at']) : now();

            $shipment = PurchaseOrderShipment::create([
                'tenant_id'         => $po->tenant_id,
                'purchase_order_id' => $po->id,
                'do_number'         => $data['do_number'] ?? null,
                'invoice_number'    => $data['invoice_number'] ?? null,
                'shipped_at'        => $shippedAt,
                'notes'             => $data['notes'] ?? null,
            ]);

            $oldStatus = $po->status;

            $po->update(['status' => PurchaseOrder::STATUS_SHIPPED]);

            $this->logEvent($po, $userId, PurchaseOrderApprovalEvent::EVENT_SHIP, $oldStatus, PurchaseOrder::STATUS_SHIPPED, $data['notes'] ?? null);

            return $shipment;
        });
    }

    public function generatePoNumber(int $tenantId, string $poType): string
    {
        $typeAbbr = match ($poType) {
            PurchaseOrder::TYPE_OCIA_ROASTERY   => 'OC',
            PurchaseOrder::TYPE_CENTRAL_KITCHEN  => 'CK',
            PurchaseOrder::TYPE_DRYGOOD          => 'DG',
            PurchaseOrder::TYPE_UTENSIL_PROJECT  => 'UP',
            default                              => 'PO',
        };

        $prefix = "PO-{$typeAbbr}-".now()->format('ym').'-';

        $latest = PurchaseOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('po_number', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('po_number')
            ->value('po_number');

        $next = $latest ? ((int) substr((string) $latest, -4)) + 1 : 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    private function logEvent(
        PurchaseOrder $po,
        int $userId,
        string $eventType,
        string $fromStatus,
        string $toStatus,
        ?string $notes = null
    ): void {
        PurchaseOrderApprovalEvent::query()->create([
            'tenant_id'         => $po->tenant_id,
            'purchase_order_id' => $po->id,
            'actor_id'          => $userId,
            'event_type'        => $eventType,
            'from_status'       => $fromStatus,
            'to_status'         => $toStatus,
            'notes'             => $notes,
        ]);
    }
}
