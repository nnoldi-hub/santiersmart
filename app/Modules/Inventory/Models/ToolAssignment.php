<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Sites\Models\Site;
use App\Shared\Audit\Auditable;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ToolAssignment extends Model
{
    use Auditable;
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['given_on' => 'date', 'returned_on' => 'date'];
    }

    public function tool(): BelongsTo
    {
        return $this->belongsTo(Tool::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class)->withTrashed();
    }
}
