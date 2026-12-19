<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MonthlyRoster extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['roster_month' => 'date:Y-m-d', 'is_stale' => 'boolean', 'generation_result_cleared' => 'boolean', 'vacancies' => 'array', 'findings' => 'array', 'source_provenance' => 'array', 'published_at' => 'immutable_datetime'];
    }

    public function runs(): HasMany
    {
        return $this->hasMany(RosterGenerationRun::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(RosterAssignment::class);
    }
}
