<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\IntegrationProfile;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Services\NexaIntegrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Callback status dari NEXA Purchasing Project ke FBI, meniru webhook
 * masuk Wipro: tanpa sesi login, autentikasi token server-ke-server.
 *
 * Token callback berbeda dari API key FBI memanggil NEXA. Nilainya hanya
 * dari konfigurasi server FBI (config services.nexa.callback_api_key,
 * env NEXA_CALLBACK_API_KEY) dan harus sama dengan PP_FBI_CALLBACK_API_KEY
 * di server NEXA. Profil integrasi NEXA per tenant juga wajib ada dan
 * aktif. Perbandingan token memakai hash_equals dan token tidak masuk log.
 */
class NexaStatusCallbackController extends Controller
{
    private const STATUSES = [
        'received',
        'price_confirmed',
        'waiting_signature',
        'po_issued',
        'shipped_to_outlet',
        'completed',
        'returned',
        'rejected',
    ];

    public function __invoke(Request $request, NexaIntegrationService $nexa): JsonResponse
    {
        $validated = $request->validate([
            'event_id'      => ['nullable', 'string', 'max:120'],
            'event'         => ['nullable', 'string', 'max:60'],
            'fbi_order_key' => ['required', 'string', 'max:120'],
            'nexa_order_id' => ['nullable', 'integer'],
            'status'        => ['required', Rule::in(self::STATUSES)],
            'po_number'     => ['nullable', 'string', 'max:120'],
            'waiting_for'   => ['nullable', 'array'],
            'waiting_for.role_key'     => ['nullable', 'string', 'max:60'],
            'waiting_for.signer_name'  => ['nullable', 'string', 'max:160'],
            'waiting_for.signer_title' => ['nullable', 'string', 'max:160'],
            'grand_total'   => ['nullable', 'numeric'],
            'note'          => ['nullable', 'string', 'max:2000'],
            'occurred_at'   => ['nullable', 'date'],
        ]);

        $po = PurchaseOrder::withoutGlobalScopes()
            ->where('po_type', PurchaseOrder::TYPE_UTENSIL_PROJECT)
            ->where('idempotency_key', $validated['fbi_order_key'])
            ->first();

        if (! $po) {
            return response()->json([
                'success'    => false,
                'message'    => 'Order Utensil/Project dengan fbi_order_key tersebut tidak ditemukan.',
                'error_code' => 'NOT_FOUND',
            ], 404);
        }

        $profile = IntegrationProfile::withoutGlobalScopes()
            ->where('tenant_id', $po->tenant_id)
            ->where('code', 'NEXA')
            ->where('is_active', true)
            ->first();

        $expectedToken = (string) (config('services.nexa.callback_api_key')
            ?: data_get($profile?->meta, 'callback_token', ''));
        $header = (string) $request->header('Authorization', '');
        $providedToken = (string) ($request->header('X-API-KEY')
            ?: (str_starts_with($header, 'Bearer ') ? substr($header, 7) : ''));

        if (! $profile || $expectedToken === '' || $providedToken === ''
            || ! hash_equals($expectedToken, $providedToken)) {
            return response()->json([
                'success'    => false,
                'message'    => 'Unauthorized.',
                'error_code' => 'UNAUTHORIZED',
            ], 401);
        }

        $applied = $nexa->applyStatus($po, $validated);

        Log::info('[NEXA] status callback diterima', [
            'po'            => $po->po_number,
            'fbi_order_key' => $validated['fbi_order_key'],
            'event'         => $validated['event'] ?? null,
            'status'        => $validated['status'],
            'applied'       => $applied,
        ]);

        return response()->json([
            'success' => true,
            'message' => $applied ? 'Status diterima' : 'Status sudah tercatat (idempotent)',
            'data'    => [
                'fbi_order_key' => $validated['fbi_order_key'],
                'status'        => $po->refresh()->nexa_status,
            ],
        ]);
    }
}
