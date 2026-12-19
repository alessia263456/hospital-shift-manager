<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RosterAssignment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_overage' => 'boolean'];
    }

    public function roster(): BelongsTo
    {
        return $this->belongsTo(MonthlyRoster::class, 'monthly_roster_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function occurrence(): BelongsTo
    {
        return $this->belongsTo(ShiftOccurrence::class, 'shift_occurrence_id');
    }
}
