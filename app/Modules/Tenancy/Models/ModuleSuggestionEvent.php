<?php

namespace App\Modules\Tenancy\Models;

use App\Models\User;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un pas din viața unei sugestii de modul (afișată, pornit, mai târziu, refuzat, propus administratorului).
 */
class ModuleSuggestionEvent extends Model
{
    use BelongsToTenant;

    public const SHOWN = 'afisata';

    public const ACCEPTED = 'pornit';

    public const LATER = 'mai_tarziu';

    public const DECLINED = 'refuzat';

    public const PROPOSED = 'propus';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
