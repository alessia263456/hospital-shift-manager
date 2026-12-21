<?php

use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('marketplace.employees', fn (User $user): bool => $user->application_role === 'employee');
Broadcast::channel('marketplace.employee.{employeeId}', fn (User $user, int $employeeId): bool => $user->application_role === 'employee'
    && Employee::query()->where('user_id', $user->id)->whereKey($employeeId)->exists());
Broadcast::channel('marketplace.head-nurses', fn (User $user): bool => $user->application_role === 'head_nurse');
