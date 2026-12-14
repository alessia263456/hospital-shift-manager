<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShiftOccurrence extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['roster_date' => 'date:Y-m-d'];
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(ShiftDefinition::class, 'shift_definition_id');
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(ShiftDefinitionVersion::class, 'shift_definition_version_id');
    }

    public function places(): HasMany
    {
        return $this->hasMany(ShiftOccurrencePlace::class);
    }
}
