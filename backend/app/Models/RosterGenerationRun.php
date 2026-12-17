<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RosterGenerationRun extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'optimality_proven' => 'boolean',
            'context_complete' => 'boolean',
            'vacancies' => 'array',
            'findings' => 'array',
            'provenance' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function roster(): BelongsTo
    {
        return $this->belongsTo(MonthlyRoster::class, 'monthly_roster_id');
    }
}
