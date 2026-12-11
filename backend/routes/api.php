<?php

use App\Http\Controllers\SessionAuthController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeContractController;
use App\Http\Controllers\EmployeeQualificationAssignmentController;
use App\Http\Controllers\QualificationController;
use App\Http\Controllers\ProfessionalRoleController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->get('/user', [SessionAuthController::class, 'currentUser']);

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/employees', [EmployeeController::class, 'index']);
    Route::get('/employees/{employee}', [EmployeeController::class, 'show']);
    Route::patch('/employees/{employee}', [EmployeeController::class, 'update']);
    Route::post('/employees/{employee}/contracts', [EmployeeContractController::class, 'store']);
    Route::patch('/employee-qualifications', [EmployeeQualificationAssignmentController::class, 'update']);
    Route::get('/qualifications', [QualificationController::class, 'index']);
    Route::get('/professional-roles', [ProfessionalRoleController::class, 'index']);
});
