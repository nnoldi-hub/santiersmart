<?php

namespace App\Modules\Reporting\Models;

use App\Shared\Audit\Auditable;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Perioada planificată (și bugetul opțional) a unei etape pe un șantier. */
class SitePhase extends Model
{
    use Auditable;
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'budget' => 'decimal:2'];
    }

    public function phase(): BelongsTo
    {
        return $this->belongsTo(WorkPhase::class, 'work_phase_id');
    }
}
