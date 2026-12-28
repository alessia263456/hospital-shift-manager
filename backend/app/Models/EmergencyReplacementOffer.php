<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmergencyReplacementOffer extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['offered_at' => 'datetime', 'deadline_at' => 'datetime', 'responded_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function chain(): BelongsTo
    {
        return $this->belongsTo(EmergencyReplacementChain::class, 'emergency_replacement_chain_id');
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'candidate_employee_id');
    }
}
