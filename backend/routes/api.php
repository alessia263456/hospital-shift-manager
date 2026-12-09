<?php

use App\Http\Controllers\SessionAuthController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->get('/user', [SessionAuthController::class, 'currentUser']);
