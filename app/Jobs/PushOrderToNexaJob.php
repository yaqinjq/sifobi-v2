<?php

namespace App\Jobs;

use App\Modules\Procurement\Models\PurchaseOrder;
use App\Services\NexaIntegrationException;
use App\Services\NexaIntegrationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Kirim order Utensil/Project ke antrean NEXA Purchasing Project lewat
 * antrean, meniru PushOrderToWiproJob: halaman order outlet tidak
 * menunggu NEXA menjawab, kegagalan jaringan/5xx diulang dengan jeda
 * bertambah memakai idempotency_key yang sama, error validasi 4xx tidak
 * diulang otomatis. Kegagalan akhir dicatat di PO dan bisa dikirim ulang
 * manual dari detail PO; status SENT di FBI tidak pernah dibatalkan.
 */
class PushOrderToNexaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    /** @var list<int> jeda detik antar percobaan: 1, 5, 15, 60 menit */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public int $purchaseOrderId) {}

    public function handle(NexaIntegrationService $nexa): void
    {
        $po = PurchaseOrder::withoutGlobalScopes()->find($this->purchaseOrderId);

        if (! $po || $po->po_type !== PurchaseOrder::TYPE_UTENSIL_PROJECT) {
            return;
        }

        try {
            $nexa->pushOrder($po);
        } catch (NexaIntegrationException $exception) {
            if (! $exception->retryable()) {
                $this->fail($exception);

                return;
            }

            throw $exception;
        }
    }

    public function failed(Throwable $exception): void
    {
        $po = PurchaseOrder::withoutGlobalScopes()->find($this->purchaseOrderId);

        $po?->forceFill([
            'external_sync_error' => $exception->getMessage(),
        ])->save();
    }
}
