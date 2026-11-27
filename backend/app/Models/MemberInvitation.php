<?php

namespace App\Models;

use App\Models\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class MemberInvitation extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
    }

    protected $fillable = [
        'dahira_id', 'member_id', 'created_by',
        'token', 'expires_at', 'max_uses', 'uses_count', 'used_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'used_at'    => 'datetime',
    ];

    public function dahira(): BelongsTo
    {
        return $this->belongsTo(Dahira::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isGeneral(): bool
    {
        return $this->member_id === null;
    }

    /**
     * @return array{valid: bool, reason: ?string}
     */
    public function checkValidity(): array
    {
        if ($this->expires_at && $this->expires_at->isPast()) {
            return ['valid' => false, 'reason' => 'expired'];
        }

        if (! $this->isGeneral() && $this->used_at !== null) {
            return ['valid' => false, 'reason' => 'used'];
        }

        if ($this->isGeneral() && $this->max_uses !== null && $this->uses_count >= $this->max_uses) {
            return ['valid' => false, 'reason' => 'exhausted'];
        }

        return ['valid' => true, 'reason' => null];
    }
}
