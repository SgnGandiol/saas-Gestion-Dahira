<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Journal des actions sur les paiements (création, correction, annulation). */
class ContributionAudit extends Model
{
    public const UPDATED_AT = null;

    public const CREATED   = 'created';
    public const UPDATED   = 'updated';
    public const CANCELLED = 'cancelled';

    protected $fillable = ['dahira_id', 'contribution_id', 'action', 'actor_user_id', 'actor_member_id', 'changes'];

    protected $casts = ['changes' => 'array', 'created_at' => 'datetime'];

    public function contribution(): BelongsTo
    {
        // Y compris un paiement annulé
        return $this->belongsTo(Contribution::class)->withoutGlobalScopes();
    }

    public function actorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function actorMember(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'actor_member_id')->withoutGlobalScopes();
    }
}
