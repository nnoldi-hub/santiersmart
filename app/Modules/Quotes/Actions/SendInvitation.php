<?php

namespace App\Modules\Quotes\Actions;

use App\Modules\Quotes\Mail\QuoteInvitationMail;
use App\Modules\Quotes\Models\QuoteInvitation;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Mail;

/** Trimite (sau retrimite) emailul cu linkul unic. Fără adresă → doar linkul, de copiat (ex. WhatsApp). */
class SendInvitation
{
    public function handle(QuoteInvitation $invitation, bool $reminder = false): bool
    {
        if (! $invitation->email) {
            return false;
        }

        $invitation->loadMissing('request.site', 'request.lines.product');

        try {
            Mail::to($invitation->email)->send(new QuoteInvitationMail(
                invitation: $invitation,
                companyName: (string) app(CurrentTenant::class)->get()?->name,
                personalMessage: $invitation->request->message,
                reminder: $reminder,
                replyToEmail: config('sitesupply.inbox.address') ?: null,
            ));
        } catch (\Throwable $e) {
            report($e);

            return false;
        }

        $invitation->forceFill(['emailed_at' => now()])->save();

        return true;
    }
}
