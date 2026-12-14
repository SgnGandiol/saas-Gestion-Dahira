<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasApiTokens, HasRoles;

    protected $guard_name = 'web';

    protected $fillable = [
        'name', 'email', 'phone', 'password', 'dahira_id',
    ];

    protected $hidden = [
        'password', 'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'deactivated_at'    => 'datetime',
        ];
    }

    public function dahira(): BelongsTo
    {
        return $this->belongsTo(Dahira::class);
    }

    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }

    /** Toutes les permissions (rôle + individuelles) ; super_admin : tout le catalogue. */
    public function permissionNames(): array
    {
        if ($this->hasRole('super_admin')) {
            return array_keys(\App\Support\Permissions::CATALOG);
        }

        return $this->getAllPermissions()->pluck('name')->sort()->values()->all();
    }

    /** Permissions individuelles, en plus de celles du rôle. */
    public function directPermissionNames(): array
    {
        return $this->getDirectPermissions()->pluck('name')->sort()->values()->all();
    }

    public function member(): HasOne
    {
        return $this->hasOne(Member::class);
    }
}
