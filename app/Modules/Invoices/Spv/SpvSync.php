<?php

namespace App\Modules\Invoices\Spv;

use App\Models\User;
use App\Modules\Invoices\Actions\UploadInvoiceFiles;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;

/** Aduce facturile primite din SPV pentru o firmă și le importă ca orice factură e-Factura (legate de comenzi și recepții). */
class SpvSync
{
    public function __construct(private SpvClient $client, private CurrentTenant $current) {}

    /** @return array{found: int, imported: int, errors: int, message: string} */
    public function run(SpvConnection $connection): array
    {
        $tenant = Tenant::query()->findOrFail($connection->tenant_id);

        return $this->current->runAs($tenant, function () use ($connection, $tenant) {
            $stats = ['found' => 0, 'imported' => 0, 'errors' => 0, 'message' => ''];
            try {
                $this->refreshIfNeeded($connection);
                $messages = $this->client->receivedMessages($connection->access_token, $connection->cui, (int) config('sitesupply.spv.days', 60));
                $stats['found'] = count($messages);
                $owner = $this->owner($connection);

                foreach ($messages as $m) {
                    $record = SpvMessage::query()->firstOrNew(['anaf_id' => $m['id']], [
                        'kind' => mb_substr($m['kind'], 0, 40), 'cif_emitent' => $m['cif_emitent'], 'anaf_created_at' => $m['created_at'],
                    ]);
                    // o singură descărcare reușită pe mesaj; ANAF limitează descărcările pe zi
                    if (in_array($record->status, ['importat', 'ignorat'], true) || $record->attempts >= 3) {
                        continue;
                    }
                    $record->attempts++;
                    try {
                        $zip = $this->client->download($connection->access_token, $m['id']);
                        $path = tempnam(sys_get_temp_dir(), 'spv').'.zip';
                        file_put_contents($path, $zip);
                        $results = app(UploadInvoiceFiles::class)->handle([new UploadedFile($path, 'spv-'.$m['id'].'.zip', 'application/zip', null, true)], $owner);
                        @unlink($path);
                        $ok = collect($results)->firstWhere('ok', true);
                        $record->fill($ok
                            ? ['status' => 'importat', 'invoice_id' => $ok['invoice_id'], 'note' => mb_substr($ok['message'], 0, 490)]
                            : ['status' => 'eroare', 'note' => mb_substr(collect($results)->pluck('message')->implode(' · ') ?: 'Arhivă fără factură', 0, 490)]);
                        $ok ? $stats['imported']++ : $stats['errors']++;
                    } catch (\Throwable $e) {
                        $record->fill(['status' => 'eroare', 'note' => mb_substr($e->getMessage(), 0, 490)]);
                        $stats['errors']++;
                    }
                    $record->save();
                }

                $stats['message'] = $stats['imported'] ? $stats['imported'].' facturi noi preluate din SPV' : 'Nicio factură nouă';
                $connection->forceFill(['last_sync_at' => now(), 'last_status' => $stats['errors'] ? 'eroare' : 'ok',
                    'last_message' => $stats['message'].($stats['errors'] ? ' · '.$stats['errors'].' cu probleme' : '')])->save();
            } catch (\Throwable $e) {
                report($e);
                $stats['message'] = $e->getMessage();
                $stats['errors']++;
                $connection->forceFill(['last_sync_at' => now(), 'last_status' => 'eroare', 'last_message' => mb_substr($e->getMessage(), 0, 490)])->save();
            }
            $this->noticeExpiry($connection, $tenant);

            return $stats;
        });
    }

    private function refreshIfNeeded(SpvConnection $connection): void
    {
        if ($connection->access_expires_at && $connection->access_expires_at->gt(now()->addDays(7))) {
            return;
        }
        $tokens = $this->client->refresh($connection->refresh_token);
        $connection->forceFill([
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'] ?: $connection->refresh_token,
            'access_expires_at' => $tokens['access_expires_at'],
            'refresh_expires_at' => $tokens['refresh_token'] ? $tokens['refresh_expires_at'] : $connection->refresh_expires_at,
            'expiry_notice_at' => $tokens['refresh_token'] ? null : $connection->expiry_notice_at,
        ])->save();
    }

    private function owner(SpvConnection $connection): User
    {
        return User::query()->withoutGlobalScopes()->where('tenant_id', $connection->tenant_id)->where('is_active', true)
            ->orderByRaw('id = ? desc', [(int) $connection->connected_by])->orderByRaw('role = ? desc', [Role::Admin->value])->firstOrFail();
    }

    /** Cu 14 zile înainte să expire autorizarea: un email către administratorii firmei. */
    private function noticeExpiry(SpvConnection $connection, Tenant $tenant): void
    {
        $days = $connection->daysLeft();
        if ($days === null || $days > 14 || $connection->expiry_notice_at) {
            return;
        }
        $emails = User::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('is_active', true)
            ->where('role', Role::Admin->value)->pluck('email')->all();
        if ($emails === []) {
            return;
        }
        try {
            Mail::raw("Bună ziua,\n\nConectarea firmei {$tenant->name} la SPV (e-Factura) expiră peste {$days} zile. "
                ."După expirare, facturile nu mai intră automat în ".config('app.name').".\n\n"
                ."Reconectează din Setări firmă → „e-Factura (SPV)” → „Reconectează”, cu certificatul digital:\n".route('company.settings')."\n\n".config('app.name'),
                fn ($m) => $m->to($emails)->subject('Reconectează SPV pentru '.$tenant->name));
            $connection->forceFill(['expiry_notice_at' => now()])->save();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
