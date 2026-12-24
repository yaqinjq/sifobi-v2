<?php

namespace App\Services;

use App\Modules\Core\Models\IntegrationProfile;
use App\Modules\Inventory\Models\UtensilItemOutletPrice;
use App\Modules\Procurement\Models\PurchaseOrder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Integrasi FBI ke NEXA Purchasing Project, meniru pola FBI ke Wipro/OCIA
 * yang sudah jalan: profil integrasi per tenant (code NEXA), order dikirim
 * saat PO terkirim, referensi eksternal + error sinkronisasi dicatat di PO,
 * bisa kirim ulang manual, dan status proses kembali lewat callback
 * (NexaStatusCallbackController) dengan polling sebagai cadangan.
 *
 * Alamat API dan API key hanya dari profil integrasi server (token
 * terenkripsi di database, lihat IntegrationProfile). Tidak ada nilai
 * bawaan token di kode dan token tidak pernah masuk log/pesan error.
 */
class NexaIntegrationService
{
    /** Urutan maju status NEXA; returned/rejected ditangani khusus. */
    private const STATUS_RANK = [
        'received'          => 1,
        'price_confirmed'   => 2,
        'waiting_signature' => 2,
        'po_issued'         => 3,
        'shipped_to_outlet' => 4,
        'completed'         => 5,
    ];

    private const DEPARTMENTS = ['bar', 'kitchen', 'service', 'cashier', 'others'];

    private const SPECIAL_CATEGORIES = ['lnb', 'elektronik', 'seragam', 'barang_baru'];

    public function profile(int $tenantId): ?IntegrationProfile
    {
        return IntegrationProfile::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('code', 'NEXA')
            ->where('is_active', true)
            ->first();
    }

    /**
     * Kunci idempotent stabil per PO: dibentuk sekali, disimpan, dan tidak
     * berubah pada retry/kirim ulang, supaya klik ganda tidak membuat
     * antrean dobel di NEXA. Tenant ikut disertakan karena nomor PO FBI
     * hanya unik per tenant sedangkan fbi_order_key unik global di NEXA.
     */
    public function idempotencyKey(PurchaseOrder $po): string
    {
        if (filled($po->idempotency_key)) {
            return $po->idempotency_key;
        }

        $key = 'fbi-t'.$po->tenant_id.'-'.$po->po_number;
        $po->forceFill(['idempotency_key' => $key])->save();

        return $key;
    }

    /**
     * Kirim order Utensil/Project yang sudah terkirim (SENT) ke antrean
     * staff Purchasing Project di NEXA. Melempar NexaIntegrationException
     * bila gagal; pemanggil (job) yang mencatat error di PO. Penyimpanan
     * PO tidak pernah digagalkan oleh kegagalan kirim ini.
     *
     * @return array{nexa_order_id: mixed, status: mixed, po_number: mixed, duplicate: bool}
     */
    public function pushOrder(PurchaseOrder $po): array
    {
        $profile = $this->requireProfile($po);
        $key = $this->idempotencyKey($po);
        $path = $this->orderPath($profile);

        try {
            $response = $this->client($profile)
                ->withHeaders([
                    'Idempotency-Key' => $key,
                    'X-Request-Id'    => (string) Str::uuid(),
                    'X-Api-Version'   => '1',
                ])
                ->post($this->url($profile, $path), $this->payload($po, $key));
        } catch (ConnectionException $exception) {
            throw new NexaIntegrationException('Tidak bisa menghubungi NEXA: '.$exception->getMessage());
        }

        if (! $response->successful()) {
            throw new NexaIntegrationException(
                'NEXA merespons HTTP '.$response->status().': '.($response->json('message') ?? 'tanpa pesan'),
                $response->status(),
            );
        }

        $data = (array) $response->json('data', []);

        $po->forceFill([
            'integration_profile_id' => $profile->id,
            'nexa_order_id'          => $data['nexa_order_id'] ?? $po->nexa_order_id,
            'nexa_status'            => $data['status'] ?? 'received',
            'nexa_po_number'         => $data['po_number'] ?? $po->nexa_po_number,
            'external_reference'     => $data['po_number'] ?? (isset($data['nexa_order_id']) ? (string) $data['nexa_order_id'] : $po->external_reference),
            'external_synced_at'     => now(),
            'external_sync_error'    => null,
        ])->save();

        return [
            'nexa_order_id' => $data['nexa_order_id'] ?? null,
            'status'        => $data['status'] ?? null,
            'po_number'     => $data['po_number'] ?? null,
            'duplicate'     => $response->status() === 200,
        ];
    }

