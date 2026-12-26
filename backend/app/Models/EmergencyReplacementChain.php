<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmergencyReplacementChain extends Model
{
    protected $guarded = ['id'];

    public function absence(): BelongsTo
    {
        return $this->belongsTo(ClassifiedAbsence::class, 'classified_absence_id');
    }

    public function absenceAssignment(): BelongsTo
    {
        return $this->belongsTo(ClassifiedAbsenceAssignment::class, 'classified_absence_assignment_id');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(EmergencyReplacementOffer::class)->orderBy('position');
    }
}
