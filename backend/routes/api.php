<?php

use App\Http\Controllers\EmployeeContractController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeQualificationAssignmentController;
use App\Http\Controllers\HospitalClosurePeriodController;
use App\Http\Controllers\ProfessionalRoleController;
use App\Http\Controllers\QualificationController;
use App\Http\Controllers\RosterInputController;
use App\Http\Controllers\RosterLifecycleController;
use App\Http\Controllers\SessionAuthController;
use App\Http\Controllers\ShiftDefinitionController;
use App\Http\Controllers\ShiftOccurrenceController;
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
    Route::get('/shift-definitions', [ShiftDefinitionController::class, 'index']);
    Route::put('/shift-definitions', [ShiftDefinitionController::class, 'update']);
    Route::get('/shifts', [ShiftOccurrenceController::class, 'index']);
    Route::get('/roster-inputs', [RosterInputController::class, 'index']);
    Route::put('/roster-inputs', [RosterInputController::class, 'replace']);
    Route::get('/rosters', [RosterLifecycleController::class, 'show']);
    Route::post('/rosters/generate', [RosterLifecycleController::class, 'generate']);
    Route::post('/rosters/{month}/clear-generated', [RosterLifecycleController::class, 'clearGenerated']);
    Route::post('/rosters/{month}/conflicts/preview', [RosterLifecycleController::class, 'previewConflict']);
    Route::post('/rosters/{month}/conflicts/resolve', [RosterLifecycleController::class, 'resolveConflict']);
    Route::patch('/rosters/{month}/assignments/{place}', [RosterLifecycleController::class, 'correct']);
    Route::post('/rosters/publish', [RosterLifecycleController::class, 'publish']);
    Route::post('/shifts', [ShiftOccurrenceController::class, 'store']);
    Route::patch('/shifts/{shift}', [ShiftOccurrenceController::class, 'update']);
    Route::get('/hospital-closure-periods', [HospitalClosurePeriodController::class, 'index']);
    Route::post('/hospital-closure-periods', [HospitalClosurePeriodController::class, 'store']);
    Route::patch('/hospital-closure-periods/{hospitalClosurePeriod}', [HospitalClosurePeriodController::class, 'update']);
    Route::delete('/hospital-closure-periods/{hospitalClosurePeriod}', [HospitalClosurePeriodController::class, 'destroy']);
});
