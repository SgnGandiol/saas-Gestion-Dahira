<?php

namespace App\Models;

use App\Models\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;

/** Rendez-vous du bureau, visible par tous les membres du dahira. */
class AgendaEntry extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
    }

    protected $fillable = ['dahira_id', 'title', 'starts_on', 'start_time', 'location', 'description', 'created_by'];

    protected $casts = ['starts_on' => 'date:Y-m-d'];
}
