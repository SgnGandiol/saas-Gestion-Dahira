<?php

namespace App\Models;

use App\Models\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;

/** Date d'une fête religieuse confirmée par le bureau, pour une année hégirienne. */
class ReligiousDate extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
    }

    protected $fillable = ['dahira_id', 'feast', 'hijri_year', 'date', 'confirmed_by'];

    protected $casts = ['date' => 'date:Y-m-d', 'hijri_year' => 'integer'];
}
