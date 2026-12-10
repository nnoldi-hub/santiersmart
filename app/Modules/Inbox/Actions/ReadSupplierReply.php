<?php

namespace App\Modules\Inbox\Actions;

use App\Modules\Inbox\Models\SupplierReply;
use App\Modules\Orders\Import\SpreadsheetReader;
use App\Modules\Planning\Notifications\PlanningAlert;
use App\Modules\Sites\Models\Delegation;
use App\Shared\Ai\ReplyReader;
use Illuminate\Support\Facades\Storage;

/** Trimite răspunsul la citire (AI) și salvează propunerea pe liniile comenzii / cererii; anunță responsabilii. */
class ReadSupplierReply
{
    public function __construct(private readonly ReplyReader $reader) {}

    public function handle(SupplierReply $reply, bool $notify = true): SupplierReply
    {
        [$lines, $label, $siteId] = $this->context($reply);

        try {
            $result = $this->reader->read(
                (string) $reply->body,
                $lines->map(fn ($l, $i) => [
                    'line' => $i + 1, 'name' => (string) $l->product?->name, 'code' => $l->product?->code,
                    'quantity' => (float) $l->quantity, 'unit' => $l->unit->label(), 'needed_by' => $l->needed_by?->format('d.m.Y'),
                ])->values()->all(),
                $reply->created_at->toDateString(),
                $label,
                $this->attachment($reply),
            );

            $byId = [];
            foreach ($result['lines'] as $n => $row) {
                if ($line = $lines->values()->get($n - 1)) {
                    $byId[$line->id] = $row;
                }
            }
            $reply->update(['status' => 'propus', 'error' => null, 'proposal' => ['lines' => $byId] + $result]);
        } catch (\Throwable $e) {
            report($e);
            $reply->update(['status' => 'eroare', 'error' => mb_substr($e->getMessage(), 0, 490)]);
        }

        if ($notify) {
            foreach (Delegation::recipientsForSite($siteId) as $user) {
                $user->notify(new PlanningAlert([
                    'key' => 'raspuns|'.$reply->id,
                    'type' => 'raspuns',
                    'title' => 'Răspuns de la '.($reply->supplier?->name ?? $reply->from_email).' – '.$label,
                    'body' => $reply->status === 'propus' ? ($reply->proposal['summary'] ?? 'Verifică propunerea și aplic-o') : 'Nu l-am putut citi automat – deschide-l',
                    'url' => route('replies.show', $reply->id),
                    'color' => $reply->status === 'propus' ? 'blue' : 'amber',
                ]));
            }
        }

        return $reply;
    }

    /** @return array{0: \Illuminate\Support\Collection, 1: string, 2: ?int} */
    public function context(SupplierReply $reply): array
    {
        if ($reply->kind === 'oferta') {
            $request = $reply->invitation()->with('request.lines.product')->firstOrFail()->request;

            return [$request->lines, 'cererea de ofertă '.$request->number, $request->site_id];
        }

        $order = $reply->order()->with('lines.product')->firstOrFail();

        return [$order->lines, 'comanda '.$order->number, $order->site_id];
    }

    /** PDF trimis ca document; Excel / CSV convertit în text (tabel). */
    private function attachment(SupplierReply $reply): ?array
    {
        if (! $reply->attachment_path || ! Storage::disk('local')->exists($reply->attachment_path)) {
            return null;
        }
        $name = (string) $reply->attachment_name;
        $path = Storage::disk('local')->path($reply->attachment_path);

        if (str_ends_with(strtolower($name), '.pdf')) {
            return ['data' => (string) file_get_contents($path), 'mime' => 'application/pdf', 'name' => $name];
        }

        try {
            $table = app(SpreadsheetReader::class)->read($path, 300);
        } catch (\Throwable) {
            return null;
        }
        $csv = implode(' | ', $table['headers'])."\n".collect($table['rows'])->map(fn ($r) => implode(' | ', array_map('strval', $r)))->implode("\n");

        return ['data' => $csv, 'mime' => 'text/plain', 'name' => $name];
    }
}
