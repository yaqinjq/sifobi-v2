<?php

namespace App\Services;

use App\Modules\Core\Models\Outlet;
use App\Modules\Inventory\Models\Item;
use App\Modules\Operations\Models\SpoilWaste;
use App\Modules\Production\Models\Menu;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Isi Massal Spoil & Waste versi bulanan (2026-12): 1 file = 1 outlet +
 * 1 departemen + 1 bulan. Baris = bahan baku aktif departemen itu (per
 * kategori) lalu MENU brand outlet; tiap tanggal 3 kolom QTY | ALASAN |
 * KET. Kunci 1 catatan = outlet + departemen + item/menu + tanggal --
 * upload ulang file yang sama TIDAK membuat data dobel: sama = dilewati,
 * berubah = diperbarui, belum ada = dibuat. Sel yang dikosongkan TIDAK
 * menghapus catatan lama (hapus tetap lewat halaman Spoil).
 */
class SpoilWasteFillService
{
    public const TYPE_ITEM = 'item';

    public const TYPE_MENU = 'menu';

    public const STATUS_CREATE = 'create';

    public const STATUS_UPDATE = 'update';

    public const STATUS_UNCHANGED = 'unchanged';

    public const STATUS_ERROR = 'error';

    private const DEFAULT_DETAIL = 'Isi massal';

    public function __construct(
        private readonly SpoilWasteService $spoilWasteService,
        private readonly StockLedgerService $ledger,
    ) {
    }

    /**
     * @return array<string, string> kode alasan => label (urutan dropdown)
     */
    public static function reasonLabels(): array
    {
        return [
            SpoilWaste::REASON_EXPIRED => 'Kadaluarsa',
            SpoilWaste::REASON_RUSAK => 'Rusak/Cacat',
            SpoilWaste::REASON_KESALAHAN_PRODUKSI => 'Kesalahan Produksi',
            SpoilWaste::REASON_TUMPAH => 'Tumpah',
            SpoilWaste::REASON_QUALITY_REJECT => 'Reject Kualitas',
            SpoilWaste::REASON_LAINNYA => 'Lainnya',
        ];
    }

