<?php

namespace App\Modules\Inventory\Models;

use App\Shared\Audit\Auditable;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Tool extends Model
{
    use Auditable;
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ToolAssignment::class)->latest('given_on')->latest('id');
    }

    /** Darea în folosință curentă (nereturnată). */
    public function current(): HasOne
    {
        return $this->hasOne(ToolAssignment::class)->whereNull('returned_on')->latest('given_on')->latest('id');
    }
}
