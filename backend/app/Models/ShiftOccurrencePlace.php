<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftOccurrencePlace extends Model
{
    protected $guarded = ['id'];

    public function occurrence(): BelongsTo
    {
        return $this->belongsTo(ShiftOccurrence::class, 'shift_occurrence_id');
    }

    public function requirement(): BelongsTo
    {
        return $this->belongsTo(ShiftStaffingRequirement::class, 'shift_staffing_requirement_id');
    }
}