    /**
     * @return list<string> Y-m-d
     */
    public static function datesInMonth(string $yearMonth): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $yearMonth.'-01')->startOfDay();
        $dates = [];

        for ($i = 0; $i < $start->daysInMonth; $i++) {
            $dates[] = $start->copy()->addDays($i)->toDateString();
        }

        return $dates;
    }

    /**
     * @return Collection<int, Item>
     */
    public function eligibleItems(int $tenantId, int $outletId, int $departmentId): Collection
    {
        return Item::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->where('track_stock', true)
            ->whereHas('outlets', fn ($q) => $q->where('outlets.id', $outletId))
            ->where(fn ($dq) => $dq->where('primary_department_id', $departmentId)
                ->orWhereHas('departments', fn ($d) => $d->where('departments.id', $departmentId)))
            ->with(['category', 'inventoryUnit', 'baseUnit'])
            ->orderBy('name')
            ->get()
            ->sortBy(fn (Item $item) => $item->formSortKey($departmentId))
            ->values();
    }

    /**
     * Menu aktif milik brand outlet (menu tidak punya departemen).
     *
     * @return Collection<int, Menu>
     */
    public function eligibleMenus(int $tenantId, int $outletId): Collection
    {
        $brandId = Outlet::query()->where('tenant_id', $tenantId)->whereKey($outletId)->value('brand_id');

        if (! $brandId) {
            return collect();
        }

        return Menu::query()
            ->where('tenant_id', $tenantId)
            ->where('brand_id', $brandId)
            ->where('is_active', true)
            ->with('category')
            ->get()
            ->sortBy(fn (Menu $menu) => sprintf(
                '%05d|%s|%s',
                (int) ($menu->category?->sort_order ?? 99999),
                mb_strtolower((string) ($menu->category?->name ?? 'zzz')),
                mb_strtolower($menu->name),
            ))
            ->values();
    }

    /**
     * Satuan yang ditulis di template untuk 1 item: satuan utuh (pack, dus)
     * kalau item punya satuan utuh, selain itu satuan dasar (gr, ml, pcs).
     */
    public static function defaultUnitLabel(Item $item): string
    {
        if (self::hasWholeUnit($item)) {
            return (string) $item->inventoryUnit->abbreviation;
        }

        return (string) ($item->baseUnit?->abbreviation ?: '-');
    }

    private static function hasWholeUnit(Item $item): bool
    {
        return $item->inventory_unit_id
            && (int) $item->inventory_unit_id !== (int) $item->base_unit_id
            && $item->inventoryUnit !== null;
    }

    /**
     * Baris template lengkap dengan isi yang sudah tercatat bulan itu.
     *
     * @return list<array{type: string, section: string, code: string, name: string, satuan: string, cells: array<string, array{qty: string, reason_label: string, note: ?string}>}>
     */
    public function templateRows(int $tenantId, int $outletId, int $departmentId, string $month): array
    {
        $existing = $this->existingRecords($tenantId, $outletId, $departmentId, $month);
        $reasonLabels = self::reasonLabels();
        $rows = [];

        foreach ($this->eligibleItems($tenantId, $outletId, $departmentId) as $item) {
            $satuan = self::defaultUnitLabel($item);
            $ratio = self::hasWholeUnit($item) ? (string) ($item->inventory_ratio ?: '1') : '1';
            $cells = [];

            foreach ($existing->get(self::TYPE_ITEM.':'.$item->id, collect()) as $date => $records) {
                $base = $records->reduce(fn ($carry, SpoilWaste $r) => bcadd($carry, (string) $r->qty_in_base_unit, 6), '0');
                $cells[$date] = [
                    'qty' => self::trimNumber(bccomp($ratio, '0', 6) > 0 ? bcdiv($base, $ratio, 6) : $base),
                    'reason_label' => $reasonLabels[$records->first()->reason_category] ?? 'Lainnya',
                    'note' => self::noteFor($records),
                ];
            }

            $rows[] = [
                'type' => self::TYPE_ITEM,
                'section' => 'BAHAN BAKU - '.($item->categoryForDepartment($departmentId)?->name ?: 'Lainnya'),
                'code' => (string) $item->canonical_sku,
                'name' => $item->name,
                'satuan' => $satuan,
                'cells' => $cells,
            ];
        }

        foreach ($this->eligibleMenus($tenantId, $outletId) as $menu) {
            $cells = [];

            foreach ($existing->get(self::TYPE_MENU.':'.$menu->id, collect()) as $date => $records) {
                $base = $records->reduce(fn ($carry, SpoilWaste $r) => bcadd($carry, (string) $r->qty_in_base_unit, 6), '0');
                $cells[$date] = [
                    'qty' => self::trimNumber($base),
                    'reason_label' => $reasonLabels[$records->first()->reason_category] ?? 'Lainnya',
                    'note' => self::noteFor($records),
                ];
            }

            $rows[] = [
                'type' => self::TYPE_MENU,
                'section' => 'MENU - '.($menu->category?->name ?: 'Lainnya'),
                'code' => (string) $menu->code,
                'name' => $menu->name,
                'satuan' => 'porsi',
                'cells' => $cells,
            ];
        }

        return $rows;
    }

    /**
     * @param  array{rows: list<array{type: string, code: string, name: string, satuan: string, cells: array<string, array{qty: string, reason_label: string, note: ?string, day: int}>}>, errors: list<string>}  $parsed
     * @return array{cells: list<array<string, mixed>>, counts: array<string, int>, errors: list<string>}
     */
    public function preview(array $parsed, int $tenantId, int $outletId, int $departmentId, string $month): array
    {
        $errors = $parsed['errors'];
        $existing = $this->existingRecords($tenantId, $outletId, $departmentId, $month);

        $items = $this->eligibleItems($tenantId, $outletId, $departmentId);
        $itemsBySku = $items->keyBy(fn (Item $i) => mb_strtolower(trim((string) $i->canonical_sku)));
        $menus = $this->eligibleMenus($tenantId, $outletId);
        $menusByCode = $menus->groupBy(fn (Menu $m) => mb_strtolower(trim((string) $m->code)));

        $reasonByLabel = [];
        foreach (self::reasonLabels() as $code => $label) {
            $reasonByLabel[mb_strtolower($label)] = $code;
            $reasonByLabel[mb_strtolower($code)] = $code;
        }

        $cells = [];

        foreach ($parsed['rows'] as $row) {
            $isMenu = $row['type'] === self::TYPE_MENU;
            $code = mb_strtolower(trim($row['code']));

            if ($isMenu) {
                $candidates = $menusByCode->get($code, collect());
                // Kode menu bisa dipakai 2 menu (data POS) -- pastikan pakai nama.
                $subject = $candidates->count() > 1
                    ? ($candidates->first(fn (Menu $m) => mb_strtolower($m->name) === mb_strtolower(trim($row['name']))) ?? $candidates->first())
                    : $candidates->first();
            } else {
                $subject = $itemsBySku->get($code);
            }

            if (! $subject) {
                $errors[] = ($isMenu ? 'Menu' : 'Item')." \"{$row['name']}\" ({$row['code']}): tidak terdaftar untuk outlet/departemen ini -- baris dilewati.";

                continue;
            }

            foreach ($row['cells'] as $date => $cell) {
                $label = "{$subject->name} tgl {$cell['day']}";

                try {
                    [$qtyWhole, $qtyLoose, $qtyBase] = $isMenu
                        ? [$cell['qty'], '0.000000', $cell['qty']]
                        : $this->splitItemQty($subject, $row['satuan'], $cell['qty']);
                } catch (\InvalidArgumentException $e) {
                    $errors[] = "{$label}: {$e->getMessage()}";

                    continue;
                }

                $reasonRaw = mb_strtolower(trim($cell['reason_label']));
                $reason = $reasonRaw === '' ? SpoilWaste::REASON_LAINNYA : ($reasonByLabel[$reasonRaw] ?? null);

                if ($reason === null) {
                    $errors[] = "{$label}: ALASAN \"{$cell['reason_label']}\" tidak dikenali -- pilih dari daftar.";

                    continue;
                }

                $key = ($isMenu ? self::TYPE_MENU : self::TYPE_ITEM).':'.$subject->id;
                $records = $existing->get($key, collect())->get($date, collect());
                $status = self::STATUS_CREATE;
                $existingId = null;

                if ($records->count() > 1) {
                    $sum = $records->reduce(fn ($carry, SpoilWaste $r) => bcadd($carry, (string) $r->qty_in_base_unit, 6), '0');

                    if (self::sameQty($sum, $qtyBase)) {
                        $status = self::STATUS_UNCHANGED;
                    } else {
                        $errors[] = "{$label}: sudah ada {$records->count()} catatan terpisah di tanggal ini -- ubah lewat halaman Spoil, bukan lewat file.";

                        continue;
                    }
                } elseif ($records->count() === 1) {
                    $record = $records->first();
                    $existingId = (int) $record->id;
                    // KET kosong di file = keterangan lama tidak diubah.
                    $sameNote = $cell['note'] === null || (string) $record->reason_detail === $cell['note'];
                    $status = self::sameQty((string) $record->qty_in_base_unit, $qtyBase)
                        && $record->reason_category === $reason
                        && $sameNote
                        ? self::STATUS_UNCHANGED
                        : self::STATUS_UPDATE;
                }

                $cells[] = [
                    'type' => $isMenu ? self::TYPE_MENU : self::TYPE_ITEM,
                    'subject_id' => (int) $subject->id,
                    'name' => $subject->name,
                    'date' => $date,
                    'qty_display' => self::trimNumber($cell['qty']).' '.($isMenu ? 'porsi' : ($row['satuan'] ?: self::defaultUnitLabel($subject))),
                    'qty_whole' => $qtyWhole,
                    'qty_loose' => $qtyLoose,
                    'qty_in_base_unit' => $qtyBase,
                    'reason_category' => $reason,
                    'note' => $cell['note'],
                    'status' => $status,
                    'existing_id' => $existingId,
                ];
            }
        }

        usort($cells, fn ($a, $b) => [$a['date'], $a['name']] <=> [$b['date'], $b['name']]);

        $counts = [self::STATUS_CREATE => 0, self::STATUS_UPDATE => 0, self::STATUS_UNCHANGED => 0];
        foreach ($cells as $cell) {
            $counts[$cell['status']]++;
        }
        $counts[self::STATUS_ERROR] = count($errors);

        return ['cells' => $cells, 'counts' => $counts, 'errors' => $errors];
    }

    /**
     * Simpan hasil preview (yang dihitung ULANG saat apply, bukan dikirim
     * browser). autoApprove = role atas: langsung Disetujui; selain itu
     * Menunggu Approve + 1 notifikasi ringkasan ke approver.
     *
     * @param  list<array<string, mixed>>  $cells
     * @return array{created: int, updated: int, unchanged: int, failed: int, errors: list<string>}
     */
    public function apply(array $cells, int $tenantId, int $outletId, int $departmentId, int $userId, bool $autoApprove): array
    {
        $result = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'failed' => 0, 'errors' => []];
        $pendingSample = null;
        $pendingCount = 0;

        foreach ($cells as $cell) {
            if ($cell['status'] === self::STATUS_UNCHANGED) {
                $result['unchanged']++;

                continue;
            }

            try {
                $spoil = $cell['status'] === self::STATUS_UPDATE
                    ? $this->updateExisting($cell, $tenantId, $userId, $autoApprove)
                    : $this->createNew($cell, $tenantId, $outletId, $departmentId, $userId, $autoApprove);

                $result[$cell['status'] === self::STATUS_UPDATE ? 'updated' : 'created']++;

                if (! $autoApprove) {
                    $pendingSample ??= $spoil;
                    $pendingCount++;
                }
            } catch (Throwable $e) {
                $result['failed']++;
                $result['errors'][] = "{$cell['name']} {$cell['date']}: {$e->getMessage()}";
            }
        }

        if ($pendingSample !== null) {
            $this->spoilWasteService->notifyBulkPending($pendingSample, $pendingCount);
        }

        return $result;
    }

    private function createNew(array $cell, int $tenantId, int $outletId, int $departmentId, int $userId, bool $autoApprove): SpoilWaste
    {
        $detail = $cell['note'] ?? self::DEFAULT_DETAIL;

        $spoil = $this->spoilWasteService->record([
            'tenant_id' => $tenantId,
            'outlet_id' => $outletId,
            'department_id' => $departmentId,
            'item_id' => $cell['type'] === self::TYPE_ITEM ? $cell['subject_id'] : null,
            'menu_id' => $cell['type'] === self::TYPE_MENU ? $cell['subject_id'] : null,
            'qty_whole' => $cell['qty_whole'],
            'qty_loose' => $cell['qty_loose'],
            'reason_category' => $cell['reason_category'],
            'reason_detail' => $detail,
            'recorded_date' => $cell['date'],
            'recorded_at' => $cell['date'],
        ], $userId, notify: false);

        return $autoApprove ? $this->spoilWasteService->approve($spoil, $userId, notify: false) : $spoil;
    }

    private function updateExisting(array $cell, int $tenantId, int $userId, bool $autoApprove): SpoilWaste
    {
        return DB::transaction(function () use ($cell, $tenantId, $userId, $autoApprove): SpoilWaste {
            $existing = SpoilWaste::query()->where('tenant_id', $tenantId)->lockForUpdate()->findOrFail($cell['existing_id']);

            // Catatan lama (sebelum kebijakan 2026-11-19) mungkin sudah
            // memotong stok -- batalkan mutasinya dulu, sama seperti
            // koreksi lewat Import Bulanan.
            if ($existing->mutation_id !== null) {
                $this->ledger->voidMutation($existing->mutation_id, [
                    'reference_type' => SpoilWaste::class,
                    'reference_id' => $existing->id,
                    'performed_by' => $userId,
                    'void_reason' => 'Dikoreksi lewat Isi Massal',
                    'notes' => 'Dikoreksi lewat Isi Massal',
                ]);
            }

            $isMenu = $cell['type'] === self::TYPE_MENU;
            $item = $isMenu ? null : Item::query()->where('tenant_id', $tenantId)->find($cell['subject_id']);
            $detail = $cell['note'] ?? $existing->reason_detail ?? self::DEFAULT_DETAIL;

            $existing->forceFill([
                'qty' => $cell['qty_in_base_unit'],
                'qty_whole' => $cell['qty_whole'],
                'qty_loose' => $cell['qty_loose'],
                'qty_in_base_unit' => $cell['qty_in_base_unit'],
                'unit_id' => $item ? (int) $item->base_unit_id : $existing->unit_id,
                'reason_category' => $cell['reason_category'],
                'reason_detail' => $detail,
                'notes' => $detail,
                'mutation_id' => null,
                'status' => SpoilWaste::STATUS_PENDING,
                'approval_status' => SpoilWaste::STATUS_PENDING,
                'approved_by' => null,
                'approved_at' => null,
            ])->save();

            return $autoApprove
                ? $this->spoilWasteService->approve($existing, $userId, 'Diperbarui lewat Isi Massal', notify: false)
                : $existing;
        });
    }

    /**
     * @return array{0: string, 1: string, 2: string} qty_whole, qty_loose, qty_in_base_unit
     */
    private function splitItemQty(Item $item, string $satuan, string $qty): array
    {
        $satuan = mb_strtolower(trim($satuan));
        $wholeLabel = self::hasWholeUnit($item) ? mb_strtolower((string) $item->inventoryUnit->abbreviation) : null;
        $baseLabel = mb_strtolower((string) ($item->baseUnit?->abbreviation ?? ''));

        if ($satuan === '' || $satuan === '-') {
            $isWhole = $wholeLabel !== null;
        } elseif ($wholeLabel !== null && $satuan === $wholeLabel) {
            $isWhole = true;
        } elseif ($satuan === $baseLabel) {
            $isWhole = false;
        } else {
            $allowed = array_filter([$wholeLabel, $baseLabel]);
            throw new \InvalidArgumentException("Satuan \"{$satuan}\" tidak dikenal -- pakai ".implode(' atau ', $allowed).'.');
        }

        $qtyWhole = $isWhole ? $qty : '0.000000';
        $qtyLoose = $isWhole ? '0.000000' : $qty;
        $ratio = $isWhole ? (string) ($item->inventory_ratio ?: '1') : '1';

        return [$qtyWhole, $qtyLoose, bcadd(bcmul($qtyWhole, $ratio, 6), $qtyLoose, 6)];
    }

    /**
     * @return Collection<string, Collection<string, Collection<int, SpoilWaste>>> "item:ID"/"menu:ID" => tanggal => catatan
     */
    private function existingRecords(int $tenantId, int $outletId, int $departmentId, string $month): Collection
    {
        $dates = self::datesInMonth($month);

        return SpoilWaste::query()
            ->where('tenant_id', $tenantId)
            ->where('outlet_id', $outletId)
            ->where('department_id', $departmentId)
            ->whereBetween('recorded_date', [$dates[0], end($dates)])
            ->orderBy('id')
            ->get()
            ->groupBy(fn (SpoilWaste $s) => $s->menu_id ? self::TYPE_MENU.':'.$s->menu_id : self::TYPE_ITEM.':'.$s->item_id)
            ->map(fn (Collection $group) => $group->groupBy(fn (SpoilWaste $s) => Carbon::parse($s->recorded_date)->toDateString()));
    }

    /**
     * @param  Collection<int, SpoilWaste>  $records
     */
    private static function noteFor(Collection $records): ?string
    {
        if ($records->count() > 1) {
            return $records->count().' catatan terpisah';
        }

        $detail = trim((string) $records->first()->reason_detail);

        return $detail !== '' && $detail !== self::DEFAULT_DETAIL ? $detail : null;
    }

    /**
     * Toleransi 0.001 -- angka satuan utuh hasil bagi (mis. 1/3 pack)
     * dibulatkan saat ditulis ke Excel.
     */
    private static function sameQty(string $a, string $b): bool
    {
        return abs((float) bcsub($a, $b, 6)) < 0.001;
    }

    public static function trimNumber(string $value): string
    {
        if (! str_contains($value, '.')) {
            return $value;
        }

        $trimmed = rtrim(rtrim($value, '0'), '.');

        return $trimmed === '' || $trimmed === '-' ? '0' : $trimmed;
    }
}
