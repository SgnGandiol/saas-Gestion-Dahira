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

    public const TYPES = ['reunion', 'kourel', 'conference', 'autre'];

    protected $fillable = [
        'dahira_id', 'title', 'entry_type', 'color', 'starts_on', 'ends_on', 'start_time', 'location', 'description', 'created_by',
    ];

    protected $casts = ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d'];
}