    /**
     * Polling cadangan: tarik status order dari NEXA dan terapkan ke PO
     * dengan aturan yang sama seperti callback.
     *
     * @return array<string, mixed> payload status dari NEXA
     */
    public function pullStatus(PurchaseOrder $po): array
    {
        $profile = $this->requireProfile($po);
        $key = $this->idempotencyKey($po);
        $path = $this->orderPath($profile).'/'.rawurlencode($key);

        try {
            $response = $this->client($profile)
                ->withHeaders([
                    'X-Request-Id'  => (string) Str::uuid(),
                    'X-Api-Version' => '1',
                ])
                ->get($this->url($profile, $path));
        } catch (ConnectionException $exception) {
            throw new NexaIntegrationException('Tidak bisa menghubungi NEXA: '.$exception->getMessage());
        }

        if (! $response->successful()) {
            throw new NexaIntegrationException(
                'NEXA merespons HTTP '.$response->status().': '.($response->json('message') ?? 'tanpa pesan'),
                $response->status(),
            );
        }

        $data = (array) $response->json('data', []);
        $this->applyStatus($po, $data);

        return $data;
    }

    /**
     * Terapkan status dari callback/polling NEXA ke PO. Idempotent:
     * status yang sama berulang tidak merusak data, callback terlambat
     * yang statusnya lebih lama diabaikan (status tidak mundur), kecuali
     * returned/rejected dari NEXA. Mengembalikan true bila ada perubahan.
     *
     * @param  array<string, mixed>  $payload
     */
    public function applyStatus(PurchaseOrder $po, array $payload): bool
    {
        $status = (string) ($payload['status'] ?? '');
        if ($status === '') {
            return false;
        }

        $eventId = filled($payload['event_id'] ?? null) ? (string) $payload['event_id'] : null;
        if ($eventId !== null && $po->nexa_last_event_id === $eventId) {
            return false;
        }

        $current = (string) ($po->nexa_status ?? '');
        $isTerminalNote = in_array($status, ['returned', 'rejected'], true);

        if (! $isTerminalNote && $current !== '' && ! in_array($current, ['returned', 'rejected'], true)) {
            $newRank = self::STATUS_RANK[$status] ?? 0;
            $currentRank = self::STATUS_RANK[$current] ?? 0;
            if ($newRank < $currentRank) {
                return false;
            }
        }

        if ($current === 'completed' && $status !== 'completed') {
            return false;
        }

        $occurredAt = filled($payload['occurred_at'] ?? null)
            ? Carbon::parse((string) $payload['occurred_at'])
            : now();

        $fill = [
            'nexa_status'        => $status,
            'nexa_last_event_at' => $occurredAt,
        ];

        if ($eventId !== null) {
            $fill['nexa_last_event_id'] = $eventId;
        }
        if (filled($payload['nexa_order_id'] ?? null)) {
            $fill['nexa_order_id'] = $payload['nexa_order_id'];
        }
        if (filled($payload['po_number'] ?? null)) {
            $fill['nexa_po_number'] = $payload['po_number'];
            $fill['external_reference'] = $payload['po_number'];
        }
        if (array_key_exists('waiting_for', $payload)) {
            $fill['nexa_waiting_for'] = $payload['waiting_for'];
        }
        if (array_key_exists('note', $payload)) {
            $fill['nexa_status_note'] = filled($payload['note']) ? (string) $payload['note'] : null;
        }

        // Samakan status PO FBI dengan tonggak besar NEXA supaya daftar PO
        // outlet tetap bermakna tanpa membuka detail.
        $fill['status'] = match ($status) {
            'shipped_to_outlet' => PurchaseOrder::STATUS_SHIPPED,
            'completed'         => PurchaseOrder::STATUS_CLOSED,
            'rejected'          => PurchaseOrder::STATUS_REJECTED,
            default             => $po->status,
        };
        if ($status === 'completed' && ! $po->closed_at) {
            $fill['closed_at'] = $occurredAt;
        }

        $po->forceFill($fill)->save();

        return true;
    }

