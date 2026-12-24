<?php

use App\Jobs\PushOrderToNexaJob;
use App\Models\User;
use App\Modules\Core\Models\Department;
use App\Modules\Core\Models\IntegrationProfile;
use App\Modules\Core\Models\Outlet;
use App\Modules\Core\Models\Tenant;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderItem;
use App\Services\NexaIntegrationException;
use App\Services\NexaIntegrationService;
use App\Services\PurchaseOrderService;
use Database\Seeders\MinimumMasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        MinimumMasterDataSeeder::class,
    ]);

    $this->tenant = Tenant::query()->where('code', 'MKO')->firstOrFail();
    $this->outlet = Outlet::query()->where('tenant_id', $this->tenant->id)->where('code', 'MKO_OUTLET_1')->firstOrFail();
    $this->department = Department::query()->where('tenant_id', $this->tenant->id)->where('code', 'BAR')->firstOrFail();
    $this->user = User::query()->where('email', 'admin@sifobi.test')->firstOrFail();
    $this->user->update([
        'outlet_id'     => $this->outlet->id,
        'department_id' => $this->department->id,
    ]);
    $this->unit = Unit::query()->where('tenant_id', $this->tenant->id)->where('code', 'PCS')->first()
        ?? Unit::query()->create(['tenant_id' => $this->tenant->id, 'code' => 'PCS', 'name' => 'Pieces', 'abbreviation' => 'pcs']);

    $this->profile = IntegrationProfile::withoutGlobalScopes()->create([
        'tenant_id' => $this->tenant->id,
        'code'      => 'NEXA',
        'provider'  => 'NEXA',
        'name'      => 'NEXA Purchasing Project Tes',
        'base_url'  => 'https://nexa.example.test',
        'auth_mode' => 'BEARER',
        'auth_token' => 'kunci-tes-fbi-ke-nexa',
        'is_active' => true,
    ]);

    config(['services.nexa.callback_api_key' => 'kunci-tes-callback-nexa']);
});

function buatPoUtensilTerkirim(array $override = []): PurchaseOrder
{
    $po = PurchaseOrder::query()->create(array_merge([
        'tenant_id'    => test()->tenant->id,
        'outlet_id'    => test()->outlet->id,
        'department_id' => test()->department->id,
        'po_number'    => 'PO-UP-2612-0001',
        'po_type'      => PurchaseOrder::TYPE_UTENSIL_PROJECT,
        'status'       => PurchaseOrder::STATUS_SENT,
        'requested_by' => test()->user->id,
        'sent_at'      => now(),
        'brand_name_snapshot' => 'Brand Tes',
        'outlet_code_snapshot' => test()->outlet->code,
        'legal_entity_name_snapshot' => 'PT Tes',
    ], $override));

    PurchaseOrderItem::query()->create([
        'tenant_id'         => test()->tenant->id,
        'purchase_order_id' => $po->id,
        'item_id'           => null,
        'unit_id'           => test()->unit->id,
        'qty_ordered'       => 5,
        'unit_cost'         => 19000,
        'remaining_stock'   => 2,
        'reason_code'       => 'rusak',
        'notes'             => 'Dua pecah',
        'department_label_snapshot' => 'Bar',
        'item_code_snapshot' => 'UTN-TEST-001',
        'item_name_snapshot' => 'Gelas Ukur Tes',
        'specification_snapshot' => 'Plastik 500 ml',
        'photo_snapshot_url' => 'https://fbi.example.test/storage/gelas.jpg',
        'unit_name_snapshot' => 'pcs',
    ]);

    PurchaseOrderItem::query()->create([
        'tenant_id'         => test()->tenant->id,
        'purchase_order_id' => $po->id,
        'item_id'           => null,
        'unit_id'           => test()->unit->id,
        'qty_ordered'       => 1,
        'remaining_stock'   => null,
        'reason_code'       => 'barang_baru',
        'special_category'  => 'elektronik',
        'department_label_snapshot' => 'Service',
        'item_name_snapshot' => 'Alat Baru Tes',
        'specification_snapshot' => 'Ukuran contoh',
        'unit_name_snapshot' => 'unit',
    ]);

    return $po->refresh();
}

