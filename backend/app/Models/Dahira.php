<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dahira extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'slug', 'city', 'country',
        'phone', 'email', 'logo', 'description', 'is_active', 'tour_day',
        'default_tour_time', 'reminders_24h_enabled', 'reminders_2h_enabled',
        'ziar_start_date', 'ziar_date', 'ziar_transport_event_id',
    ];

    protected $casts = [
        'is_active'              => 'boolean',
        'tour_day'               => 'integer',
        'ziar_start_date'        => 'date:Y-m-d',
        'ziar_date'              => 'date:Y-m-d',
        'reminders_24h_enabled'  => 'boolean',
        'reminders_2h_enabled'   => 'boolean',
    ];

    /** Événement porteur du transport du Ziar annuel. */
    public function ziarTransportEvent(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(DahiraEvent::class, 'ziar_transport_event_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }

    public function houses(): HasMany
    {
        return $this->hasMany(House::class);
    }

    public function rotations(): HasMany
    {
        return $this->hasMany(Rotation::class);
    }

    public function contributions(): HasMany
    {
        return $this->hasMany(Contribution::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(DahiraEvent::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
