<?php

namespace App\Modules\Deliveries\Jobs;

use App\Modules\Deliveries\Actions\ProposeDeliveryLines;
use App\Modules\Deliveries\Models\DeliveryDraft;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Ocr\DocumentExtractor;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Storage;

/**
 * Citește avizul fotografiat (OCR) și pregătește propunerea de recepție.
 * Rulează în coadă; în dezvoltare locală (QUEUE_CONNECTION=sync) rulează imediat.
 */
class ProcessDeliveryDraft implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60];

    public function __construct(public readonly int $draftId) {}

    public function handle(DocumentExtractor $extractor, ProposeDeliveryLines $proposer, CurrentTenant $current): void
    {
        // jobul nu are o firmă curentă: o luăm din ciornă
        $draft = DeliveryDraft::withoutGlobalScopes()->find($this->draftId);

        if (! $draft || $draft->status === DeliveryDraft::CONFIRMED) {
            return;
        }

        $tenant = Tenant::find($draft->tenant_id);
        if (! $tenant) {
            return;
        }

        $current->runAs($tenant, function () use ($draft, $extractor, $proposer) {
            $draft->update(['status' => DeliveryDraft::PROCESSING, 'error' => null]);

            try {
                $doc = $extractor->extract(Storage::disk('local')->path($draft->file_path), [
                    'site_id' => $draft->site_id,
                    'supplier_id' => $draft->supplier_id,
                ]);

                $proposal = $proposer->propose($draft->site_id, $draft->supplier_id, $doc);

                $draft->update([
                    'status' => DeliveryDraft::READY,
                    'ocr_driver' => $doc->driver,
                    'pages' => $doc->pages,
                    'extracted' => $doc->toArray(),
                    'proposal' => $proposal,
                    'supplier_id' => $draft->supplier_id ?? $proposal['supplier_id'],
                    'processed_at' => now(),
                ]);
            } catch (\Throwable $e) {
                report($e);

                // în modul sync (dezvoltare) nu reîncercăm: afișăm direct eroarea
                $final = $this->job === null || $this->job->getConnectionName() === 'sync' || $this->attempts() >= $this->tries;

                $draft->update([
                    'status' => $final ? DeliveryDraft::FAILED : DeliveryDraft::QUEUED,
                    'error' => mb_substr($e->getMessage(), 0, 1000),
                ]);

                if (! $final) {
                    throw $e;   // reîncercare automată
                }
            }
        });
    }
}
