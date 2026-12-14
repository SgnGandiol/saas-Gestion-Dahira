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
        'last_used_at', 'revoked_at', 'revoked_reason',
    ];

    /** Un appareil inutilisé depuis ce nombre de jours est déconnecté. */
    public const IDLE_DAYS = 90;

    protected $hidden = ['device_hash'];

    protected $casts = [
        'last_used_at' => 'datetime',
        'revoked_at'   => 'datetime',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
    }

    /** Appareils connectés : non déconnectés et utilisés dans les IDLE_DAYS derniers jours. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')
            ->where(fn (Builder $q) => $q->whereNull('last_used_at')->orWhere('last_used_at', '>=', now()->subDays(self::IDLE_DAYS)));
    }

    /** Déconnecte l'appareil (motif : admin, member ou idle). */
    public function revoke(string $reason): void
    {
        if ($this->revoked_at === null) {
            $this->forceFill(['revoked_at' => now(), 'revoked_reason' => $reason])->save();
        }
    }

    /** Libellé lisible tiré du navigateur : « iPhone · Safari », « Windows · Chrome »… */
    public static function label(?string $userAgent): string
    {
        $ua = (string) $userAgent;
        $os = match (true) {
            str_contains($ua, 'iPhone')                                  => 'iPhone',
            str_contains($ua, 'iPad')                                    => 'iPad',
            str_contains($ua, 'Android') && str_contains($ua, 'Mobile')  => 'Téléphone Android',
            str_contains($ua, 'Android')                                 => 'Tablette Android',
            str_contains($ua, 'Windows')                                 => 'Ordinateur Windows',
            str_contains($ua, 'Macintosh')                               => 'Mac',
            str_contains($ua, 'CrOS')                                    => 'Chromebook',
            str_contains($ua, 'Linux')                                   => 'Ordinateur Linux',
            default                                                      => 'Appareil',
        };
        $browser = match (true) {
            str_contains($ua, 'SamsungBrowser')                          => 'Samsung Internet',
            str_contains($ua, 'Edg/')                                    => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera')      => 'Opera',
            str_contains($ua, 'Firefox') || str_contains($ua, 'FxiOS')   => 'Firefox',
            str_contains($ua, 'CriOS') || str_contains($ua, 'Chrome')    => 'Chrome',
            str_contains($ua, 'Safari')                                  => 'Safari',
            default                                                      => null,
        };

        return $browser ? "$os · $browser" : $os;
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
