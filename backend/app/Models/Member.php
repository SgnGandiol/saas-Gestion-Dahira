<?php

namespace App\Models;

use App\Models\Scopes\TenantScope;
use App\Support\Phone;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Authenticatable : un membre peut être l'utilisateur courant du guard `member`
 * (connexion par appareil, sans mot de passe — voir App\Auth\MemberDeviceAuthenticator).
 */
class Member extends Model implements AuthenticatableContract
{
    use SoftDeletes, Authenticatable;

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());

        // Suppression = archivage (SoftDeletes) : paiements et historique conservés.
        // On coupe ses accès et on libère le compte du bureau rattaché.
        static::deleting(function (Member $member) {
            if ($member->isForceDeleting()) {
                return;
            }
            MemberDevice::withoutGlobalScopes()->where('member_id', $member->id)->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'revoked_reason' => 'admin']);
            if ($member->user_id !== null) {
                // Pas d'équipe sans fiche de membre : le compte du bureau est désactivé
                $account = User::find($member->user_id);
                if ($account && ! $account->hasRole('super_admin')) {
                    $account->forceFill(['deactivated_at' => $account->deactivated_at ?? now()])->save();
                    $account->tokens()->delete();
                }
                // SoftDeletes n'enregistre que deleted_at : sauvegarde explicite
                $member->forceFill(['user_id' => null])->saveQuietly();
            }
        });

        // Téléphone de la fiche → identifiant du compte du bureau rattaché
        static::saved(function (Member $member) {
            if ($member->user_id && ($member->wasChanged('phone') || $member->wasChanged('user_id') || $member->wasRecentlyCreated)) {
                $member->syncAccountPhone();
            }
        });
    }

    /**
     * Recopie le téléphone de la fiche sur le compte du bureau rattaché,
     * sauf s'il est invalide ou déjà l'identifiant d'un autre compte.
     */
    public function syncAccountPhone(): bool
    {
        $phone = Phone::normalize($this->phone);
        $account = $this->user_id ? User::find($this->user_id) : null;
        if (! $phone || ! $account || $account->phone === $phone) {
            return false;
        }
        if (User::where('phone', $phone)->where('id', '!=', $account->id)->exists()) {
            return false;
        }

        $account->forceFill(['phone' => $phone])->save();

        return true;
    }

    protected $fillable = [
        'dahira_id', 'house_id', 'member_category_id', 'user_id',
        'first_name', 'last_name', 'phone', 'email',
        'gender', 'profession', 'joined_at',
        'is_active', 'notes', 'photo_url',
        'availability_status', 'absence_frequency', 'priority_score',
        'account_status', 'is_collector', 'photo_updated_at',
    ];

    protected $casts = [
        'is_active'         => 'boolean',
        'is_collector'      => 'boolean',
        'photo_updated_at'  => 'datetime',
        'joined_at'         => 'date',
        'absence_frequency' => 'integer',
        'priority_score'    => 'float',
    ];

    public function dahira(): BelongsTo
    {
        return $this->belongsTo(Dahira::class);
    }

    public function house(): BelongsTo
    {
        return $this->belongsTo(House::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(MemberCategory::class, 'member_category_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function contributions(): HasMany
    {
        return $this->hasMany(Contribution::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(MemberInvitation::class);
    }

    public function loginLinks(): HasMany
    {
        return $this->hasMany(MemberLoginLink::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(MemberDevice::class);
    }

    /** Pas de mot de passe ni de « remember me » : la session repose sur l'appareil. */
    public function getRememberTokenName(): string
    {
        return '';
    }

    public function getFullNameAttribute(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }
}
