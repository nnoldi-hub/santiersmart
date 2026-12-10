<?php

namespace App\Modules\Quotes\Actions;

use App\Models\User;
use App\Modules\Quotes\Models\QuoteInvitation;
use App\Modules\Quotes\Models\QuoteRequest;
use App\Modules\Sites\Models\Site;
use App\Modules\Suppliers\Models\Supplier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Creează cererea de ofertă (liniile din necesar + furnizorii) și trimite fiecăruia linkul unic. */
class CreateQuoteRequest
{
    public function __construct(private readonly SendInvitation $send) {}

    /**
     * @param  array<int, array{product_id: int|string, quantity: float|string, unit: string, needed_by?: ?string, notes?: ?string}>  $lines
     * @param  array<int|string, string>  $suppliers  [supplier_id => email]
     * @return array{request: QuoteRequest, sent: int, failed: array<int, string>}
     */
    public function handle(Site $site, array $lines, array $suppliers, ?string $respondBy, ?string $message, User $user): array
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Cererea trebuie să aibă cel puțin un material.']);
        }
        if ($suppliers === []) {
            throw ValidationException::withMessages(['suppliers' => 'Alege cel puțin un furnizor.']);
        }

        $request = DB::transaction(function () use ($site, $lines, $suppliers, $respondBy, $message, $user) {
            $request = QuoteRequest::create([
                'number' => $this->nextNumber(),
                'site_id' => $site->id,
                'status' => 'trimisa',
                'respond_by' => $respondBy ?: null,
                'message' => $message ?: null,
                'created_by' => $user->id,
                'sent_at' => now(),
            ]);

            foreach (array_values($lines) as $position => $line) {
                $request->lines()->create([
                    'product_id' => (int) $line['product_id'],
                    'position' => $position,
                    'quantity' => round((float) $line['quantity'], 3),
                    'unit' => $line['unit'],
                    'needed_by' => ($line['needed_by'] ?? null) ?: null,
                    'notes' => ($line['notes'] ?? null) ?: null,
                ]);
            }

            foreach ($suppliers as $supplierId => $email) {
                $supplier = Supplier::query()->findOrFail((int) $supplierId);
                $email = trim((string) $email);
                if ($email !== '' && ! $supplier->email) {
                    $supplier->update(['email' => $email]);   // ținem minte adresa pentru data viitoare
                }
                $request->invitations()->create([
                    'supplier_id' => $supplier->id,
                    'email' => $email ?: $supplier->email,
                    'token' => QuoteInvitation::newToken(),
                    'status' => 'trimisa',
                ]);
            }

            return $request;
        });

        $sent = 0;
        $failed = [];
        foreach ($request->invitations()->with('supplier')->get() as $invitation) {
            if ($this->send->handle($invitation)) {
                $sent++;
            } else {
                $failed[] = $invitation->supplier?->name ?? '?';
            }
        }

        return ['request' => $request->fresh(), 'sent' => $sent, 'failed' => $failed];
    }

    private function nextNumber(): string
    {
        $prefix = 'CO-'.now()->format('Y').'-';
        $last = QuoteRequest::query()->where('number', 'like', $prefix.'%')->orderByDesc('id')->value('number');
        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }
}
