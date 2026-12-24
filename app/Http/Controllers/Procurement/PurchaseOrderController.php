<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Concerns\HasBulkAction;
use App\Http\Controllers\Concerns\HasPerPageSelector;
use App\Http\Controllers\Controller;
use App\Http\Requests\Procurement\BulkApprovePurchaseOrderRequest;
use App\Modules\Core\Models\Department;
use App\Modules\Core\Models\Outlet;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderItem;
use App\Modules\Receiving\Models\Supplier;
use App\Services\PurchaseOrderService;
use App\Services\UtensilQuickMasterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PurchaseOrderController extends Controller
{
    use HasBulkAction;
    use HasPerPageSelector;

    public function __construct(private readonly PurchaseOrderService $service) {}

    public function index(Request $request): View
    {
        $tenantId = $this->tenantId($request);
        $tab      = $request->input('tab', 'all');
        [$perPage, $perPageOptions] = $this->perPageAndOptions($request, 20);

        $tabStatusMap = [
            'draft'     => PurchaseOrder::STATUS_DRAFT,
            'submitted' => PurchaseOrder::STATUS_SUBMITTED,
            'approved'  => PurchaseOrder::STATUS_APPROVED,
            'sent'      => PurchaseOrder::STATUS_SENT,
            'shipped'   => PurchaseOrder::STATUS_SHIPPED,
            'closed'    => PurchaseOrder::STATUS_CLOSED,
            'rejected'  => PurchaseOrder::STATUS_REJECTED,
        ];

        $user = $request->user();

        $baseQuery = PurchaseOrder::query()
            ->where('tenant_id', $tenantId)
            ->when($user->accessibleOutletIds(), fn ($q, $ids) => $q->whereIn('outlet_id', $ids))
            ->when(
                $user->department_id && ! $user->can('view_all_po'),
                fn ($q) => $q->where('department_id', $user->department_id)
            )
            ->when($request->filled('type'), fn ($q) => $q->where('po_type', $request->string('type')->upper()->toString()));

        $counts = (clone $baseQuery)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $pos = (clone $baseQuery)
            ->with(['outlet', 'department', 'requestedBy.roles', 'requestedBy.outlet'])
            ->withCount('items')
            ->when(isset($tabStatusMap[$tab]), fn ($q) => $q->where('status', $tabStatusMap[$tab]))
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();

        return view('procurement.purchase-orders.index', compact('pos', 'counts', 'tab', 'perPage', 'perPageOptions'));
    }

    public function create(Request $request): View
    {
        $tenantId  = $this->tenantId($request);
        $user      = $request->user();

        $outletIds = $user->accessibleOutletIds();
        $canChangeOutlet = count($outletIds) > 1;

        // 1 outlet (lama atau baru) -> tetap tampil apa adanya, tidak ada
        // perubahan pengalaman. >1 outlet -> kirim daftarnya supaya view
        // bisa tampilkan dropdown pilih outlet.
        $outlet = count($outletIds) === 1
            ? Outlet::query()->where('tenant_id', $tenantId)->find($outletIds[0])
            : null;
        $outlets = $canChangeOutlet
            ? Outlet::query()->where('tenant_id', $tenantId)->whereIn('id', $outletIds)->orderBy('name')->get()
            : collect();

        $department = $user->department_id
            ? Department::query()->where('tenant_id', $tenantId)->find($user->department_id)
            : null;

        $allowedTypes = $department
            ? $department->allowedPoTypes()
            : array_keys(PurchaseOrder::TYPE_LABELS_ACTIVE);

        $typeLabels = array_intersect_key(PurchaseOrder::TYPE_LABELS_ACTIVE, array_flip($allowedTypes));

        $suppliers = Supplier::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $units = Unit::query()
            ->where('tenant_id', $tenantId)
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        $today = now()->toDateString();

        // Departemen utensil otomatis dari PIC/staff yang login: label
        // Bar/Kitchen/Service terkunci, tidak perlu dipilih. Pengguna
        // tanpa departemen tetap memilih label di form barang baru.
        $utensilDepartmentLabel = app(UtensilQuickMasterService::class)->departmentLabel($department);

        return view('procurement.purchase-orders.create', compact(
            'outlet', 'outlets', 'canChangeOutlet', 'department', 'typeLabels', 'suppliers', 'units', 'today',
            'utensilDepartmentLabel'
        ));
    }

    public function storeBatch(Request $request): JsonResponse
    {
        $tenantId  = $this->tenantId($request);
        $user      = $request->user();
        $outletIds = $user->accessibleOutletIds();

        if ($outletIds === []) {
            return response()->json([
                'error' => 'Akun Anda belum ditugaskan ke outlet manapun, jadi Purchase Order tidak bisa dibuat. Hubungi admin untuk mengatur outlet di menu Manajemen User.',
            ], 422);
        }

        $rules = [
            'needed_at'             => ['required', 'date', 'after_or_equal:today'],
            'notes'                 => ['nullable', 'string', 'max:2000'],
            'tabs'                  => ['required', 'array', 'min:1'],
            'tabs.*'                => ['array'],
            'tabs.*.*.item_id'      => ['nullable', 'integer', Rule::exists('items', 'id')->where('tenant_id', $tenantId)],
            'tabs.*.*.unit_id'      => ['nullable', 'integer', Rule::exists('units', 'id')->where('tenant_id', $tenantId)],
            'tabs.*.*.unit_name'    => ['nullable', 'string', 'max:50'],
            'tabs.*.*.qty_ordered'  => ['required', 'numeric', 'min:0.001'],
            'tabs.*.*.remaining_stock' => ['nullable', 'numeric', 'min:0'],
            'tabs.*.*.reason_code'  => ['nullable', Rule::in(array_keys(PurchaseOrderItem::REASON_LABELS))],
            'tabs.*.*.notes'        => ['nullable', 'string', 'max:500'],
            'tabs.*.*.item_name'    => ['nullable', 'string', 'max:255'],
            'tabs.*.*.specification' => ['nullable', 'string', 'max:1000'],
            'tabs.*.*.department_label' => ['nullable', 'string', 'max:50'],
            'tabs.*.*.special_category' => ['nullable', Rule::in(array_keys(PurchaseOrderItem::SPECIAL_CATEGORY_LABELS))],
            'supplier_id'           => ['nullable', 'integer', Rule::exists('suppliers', 'id')->where('tenant_id', $tenantId)],
        ];

        // >1 outlet -> outlet_id WAJIB dikirim client, dan HARUS salah
        // satu dari outlet MILIK USER INI (Rule::in($outletIds) adalah
        // baris otorisasi-nya -- bukan sekadar "outlet mana pun ada di
        // tenant"). 1 outlet -> tetap otomatis seperti sebelumnya, tidak
        // ada perubahan untuk user biasa.
        if (count($outletIds) > 1) {
            $rules['outlet_id'] = ['required', 'integer', Rule::in($outletIds)];
        }

        // Tangkap manual (bukan biarkan auto-convert Laravel) -- route ini
        // bukan di bawah prefix api/*, dan bootstrap/app.php men-set
        // shouldRenderJsonWhen() supaya cuma rute api/* yang otomatis
        // dapat respons JSON saat validasi gagal; selain itu defaultnya
        // redirect HTML. Endpoint ini dipanggil AJAX (poForm() di
        // create.blade.php selalu memanggil res.json()), jadi WAJIB
        // tetap balas JSON eksplisit di sini -- bukan cuma utk outlet_id
        // yang baru ditambah, tapi utk SEMUA rule di atas.
        try {
            $data = $request->validate($rules);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => $exception->errors(),
            ], 422);
        }

        $batchErrors = $this->validateBatchTabs($request, $tenantId, $data['tabs'] ?? []);
        if ($batchErrors !== []) {
            return response()->json([
                'message' => 'Data Purchase Order belum lengkap.',
                'errors' => $batchErrors,
            ], 422);
        }

        $outletId = count($outletIds) > 1 ? (int) $data['outlet_id'] : $outletIds[0];

        $pos = $this->service->createBatch(
            array_merge($data, [
                'tenant_id'     => $tenantId,
                'outlet_id'     => $outletId,
                'department_id' => $user->department_id ? (int) $user->department_id : null,
            ]),
            (int) $user->id
        );

        if (empty($pos)) {
            return response()->json(['error' => 'Tidak ada item yang diisi di tab manapun.'], 422);
        }

        $ids = collect($pos)->pluck('id')->join(',');

        return response()->json([
            'redirect' => route('procurement.purchase-orders.batch-summary', ['ids' => $ids]),
        ]);
    }

    public function batchSummary(Request $request): View
    {
        $tenantId = $this->tenantId($request);

        $ids = array_filter(array_map('intval', explode(',', (string) $request->string('ids'))));

        $pos = PurchaseOrder::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $ids)
            ->with(['outlet', 'department', 'items.item', 'items.unit', 'items.department'])
            ->get();

        abort_if($pos->isEmpty(), 404);

        return view('procurement.purchase-orders.batch-summary', compact('pos'));
    }

    /** @deprecated use storeBatch for new batch create flow */
    public function store(Request $request): RedirectResponse
    {
        $tenantId = $this->tenantId($request);

        $validated = $request->validate([
            'outlet_id'     => ['required', 'integer', Rule::exists('outlets', 'id')->where('tenant_id', $tenantId)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('tenant_id', $tenantId)],
            'po_type'       => ['required', Rule::in(array_keys(PurchaseOrder::TYPE_LABELS_ACTIVE))],
            'needed_at'     => ['nullable', 'date'],
            'notes'         => ['nullable', 'string', 'max:2000'],
        ]);

        $po = $this->service->create(
            array_merge($validated, ['tenant_id' => $tenantId]),
            (int) $request->user()->id
        );

        return redirect()
            ->route('procurement.purchase-orders.show', $po)
            ->with('success', 'PO #'.$po->po_number.' berhasil dibuat. Tambahkan item sekarang.');
    }

    public function show(Request $request, PurchaseOrder $purchaseOrder): View
    {
        $tenantId = $this->tenantId($request);

        abort_unless((int) $purchaseOrder->tenant_id === $tenantId, 403);

        $purchaseOrder->load([
            'outlet',
            'department',
            'supplier',
            'requestedBy.roles',
            'requestedBy.outlet',
            'submittedBy',
            'approvedBy',
            'rejectedBy',
            'sentBy',
            'closedBy',
            'items.item.inventoryUnit',
            'items.unit',
            'items.department',
            'approvalEvents.actor',
            'shipments.goodsReceipt',
            'goodsReceipts',
        ]);

        $items = collect();
        $units = collect();

        if ($purchaseOrder->canEdit($request->user())) {
            $items = Item::query()
                ->where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->when(
                    $purchaseOrder->po_type === PurchaseOrder::TYPE_CENTRAL_KITCHEN,
                    fn ($q) => $q->where('item_source', 'WIPRO'),
                    fn ($q) => $purchaseOrder->po_type === PurchaseOrder::TYPE_OCIA_ROASTERY
                        ? $q->where('item_source', 'OCIA')
                        : ($purchaseOrder->po_type === PurchaseOrder::TYPE_UTENSIL_PROJECT
                            ? $q->forUtensilProject()
                            : $q->where('track_stock', true)->forPoType($purchaseOrder->po_type))
                )
                ->with(['inventoryUnit', 'purchaseUnit', 'primaryDepartment', 'departments'])
                ->orderBy('name')
                ->get(['id', 'name', 'canonical_sku', 'photo', 'description', 'keterangan_pembeda', 'inventory_unit_id', 'purchase_unit_id', 'primary_department_id', 'special_category']);

            $units = Unit::query()
                ->where('tenant_id', $tenantId)
                ->orderBy('name')
                ->get(['id', 'name', 'code']);
        }

        return view('procurement.purchase-orders.show', compact('purchaseOrder', 'items', 'units'));
    }

    public function addItem(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $tenantId = $this->tenantId($request);

        abort_unless((int) $purchaseOrder->tenant_id === $tenantId, 403);

        $isUtensil = $purchaseOrder->po_type === PurchaseOrder::TYPE_UTENSIL_PROJECT;

        $validated = $request->validate([
            'item_id'     => [$isUtensil ? 'nullable' : 'required', 'integer', Rule::exists('items', 'id')->where('tenant_id', $tenantId)],
            'unit_id'     => [$isUtensil ? 'nullable' : 'required', 'integer', Rule::exists('units', 'id')->where('tenant_id', $tenantId)],
            'unit_name'   => ['nullable', 'string', 'max:50'],
            'qty_ordered' => ['required', 'numeric', 'min:0.000001'],
            'unit_cost'   => ['nullable', 'numeric', 'min:0'],
            'notes'       => ['nullable', 'string', 'max:500'],
            'remaining_stock' => ['nullable', 'numeric', 'min:0'],
            'reason_code' => ['nullable', Rule::in(array_keys(PurchaseOrderItem::REASON_LABELS))],
            'item_name'   => ['nullable', 'string', 'max:255'],
            'specification' => ['nullable', 'string', 'max:1000'],
            'department_label' => ['nullable', 'string', 'max:50'],
            'special_category' => ['nullable', Rule::in(array_keys(PurchaseOrderItem::SPECIAL_CATEGORY_LABELS))],
        ]);

        if ($isUtensil) {
            $userDepartment = $request->user()->department_id
                ? Department::query()->where('tenant_id', $tenantId)->find($request->user()->department_id)
                : null;
            $this->validateUtensilItem($tenantId, $validated, $userDepartment);
        }

        $this->service->addItem($purchaseOrder, $tenantId, $validated, $request->user());

        return redirect()
            ->route('procurement.purchase-orders.show', $purchaseOrder)
            ->with('success', 'Item berhasil ditambahkan.');
    }

    public function removeItem(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderItem $item): RedirectResponse
    {
        $tenantId = $this->tenantId($request);

        abort_unless((int) $purchaseOrder->tenant_id === $tenantId, 403);
        abort_unless((int) $item->purchase_order_id === (int) $purchaseOrder->id, 404);

        $this->service->removeItem($purchaseOrder, $item, $request->user());

        return redirect()
            ->route('procurement.purchase-orders.show', $purchaseOrder)
            ->with('success', 'Item berhasil dihapus.');
    }

    public function updateItem(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderItem $item): RedirectResponse
    {
        $tenantId = $this->tenantId($request);

        abort_unless((int) $purchaseOrder->tenant_id === $tenantId, 403);
        abort_unless((int) $item->purchase_order_id === (int) $purchaseOrder->id, 404);
        abort_unless($purchaseOrder->canEdit($request->user()), 403);

        $isUtensil = $purchaseOrder->po_type === PurchaseOrder::TYPE_UTENSIL_PROJECT;

        $validated = $request->validate([
            'qty_ordered' => ['required', 'numeric', 'min:0.001'],
            'remaining_stock' => ['nullable', 'numeric', 'min:0'],
            'reason_code' => ['nullable', Rule::in(array_keys(PurchaseOrderItem::REASON_LABELS))],
            'notes'       => ['nullable', 'string', 'max:500'],
        ]);

        $updates = ['qty_ordered' => $validated['qty_ordered']];
        if ($isUtensil) {
            if ($item->item_id && ! isset($validated['remaining_stock'])) {
                throw ValidationException::withMessages(['remaining_stock' => 'Sisa stok sekarang wajib diisi untuk barang katalog Utensil/Project.']);
            }
            if (empty($validated['reason_code'])) {
                throw ValidationException::withMessages(['reason_code' => 'Alasan kebutuhan wajib dipilih untuk item Utensil/Project.']);
            }
            if ($validated['reason_code'] === 'lainnya' && empty($validated['notes'])) {
                throw ValidationException::withMessages(['notes' => 'Keterangan wajib diisi bila alasan kebutuhan adalah lainnya.']);
            }
            $updates['remaining_stock'] = $validated['remaining_stock'] ?? null;
            $updates['reason_code'] = $validated['reason_code'];
            $updates['notes'] = $validated['notes'] ?? null;
        }

        $item->update($updates);

        return redirect()
            ->route('procurement.purchase-orders.show', $purchaseOrder)
            ->with('success', 'Jumlah item berhasil diubah.');
    }

    public function submit(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        abort_unless((int) $purchaseOrder->tenant_id === $this->tenantId($request), 403);

        $this->service->submit($purchaseOrder, (int) $request->user()->id);

        return redirect()
            ->route('procurement.purchase-orders.show', $purchaseOrder)
            ->with('success', 'PO berhasil diajukan untuk persetujuan.');
    }

    public function approve(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        abort_unless((int) $purchaseOrder->tenant_id === $this->tenantId($request), 403);

        $this->service->approve($purchaseOrder, (int) $request->user()->id);

        return redirect()
            ->route('procurement.purchase-orders.show', $purchaseOrder)
            ->with('success', 'PO berhasil disetujui.');
    }

    public function bulkApprove(BulkApprovePurchaseOrderRequest $request): RedirectResponse
    {
        $tenantId = $this->tenantId($request);
        $userId = (int) $request->user()->id;

        $purchaseOrders = PurchaseOrder::query()
            ->whereIn('id', $request->input('ids', []))
            ->where('tenant_id', $tenantId)
            ->where('status', PurchaseOrder::STATUS_SUBMITTED)
            ->get();

        $result = $this->runBulkAction(
            $purchaseOrders,
            fn (PurchaseOrder $po) => $this->service->approve($po, $userId),
            fn (PurchaseOrder $po) => $po->po_number ?? "#{$po->id}"
        );

        return $this->bulkActionRedirect(
            'procurement.purchase-orders.index',
            $result,
            "{$result['processed']} PO berhasil disetujui."
        );
    }

    public function reject(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        abort_unless((int) $purchaseOrder->tenant_id === $this->tenantId($request), 403);

        $request->validate([
            'rejection_notes' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $this->service->reject($purchaseOrder, (int) $request->user()->id, $request->string('rejection_notes')->toString());

        return redirect()
            ->route('procurement.purchase-orders.show', $purchaseOrder)
            ->with('success', 'PO ditolak.');
    }

    public function send(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        abort_unless((int) $purchaseOrder->tenant_id === $this->tenantId($request), 403);

        $this->service->send($purchaseOrder, (int) $request->user()->id);

        return redirect()
            ->route('procurement.purchase-orders.show', $purchaseOrder)
            ->with('success', 'PO berhasil ditandai sebagai terkirim ke vendor.');
    }

    public function close(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        abort_unless((int) $purchaseOrder->tenant_id === $this->tenantId($request), 403);

        $this->service->close($purchaseOrder, (int) $request->user()->id);

        return redirect()
            ->route('procurement.purchase-orders.show', $purchaseOrder)
            ->with('success', 'PO ditandai selesai.');
    }

    public function storeShipment(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        abort_unless((int) $purchaseOrder->tenant_id === $this->tenantId($request), 403);
        abort_unless($purchaseOrder->po_type === PurchaseOrder::TYPE_DRYGOOD, 404);

        $validated = $request->validate([
            'do_number'      => ['nullable', 'string', 'max:120'],
            'invoice_number' => ['nullable', 'string', 'max:120'],
            'shipped_at'     => ['nullable', 'date'],
            'notes'          => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->service->recordShipment($purchaseOrder, (int) $request->user()->id, $validated);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return redirect()
            ->route('procurement.purchase-orders.show', $purchaseOrder)
            ->with('success', 'Pengiriman berhasil dicatat. QR box siap ditampilkan untuk penerimaan barang.');
    }

    public function resend(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        abort_unless((int) $purchaseOrder->tenant_id === $this->tenantId($request), 403);

        try {
            $this->service->resend($purchaseOrder);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        $purchaseOrder->refresh();

        $target = match ($purchaseOrder->po_type) {
            PurchaseOrder::TYPE_CENTRAL_KITCHEN => 'Wipro',
            PurchaseOrder::TYPE_UTENSIL_PROJECT => 'NEXA',
            default => 'OCIA',
        };

        // Wipro/NEXA pushes run in a queue worker, not synchronously, so
        // the outcome isn't known yet at this point — OCIA still pushes
        // synchronously and its result is available immediately.
        if (in_array($purchaseOrder->po_type, [PurchaseOrder::TYPE_CENTRAL_KITCHEN, PurchaseOrder::TYPE_UTENSIL_PROJECT], true)) {
            return redirect()
                ->route('procurement.purchase-orders.show', $purchaseOrder)
                ->with('success', "Kirim ulang ke {$target} sedang diproses, cek status dalam beberapa saat.");
        }

        return redirect()
            ->route('procurement.purchase-orders.show', $purchaseOrder)
            ->with(
                $purchaseOrder->external_sync_error ? 'error' : 'success',
                $purchaseOrder->external_sync_error
                    ? "Kirim ulang ke {$target} gagal: ".$purchaseOrder->external_sync_error
                    : "PO berhasil dikirim ulang dan diterima {$target}."
            );
    }

    /** Polling cadangan status NEXA untuk PO Utensil/Project. */
    public function pollNexaStatus(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        abort_unless((int) $purchaseOrder->tenant_id === $this->tenantId($request), 403);
        abort_unless($purchaseOrder->po_type === PurchaseOrder::TYPE_UTENSIL_PROJECT, 404);

        try {
            $this->service->pollNexaStatus($purchaseOrder);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        $purchaseOrder->refresh();

        return redirect()
            ->route('procurement.purchase-orders.show', $purchaseOrder)
            ->with('success', 'Status NEXA diperbarui: '.($purchaseOrder->nexaStatusLabel() ?? 'belum ada status').'.');
    }

    /**
     * Validasi per tab yang tidak bisa dinyatakan rule biasa: hak departemen
     * atas tab, item memang boleh diorder di tab itu, dan isian wajib
     * Utensil/Project (sisa stok + alasan, atau pengajuan barang baru).
     *
     * @param  array<string, mixed>  $tabs
     * @return array<string, string[]>
     */
    private function validateBatchTabs(Request $request, int $tenantId, array $tabs): array
    {
        $errors = [];
        $user = $request->user();
        $department = $user->department_id
            ? Department::query()->where('tenant_id', $tenantId)->find($user->department_id)
            : null;
        $allowedTypes = $department
            ? $department->allowedPoTypes()
            : array_keys(PurchaseOrder::TYPE_LABELS_ACTIVE);

        foreach ($tabs as $poType => $items) {
            if (! is_array($items) || $items === []) {
                continue;
            }

            if (! array_key_exists($poType, PurchaseOrder::TYPE_LABELS_ACTIVE)) {
                $errors["tabs.{$poType}"][] = 'Tipe Purchase Order tidak dikenal.';
                continue;
            }

            if (! in_array($poType, $allowedTypes, true)) {
                $errors["tabs.{$poType}"][] = 'Departemen Anda tidak berhak membuat Purchase Order '.PurchaseOrder::TYPE_LABELS_ACTIVE[$poType].'.';
                continue;
            }

            foreach ($items as $index => $item) {
                $prefix = "tabs.{$poType}.{$index}";

                if ($poType !== PurchaseOrder::TYPE_UTENSIL_PROJECT) {
                    if (empty($item['item_id'])) {
                        $errors["{$prefix}.item_id"][] = 'Item wajib dipilih.';
                    }
                    if (empty($item['unit_id'])) {
                        $errors["{$prefix}.unit_id"][] = 'Satuan wajib dipilih.';
                    }
                    continue;
                }

                try {
                    $this->validateUtensilItem($tenantId, is_array($item) ? $item : [], $department);
                } catch (ValidationException $exception) {
                    foreach ($exception->errors() as $field => $messages) {
                        foreach ($messages as $message) {
                            $errors["{$prefix}.{$field}"][] = $message;
                        }
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function validateUtensilItem(int $tenantId, array $item, ?Department $userDepartment = null): void
    {
        $errors = [];
        $quickMaster = app(UtensilQuickMasterService::class);
        $autoLabel = $quickMaster->departmentLabel($userDepartment);

        if (empty($item['unit_id']) && empty(trim((string) ($item['unit_name'] ?? '')))) {
            $errors['unit_id'][] = 'Satuan wajib dipilih atau ditulis.';
        }
        if ($autoLabel && ! empty($item['department_label'])
            && strcasecmp(trim((string) $item['department_label']), $autoLabel) !== 0) {
            $errors['department_label'][] = 'Departemen order Utensil/Project mengikuti departemen akun Anda ('.$autoLabel.'), tidak bisa diganti.';
        }

        if (empty($item['reason_code'])) {
            $errors['reason_code'][] = 'Alasan kebutuhan wajib dipilih untuk item Utensil/Project.';
        }

        if (($item['reason_code'] ?? null) === 'lainnya' && empty($item['notes'])) {
            $errors['notes'][] = 'Keterangan wajib diisi bila alasan kebutuhan adalah lainnya.';
        }

        if (! empty($item['item_id'])) {
            if (! isset($item['remaining_stock']) || $item['remaining_stock'] === '') {
                $errors['remaining_stock'][] = 'Sisa stok sekarang wajib diisi untuk barang katalog Utensil/Project.';
            }

            $eligible = Item::query()
                ->where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('master_status')->orWhere('master_status', '!=', 'INCOMPLETE'))
                ->forUtensilProject()
                ->when($userDepartment, fn ($q) => $q->where(fn ($d) => $d
                    ->where('primary_department_id', $userDepartment->id)
                    ->orWhereHas('departments', fn ($dep) => $dep->where('departments.id', $userDepartment->id))))
                ->whereKey((int) $item['item_id'])
                ->exists();

            if (! $eligible) {
                $errors['item_id'][] = 'Item ini belum terdaftar di katalog Utensil/Project departemen Anda.';
            }
        } else {
            if (empty($item['item_name'])) {
                $errors['item_name'][] = 'Nama barang wajib diisi untuk pengajuan barang baru.';
            }
            if (! $autoLabel && empty($item['department_label'])) {
                $errors['department_label'][] = 'Akun Anda belum punya departemen, jadi departemen barang baru wajib dipilih (Bar, Kitchen, atau Service).';
            }
            if (! $autoLabel && ! empty($item['department_label'])
                && ! in_array($item['department_label'], ['Bar', 'Kitchen', 'Service'], true)) {
                $errors['department_label'][] = 'Departemen barang baru wajib dipilih (Bar, Kitchen, atau Service).';
            }
            if (($item['reason_code'] ?? null) !== 'barang_baru') {
                $errors['reason_code'][] = 'Pengajuan barang yang belum ada di katalog harus beralasan barang baru.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function tenantId(Request $request): int
    {
        $tenantId = $request->user()?->tenant_id;

        abort_unless($tenantId, 403, 'Tenant belum terpasang pada user.');

        return (int) $tenantId;
    }
}
