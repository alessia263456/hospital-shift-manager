<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftMarketplaceLeg extends Model
{
    protected $table = 'shift_marketplace_request_legs';

    protected $guarded = [];

    public $incrementing = false;

    protected $primaryKey = null;

    public $timestamps = false;

    public function occurrence(): BelongsTo
    {
        return $this->belongsTo(ShiftOccurrence::class, 'shift_occurrence_id');
    }
}
