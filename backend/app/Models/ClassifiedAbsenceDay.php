<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassifiedAbsenceDay extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['absence_date' => 'date:Y-m-d'];
    }

    public function absence(): BelongsTo
    {
        return $this->belongsTo(ClassifiedAbsence::class, 'classified_absence_id');
    }
}
