<?php

namespace App\Models;

use App\Models\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberDevice extends Model
{
    protected $fillable = [
        'dahira_id', 'member_id', 'device_hash', 'user_agent',
        'last_used_at', 'revoked_at',
    ];

    protected $hidden = ['device_hash'];

    protected $casts = [
        'last_used_at' => 'datetime',
        'revoked_at'   => 'datetime',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function dahira(): BelongsTo
    {
        return $this->belongsTo(Dahira::class);
    }
}
