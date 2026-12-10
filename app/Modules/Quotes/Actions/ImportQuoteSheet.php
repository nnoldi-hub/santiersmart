<?php

namespace App\Modules\Quotes\Actions;

use App\Modules\Quotes\Models\QuoteInvitation;
use Illuminate\Validation\ValidationException;

/** Fișa Excel de ofertă completată de furnizor (încărcată pe pagina ofertei sau trimisă pe email). */
class ImportQuoteSheet
{
    public function __construct(private readonly SubmitQuoteResponse $submit) {}

    /** @param  array{type: string, id: int, ref: string, rows: array<int, array<string, mixed>>, transport: ?float, valid_until: ?string}  $sheet */
    public function handle(QuoteInvitation $invitation, array $sheet): int
    {
        if ($sheet['type'] !== 'quote' || $sheet['id'] !== $invitation->id || ! hash_equals($invitation->token, $sheet['ref'])) {
            throw ValidationException::withMessages(['file' => 'Fișierul nu e fișa acestei cereri de ofertă.']);
        }
        if (! $invitation->request->isOpen()) {
            throw ValidationException::withMessages(['file' => 'Cererea de ofertă s-a închis.']);
        }

        $rows = [];
        foreach ($sheet['rows'] as $lineId => $row) {
            $rows[$lineId] = [
                'available' => $row['available'] ? '1' : null,
                'unit_price' => $row['unit_price'] !== null ? (string) $row['unit_price'] : null,
                'delivery_days' => $row['delivery_days'],
                'notes' => $row['notes'],
            ];
        }

        $this->submit->handle($invitation, $rows, [
            'transport_cost' => $sheet['transport'] !== null ? (string) $sheet['transport'] : null,
            'valid_until' => $sheet['valid_until'],
            'notes' => $invitation->notes,
        ]);

        return count(array_filter($rows, fn ($r) => $r['available'] && $r['unit_price'] !== null));
    }
}
