<?php

namespace App\Modules\Quotes\Http;

use App\Modules\Quotes\Actions\SubmitQuoteResponse;
use App\Modules\Quotes\Models\QuoteInvitation;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Support\Features;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pagina publică a furnizorului: /oferta/{token}. Fără cont – tokenul (48 caractere aleatorii) e cheia.
 * Merge doar cât timp firma are modulul „oferte” pornit.
 */
class PublicQuoteController
{
    public function show(string $token): View
    {
        return $this->within($token, function (QuoteInvitation $invitation) {
            if ($invitation->status === 'trimisa') {
                $invitation->forceFill(['status' => 'vazuta', 'viewed_at' => now()])->save();
            }
            $invitation->load('request.lines.product', 'request.site', 'responses', 'supplier');

            return view('quotes::public', [
                'invitation' => $invitation,
                'request' => $invitation->request,
                'responses' => $invitation->responses->keyBy('quote_request_line_id'),
                'company' => app(CurrentTenant::class)->get()->name,
                'editable' => $invitation->request->isOpen(),
            ]);
        });
    }

    public function submit(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate([
            'rows' => ['array'],
            'rows.*.available' => ['nullable'],
            'rows.*.unit_price' => ['nullable', 'string', 'max:20'],
            'rows.*.delivery_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'rows.*.notes' => ['nullable', 'string', 'max:190'],
            'transport_cost' => ['nullable', 'string', 'max:20'],
            'delivery_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'valid_until' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [], ['rows.*.delivery_days' => 'termen (zile)', 'delivery_days' => 'termen (zile)', 'valid_until' => 'valabilă până la']);

        return $this->within($token, function (QuoteInvitation $invitation) use ($data, $request, $token) {
            abort_unless($invitation->request->isOpen(), 410, 'Cererea de ofertă s-a închis.');

            app(SubmitQuoteResponse::class)->handle($invitation, $data['rows'] ?? [], $data, decline: $request->boolean('decline'));

            return redirect()->route('quotes.public', $token)->with('saved', $request->boolean('decline') ? 'declined' : 'saved');
        });
    }

    /** Fișa Excel a ofertei (pentru multe linii). */
    public function sheet(string $token): \Symfony\Component\HttpFoundation\Response
    {
        return $this->within($token, function (QuoteInvitation $invitation) {
            $content = app(\App\Shared\SupplierSheet\SupplierSheet::class)->forQuote($invitation);

            return response($content, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="oferta-'.$invitation->request->number.'.xlsx"',
            ]);
        });
    }

    /** Fișa completată, încărcată pe pagină: se preia în ofertă (furnizorul vede apoi valorile și le poate corecta). */
    public function upload(Request $request, string $token): RedirectResponse
    {
        $request->validate(['sheet' => ['required', 'file', 'max:5120', 'extensions:xlsx']], [
            'sheet.required' => 'Alegeți fișa Excel completată.',
            'sheet.extensions' => 'Fișierul trebuie să fie fișa Excel (.xlsx) descărcată de aici sau primită pe email.',
        ]);

        return $this->within($token, function (QuoteInvitation $invitation) use ($request, $token) {
            abort_unless($invitation->request->isOpen(), 410, 'Cererea de ofertă s-a închis.');
            $data = app(\App\Shared\SupplierSheet\SupplierSheet::class)->read($request->file('sheet')->getRealPath());
            if ($data === null) {
                return back()->withErrors(['sheet' => 'Nu e fișa noastră de ofertă. Descărcați-o de pe această pagină, completați coloanele galbene și încărcați-o din nou.']);
            }

            try {
                $lines = app(\App\Modules\Quotes\Actions\ImportQuoteSheet::class)->handle($invitation, $data);
            } catch (\Illuminate\Validation\ValidationException $e) {
                return back()->withErrors(['sheet' => collect($e->errors())->flatten()->first()]);
            }

            return redirect()->route('quotes.public', $token)->with('saved', 'excel')->with('excel_lines', $lines);
        });
    }

    /** Găsește invitația după token și rulează în contextul firmei ei. */
    private function within(string $token, callable $callback): mixed
    {
        abort_unless(strlen($token) >= 32 && strlen($token) <= 64, 404);

        $invitation = QuoteInvitation::query()->withoutGlobalScopes()->where('token', $token)->first();
        abort_unless($invitation, 404);

        $tenant = Tenant::query()->where('is_active', true)->find($invitation->tenant_id);
        abort_unless($tenant, 404);

        return app(CurrentTenant::class)->runAs($tenant, function () use ($invitation, $callback) {
            abort_unless(Features::enabled('oferte'), 404);

            return $callback($invitation->fresh());
        });
    }
}
