<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Catalog\Enums\Unit;
use App\Modules\Orders\Models\OrderLine;
use App\Shared\Audit\Auditable;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use Auditable;
    use BelongsToTenant;
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'unit' => Unit::class,
            'reference_price' => 'decimal:4',
            'lead_time_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function orderLines(): HasMany
    {
        return $this->hasMany(OrderLine::class);
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $like = '%'.$term.'%';

        return $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('code', 'like', $like));
    }

    /** Datele folosite de x-product-picker (căutare în browser). @return array<string, mixed> */
    public function toPickerArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'category' => $this->category,
            'unit' => $this->unit->value,
            'unit_label' => $this->unit->label(),
            'price' => $this->reference_price !== null ? rtrim(rtrim(number_format((float) $this->reference_price, 2, ',', ''), '0'), ',') : null,
            'label' => ($this->code ? $this->code.' · ' : '').$this->name,
            'search' => \Illuminate\Support\Str::of(\Illuminate\Support\Str::ascii($this->name.' '.$this->code.' '.$this->category))->lower()->squish()->toString(),
        ];
    }

    public function displayName(): string
    {
        return $this->code ? $this->code.' · '.$this->name : $this->name;
    }
}
