<?php

namespace App\Services;

use App\Models\User;
use App\Modules\Core\Models\Department;
use App\Modules\Core\Models\Outlet;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\Unit;
use App\Notifications\WorkflowNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Master cepat khusus order Utensil/Project (arahan Elliot 24 Des 2026).
 *
 * PIC/staff per outlet order sesuai departemennya sendiri, jadi label
 * departemen tidak perlu dipilih. Satuan yang belum ada boleh ditulis dan
 * otomatis masuk master satuan. Barang yang belum ada di master tetap bisa
 * diorder dulu: otomatis dibuatkan master barang utensil berstatus
 * INCOMPLETE berkode sementara untuk brand/outlet pemesan, detailnya
 * dilengkapi kemudian oleh role di atas PIC yang berhak mengelola master
 * (manage_items: ADMIN/SUPER_ADMIN/GENERAL_FINANCE menurut
 * TenantRoleSeeder; PIC_OUTLET dan staff tidak punya permission itu),
 * yang diberi notifikasi dalam aplikasi + email.
 */
class UtensilQuickMasterService
{
    public const TEMP_SKU_PREFIX = 'UT-DRAFT-';

    public function __construct(
        private readonly NotificationRecipientResolver $recipients = new NotificationRecipientResolver(),
    ) {}

