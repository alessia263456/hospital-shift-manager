<?php

use App\Http\Controllers\SessionAuthController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [SessionAuthController::class, 'login'])->middleware('throttle:login');
Route::post('/logout', [SessionAuthController::class, 'logout'])->middleware('auth:sanctum');
// Non-API routes are added here only when approved product behavior requires them.
