<?php

namespace App\Models;

use App\Models\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Modification du profil faite par le membre depuis son espace. */
class MemberProfileChange extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['dahira_id', 'member_id', 'field', 'before', 'after', 'actor_member_id', 'actor_user_id'];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
