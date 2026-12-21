<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShiftMarketplaceRequest extends Model
{
    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'deadline_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'manual_review_required' => 'boolean',
            'invalidated_at' => 'immutable_datetime',
        ];
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(ShiftMarketplaceOffer::class, 'offer_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'owner_employee_id');
    }

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'proposer_employee_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'recipient_employee_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ShiftMarketplaceParticipant::class, 'request_id');
    }

    public function legs(): HasMany
    {
        return $this->hasMany(ShiftMarketplaceLeg::class, 'request_id')->orderBy('leg_number');
    }
}
