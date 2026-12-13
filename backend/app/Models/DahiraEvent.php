<?php

namespace App\Models;

use App\Models\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DahiraEvent extends Model
{
    protected $table = 'events';

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
    }

    protected $fillable = [
        'dahira_id', 'name', 'type', 'target_amount',
        'deadline', 'color', 'status', 'description', 'travelers_reviewed_at',
    ];

    protected $casts = [
        'target_amount' => 'decimal:2',
        'deadline'      => 'date',
        'travelers_reviewed_at' => 'datetime',
    ];

    public function dahira(): BelongsTo
    {
        return $this->belongsTo(Dahira::class);
    }

    /** Montants de la cotisation de l'événement, par catégorie. */
    public function categoryAmounts(): HasMany
    {
        return $this->hasMany(EventCategoryAmount::class, 'event_id')
            ->where('kind', EventCategoryAmount::KIND_COTISATION);
    }

    /** Montants du transport, par catégorie (dus par les voyageurs uniquement). */
    public function transportAmounts(): HasMany
    {
        return $this->hasMany(EventCategoryAmount::class, 'event_id')
            ->where('kind', EventCategoryAmount::KIND_TRANSPORT);
    }

    /** Membres déclarés « ne voyage pas » (par défaut, tout le monde voyage). */
    public function nonTravelers(): HasMany
    {
        return $this->hasMany(EventNonTraveler::class, 'event_id');
    }

    public function contributions(): HasMany
    {
        return $this->hasMany(Contribution::class, 'event_id');
    }

    /** Collecté pour la cotisation de l'événement (hors transport). */
    public function getTotalCollected(): float
    {
        return (float) $this->contributions()
            ->where('type', '!=', 'transport')
            ->whereIn('status', ['paid', 'partial'])
            ->sum('amount');
    }

    public function getTransportCollected(): float
    {
        return (float) $this->contributions()
            ->where('type', 'transport')
            ->whereIn('status', ['paid', 'partial'])
            ->sum('amount');
    }

    public function getMembersCountAttribute(): int
    {
        return $this->contributions()
            ->whereIn('status', ['paid', 'partial'])
            ->distinct('member_id')
            ->count('member_id');
    }
}
