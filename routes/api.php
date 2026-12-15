<?php

use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json([
    'status' => 'ok',
    'app' => 'ApplyTrack REST API',
    'version' => '1.1',
]));

// Public Authentication (SRS 3.1: UC-S01, UC-G01, UC-G02)
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/refresh', [AuthController::class, 'refresh']);

// Protected Routes (JWT Access Token required)
Route::middleware(['auth:api', 'jwt.access'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout']);
});
