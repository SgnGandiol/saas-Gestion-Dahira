<?php

namespace App\Models;

use App\Models\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberLoginLink extends Model
{
    protected $fillable = [
        'dahira_id', 'member_id', 'token_hash', 'code_hash',
        'expires_at', 'used_at', 'used_device_id', 'created_by',
    ];

    protected $hidden = ['token_hash', 'code_hash'];

    protected $casts = [
        'expires_at' => 'datetime',
        'used_at'    => 'datetime',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
    }

    /** Liens encore utilisables : non consommés et non expirés. */
    public function scopeUsable(Builder $query): Builder
    {
        return $query->whereNull('used_at')->where('expires_at', '>', now());
    }

    public function isUsable(): bool
    {
        return $this->used_at === null && $this->expires_at->isFuture();
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function dahira(): BelongsTo
    {
        return $this->belongsTo(Dahira::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function usedDevice(): BelongsTo
    {
        return $this->belongsTo(MemberDevice::class, 'used_device_id');
    }
}
