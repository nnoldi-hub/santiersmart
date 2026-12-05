<?php

namespace App\Modules\Catalog\Models;

use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** Câte „to_unit” are o „from_unit” pentru un material (ex. 1 palet = 40 saci). */
class UnitConversion extends Model
{
    use BelongsToTenant;

    protected $fillable = ['product_id', 'from_unit', 'to_unit', 'factor'];

    protected $casts = ['factor' => 'float'];
}
