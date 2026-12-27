<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PontajReport extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['report_month' => 'date:Y-m-d'];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(PontajReportVersion::class)->orderBy('version');
    }
}
