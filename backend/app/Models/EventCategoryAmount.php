<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventCategoryAmount extends Model
{
    public const KIND_COTISATION = 'cotisation';
    public const KIND_TRANSPORT  = 'transport';

    protected $fillable = ['event_id', 'member_category_id', 'kind', 'amount'];

    protected $casts = ['amount' => 'decimal:2'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(DahiraEvent::class, 'event_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(MemberCategory::class, 'member_category_id');
    }
}
