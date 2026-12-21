<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShiftMarketplaceOffer extends Model
{
    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['deadline_at' => 'immutable_datetime'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'owner_employee_id');
    }

    public function occurrence(): BelongsTo
    {
        return $this->belongsTo(ShiftOccurrence::class, 'shift_occurrence_id');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(ShiftMarketplaceRequest::class, 'offer_id');
    }
}
