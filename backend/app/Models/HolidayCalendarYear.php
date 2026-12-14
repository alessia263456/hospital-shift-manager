<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HolidayCalendarYear extends Model
{
    protected $fillable = ['year', 'refreshed_at'];

    protected $table = 'holiday_calendar_years';

    protected $primaryKey = 'year';

    public $incrementing = false;

    protected $keyType = 'int';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['refreshed_at' => 'immutable_datetime'];
    }
}
