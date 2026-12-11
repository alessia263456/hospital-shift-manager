<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Qualification extends Model
{
    protected $guarded = ['id'];

    public $timestamps = true;

    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'employee_qualifications')
            ->withPivot(['assigned_by_user_id', 'assigned_at']);
    }
}
