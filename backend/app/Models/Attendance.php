<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Attendance extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'assignment_snapshot' => 'array',
            'scheduled_starts_at' => 'immutable_datetime',
            'scheduled_ends_at' => 'immutable_datetime',
            'clocked_in_at' => 'immutable_datetime',
            'clocked_out_at' => 'immutable_datetime',
            'clock_out_estimated' => 'boolean',
            'verified' => 'boolean',
            'verified_at' => 'immutable_datetime',
            'last_corrected_at' => 'immutable_datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(AttendanceCorrection::class)->orderBy('id');
    }
}
