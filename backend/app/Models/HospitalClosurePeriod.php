<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HospitalClosurePeriod extends Model
{
    protected $fillable = ['start_date', 'end_date', 'created_by_user_id'];

    protected function casts(): array
    {
        return ['start_date' => 'immutable_date', 'end_date' => 'immutable_date'];
    }
}