test('kirim order utensil ke NEXA sukses dengan payload dan kunci idempotent stabil', function (): void {
    $po = buatPoUtensilTerkirim();

    Http::fake([
        'nexa.example.test/api/purchasing-project/orders' => Http::sequence()
            ->push(['success' => true, 'data' => ['nexa_order_id' => 7, 'status' => 'received', 'po_number' => null]], 201)
            ->push(['success' => true, 'data' => ['nexa_order_id' => 7, 'status' => 'received', 'po_number' => null]], 200),
    ]);

    $service = app(NexaIntegrationService::class);
    $first = $service->pushOrder($po);
    $second = $service->pushOrder($po->refresh());

    expect($first['nexa_order_id'])->toBe(7)
        ->and($second['duplicate'])->toBeTrue()
        ->and($po->refresh()->nexa_order_id)->toBe(7)
        ->and($po->nexa_status)->toBe('received')
        ->and($po->external_synced_at)->not->toBeNull()
        ->and($po->external_sync_error)->toBeNull()
        ->and($po->idempotency_key)->toBe('fbi-t'.$this->tenant->id.'-PO-UP-2612-0001');

    Http::assertSentCount(2);
    Http::assertSent(function (Request $request): bool {
        $data = $request->data();

        return $request->header('X-API-KEY') === ['kunci-tes-fbi-ke-nexa']
            && $request->header('Idempotency-Key') === [$data['fbi_order_key']]
            && $data['outlet_code'] === strtoupper(test()->outlet->code)
            && $data['brand_name'] === 'Brand Tes'
            && $data['legal_entity_name'] === 'PT Tes'
            && $data['items'][0]['item_code'] === 'UTN-TEST-001'
            && $data['items'][0]['department'] === 'bar'
            && $data['items'][0]['remaining_stock'] === 2.0
            && $data['items'][0]['reason_code'] === 'rusak'
            && $data['items'][0]['photo_url'] === 'https://fbi.example.test/storage/gelas.jpg'
            && $data['items'][0]['master_price'] === 19000.0
            && $data['items'][1]['item_code'] === null
            && $data['items'][1]['is_new_item'] === true
            && $data['items'][1]['special_category'] === 'elektronik';
    });
});

test('gagal kirim tercatat di PO, status SENT tidak batal, dan bisa kirim ulang', function (): void {
    $po = buatPoUtensilTerkirim();

    Http::fake([
        'nexa.example.test/*' => Http::response(['success' => false, 'message' => 'Server sibuk'], 500),
    ]);

    $job = new PushOrderToNexaJob($po->id);

    expect(fn () => $job->handle(app(NexaIntegrationService::class)))
        ->toThrow(NexaIntegrationException::class);

    $job->failed(new NexaIntegrationException('NEXA merespons HTTP 500: Server sibuk', 500));

    expect($po->refresh()->status)->toBe(PurchaseOrder::STATUS_SENT)
        ->and($po->external_sync_error)->toContain('HTTP 500');

    Queue::fake();
    app(PurchaseOrderService::class)->resend($po);
    Queue::assertPushed(PushOrderToNexaJob::class);
    expect($po->refresh()->external_sync_error)->toBeNull();
});

test('send PO utensil mengantrekan job NEXA, tipe lain tidak', function (): void {
    Queue::fake();

    $utensil = buatPoUtensilTerkirim([
        'po_number' => 'PO-UP-2612-0002',
        'status'    => PurchaseOrder::STATUS_APPROVED,
        'sent_at'   => null,
    ]);
    app(PurchaseOrderService::class)->send($utensil, $this->user->id);
    Queue::assertPushed(PushOrderToNexaJob::class, 1);
    expect($utensil->refresh()->status)->toBe(PurchaseOrder::STATUS_SENT)
        ->and($utensil->idempotency_key)->not->toBeNull();

    $drygood = buatPoUtensilTerkirim([
        'po_number' => 'PO-DG-2612-0001',
        'po_type'   => PurchaseOrder::TYPE_DRYGOOD,
        'status'    => PurchaseOrder::STATUS_APPROVED,
        'sent_at'   => null,
    ]);
    app(PurchaseOrderService::class)->send($drygood, $this->user->id);
    Queue::assertPushed(PushOrderToNexaJob::class, 1);

    expect(fn () => app(NexaIntegrationService::class)->pushOrder($drygood->refresh()))
        ->toThrow(NexaIntegrationException::class);
});