    /**
     * Payload kirim order sesuai kontrak NEXA tahap 1 yang sudah ter-merge
     * (StoreFbiOrderRequest). Field tambahan (legal_entity_name,
     * specification, photo_url, reason_code, master_price) ikut dikirim
     * sebagai bahan staff; penerima tahap 1 mengabaikan field yang belum
     * dikenalnya, jadi tidak mematahkan kontrak.
     *
     * @return array<string, mixed>
     */
    public function payload(PurchaseOrder $po, ?string $key = null): array
    {
        $po->loadMissing(['outlet.brand', 'outlet.legalEntity', 'department', 'requestedBy', 'submittedBy', 'items.item', 'items.unit']);

        $outletPrices = UtensilItemOutletPrice::withoutGlobalScopes()
            ->where('tenant_id', $po->tenant_id)
            ->where('outlet_id', $po->outlet_id)
            ->whereIn('item_id', $po->items->pluck('item_id')->filter()->all())
            ->pluck('price', 'item_id');

        return [
            'fbi_order_key'     => $key ?? $this->idempotencyKey($po),
            'brand_name'        => $po->brand_name_snapshot ?? $po->outlet?->brand?->name,
            'outlet_name'       => $po->outlet?->name,
            'outlet_code'       => strtoupper((string) ($po->outlet_code_snapshot ?? $po->outlet?->code)),
            'legal_entity_name' => $po->legal_entity_name_snapshot ?? $po->outlet?->legalEntity?->name,
            'pic_name'          => $po->requestedBy?->name ?? $po->submittedBy?->name ?? 'Outlet',
            'pic_title'         => $po->department?->name,
            'order_date'        => optional($po->sent_at ?? $po->created_at)->toDateString() ?? now()->toDateString(),
            'notes'             => $po->notes,
            'explanation'       => $po->notes,
            'items'             => $po->items->map(function ($line) use ($outletPrices): array {
                $isNew = empty($line->item_id) || (bool) $line->master_incomplete;
                $reasonLabel = $line->reasonLabel();
                $reason = trim(implode(' — ', array_filter([
                    $reasonLabel,
                    filled($line->notes) ? (string) $line->notes : null,
                ])));

                return [
                    'item_code'        => $line->item_code_snapshot ?? $line->item?->canonical_sku,
                    'item_name'        => $line->displayName(),
                    'specification'    => $line->specification_snapshot,
                    'photo_url'        => $line->photo_snapshot_url,
                    // Penerima NEXA tahap 1 membaca photo_path; isinya URL
                    // snapshot foto saat order dibuat di FBI.
                    'photo_path'       => $line->photo_snapshot_url,
                    'department'       => $this->departmentCode($line->department_label_snapshot),
                    'special_category' => in_array($line->special_category, self::SPECIAL_CATEGORIES, true)
                        ? $line->special_category
                        : ($isNew ? 'barang_baru' : null),
                    'is_new_item'      => $isNew,
                    'master_incomplete' => (bool) $line->master_incomplete,
                    'remaining_stock'  => $line->remaining_stock !== null ? (float) $line->remaining_stock : null,
                    'qty'              => (float) $line->qty_ordered,
                    'unit'             => $line->unit_name_snapshot ?? $line->unit?->code ?? $line->unit?->name,
                    'reason_code'      => $line->reason_code,
                    'reason'           => $reason !== '' ? $reason : null,
                    'master_price'     => isset($outletPrices[$line->item_id])
                        ? (float) $outletPrices[$line->item_id]
                        : ($line->unit_cost !== null ? (float) $line->unit_cost : null),
                ];
            })->values()->all(),
        ];
    }

    private function requireProfile(PurchaseOrder $po): IntegrationProfile
    {
        if ($po->po_type !== PurchaseOrder::TYPE_UTENSIL_PROJECT) {
            throw new NexaIntegrationException('Hanya PO Utensil/Project yang dikirim ke NEXA.');
        }

        $profile = $this->profile((int) $po->tenant_id);

        if (! $profile) {
            throw new NexaIntegrationException('Integrasi NEXA belum dikonfigurasi atau tidak aktif untuk tenant ini. Buat profil integrasi berkode NEXA di menu Integrasi.');
        }

        if (blank($profile->base_url)) {
            throw new NexaIntegrationException('Alamat API NEXA pada profil integrasi masih kosong.');
        }

        $scheme = strtolower((string) parse_url($profile->base_url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($profile->base_url, PHP_URL_HOST));
        if ($scheme !== 'https' && ! in_array($host, ['localhost', '127.0.0.1'], true)) {
            throw new NexaIntegrationException('Alamat API NEXA wajib HTTPS.');
        }

        if (blank($profile->auth_token) && blank($profile->api_token)) {
            throw new NexaIntegrationException('API key NEXA pada profil integrasi masih kosong.');
        }

        return $profile;
    }

    private function client(IntegrationProfile $profile): PendingRequest
    {
        return Http::timeout((int) data_get($profile->meta, 'timeout_seconds', 10))
            ->acceptJson()
            ->asJson()
            ->withHeaders([
                'X-API-KEY' => (string) ($profile->auth_token ?: $profile->api_token),
            ]);
    }

    private function orderPath(IntegrationProfile $profile): string
    {
        $path = (string) (data_get($profile->meta, 'order_path') ?: '');

        // Form profil integrasi lama mengisi order_path bawaan
        // /api/outlet-order; untuk NEXA jalur resminya endpoint
        // Purchasing Project, kecuali admin mengisi jalur khusus.
        if ($path === '' || $path === '/api/outlet-order') {
            return '/api/purchasing-project/orders';
        }

        return $path;
    }

    private function url(IntegrationProfile $profile, string $path): string
    {
        return rtrim($profile->base_url, '/').'/'.ltrim($path, '/');
    }

    private function departmentCode(?string $label): ?string
    {
        $code = strtolower(trim((string) $label));

        return in_array($code, self::DEPARTMENTS, true) ? $code : null;
    }
}
