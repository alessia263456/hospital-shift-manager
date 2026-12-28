<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassifiedAbsenceAssignment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['assignment_snapshot' => 'array', 'roster_date' => 'date:Y-m-d', 'replacement_not_needed' => 'boolean', 'replacement_decided_at' => 'datetime'];
    }

    public function absence(): BelongsTo
    {
        return $this->belongsTo(ClassifiedAbsence::class, 'classified_absence_id');
    }
}
