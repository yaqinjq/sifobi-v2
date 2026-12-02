<?php

namespace App\Services;

use App\Models\User;
use App\Modules\Core\Models\Outlet;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Models\UnitConversion;
use App\Modules\Operations\Models\SpoilWaste;
use App\Modules\Production\Models\Menu;
use App\Notifications\WorkflowNotification;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class SpoilWasteService
{
    public function __construct(
        private readonly StockLedgerService $stockLedgerService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    /**
     * @param  bool  $notify  false = tanpa notifikasi per catatan (Isi Massal).
     */
    public function record(array $data, int $userId, bool $notify = true): SpoilWaste
    {
        $spoil = DB::transaction(function () use ($data, $userId): SpoilWaste {
            $tenantId = (int) $data['tenant_id'];
            $outletId = (int) $data['outlet_id'];
            $this->assertOutletBelongsToTenant($outletId, $tenantId);

            // Spoil MENU (bukan bahan baku): menu tidak punya satuan/rasio --
            // dihitung per porsi (rasio 1) dengan unit PORSI milik tenant.
            $menu = ! empty($data['menu_id']) ? $this->menuForTenant((int) $data['menu_id'], $tenantId) : null;
            $item = $menu ? null : $this->itemForTenant((int) ($data['item_id'] ?? 0), $tenantId);

            // Dua jalur input didukung: form manual mengirim qty_whole (satuan
            // inventory, mis. DUS) + qty_loose (satuan dasar, mis. PCS/GRAM)
            // terpisah -- sama seperti Open Stock/Opname. Import Excel historis
            // masih pakai jalur lama qty+unit_id (1 angka, satuan bebas) supaya
            // data lama & template import yang sudah ada tetap jalan apa adanya.
            $usesWholeLoose = array_key_exists('qty_whole', $data) || array_key_exists('qty_loose', $data);

            if ($menu) {
                $unitId = $this->portionUnitId($tenantId);
                $qtyWhole = $usesWholeLoose ? Decimal::toFixed($data['qty_whole'] ?? '0', 6) : null;
                $qtyLoose = $usesWholeLoose ? Decimal::toFixed($data['qty_loose'] ?? '0', 6) : null;
                $qty = $usesWholeLoose ? bcadd($qtyWhole, $qtyLoose, 6) : Decimal::toFixed($data['qty'], 6);
                $qtyInBase = $qty;
            } elseif ($usesWholeLoose) {
                $qtyWhole = Decimal::toFixed($data['qty_whole'] ?? '0', 6);
                $qtyLoose = Decimal::toFixed($data['qty_loose'] ?? '0', 6);
                $ratio = Decimal::toFixed($item->inventory_ratio ?: '1', 6);
                $qtyInBase = bcadd(bcmul($qtyWhole, $ratio, 6), $qtyLoose, 6);
                $unitId = (int) $item->base_unit_id;
                $qty = $qtyInBase;
            } else {
                $unitId = (int) ($data['unit_id'] ?? $item->inventory_unit_id ?? $item->base_unit_id);
                $this->assertUnitBelongsToTenant($unitId, $tenantId);
                $qty = Decimal::toFixed($data['qty'], 6);
                $qtyInBase = $this->calculateBaseQty($item, $unitId, $qty);
                $qtyWhole = null;
                $qtyLoose = null;
            }

            // Pengecekan stok TIDAK dilakukan di sini lagi -- record() cuma
            // mencatat OBSERVASI (staf lihat ada barang rusak/terbuang),
            // persis seperti form kertas. Pemotongan stok resmi (termasuk
            // pengecekan cukup/tidaknya) dipindah ke approve() di bawah --
            // sama persis dengan pola Opname (submit() tidak pernah
            // menyentuh ledger, cuma approve() yang menyentuh). Ini supaya
            // staf tidak lagi terblokir mencatat spoil hanya karena item-nya
            // belum ada stok tercatat -- pencatatan tetap jalan, atasan yang
            // approve nanti akan melihat kalau stoknya belum cukup.
            [$photoPath, $photoHash, $photoMeta, $duplicate] = $this->handlePhoto($data['photo_file'] ?? null, $tenantId);

            $recordedAt = Carbon::parse($data['recorded_at'] ?? $data['recorded_date'] ?? now());

            $spoil = SpoilWaste::query()->create([
                'tenant_id' => $tenantId,
                'outlet_id' => $outletId,
                'department_id' => $data['department_id'] ?? null,
                'item_id' => $item?->id,
                'menu_id' => $menu?->id,
                'unit_id' => $unitId,
                'qty' => $qty,
                'qty_whole' => $qtyWhole,
                'qty_loose' => $qtyLoose,
                'qty_in_base_unit' => $qtyInBase,
                'reason_category' => $data['reason_category'],
                'reason_detail' => $data['reason_detail'] ?? null,
                'photo' => $photoPath,
                'photo_path' => $photoPath,
                'photo_hash' => $photoHash,
                'photo_meta' => $photoMeta,
                'is_duplicate_photo' => (bool) $duplicate,
                'duplicate_ref_id' => $duplicate?->id,
                'recorded_date' => Carbon::parse($data['recorded_date'] ?? $recordedAt)->toDateString(),
                'recorded_at' => $recordedAt,
                'status' => SpoilWaste::STATUS_PENDING,
                'approval_status' => SpoilWaste::STATUS_PENDING,
                'created_by' => $userId,
                'device_info' => $data['device_info'] ?? null,
                'ip_address' => $data['ip_address'] ?? null,
                'notes' => $data['reason_detail'] ?? null,
            ]);

            return $spoil->refresh()->load(['outlet', 'department', 'item', 'menu', 'unit', 'mutation', 'duplicateReference']);
        });

        if (! $notify) {
            return $spoil;
        }

        $approvers = $this->spoilApprovers($spoil);
        Notification::send($approvers, new WorkflowNotification(
            "Spoil {$spoil->subjectName()} perlu persetujuan",
            "Catatan spoil/waste {$spoil->subjectName()} di {$spoil->outlet?->name} menunggu persetujuan Anda.",
            route('operations.spoil-wastes.show', $spoil),
            'operations',
        ));

        return $spoil;
    }

    public function approve(SpoilWaste $spoil, int $userId, string $notes = '', bool $notify = true): SpoilWaste
    {
        $spoil = DB::transaction(function () use ($spoil, $userId, $notes): SpoilWaste {
            $spoil = SpoilWaste::query()->with(['item', 'menu'])->lockForUpdate()->findOrFail($spoil->id);

            if ($spoil->status !== SpoilWaste::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya spoil berstatus pending yang bisa di-approve.',
                ]);
            }

            // Pemotongan stok ke ledger SENGAJA TIDAK dilakukan di approve()
            // untuk sementara (keputusan pimpinan 2026-11-19): banyak outlet
            // baru mulai pakai sistem & belum sempat Opname semua item,
            // sehingga validasi stok-cukup yang dulu ada di sini (cek
            // StockBalance + StockLedgerService::spoilWaste()) HAMPIR SELALU
            // menolak approve ("stok belum pernah tercatat"/"stok tidak
            // cukup") padahal kebijakan sekarang: SEMUA spoil wajib bisa
            // tercatat dulu, pengurangan stoknya dihitung belakangan setelah
            // Opname menyusul. $spoil->mutation_id sengaja dibiarkan null --
            // delete()/reject() sudah null-safe terhadap mutation kosong
            // (lihat delete(), cek `$spoil->mutation` dulu). Kalau nanti mau
            // diaktifkan lagi (mis. per-outlet setelah Opname-nya selesai),
            // kembalikan blok lama dari riwayat git (hapus komentar ini,
            // lihat commit sebelum 2026-11-19 di file ini).
            $spoil->status = SpoilWaste::STATUS_APPROVED;
            $spoil->approval_status = SpoilWaste::STATUS_APPROVED;
            $spoil->approved_by = $userId;
            $spoil->approved_at = now();
            $spoil->approval_notes = $notes;
            $spoil->save();

            return $spoil->refresh();
        });

        if (! $notify) {
            return $spoil;
        }

        $spoil->createdBy?->notify(new WorkflowNotification(
            "Spoil {$spoil->subjectName()} disetujui",
            "Catatan spoil/waste {$spoil->subjectName()} yang Anda catat sudah disetujui.",
            route('operations.spoil-wastes.show', $spoil),
            'operations',
        ));

        return $spoil;
    }

    public function reject(SpoilWaste $spoil, int $userId, string $reason): SpoilWaste
    {
        $spoil = DB::transaction(function () use ($spoil, $userId, $reason): SpoilWaste {
            $spoil = SpoilWaste::query()->with('mutation')->lockForUpdate()->findOrFail($spoil->id);

            if ($spoil->status !== SpoilWaste::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya spoil berstatus pending yang bisa ditolak.',
                ]);
            }

            if ($spoil->mutation) {
                $this->stockLedgerService->voidMutation($spoil->mutation, [
                    'reference_type' => SpoilWaste::class,
                    'reference_id' => $spoil->id,
                    'performed_by' => $userId,
                    'void_reason' => "Spoil ditolak: {$reason}",
                    'notes' => "Spoil ditolak: {$reason}",
                ]);
            }

            $spoil->update([
                'status' => SpoilWaste::STATUS_REJECTED,
                'approval_status' => SpoilWaste::STATUS_REJECTED,
                'approved_by' => $userId,
                'approved_at' => now(),
                'approval_notes' => $reason,
            ]);

            return $spoil->refresh();
        });

        $spoil->createdBy?->notify(new WorkflowNotification(
            "Spoil {$spoil->subjectName()} ditolak",
            "Catatan spoil/waste {$spoil->subjectName()} yang Anda catat ditolak. Alasan: {$reason}",
            route('operations.spoil-wastes.show', $spoil),
            'operations',
        ));

        return $spoil;
    }

    /**
     * Hapus permanen 1 record Spoil & Waste, berapa pun statusnya. Kalau
     * sudah APPROVED (sudah memotong stok lewat stock_mutations), saldo
     * dikembalikan dulu lewat voidMutation() -- pola sama persis yang sudah
     * dipakai reject() untuk sesi pending, dan dipakai
     * sifobi:reset-spoil-wastes untuk pembersihan massal -- supaya
     * qty_on_hand tidak ikut jadi salah/kurang setelah baris ini hilang.
     */
    public function delete(SpoilWaste $spoil, int $userId): void
    {
        DB::transaction(function () use ($spoil, $userId): void {
            $spoil = SpoilWaste::query()->with('mutation')->lockForUpdate()->findOrFail($spoil->id);

            if ($spoil->status === SpoilWaste::STATUS_APPROVED && $spoil->mutation) {
                $this->stockLedgerService->voidMutation($spoil->mutation, [
                    'reference_type' => SpoilWaste::class,
                    'reference_id' => $spoil->id,
                    'performed_by' => $userId,
                    'void_reason' => 'Record spoil dihapus.',
                    'notes' => 'Record spoil dihapus.',
                ]);
            }

            $spoil->delete();
        });
    }

    /**
     * @return array{0: string|null, 1: string|null, 2: array<string, mixed>|null, 3: SpoilWaste|null}
     */
    private function handlePhoto(mixed $file, int $tenantId): array
    {
        if (! $file instanceof UploadedFile) {
            return [null, null, null, null];
        }

        $photoHash = hash_file('sha256', $file->path());

        $duplicate = SpoilWaste::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('photo_hash', $photoHash)
            ->latest()
            ->first();

        // Disk 'local' (storage/app/private) -- BUKAN 'public' lagi. Foto
        // bukti spoil sekarang cuma bisa diakses lewat endpoint otentikasi
        // SpoilWasteController::photo() yang menerapkan scope yang sama
        // dengan show(), bukan URL statis yang bisa dibuka siapa pun tanpa
        // login. Ini SATU-SATUNYA perubahan di file ini pada patch keamanan
        // ini -- murni lokasi penyimpanan file, tidak mengubah lifecycle
        // status spoil atau perhitungan ledger apa pun.
        $photoPath = $file->store("tenants/{$tenantId}/spoil", 'local');

        return [
            $photoPath,
            $photoHash,
            [
                'size' => $file->getSize(),
                'mime' => $file->getMimeType(),
                'original_name' => $file->getClientOriginalName(),
            ],
            $duplicate,
        ];
    }

    /**
     * Penerima notifikasi "spoil perlu approval" HARUS sama persis dengan
     * siapa yang benar-benar BERHAK approve record ini menurut kebijakan
     * scope SpoilWasteController (lihat EnforcesSuperAdminScope) -- yaitu
     * punya permission `approve_spoil` DAN (SUPER_ADMIN ATAU outlet+
     * departemen-nya sama persis dengan spoil ini). Sengaja TIDAK memakai
     * NotificationRecipientResolver::usersForApproval() yang shared dipakai
     * modul lain (Opname/PO/Transfer/Receiving/Recipe) -- resolver itu
     * menganggap outlet_id/department_id NULL pada akun sebagai "bisa
     * handle semua", yang untuk Spoil & Waste justru kebalikan dari
     * kebijakan baru (NULL = fail closed). Mengubah resolver shared
     * berisiko mengubah perilaku notifikasi modul lain yang tidak diminta
     * di patch ini, jadi dibuat method khusus di sini saja.
     *
     * Edge case legacy/null yang WAJIB ditutup di sini: Eloquent secara
     * otomatis mengubah `where('department_id', null)` jadi
     * `whereNull('department_id')` kalau $spoil->department_id null
     * (record legacy). Tanpa penjagaan eksplisit, itu akan mencocokkan
     * approver non-superadmin yang KOLOM department_id-nya JUGA null
     * (mis. PIC_OUTLET tanpa departemen) -- padahal approver semacam itu
     * TIDAK PERNAH lolos hasValidSpoilScope()/assertSpoilInScope() di
     * controller (fail closed), jadi notifikasi ke mereka adalah dead
     * end (403 kalau dibuka). Jalur non-superadmin di bawah ini HANYA
     * dibuka kalau spoil punya outlet_id DAN department_id yang
     * benar-benar terisi (bukan legacy null), dan approver-nya sendiri
     * juga whereNotNull di kedua kolom itu sebelum dibandingkan persis.
     *
     * @return Collection<int, User>
     */
    /**
     * 1 notifikasi ringkasan ke approver setelah Isi Massal oleh staff --
     * pengganti ratusan notifikasi per catatan (record(notify: false)).
     */
    public function notifyBulkPending(SpoilWaste $sample, int $count): void
    {
        $sample->loadMissing(['outlet', 'department']);

        Notification::send($this->spoilApprovers($sample), new WorkflowNotification(
            "{$count} catatan spoil perlu persetujuan",
            "Isi Massal spoil {$sample->outlet?->name} / {$sample->department?->name}: {$count} catatan menunggu persetujuan Anda.",
            route('operations.spoil-wastes.index', ['status' => SpoilWaste::STATUS_PENDING]),
            'operations',
        ));
    }

    private function spoilApprovers(SpoilWaste $spoil): Collection
    {
        return User::query()
            ->where('tenant_id', $spoil->tenant_id)
            ->permission('approve_spoil')
            ->where(function (Builder $query) use ($spoil): void {
                $query->role('SUPER_ADMIN');

                if ($spoil->outlet_id !== null && $spoil->department_id !== null) {
                    $query->orWhere(function (Builder $scoped) use ($spoil): void {
                        $scoped->whereNotNull('outlet_id')
                            ->whereNotNull('department_id')
                            ->where('outlet_id', $spoil->outlet_id)
                            ->where('department_id', $spoil->department_id);
                    });
                }
            })
            ->get();
    }

    private function itemForTenant(int $itemId, int $tenantId): Item
    {
        $item = Item::query()
            ->where('tenant_id', $tenantId)
            ->with(['baseUnit', 'inventoryUnit', 'purchaseUnit'])
            ->find($itemId);

        if (! $item) {
            throw ValidationException::withMessages([
                'item_id' => 'Item tidak valid untuk tenant ini.',
            ]);
        }

        return $item;
    }

    private function menuForTenant(int $menuId, int $tenantId): Menu
    {
        $menu = Menu::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->find($menuId);

        if (! $menu) {
            throw ValidationException::withMessages([
                'menu_id' => 'Menu tidak valid atau sudah nonaktif.',
            ]);
        }

        return $menu;
    }

    /**
     * Satuan "porsi" utk spoil menu -- spoil_wastes.unit_id wajib terisi,
     * dan seeder standar tidak punya satuan porsi (cuma GR/KG/ML/L/PCS/...).
     */
    private function portionUnitId(int $tenantId): int
    {
        return (int) Unit::withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $tenantId, 'code' => 'PORSI'],
            ['name' => 'Porsi', 'abbreviation' => 'porsi', 'decimal_places' => 0, 'status' => 'ACTIVE'],
        )->id;
    }

    private function assertOutletBelongsToTenant(int $outletId, int $tenantId): void
    {
        $exists = Outlet::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $outletId)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                'outlet_id' => 'Outlet tidak valid untuk tenant ini.',
            ]);
        }
    }

    private function assertUnitBelongsToTenant(int $unitId, int $tenantId): void
    {
        $exists = DB::table('units')
            ->where('tenant_id', $tenantId)
            ->where('id', $unitId)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                'unit_id' => 'Satuan tidak valid untuk tenant ini.',
            ]);
        }
    }

    private function calculateBaseQty(Item $item, int $unitId, string $qty): string
    {
        $factor = '1.000000';

        // base_unit_id WAJIB dicek duluan: banyak item punya
        // inventory_unit_id === base_unit_id (satuan inventory sama dengan
        // satuan dasar), dan urutan sebelumnya cek inventory_unit_id lebih
        // dulu — akibatnya unit yang sebenarnya adalah base_unit (faktor
        // seharusnya 1:1) malah dikalikan inventory_ratio, salah berkali
        // lipat (mis. qty 25 dianggap 25 x 500 = 12500 kalau
        // inventory_ratio=500). Urutan yang benar meniru
        // RecipeIngredient::toBaseQty() yang sudah cek base_unit_id duluan.
        if ((int) $item->base_unit_id === $unitId) {
            $factor = '1.000000';
        } elseif ((int) $item->inventory_unit_id === $unitId && $item->inventory_ratio) {
            $factor = Decimal::toFixed($item->inventory_ratio, 6);
        } elseif ((int) $item->purchase_unit_id === $unitId && $item->purchase_ratio) {
            $factor = Decimal::toFixed($item->purchase_ratio, 6);
        } else {
            $conversion = UnitConversion::query()
                ->where('tenant_id', $item->tenant_id)
                ->where('item_id', $item->id)
                ->where('from_unit_id', $unitId)
                ->where('to_unit_id', $item->base_unit_id)
                ->first();

            if ($conversion) {
                $factor = Decimal::toFixed($conversion->factor, 6);
            }
        }

        return bcmul($qty, $factor, 6);
    }
}