    /** Label departemen utensil dari departemen pengguna, mis. BAR -> Bar. */
    public function departmentLabel(?Department $department): ?string
    {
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

    public function departmentOf(User $user): ?Department
    {
        return $user->department_id
            ? Department::query()->where('tenant_id', $user->tenant_id)->find($user->department_id)
            : null;
    }

    /** Normalisasi tulisan satuan: spasi dirapikan, huruf disamakan. */
    public static function normalizeUnitName(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $name)));
    }

    /**
     * Satuan dari tulisan bebas: pakai master yang sudah ada bila cocok
     * (tidak peka kapital/spasi, dicek ke kode, nama, dan singkatan),
     * selain itu buat baru bertanda perlu diverifikasi.
     *
     * @return array{unit: Unit, created: bool}
     */
    public function ensureUnit(int $tenantId, string $writtenName, User $user): array
    {
        $normalized = self::normalizeUnitName($writtenName);

        $existing = Unit::query()
            ->where('tenant_id', $tenantId)
            ->get()
            ->first(fn (Unit $unit): bool => in_array($normalized, [
                self::normalizeUnitName((string) $unit->code),
                self::normalizeUnitName((string) $unit->name),
                self::normalizeUnitName((string) $unit->abbreviation),
            ], true));

        if ($existing) {
            return ['unit' => $existing, 'created' => false];
        }

        $displayName = trim((string) preg_replace('/\s+/', ' ', $writtenName));
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '_', $displayName));
        $code = trim(substr($code, 0, 20), '_') ?: 'SATUAN';

        // Kode satuan unik per tenant secara praktik; bila bentrok dengan
        // satuan lain, tambahkan akhiran angka.
        $baseCode = $code;
        $suffix = 2;
        while (Unit::query()->where('tenant_id', $tenantId)->where('code', $code)->exists()) {
            $code = substr($baseCode, 0, 17).'_'.$suffix;
            $suffix++;
        }

        $unit = Unit::query()->create([
            'tenant_id' => $tenantId,
            'code' => $code,
            'name' => $displayName,
            'abbreviation' => mb_strtolower($displayName),
            'decimal_places' => 2,
            'status' => 'ACTIVE',
            'needs_review' => true,
            'created_by' => $user->id,
        ]);

        return ['unit' => $unit, 'created' => true];
    }

    /**
     * Master barang utensil untuk pengajuan barang baru: dibuat berstatus
     * INCOMPLETE berkode sementara, atau memakai yang sudah ada untuk
     * pengajuan yang sama (anti-dobel retry/klik ganda) lewat
     * quick_master_key unik per tenant.
     *
     * @return array{item: Item, created: bool}
     */
    public function ensureItem(
        int $tenantId,
        Outlet $outlet,
        ?Department $department,
        Unit $unit,
        string $name,
        ?string $specification,
        ?string $specialCategory,
        User $user,
    ): array {
        $key = hash('sha256', implode('|', [
            $tenantId,
            (int) $outlet->brand_id,
            (int) $outlet->id,
            (int) ($department?->id ?? 0),
            self::normalizeUnitName($name),
            (int) $unit->id,
        ]));

        $existing = Item::query()
            ->where('tenant_id', $tenantId)
            ->where('quick_master_key', $key)
            ->first();

        if ($existing) {
            return ['item' => $existing, 'created' => false];
        }

        $sku = self::TEMP_SKU_PREFIX.strtoupper(substr($key, 0, 8));
        $suffix = 2;
        while (Item::query()->where('tenant_id', $tenantId)->where('canonical_sku', $sku)->exists()) {
            $sku = self::TEMP_SKU_PREFIX.strtoupper(substr($key, 0, 8)).'-'.$suffix;
            $suffix++;
        }

        $item = DB::transaction(function () use ($tenantId, $outlet, $department, $unit, $name, $specification, $specialCategory, $user, $key, $sku): Item {
            $item = Item::query()->create([
                'tenant_id' => $tenantId,
                'brand_id' => $outlet->brand_id,
                'canonical_sku' => $sku,
                'name' => trim($name),
                'description' => $specification ?: null,
                'item_type' => 'NON_BAHAN_BAKU',
                'base_unit_id' => $unit->id,
                'inventory_unit_id' => $unit->id,
                'purchase_unit_id' => $unit->id,
                'inventory_ratio' => '1.000000',
                'purchase_ratio' => '1.000000',
                'primary_department_id' => $department?->id,
                'special_category' => $specialCategory ?: 'barang_baru',
                'po_destinations' => ['UTENSIL_PROJECT'],
                'item_source' => 'UTENSIL_MASTER',
                'track_stock' => false,
                'track_expiry' => false,
                'is_active' => true,
                'master_status' => 'INCOMPLETE',
                'quick_master_key' => $key,
                'master_created_by' => $user->id,
            ]);

            $item->outlets()->syncWithoutDetaching([
                $outlet->id => [
                    'tenant_id' => $tenantId,
                    'status' => 'ACTIVE',
                    'opname_frequency' => null,
                ],
            ]);
            if ($department) {
                $item->departments()->syncWithoutDetaching([$department->id]);
            }

            return $item;
        });

        return ['item' => $item, 'created' => true];
    }

    /**
     * Notifikasi ke role di atas PIC yang berhak melengkapi master
     * (manage_items, tersaring departemen/outlet, pengaju dikecualikan),
     * dalam aplikasi + email lewat WorkflowNotification yang sudah ada.
     * Kegagalan notifikasi/email tidak boleh menggagalkan order.
     *
     * @param  array<int, array{title: string, body: string, url: string}>  $messages
     */
    public function notifyMasterManagers(
        int $tenantId,
        ?int $departmentId,
        ?int $outletId,
        User $requester,
        array $messages,
    ): void {
        if ($messages === []) {
            return;
        }

        try {
            $recipients = $this->recipients
                ->usersForApproval($tenantId, 'manage_items', $departmentId, $outletId)
                ->reject(fn (User $recipient): bool => (int) $recipient->id === (int) $requester->id)
                ->values();

            foreach ($messages as $message) {
                Notification::send($recipients, new WorkflowNotification(
                    $message['title'],
                    $message['body'],
                    $message['url'],
                    'master-data',
                ));
            }
        } catch (Throwable $exception) {
            Log::warning('Notifikasi master utensil belum lengkap gagal dikirim.', [
                'tenant_id' => $tenantId,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
