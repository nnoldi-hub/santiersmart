<?php

namespace App\Modules\Planning\Models;

use App\Models\User;
use App\Modules\Sites\Models\Site;
use App\Shared\Audit\Auditable;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Memento manual: „Sună la Dedeman pentru termenul la BCA”, „Comandă betonul pentru placa de la etajul 2” …
 */
class Reminder extends Model
{
    use Auditable;
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'due_on' => 'date',
            'done_at' => 'datetime',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('done_at');
    }

    /** Mementourile pe care le vede utilizatorul: ale lui, atribuite lui sau de pe șantierele lui. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->can('view-all-sites')) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->where('created_by', $user->id)
            ->orWhere('assigned_to', $user->id)
            ->orWhereIn('site_id', Site::query()->visibleTo($user)->select('id')));
    }
}
