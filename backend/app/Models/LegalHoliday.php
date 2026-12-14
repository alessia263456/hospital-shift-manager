<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LegalHoliday extends Model
{
    protected $primaryKey = 'holiday_date';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;
}
