<?php

namespace App\Models;

use App\Models\Scopes\TenantScope;
use App\Observers\ContributionObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ObservedBy(ContributionObserver::class)]
class Contribution extends Model
{
    /** Portée globale : un paiement annulé reste en base (historique) mais sort de tous les totaux. */
    public const NOT_CANCELLED = 'not_cancelled';

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
        static::addGlobalScope(self::NOT_CANCELLED, fn (Builder $q) => $q->whereNull($q->getModel()->qualifyColumn('cancelled_at')));
    }

    protected $fillable = [
        'dahira_id', 'member_id', 'event_id', 'type',
        'amount', 'paid_at', 'period', 'status', 'notes',
        'recorded_by_user_id', 'recorded_by_member_id', 'cancelled_at', 'cancel_reason',
    ];

    protected $casts = [
        'amount'       => 'decimal:2',
        'paid_at'      => 'date',
        'cancelled_at' => 'datetime',
    ];

    public function recordedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    public function recordedByMember(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'recorded_by_member_id')->withoutGlobalScopes();
    }

    public function audits(): HasMany
    {
        return $this->hasMany(ContributionAudit::class)->orderBy('id');
    }

    public function dahira(): BelongsTo
    {
        return $this->belongsTo(Dahira::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(DahiraEvent::class, 'event_id');
    }
}
