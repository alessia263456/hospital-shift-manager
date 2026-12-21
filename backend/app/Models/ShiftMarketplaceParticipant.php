<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftMarketplaceParticipant extends Model
{
    protected $table = 'shift_marketplace_request_participants';

    protected $guarded = [];

    public $incrementing = false;

    protected $primaryKey = null;

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    protected function casts(): array
    {
        return ['consented_at' => 'immutable_datetime'];
    }
}
