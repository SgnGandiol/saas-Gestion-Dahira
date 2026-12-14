<?php

namespace App\Models;

use App\Models\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberLoginLink extends Model
{
    public const KIND_LINK = 'link';
    public const KIND_TRANSFER = 'transfer';

    protected $fillable = [
        'dahira_id', 'member_id', 'kind', 'token_hash', 'code_hash', 'token_encrypted', 'code_encrypted',
        'expires_at', 'used_at', 'used_device_id', 'uses_count', 'last_used_at', 'created_by',
    ];

    protected $hidden = ['token_hash', 'code_hash', 'token_encrypted', 'code_encrypted'];

    protected $casts = [
        'expires_at'      => 'datetime',
        'used_at'         => 'datetime',
        'last_used_at'    => 'datetime',
        'token_encrypted' => 'encrypted',
        'code_encrypted'  => 'encrypted',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
    }

    /** Liens encore utilisables : non consommés et non expirés (un lien permanent n'expire pas). */
    public function scopeUsable(Builder $query): Builder
    {
        return $query->whereNull('used_at')
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** Lien permanent : réutilisable, jamais consommé, valable jusqu'à régénération. */
    public function isPermanent(): bool
    {
        return $this->kind === self::KIND_LINK && $this->expires_at === null;
    }

    public function isUsable(): bool
    {
        return $this->used_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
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