test('callback status NEXA berurutan, idempotent, dan tidak mundur', function (): void {
    $po = buatPoUtensilTerkirim();
    $key = app(NexaIntegrationService::class)->idempotencyKey($po);
    $headers = ['X-API-KEY' => 'kunci-tes-callback-nexa'];

    $this->postJson('/api/integrations/nexa/status-callback', [
        'event_id' => 'evt-1', 'event' => 'order_received',
        'fbi_order_key' => $key, 'nexa_order_id' => 7, 'status' => 'received',
    ], $headers)->assertOk()->assertJsonPath('data.status', 'received');

    $waiting = [
        'event_id' => 'evt-2', 'event' => 'waiting_signature',
        'fbi_order_key' => $key, 'nexa_order_id' => 7, 'status' => 'waiting_signature',
        'waiting_for' => ['role_key' => 'prepared', 'signer_name' => 'Bu Vera Tes', 'signer_title' => 'Purchasing Project'],
    ];
    $this->postJson('/api/integrations/nexa/status-callback', $waiting, $headers)->assertOk();
    // Callback yang sama dikirim ulang: tetap 200, tidak mengubah apa pun.
    $this->postJson('/api/integrations/nexa/status-callback', $waiting, $headers)
        ->assertOk()->assertJsonPath('message', 'Status sudah tercatat (idempotent)');

    expect($po->refresh()->nexa_status)->toBe('waiting_signature')
        ->and($po->nexa_waiting_for['signer_name'])->toBe('Bu Vera Tes');

    $this->postJson('/api/integrations/nexa/status-callback', [
        'event_id' => 'evt-3', 'event' => 'po_issued',
        'fbi_order_key' => $key, 'nexa_order_id' => 7, 'status' => 'po_issued',
        'po_number' => '001/APK-PCM/PO-PPRO/XII/2026', 'waiting_for' => null,
    ], $headers)->assertOk();

    // Callback terlambat berstatus lebih lama diabaikan.
    $this->postJson('/api/integrations/nexa/status-callback', [
        'event_id' => 'evt-late', 'event' => 'order_received',
        'fbi_order_key' => $key, 'nexa_order_id' => 7, 'status' => 'received',
    ], $headers)->assertOk();

    expect($po->refresh()->nexa_status)->toBe('po_issued')
        ->and($po->nexa_po_number)->toBe('001/APK-PCM/PO-PPRO/XII/2026');

    $this->postJson('/api/integrations/nexa/status-callback', [
        'event_id' => 'evt-4', 'event' => 'shipped_to_outlet',
        'fbi_order_key' => $key, 'nexa_order_id' => 7, 'status' => 'shipped_to_outlet',
        'po_number' => '001/APK-PCM/PO-PPRO/XII/2026',
    ], $headers)->assertOk();
    expect($po->refresh()->status)->toBe(PurchaseOrder::STATUS_SHIPPED);

    $this->postJson('/api/integrations/nexa/status-callback', [
        'event_id' => 'evt-5', 'event' => 'completed',
        'fbi_order_key' => $key, 'nexa_order_id' => 7, 'status' => 'completed',
        'po_number' => '001/APK-PCM/PO-PPRO/XII/2026',
    ], $headers)->assertOk();
    expect($po->refresh()->status)->toBe(PurchaseOrder::STATUS_CLOSED)
        ->and($po->nexa_status)->toBe('completed');
});

test('callback token salah ditolak dan kunci tidak dikenal 404', function (): void {
    $po = buatPoUtensilTerkirim();
    $key = app(NexaIntegrationService::class)->idempotencyKey($po);

    $this->postJson('/api/integrations/nexa/status-callback', [
        'fbi_order_key' => $key, 'status' => 'received',
    ], ['X-API-KEY' => 'token-salah'])->assertStatus(401);

    $this->postJson('/api/integrations/nexa/status-callback', [
        'fbi_order_key' => 'fbi-tidak-ada', 'status' => 'received',
    ], ['X-API-KEY' => 'kunci-tes-callback-nexa'])->assertStatus(404);

    expect($po->refresh()->nexa_status)->toBeNull();
});

test('polling status memperbarui PO dari NEXA', function (): void {
    $po = buatPoUtensilTerkirim();
    $key = app(NexaIntegrationService::class)->idempotencyKey($po);

    Http::fake([
        'nexa.example.test/api/purchasing-project/orders/*' => Http::response([
            'success' => true,
            'data' => [
                'event' => 'status',
                'fbi_order_key' => $key,
                'nexa_order_id' => 9,
                'status' => 'waiting_signature',
                'po_number' => null,
                'waiting_for' => ['role_key' => 'prepared', 'signer_name' => 'Bu Vera Tes', 'signer_title' => 'Purchasing Project'],
                'occurred_at' => now()->toIso8601String(),
            ],
        ]),
    ]);

    app(PurchaseOrderService::class)->pollNexaStatus($po);

    expect($po->refresh()->nexa_status)->toBe('waiting_signature')
        ->and($po->nexa_order_id)->toBe(9)
        ->and($po->nexa_waiting_for['signer_name'])->toBe('Bu Vera Tes');
});

test('token profil integrasi tersimpan terenkripsi dan terbaca kembali', function (): void {
    $raw = DB::table('integration_profiles')->where('id', $this->profile->id)->value('auth_token');

    expect($raw)->not->toBe('kunci-tes-fbi-ke-nexa')
        ->and($this->profile->refresh()->auth_token)->toBe('kunci-tes-fbi-ke-nexa');
});

test('halaman create Purchase Order tetap ter-render tanpa handler Blade bentrok', function (): void {
    $this->actingAs($this->user)
        ->get(route('procurement.purchase-orders.create'))
        ->assertOk()
        ->assertDontSee('@error=', false);
});
