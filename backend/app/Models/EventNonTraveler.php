<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Membre déclaré « ne voyage pas » pour un événement. Par défaut tout membre
 * actif voyage ; seule l'exception est enregistrée. Pas de TenantScope : la
 * table n'a pas de dahira_id, l'accès passe toujours par l'événement (scopé).
 */
class EventNonTraveler extends Model
{
    protected $fillable = ['event_id', 'member_id', 'created_by'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(DahiraEvent::class, 'event_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
